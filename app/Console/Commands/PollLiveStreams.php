<?php

namespace App\Console\Commands;

use App\Services\YouTube\StreamSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('streams:poll-live')]
#[Description('Refresh viewer counts of streams that are live right now')]
class PollLiveStreams extends Command
{
    public function handle(StreamSync $sync): int
    {
        $snapshots = $sync->pollLive();

        if ($this->output->isVerbose()) {
            $this->components->info("{$snapshots} viewer snapshots recorded.");
        }

        return self::SUCCESS;
    }
}
