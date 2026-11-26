<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Stream;
use App\Services\GrowthStats;
use App\Services\ViewerHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Every channel a test creates is on the board.
        config(['streams.channels' => []]);
        Channel::created(fn (Channel $channel) => config()->push('streams.channels', $channel->handle));
    }

    public function test_it_shows_live_channels_schedule_and_growth(): void
    {
        $pixie = Channel::factory()->create(['handle' => '@pixie', 'title' => 'Pixie']);
        $chip = Channel::factory()->create(['handle' => '@chip', 'title' => 'Chip']);

        $live = Stream::factory()->for($pixie)->live()->create(['viewers' => 1234, 'title' => 'Live now']);
        $live->snapshots()->create(['viewers' => 1234, 'captured_at' => now()]);
        Stream::factory()->for($chip)->upcoming()->create(['title' => 'Q&A tomorrow']);
        Stream::factory()->for($pixie)->upcoming()->create(['title' => 'Replaced schedule', 'scheduled_start_at' => now()->subHour()]);

        $this->get('/')
            ->assertOk()
            ->assertSee('1,234')
            ->assertSee('Live now')
            ->assertSee('Q&amp;A tomorrow', false)
            ->assertSee('Streams together, every week')
            ->assertSee('data-count="total"', false)
            ->assertDontSee('Replaced schedule');
    }

    public function test_offline_channels_are_ordered_by_next_then_latest_stream(): void
    {
        $never = Channel::factory()->create(['title' => 'Never streamed']);
        $longAgo = Channel::factory()->create(['title' => 'Streamed long ago']);
        $later = Channel::factory()->create(['title' => 'Scheduled later']);
        $recent = Channel::factory()->create(['title' => 'Streamed recently']);
        $soon = Channel::factory()->create(['title' => 'Scheduled soon']);

        Stream::factory()->for($longAgo)->create(['started_at' => now()->subMonth(), 'ended_at' => now()->subMonth()->addHour()]);
        Stream::factory()->for($recent)->create(['started_at' => now()->subDay(), 'ended_at' => now()->subDay()->addHour()]);
        Stream::factory()->for($later)->upcoming()->create(['scheduled_start_at' => now()->addDays(3)]);
        Stream::factory()->for($soon)->upcoming()->create(['scheduled_start_at' => now()->addHour()]);

        $this->get('/')->assertSeeInOrder([
            'Scheduled soon', 'Scheduled later', 'Streamed recently', 'Streamed long ago', 'Never streamed',
        ]);
    }

    public function test_it_renders_before_anything_is_synced(): void
    {
        $this->get('/')->assertOk()->assertSee("Nobody's live right now", false)->assertSee('Updated never');
    }

    public function test_growth_is_only_reported_when_activity_grew(): void
    {
        Carbon::setTestNow('2026-11-20 12:00:00');
        $channel = Channel::factory()->create();

        // A year ago: 2 streams. Last 90 days: 6 streams.
        foreach (['2025-11-25', '2025-12-10'] as $day) {
            Stream::factory()->for($channel)->create(['started_at' => "{$day} 18:00", 'ended_at' => "{$day} 19:00", 'total_views' => 100]);
        }
        foreach (['2026-09-01', '2026-09-15', '2026-10-01', '2026-10-15', '2026-11-01', '2026-11-15'] as $day) {
            Stream::factory()->for($channel)->create(['started_at' => "{$day} 18:00", 'ended_at' => "{$day} 18:30", 'total_views' => 50]);
        }

        $growth = app(GrowthStats::class)->forLastYear();

        $this->assertSame(3.0, $growth->streamsMultiplier);
        $this->assertSame(1.5, $growth->hoursMultiplier); // 2h then, 3h now
        $this->assertSame(500, $growth->views);
        $this->assertSame(500, last($growth->cumulativeViews));
    }

    public function test_flat_activity_reports_no_growth(): void
    {
        Carbon::setTestNow('2026-11-20 12:00:00');
        $channel = Channel::factory()->create();

        foreach (['2025-11-25', '2026-10-25'] as $day) {
            Stream::factory()->for($channel)->create(['started_at' => "{$day} 18:00", 'ended_at' => "{$day} 19:00"]);
        }

        $growth = app(GrowthStats::class)->forLastYear();

        $this->assertNull($growth->streamsMultiplier);
        $this->assertNull($growth->hoursMultiplier);
    }

    public function test_hours_live_are_split_across_midnight(): void
    {
        config(['streams.timezone' => 'UTC']);
        Carbon::setTestNow('2026-11-20 12:00:00');

        $stream = Stream::factory()->create([
            'started_at' => '2026-11-19 23:00:00',
            'ended_at' => '2026-11-20 01:30:00',
        ]);
        $stream->snapshots()->create(['viewers' => 50, 'captured_at' => '2026-11-19 23:30:00']);
        $stream->snapshots()->create(['viewers' => 80, 'captured_at' => '2026-11-20 00:30:00']);
        $stream->snapshots()->create(['viewers' => 120, 'captured_at' => '2026-11-20 01:00:00']);

        $stats = app(ViewerHistory::class)->forLastDays(7)[$stream->channel_id];

        $this->assertSame(1.0, $stats['2026-11-19']->hoursLive);
        $this->assertSame(50, $stats['2026-11-19']->peakViewers);
        $this->assertSame(1.5, $stats['2026-11-20']->hoursLive);
        $this->assertSame(120, $stats['2026-11-20']->peakViewers);
        $this->assertSame(100, $stats['2026-11-20']->averageViewers);
    }
}
