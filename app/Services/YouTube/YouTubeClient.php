<?php

namespace App\Services\YouTube;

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
     * @param  list<string>  $ids
     * @return Collection<string, VideoInfo> keyed by video ID
     */
    public function videos(array $ids): Collection
    {
        return collect($ids)
            ->unique()
            ->chunk(50)
            ->flatMap(fn (Collection $chunk) => $this->get('videos', [
                'part' => 'snippet,liveStreamingDetails',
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
