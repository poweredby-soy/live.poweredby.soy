<?php

namespace App\Services\YouTube;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin wrapper around the YouTube Data API v3 (each API method costs 1
 * quota unit per call; the free daily quota is 10,000) and the free
 * per-channel RSS feed.
 */
class YouTubeClient
{
    private const BASE_URL = 'https://www.googleapis.com/youtube/v3';

    public function __construct(private readonly ?string $apiKey) {}

    public function channelByHandle(string $handle): ?ChannelInfo
    {
        $item = $this->get('channels', [
            'part' => 'snippet,contentDetails',
            'forHandle' => $handle,
        ])['items'][0] ?? null;

        return $item ? ChannelInfo::fromApi($item) : null;
    }

    /**
     * Newest video IDs from a channel's public RSS feed (the latest 15
     * uploads, including scheduled and live streams). Free: no API key or
     * quota. Returns null when the feed can't be fetched or parsed.
     *
     * @return list<string>|null
     */
    public function feedVideoIds(string $channelId): ?array
    {
        try {
            $response = Http::timeout(10)
                ->get('https://www.youtube.com/feeds/videos.xml', ['channel_id' => $channelId]);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($response->body());
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            return null;
        }

        $ids = [];
        foreach ($xml->entry as $entry) {
            $id = (string) $entry->children('http://www.youtube.com/xml/schemas/2015')->videoId;
            if ($id !== '') {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Newest video IDs in a playlist (a channel's uploads playlist includes
     * scheduled and live streams).
     *
     * @return list<string>
     */
    public function latestVideoIds(string $playlistId, int $max = 10): array
    {
        $items = $this->get('playlistItems', [
            'part' => 'contentDetails',
            'playlistId' => $playlistId,
            'maxResults' => $max,
        ])['items'] ?? [];

        return array_map(fn (array $item) => $item['contentDetails']['videoId'], $items);
    }

    /**
     * Every video ID in a playlist published on or after $since, newest first.
     * Costs 1 unit per 50 videos.
     *
     * @return list<string>
     */
    public function videoIdsSince(string $playlistId, CarbonInterface $since): array
    {
        $ids = [];
        $pageToken = null;

        do {
            $page = $this->get('playlistItems', array_filter([
                'part' => 'contentDetails',
                'playlistId' => $playlistId,
                'maxResults' => 50,
                'pageToken' => $pageToken,
            ]));

            foreach ($page['items'] ?? [] as $item) {
                $published = $item['contentDetails']['videoPublishedAt'] ?? null;

                // Uploads are newest first, so the first older video ends the walk.
                if ($published !== null && CarbonImmutable::parse($published)->lt($since)) {
                    return $ids;
                }

                $ids[] = $item['contentDetails']['videoId'];
            }

            $pageToken = $page['nextPageToken'] ?? null;
        } while ($pageToken !== null);

        return $ids;
    }

    /**
     * @param  list<string>  $ids
     * @return Collection<string, VideoInfo> keyed by video ID
     */
    public function videos(array $ids): Collection
    {
        return collect($ids)
            ->unique()
            ->chunk(50)
            ->flatMap(fn (Collection $chunk) => $this->get('videos', [
                'part' => 'snippet,liveStreamingDetails,statistics',
                'id' => $chunk->implode(','),
                'maxResults' => 50,
            ])['items'] ?? [])
            ->map(fn (array $item) => VideoInfo::fromApi($item))
            ->keyBy('id');
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(string $endpoint, array $query): array
    {
        return $this->request()
            ->get($endpoint, $query + ['key' => $this->apiKey])
            ->throw()
            ->json();
    }

    private function request(): PendingRequest
    {
        if (blank($this->apiKey)) {
            throw new RuntimeException('YOUTUBE_API_KEY is not set in .env.');
        }

        return Http::baseUrl(self::BASE_URL)
            ->acceptJson()
            ->timeout(15)
            ->retry(2, 500, throw: false);
    }
}
