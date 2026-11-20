<?php

namespace App\Console\Commands;

use App\Services\YouTube\StreamSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('streams:sync')]
#[Description('Fetch live and scheduled streams from YouTube and record viewer counts')]
class SyncStreams extends Command
{
    public function handle(StreamSync $sync): int
    {
        $result = $sync->run();

        $this->components->info(sprintf(
            '%d channels, %d videos checked: %d live, %d upcoming, %d viewer snapshots recorded.',
            $result->channels,
            $result->videosChecked,
            $result->live,
            $result->upcoming,
            $result->snapshots,
        ));

        return self::SUCCESS;
    }
}
