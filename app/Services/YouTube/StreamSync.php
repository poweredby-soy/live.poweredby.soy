<?php

namespace App\Services\YouTube;

use App\Enums\StreamStatus;
use App\Models\Channel;
use App\Models\Stream;
use App\Notifications\StreamWentLive;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\PushSubscription;

/**
 * One sync pass: make sure configured channels are resolved (backfilling
 * new ones), look for new
 * streams in each channel's uploads, then refresh every upcoming or live
 * stream and record a viewer snapshot for those that are live. A stream
 * going live is pushed to every subscribed browser. Recently ended streams
 * get their total views refreshed hourly.
 *
 * Cost per pass: 1 unit per 50 tracked videos. Discovery reads free RSS
 * feeds, plus a paid uploads check per channel every 10 minutes.
 */
class StreamSync
{
    /** Cache key holding the Unix time of the last successful refresh. */
    public const LAST_SYNC_KEY = 'streams:last-sync';

    /** How often each channel still gets the paid uploads check behind the RSS feed. */
    public const PAID_CHECK_MINUTES = 10;

    /** @var array<string, Channel> video ID => channel whose uploads it was found in */
    private array $discoveredIn = [];

    public function __construct(private readonly YouTubeClient $youtube) {}

    public function run(): SyncResult
    {
        $channels = $this->resolveChannels();

        $candidateIds = $channels
            ->flatMap(fn (Channel $channel) => $this->unseenVideoIds($channel))
            ->merge(Stream::ofFollowedChannels()->tracked()->pluck('video_id'))
            ->merge(Stream::ofFollowedChannels()->viewsDue()->pluck('video_id'))
            ->unique()
            ->values();

        $snapshots = $this->refresh($candidateIds->all());

        return new SyncResult(
            channels: $channels->count(),
            videosChecked: $candidateIds->count(),
            live: Stream::ofFollowedChannels()->where('status', StreamStatus::Live)->count(),
            upcoming: Stream::ofFollowedChannels()->upcoming()->count(),
            snapshots: $snapshots,
        );
    }

    /**
     * Quick pass between full syncs: refresh only streams that are live right
     * now, so viewer counts stay current. One quota unit per call (up to 50
     * live streams); skips the API entirely when nobody is live.
     *
     * @return int viewer snapshots recorded
     */
    public function pollLive(): int
    {
        $ids = Stream::ofFollowedChannels()->where('status', StreamStatus::Live)->pluck('video_id')->all();

        return $ids === [] ? 0 : $this->refresh($ids);
    }

    /**
     * Fetch the given videos and update their streams, recording a viewer
     * snapshot for each one that is live with a public count.
     *
     * @param  list<string>  $videoIds
     * @return int viewer snapshots recorded
     */
    private function refresh(array $videoIds): int
    {
        $videos = $this->youtube->videos($videoIds);
        $snapshots = 0;

        foreach ($videoIds as $videoId) {
            $video = $videos->get($videoId);
            $stream = Stream::firstWhere('video_id', $videoId);

            if ($video === null) {
                $this->handleMissing($stream);

                continue;
            }

            if (! $video->isLivestream) {
                // Regular uploads never turn into streams; don't spend quota on them again.
                $this->markNotAStream($videoId);

                continue;
            }

            $stream = $this->record($stream?->channel ?? $this->discoveredIn[$videoId], $video, $stream);

            if ($stream->viewers !== null) {
                $stream->snapshots()->create([
                    'viewers' => $stream->viewers,
                    'captured_at' => now(),
                ]);
                $snapshots++;
            }
        }

        Cache::forever(self::LAST_SYNC_KEY, now()->getTimestamp());

        return $snapshots;
    }

    /**
     * Create or update the stream for a livestream video. Shared with the
     * backfill, which records past streams the same way.
     */
    public function record(Channel $channel, VideoInfo $video, ?Stream $stream = null): Stream
    {
        $stream ??= Stream::firstOrNew(['video_id' => $video->id]);
        $stream->channel()->associate($channel);

        $stream->fill([
            'title' => $video->title,
            'thumbnail_url' => $video->thumbnailUrl,
            'status' => $video->status(),
            'scheduled_start_at' => $video->scheduledStartAt,
            'started_at' => $video->startedAt,
            'ended_at' => $video->endedAt,
            'viewers' => $video->status() === StreamStatus::Live ? $video->concurrentViewers : null,
            'total_views' => $video->viewCount ?? $stream->total_views,
            'views_checked_at' => now(),
        ]);

        if ($stream->viewers !== null) {
            $stream->peak_viewers = max($stream->peak_viewers ?? 0, $stream->viewers);
        }

        $wentLive = $stream->status === StreamStatus::Live && $stream->getOriginal('status') !== StreamStatus::Live;

        $stream->save();

        if ($wentLive) {
            Notification::route('WebPush', PushSubscription::all())->notify(new StreamWentLive($stream));
        }

        return $stream;
    }

