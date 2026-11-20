<?php

namespace App\Console\Commands;

use App\Models\Channel;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('streams:remove {handle : YouTube handle, e.g. @SomeChannel}')]
#[Description('Stop following a YouTube channel and delete its recorded history')]
class RemoveChannel extends Command
{
    public function handle(): int
    {
        $handle = Str::start(trim($this->argument('handle')), '@');
        $channel = Channel::firstWhere('handle', $handle);

        if ($channel === null) {
            $this->components->error("{$handle} isn't followed.");

            return self::FAILURE;
        }

        $streams = $channel->streams()->count();

        if (! $this->confirm("Delete {$channel->displayName()} and its {$streams} recorded streams and viewer history?")) {
            return self::FAILURE;
        }

        $channel->delete();
        $this->components->info("Stopped following {$handle}.");

        return self::SUCCESS;
    }
}
