<?php

namespace App\Services\YouTube;

use App\Enums\StreamStatus;
use Carbon\CarbonImmutable;

final readonly class VideoInfo
{
    public function __construct(
        public string $id,
        public string $title,
        public ?string $thumbnailUrl,
        public bool $isLivestream,
        public ?CarbonImmutable $scheduledStartAt,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $endedAt,
        public ?int $concurrentViewers,
        public ?int $viewCount,
    ) {}

    /** @param array<string, mixed> $item A videos.list item */
    public static function fromApi(array $item): self
    {
        $live = $item['liveStreamingDetails'] ?? null;
        $time = fn (string $key) => isset($live[$key]) ? CarbonImmutable::parse($live[$key]) : null;
        $thumbs = $item['snippet']['thumbnails'] ?? [];

        return new self(
            id: $item['id'],
            title: $item['snippet']['title'],
            thumbnailUrl: ($thumbs['medium'] ?? $thumbs['default'] ?? null)['url'] ?? null,
            isLivestream: $live !== null,
            scheduledStartAt: $time('scheduledStartTime'),
            startedAt: $time('actualStartTime'),
            endedAt: $time('actualEndTime'),
            concurrentViewers: isset($live['concurrentViewers']) ? (int) $live['concurrentViewers'] : null,
            viewCount: isset($item['statistics']['viewCount']) ? (int) $item['statistics']['viewCount'] : null,
        );
    }

    public function status(): StreamStatus
    {
        return match (true) {
            $this->endedAt !== null => StreamStatus::Ended,
            $this->startedAt !== null => StreamStatus::Live,
            default => StreamStatus::Upcoming,
        };
    }
}
