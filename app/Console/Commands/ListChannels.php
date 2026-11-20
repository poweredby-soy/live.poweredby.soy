<?php

namespace App\Console\Commands;

use App\Models\Channel;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('streams:channels')]
#[Description('List followed YouTube channels')]
class ListChannels extends Command
{
    public function handle(): int
    {
        $channels = Channel::withCount('streams')->orderBy('handle')->get();

        $this->table(
            ['Handle', 'Title', 'Streams recorded'],
            $channels->map(fn (Channel $c) => [$c->handle, $c->title ?? '(unresolved)', $c->streams_count]),
        );

        // 1 unit per channel per sync for discovery, plus ~1 for the batched video lookup.
        $perDay = ($channels->count() + 1) * 720;
        $this->line(sprintf('Estimated quota: ~%s of 10,000 units/day at a 2-minute interval.', number_format($perDay)));

        return self::SUCCESS;
    }
}
