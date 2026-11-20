<?php

namespace App\Services\YouTube;

final readonly class ChannelInfo
{
    public function __construct(
        public string $id,
        public string $title,
        public string $uploadsPlaylistId,
        public ?string $thumbnailUrl,
    ) {}

    /** @param array<string, mixed> $item A channels.list item */
    public static function fromApi(array $item): self
    {
        return new self(
            id: $item['id'],
            title: $item['snippet']['title'],
            uploadsPlaylistId: $item['contentDetails']['relatedPlaylists']['uploads'],
            thumbnailUrl: ($item['snippet']['thumbnails']['high'] ?? $item['snippet']['thumbnails']['medium'] ?? $item['snippet']['thumbnails']['default'] ?? null)['url'] ?? null,
        );
    }
}