    /**
     * Make sure every handle in config has a resolved channel. A channel seen
     * for the first time gets its past streams backfilled straight away.
     *
     * @return Collection<int, Channel>
     */
    private function resolveChannels(): Collection
    {
        foreach (config('streams.channels') as $handle) {
            $handle = Str::start(trim($handle), '@');
            $channel = Channel::whereRaw('lower(handle) = ?', [Str::lower($handle)])->first()
                ?? Channel::create(['handle' => $handle]);

            if ($channel->youtube_id === null && $this->resolve($channel)) {
                $this->backfill($channel, now()->subMonths(config('streams.backfill_months')));
            }
        }

        return Channel::followed()->whereNotNull('uploads_playlist_id')->get();
    }

    /**
     * Record a channel's ended streams since $since with their total views.
     * Costs about 2 units per 50 uploads.
     *
     * @return array{checked: int, added: int, updated: int}
     */
    public function backfill(Channel $channel, CarbonInterface $since): array
    {
        $ids = $this->youtube->videoIdsSince($channel->uploads_playlist_id, $since);
        $added = $updated = 0;

        foreach ($this->youtube->videos($ids) as $video) {
            if (! $video->isLivestream) {
                $this->markNotAStream($video->id);

                continue;
            }

            // Live and upcoming streams are the regular sync's job.
            if ($video->status() !== StreamStatus::Ended) {
                continue;
            }

            Stream::where('video_id', $video->id)->exists() ? $updated++ : $added++;
            $this->record($channel, $video);
        }

        return ['checked' => count($ids), 'added' => $added, 'updated' => $updated];
    }

    /**
     * Fill in a channel's YouTube ID, title and avatar from its handle.
     * Returns false when YouTube doesn't know the handle.
     */
    public function resolve(Channel $channel): bool
    {
        $info = $this->youtube->channelByHandle($channel->handle);

        if ($info === null) {
            logger()->warning("YouTube channel {$channel->handle} not found.");

            return false;
        }

        $channel->update([
            'youtube_id' => $info->id,
            'uploads_playlist_id' => $info->uploadsPlaylistId,
            'title' => $info->title,
            'thumbnail_url' => $info->thumbnailUrl,
        ]);

        return true;
    }

    /** @return list<string> */
    private function unseenVideoIds(Channel $channel): array
    {
        $ids = $this->discover($channel);

        foreach ($ids as $id) {
            $this->discoveredIn[$id] = $channel;
        }

        $known = Stream::whereIn('video_id', $ids)->pluck('video_id')->all();

        return array_values(array_filter(
            $ids,
            fn (string $id) => ! in_array($id, $known, true) && ! Cache::has($this->seenKey($id)),
        ));
    }

    /**
     * Recent video IDs for a channel. The free RSS feed is the main source.
     * YouTube caches it for a few minutes, so a stream started without being
     * scheduled can show up late; as a safety net the paid uploads check
     * (1 unit) still runs at most once per PAID_CHECK_MINUTES per channel,
     * and immediately whenever the feed fails.
     *
     * @return list<string>
     */
    private function discover(Channel $channel): array
    {
        $fromFeed = $this->youtube->feedVideoIds($channel->youtube_id);

        if ($fromFeed === null) {
            logger()->warning("RSS feed failed for {$channel->handle}; using the uploads playlist.");
        }

        $paidCheckDue = Cache::add("youtube:paid-check:{$channel->id}", true, now()->addMinutes(self::PAID_CHECK_MINUTES));

        if ($fromFeed !== null && ! $paidCheckDue) {
            return $fromFeed;
        }

        return array_values(array_unique([
            ...($fromFeed ?? []),
            ...$this->youtube->latestVideoIds($channel->uploads_playlist_id),
        ]));
    }

    /**
     * A tracked video the API no longer returns was deleted or made private.
     */
    private function handleMissing(?Stream $stream): void
    {
        match ($stream?->status) {
            StreamStatus::Upcoming => $stream->delete(),
            StreamStatus::Live => $stream->update([
                'status' => StreamStatus::Ended,
                'ended_at' => now(),
                'viewers' => null,
            ]),
            default => null,
        };
    }

    public function markNotAStream(string $videoId): void
    {
        Cache::put($this->seenKey($videoId), true, now()->addDays(30));
    }

    private function seenKey(string $videoId): string
    {
        return "youtube:seen:{$videoId}";
    }
}
