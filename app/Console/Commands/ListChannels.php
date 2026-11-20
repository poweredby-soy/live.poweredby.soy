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

        // Full sync every 2 min: 1 unit per channel + ~1 for the batched video lookup.
        // Live poll every 30 s, only while someone is live: up to 2,880 a day.
        $sync = ($channels->count() + 1) * 720;
        $this->line(sprintf(
            'Estimated quota: ~%s units/day for syncing + up to 2,880 for live polling = ~%s of 10,000.',
            number_format($sync),
            number_format($sync + 2880),
        ));

        return self::SUCCESS;
    }
}
