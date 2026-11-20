<?php

namespace App\Console\Commands;

use App\Models\Channel;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('streams:channels')]
#[Description('Show the channels from config/streams.php and their sync status')]
class ListChannels extends Command
{
    public function handle(): int
    {
        $stored = Channel::withCount('streams')->get()->keyBy(fn (Channel $c) => Str::lower($c->handle));

        $rows = collect(config('streams.channels'))->map(function (string $handle) use ($stored) {
            $channel = $stored[Str::lower(Str::start(trim($handle), '@'))] ?? null;

            return [
                $handle,
                match (true) {
                    $channel === null => 'waiting for next sync',
                    $channel->youtube_id === null => 'not found on YouTube',
                    default => $channel->title,
                },
                $channel?->streams_count ?? 0,
            ];
        });

        $this->table(['Handle', 'Channel', 'Streams recorded'], $rows);

        $hidden = $stored->toBase()->except($rows->map(fn ($r) => Str::lower(Str::start(trim($r[0]), '@'))));
        if ($hidden->isNotEmpty()) {
            $this->line('Not in config (hidden, history kept): '.$hidden->pluck('handle')->implode(', '));
        }

        // Per day: the batched video lookup every 2 min (~720), a paid uploads
        // check per channel every 10 min (144 each; RSS covers the rest), and
        // the 30-second live poll while someone is live (up to 2,880).
        $sync = 720 + $rows->count() * 144;
        $this->line(sprintf(
            'Estimated quota: ~%s units/day for syncing + up to 2,880 for live polling = ~%s of 10,000.',
            number_format($sync),
            number_format($sync + 2880),
        ));

        return self::SUCCESS;
    }
}
