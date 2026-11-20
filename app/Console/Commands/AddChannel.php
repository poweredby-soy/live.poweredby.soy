<?php

namespace App\Console\Commands;

use App\Models\Channel;
use App\Services\YouTube\StreamSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('streams:add {handle : YouTube handle, e.g. @SomeChannel}')]
#[Description('Start following a YouTube channel')]
class AddChannel extends Command
{
    public function handle(StreamSync $sync): int
    {
        $handle = Str::start(trim($this->argument('handle')), '@');

        if (Channel::where('handle', $handle)->exists()) {
            $this->components->warn("{$handle} is already followed.");

            return self::SUCCESS;
        }

        $channel = Channel::create(['handle' => $handle]);

        if (! $sync->resolve($channel)) {
            $channel->delete();
            $this->components->error("YouTube has no channel {$handle}.");

            return self::FAILURE;
        }

        $this->components->info("Following {$channel->title} ({$handle}). Its streams show up after the next sync.");

        return self::SUCCESS;
    }
}
