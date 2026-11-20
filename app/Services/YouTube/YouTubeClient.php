<?php

namespace App\Services\YouTube;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin wrapper around the YouTube Data API v3. Every method here costs
 * 1 quota unit per call (the free daily quota is 10,000).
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
