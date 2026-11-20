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

        // Per day: the batched video lookup every 2 min (~720), a paid uploads
        // check per channel every 10 min (144 each; RSS covers the rest), and
        // the 30-second live poll while someone is live (up to 2,880).
        $sync = 720 + $channels->count() * 144;
        $this->line(sprintf(
            'Estimated quota: ~%s units/day for syncing + up to 2,880 for live polling = ~%s of 10,000.',
            number_format($sync),
            number_format($sync + 2880),
        ));

        return self::SUCCESS;
    }
}
