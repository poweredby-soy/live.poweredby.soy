<?php

namespace App\Console\Commands;

use App\Models\Channel;
use App\Services\YouTube\StreamSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('streams:backfill
    {--months=12 : How far back to look}
    {--channel= : Only this handle}')]
#[Description('Record past streams and their total views from channel uploads')]
class BackfillStreams extends Command
{
    public function handle(StreamSync $sync): int
    {
        $since = now()->subMonths((int) $this->option('months'));

        $channels = Channel::followed()
            ->whereNotNull('uploads_playlist_id')
            ->when($this->option('channel'), fn ($q, $handle) => $q->whereRaw('lower(handle) = ?', [Str::lower(Str::start($handle, '@'))]))
            ->get();

        if ($channels->isEmpty()) {
            $this->components->error('No matching channels. Is it in config/streams.php and synced at least once?');

            return self::FAILURE;
        }

        foreach ($channels as $channel) {
            $this->components->task($channel->displayName(), function () use ($sync, $channel, $since, &$result) {
                $result = $sync->backfill($channel, $since);
            });

            $this->line(sprintf('    <fg=gray>%d uploads checked, %d streams added, %d updated</>', $result['checked'], $result['added'], $result['updated']));
        }

        return self::SUCCESS;
    }
}
