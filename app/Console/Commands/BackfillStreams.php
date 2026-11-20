<?php

namespace App\Console\Commands;

use App\Enums\StreamStatus;
use App\Models\Channel;
use App\Models\Stream;
use App\Services\YouTube\StreamSync;
use App\Services\YouTube\YouTubeClient;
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
    public function handle(YouTubeClient $youtube, StreamSync $sync): int
    {
        $since = now()->subMonths((int) $this->option('months'));

        $channels = Channel::whereNotNull('uploads_playlist_id')
            ->when($this->option('channel'), fn ($q, $handle) => $q->where('handle', Str::start($handle, '@')))
            ->get();

        if ($channels->isEmpty()) {
            $this->components->error('No matching followed channels.');

            return self::FAILURE;
        }

        foreach ($channels as $channel) {
            $this->components->task($channel->displayName(), function () use ($youtube, $sync, $channel, $since, &$summary) {
                $ids = $youtube->videoIdsSince($channel->uploads_playlist_id, $since);
                $videos = $youtube->videos($ids);
                $added = $updated = 0;

                foreach ($videos as $video) {
                    if (! $video->isLivestream) {
                        $sync->markNotAStream($video->id);

                        continue;
                    }

                    // Live and upcoming streams are the regular sync's job.
                    if ($video->status() !== StreamStatus::Ended) {
                        continue;
                    }

                    Stream::where('video_id', $video->id)->exists() ? $updated++ : $added++;
                    $sync->record($channel, $video);
                }

                $summary = sprintf('%d uploads checked, %d streams added, %d updated', count($ids), $added, $updated);
            });

            $this->line("    <fg=gray>{$summary}</>");
        }

        return self::SUCCESS;
    }
}
