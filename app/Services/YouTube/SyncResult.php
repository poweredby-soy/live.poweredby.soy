<?php

namespace App\Services\YouTube;

final readonly class SyncResult
{
    public function __construct(
        public int $channels,
        public int $videosChecked,
        public int $live,
        public int $upcoming,
        public int $snapshots,
    ) {}
}
