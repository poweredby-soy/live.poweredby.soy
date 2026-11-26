<?php

namespace Tests\Feature;

use App\Enums\StreamStatus;
use App\Models\Channel;
use App\Models\Stream;
use App\Notifications\StreamWentLive;
use App\Services\YouTube\StreamSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StreamSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.youtube.key' => 'test-key', 'streams.channels' => ['@pixie']]);
        Channel::factory()->unresolved()->create(['handle' => '@pixie']);
    }

    public function test_it_resolves_channels_and_records_live_and_upcoming_streams(): void
    {
        $this->fakeYouTube(
            playlist: ['live1', 'soon1', 'upload1'],
            videos: [
                $this->video('live1', started: '-1 hour', viewers: 240),
                $this->video('soon1', scheduled: '+1 day'),
                ['id' => 'upload1', 'snippet' => ['title' => 'Recipe video']],
            ],
        );

        $this->artisan('streams:sync')->assertSuccessful();

        $channel = Channel::sole();
        $this->assertSame('UCpixie', $channel->youtube_id);
        $this->assertSame('UUpixie', $channel->uploads_playlist_id);
        $this->assertSame('Pixie', $channel->title);

        $live = Stream::firstWhere('video_id', 'live1');
        $this->assertSame(StreamStatus::Live, $live->status);
        $this->assertSame(240, $live->viewers);
        $this->assertSame(240, $live->peak_viewers);
        $this->assertSame(1, $live->snapshots()->count());

        $this->assertSame(StreamStatus::Upcoming, Stream::firstWhere('video_id', 'soon1')->status);
        $this->assertNull(Stream::firstWhere('video_id', 'upload1'));
    }

    public function test_regular_uploads_are_only_checked_once(): void
    {
        Channel::sole()->update(['youtube_id' => 'UCpixie', 'uploads_playlist_id' => 'UUpixie']);
        $this->fakeYouTube(playlist: ['upload1'], videos: [['id' => 'upload1', 'snippet' => ['title' => 'Recipe']]]);

        $this->artisan('streams:sync');
        $this->artisan('streams:sync');

        $videoCalls = Http::recorded(fn (Request $r) => str_contains($r->url(), 'youtube/v3/videos'));
        $this->assertCount(1, $videoCalls, 'Second sync should not request videos at all.');
    }

    public function test_peak_is_kept_and_stream_ends(): void
    {
        $channel = Channel::sole();
        $channel->update(['youtube_id' => 'UCpixie', 'uploads_playlist_id' => 'UUpixie']);
        Stream::factory()->for($channel)->live()->create(['video_id' => 'live1', 'viewers' => 300, 'peak_viewers' => 300]);

        $this->fakeYouTube(playlist: ['live1'], videos: [$this->video('live1', started: '-2 hours', viewers: 100)]);
        $this->artisan('streams:sync');

        $stream = Stream::firstWhere('video_id', 'live1');
        $this->assertSame(100, $stream->viewers);
        $this->assertSame(300, $stream->peak_viewers);

        $this->fakeYouTube(playlist: ['live1'], videos: [$this->video('live1', started: '-2 hours', ended: '-1 minute')]);
        $this->artisan('streams:sync');

        $stream->refresh();
        $this->assertSame(StreamStatus::Ended, $stream->status);
        $this->assertNull($stream->viewers);
        $this->assertNotNull($stream->ended_at);
    }

    public function test_deleted_scheduled_stream_is_removed(): void
    {
        $channel = Channel::sole();
        $channel->update(['youtube_id' => 'UCpixie', 'uploads_playlist_id' => 'UUpixie']);
        Stream::factory()->for($channel)->upcoming()->create(['video_id' => 'gone1']);

        $this->fakeYouTube(playlist: [], videos: []);
        $this->artisan('streams:sync');

        $this->assertDatabaseMissing('streams', ['video_id' => 'gone1']);
    }

    public function test_hidden_viewer_count_records_no_snapshot(): void
    {
        $this->fakeYouTube(playlist: ['live1'], videos: [$this->video('live1', started: '-1 hour')]);

        $this->artisan('streams:sync');

        $stream = Stream::sole();
        $this->assertSame(StreamStatus::Live, $stream->status);
        $this->assertNull($stream->viewers);
        $this->assertSame(0, $stream->snapshots()->count());
    }

    public function test_a_channel_added_to_config_is_resolved_and_backfilled_on_the_next_sync(): void
    {
        Channel::sole()->update(['youtube_id' => 'UCpixie', 'uploads_playlist_id' => 'UUpixie']);
        config(['streams.channels' => ['@pixie', 'NewOne']]);

        Http::fake([
            'www.youtube.com/feeds/videos.xml*' => Http::response($this->feedXml([])),
            'www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => [[
                'id' => 'UCnew',
                'snippet' => ['title' => 'New One', 'thumbnails' => []],
                'contentDetails' => ['relatedPlaylists' => ['uploads' => 'UUnew']],
            ]]]),
            'www.googleapis.com/youtube/v3/playlistItems*' => Http::response(['items' => [
                ['contentDetails' => ['videoId' => 'old1', 'videoPublishedAt' => now()->subMonths(3)->toIso8601String()]],
            ]]),
            'www.googleapis.com/youtube/v3/videos*' => Http::response(['items' => [
                $this->video('old1', started: '-3 months', ended: '-3 months', views: 777),
            ]]),
        ]);

        $this->artisan('streams:sync')->assertSuccessful();

        $channel = Channel::firstWhere('handle', '@NewOne');
        $this->assertSame('UCnew', $channel->youtube_id);
        $this->assertSame(777, $channel->streams()->sole()->total_views);
    }

    public function test_a_channel_removed_from_config_is_hidden_but_keeps_its_history(): void
    {
        $channel = Channel::sole();
        $channel->update(['youtube_id' => 'UCpixie', 'uploads_playlist_id' => 'UUpixie', 'title' => 'Pixie']);
        Stream::factory()->for($channel)->live()->create(['video_id' => 'live1', 'title' => 'Still on air']);
        config(['streams.channels' => []]);

        $this->fakeYouTube(playlist: ['live1'], videos: [$this->video('live1', started: '-1 hour', viewers: 5)]);
        $this->artisan('streams:sync');
        $this->artisan('streams:poll-live');

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'youtube/v3/videos'));
        $this->assertDatabaseHas('streams', ['video_id' => 'live1']);
        $this->get('/')->assertOk()->assertDontSee('Still on air');

        config(['streams.channels' => ['@PIXIE']]); // handles match case-insensitively
        $this->get('/')->assertSee('Still on air');
    }

    public function test_backfill_records_past_streams_with_views_and_stops_at_cutoff(): void
    {
        Channel::sole()->update(['youtube_id' => 'UCpixie', 'uploads_playlist_id' => 'UUpixie']);

        Http::fake([
            'www.googleapis.com/youtube/v3/playlistItems*' => Http::sequence()
                ->push([
                    'items' => [
                        ['contentDetails' => ['videoId' => 'past1', 'videoPublishedAt' => now()->subDays(3)->toIso8601String()]],
                        ['contentDetails' => ['videoId' => 'upload1', 'videoPublishedAt' => now()->subDays(5)->toIso8601String()]],
                    ],
                    'nextPageToken' => 'page2',
                ])
                ->push([
                    'items' => [
                        ['contentDetails' => ['videoId' => 'past2', 'videoPublishedAt' => now()->subMonths(2)->toIso8601String()]],
                        ['contentDetails' => ['videoId' => 'ancient', 'videoPublishedAt' => now()->subYears(3)->toIso8601String()]],
                    ],
                    'nextPageToken' => 'page3',
                ]),
            'www.googleapis.com/youtube/v3/videos*' => Http::response(['items' => [
                $this->video('past1', started: '-3 days', ended: '-3 days', views: 1500),
                $this->video('past2', started: '-2 months', ended: '-2 months', views: 9000),
                ['id' => 'upload1', 'snippet' => ['title' => 'Recipe'], 'statistics' => ['viewCount' => '50']],
            ]]),
        ]);

        $this->artisan('streams:backfill', ['--months' => 12])->assertSuccessful();

        $this->assertSame(1500, Stream::firstWhere('video_id', 'past1')->total_views);
        $this->assertSame(9000, Stream::firstWhere('video_id', 'past2')->total_views);
        $this->assertSame(StreamStatus::Ended, Stream::firstWhere('video_id', 'past2')->status);
        $this->assertDatabaseCount('streams', 2);

        // Walk stopped at the 3-year-old video instead of requesting page 3.
        $this->assertCount(2, Http::recorded(fn (Request $r) => str_contains($r->url(), 'playlistItems')));
        $videoRequest = Http::recorded(fn (Request $r) => str_contains($r->url(), 'youtube/v3/videos'))->first()[0];
        $this->assertStringNotContainsString('ancient', $videoRequest['id']);
    }

    public function test_sync_refreshes_views_of_recently_ended_streams(): void
    {
        $channel = Channel::sole();
        $channel->update(['youtube_id' => 'UCpixie', 'uploads_playlist_id' => 'UUpixie']);
        Stream::factory()->for($channel)->create(['video_id' => 'recent1', 'total_views' => 100, 'views_checked_at' => now()->subHours(2)]);
        Stream::factory()->for($channel)->create(['video_id' => 'fresh1', 'total_views' => 100, 'views_checked_at' => now()->subMinutes(5)]);

        $this->fakeYouTube(playlist: [], videos: [
            $this->video('recent1', started: '-3 hours', ended: '-1 hour', views: 450),
            $this->video('fresh1', started: '-3 hours', ended: '-1 hour', views: 999),
        ]);
        $this->artisan('streams:sync');

        $this->assertSame(450, Stream::firstWhere('video_id', 'recent1')->total_views);
        $this->assertSame(100, Stream::firstWhere('video_id', 'fresh1')->total_views);
    }

    public function test_live_poll_only_refreshes_live_streams_and_skips_api_when_idle(): void
    {
        $channel = Channel::sole();
        $channel->update(['youtube_id' => 'UCpixie', 'uploads_playlist_id' => 'UUpixie']);

        $this->fakeYouTube(playlist: [], videos: [$this->video('live1', started: '-1 hour', viewers: 321)]);
        $this->artisan('streams:poll-live')->assertSuccessful();
        Http::assertNothingSent();

        Stream::factory()->for($channel)->live()->create(['video_id' => 'live1']);
        Stream::factory()->for($channel)->upcoming()->create(['video_id' => 'soon1']);

        $this->artisan('streams:poll-live')->assertSuccessful();

        $this->assertSame(321, Stream::firstWhere('video_id', 'live1')->viewers);
        $request = Http::recorded(fn (Request $r) => str_contains($r->url(), 'youtube/v3/videos'))->first()[0];
        $this->assertSame('live1', $request['id']);
        $this->assertNotNull(Cache::get(StreamSync::LAST_SYNC_KEY));
    }

    public function test_discovery_uses_the_feed_and_the_paid_check_only_every_ten_minutes(): void
    {
        Channel::sole()->update(['youtube_id' => 'UCpixie', 'uploads_playlist_id' => 'UUpixie']);
        $this->fakeYouTube(playlist: [], videos: [$this->video('new1', scheduled: '+1 day')], feed: []);

        $this->artisan('streams:sync');
        $this->assertCount(1, Http::recorded(fn (Request $r) => str_contains($r->url(), 'playlistItems')));

        // A stream that only the feed knows about yet is still found.
        $this->fakeYouTube(playlist: [], videos: [$this->video('new1', scheduled: '+1 day')], feed: ['new1']);
        $this->artisan('streams:sync');

        $this->assertDatabaseHas('streams', ['video_id' => 'new1']);
        $this->assertCount(1, Http::recorded(fn (Request $r) => str_contains($r->url(), 'playlistItems')), 'No second paid check within 10 minutes.');
        $this->assertCount(2, Http::recorded(fn (Request $r) => str_contains($r->url(), 'feeds/videos.xml')));

        $this->travel(11)->minutes();
        $this->artisan('streams:sync');
        $this->assertCount(2, Http::recorded(fn (Request $r) => str_contains($r->url(), 'playlistItems')));
    }

    public function test_a_failing_feed_falls_back_to_the_uploads_playlist_every_time(): void
    {
        Channel::sole()->update(['youtube_id' => 'UCpixie', 'uploads_playlist_id' => 'UUpixie']);
        $this->fakeYouTube(playlist: ['live1'], videos: [$this->video('live1', started: '-1 hour', viewers: 10)], feedFails: true);

        $this->artisan('streams:sync');
        $this->artisan('streams:sync');

        $this->assertDatabaseHas('streams', ['video_id' => 'live1']);
        $this->assertCount(2, Http::recorded(fn (Request $r) => str_contains($r->url(), 'playlistItems')));
    }

    public function test_a_stream_going_live_is_pushed_once(): void
    {
        Notification::fake();
        $channel = Channel::sole();
        $channel->update(['youtube_id' => 'UCpixie', 'uploads_playlist_id' => 'UUpixie']);
        Stream::factory()->for($channel)->upcoming()->create(['video_id' => 'soon1']);
        Stream::factory()->for($channel)->live()->create(['video_id' => 'live1']);

        $this->fakeYouTube(playlist: ['soon1', 'live1', 'soon2'], videos: [
            $this->video('soon1', started: '-1 minute', viewers: 5),
            $this->video('live1', started: '-1 hour', viewers: 80),
            $this->video('soon2', scheduled: '+1 day'),
        ]);
        $this->artisan('streams:sync');
        $this->artisan('streams:sync');

        Notification::assertSentOnDemandTimes(StreamWentLive::class, 1);
        Notification::assertSentOnDemand(StreamWentLive::class, fn (StreamWentLive $n) => $n->stream->video_id === 'soon1');
    }

    public function test_it_fails_clearly_without_an_api_key(): void
    {
        config(['services.youtube.key' => null]);

        $this->expectExceptionMessage('YOUTUBE_API_KEY is not set');

        $this->artisan('streams:sync');
    }

    /** @var list<string> */
    private array $playlist = [];

    /** @var list<array<string, mixed>> */
    private array $videos = [];

    private bool $faked = false;

    /** @var list<string>|null video IDs in the RSS feed; null makes the feed fail */
    private ?array $feed = [];

    /**
     * Set what the fake API returns. Can be called again mid-test.
     *
     * @param  list<string>  $playlist
     * @param  list<array<string, mixed>>  $videos
     */
    private function fakeYouTube(array $playlist, array $videos, ?array $feed = null, bool $feedFails = false): void
    {
        $this->playlist = $playlist;
        $this->videos = $videos;
        $this->feed = $feedFails ? null : ($feed ?? $playlist);

        if ($this->faked) {
            return;
        }
        $this->faked = true;

        Http::fake([
            'www.youtube.com/feeds/videos.xml*' => fn () => $this->feed === null
                ? Http::response('Not found', 404)
                : Http::response($this->feedXml($this->feed)),
            'www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => [[
                'id' => 'UCpixie',
                'snippet' => ['title' => 'Pixie', 'thumbnails' => ['default' => ['url' => 'https://img/p.jpg']]],
                'contentDetails' => ['relatedPlaylists' => ['uploads' => 'UUpixie']],
            ]]]),
            'www.googleapis.com/youtube/v3/playlistItems*' => fn () => Http::response([
                'items' => array_map(fn ($id) => ['contentDetails' => ['videoId' => $id]], $this->playlist),
            ]),
            'www.googleapis.com/youtube/v3/videos*' => function (Request $request) {
                $ids = explode(',', $request['id']);

                return Http::response(['items' => array_values(array_filter($this->videos, fn ($v) => in_array($v['id'], $ids)))]);
            },
        ]);
    }

    /** @param list<string> $ids */
    private function feedXml(array $ids): string
    {
        $entries = implode('', array_map(fn ($id) => "<entry><yt:videoId>{$id}</yt:videoId><title>{$id}</title></entry>", $ids));

        return '<?xml version="1.0" encoding="UTF-8"?><feed xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns="http://www.w3.org/2005/Atom">'.$entries.'</feed>';
    }

    /** @return array<string, mixed> */
    private function video(string $id, ?string $scheduled = null, ?string $started = null, ?string $ended = null, ?int $viewers = null, ?int $views = null): array
    {
        return [
            'id' => $id,
            'statistics' => array_filter(['viewCount' => $views !== null ? (string) $views : null]),
            'snippet' => ['title' => "Stream {$id}", 'thumbnails' => []],
            'liveStreamingDetails' => array_filter([
                'scheduledStartTime' => $scheduled ? now()->modify($scheduled)->toIso8601String() : null,
                'actualStartTime' => $started ? now()->modify($started)->toIso8601String() : null,
                'actualEndTime' => $ended ? now()->modify($ended)->toIso8601String() : null,
                'concurrentViewers' => $viewers !== null ? (string) $viewers : null,
            ]),
        ];
    }
}
