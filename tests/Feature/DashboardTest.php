<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Models\Channel;
use App\Models\Stream;
use App\Services\ViewerHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_shows_live_upcoming_and_history(): void
    {
        $pixie = Channel::factory()->create(['handle' => '@pixie', 'title' => 'Pixie']);
        $chip = Channel::factory()->create(['handle' => '@chip', 'title' => 'Chip']);
        config(['streams.channels' => ['@pixie', '@chip']]);

        $live = Stream::factory()->for($pixie)->live()->create(['viewers' => 1234, 'title' => 'Live now']);
        $live->snapshots()->create(['viewers' => 1234, 'captured_at' => now()]);
        Stream::factory()->for($chip)->upcoming()->create(['title' => 'Q&A tomorrow']);
        Stream::factory()->for($pixie)->upcoming()->create(['title' => 'Replaced schedule', 'scheduled_start_at' => now()->subHour()]);

        $this->get('/')
            ->assertOk()
            ->assertSee('LIVE')
            ->assertSee('1,234')
            ->assertSee('Live now')
            ->assertSee('Q&amp;A tomorrow', false)
            ->assertSee('history-chart')
            ->assertDontSee('Replaced schedule');
    }

    public function test_every_prototype_design_renders(): void
    {
        $pixie = Channel::factory()->create(['handle' => '@pixie']);
        $chip = Channel::factory()->create(['handle' => '@chip']);
        config(['streams.channels' => ['@pixie', '@chip']]);

        $live = Stream::factory()->for($pixie)->live()->create(['title' => 'Live now']);
        $live->snapshots()->create(['viewers' => 100, 'captured_at' => now()->subMinutes(2)]);
        $live->snapshots()->create(['viewers' => 120, 'captured_at' => now()]);
        Stream::factory()->for($chip)->upcoming()->create();
        Stream::factory()->for($chip)->create();

        foreach (array_keys(DashboardController::DESIGNS) as $design) {
            $this->get("/?design={$design}")->assertOk()->assertSee('Live now');
        }

        $this->get('/?design=nope')->assertOk();
    }

    public function test_it_renders_before_anything_is_synced(): void
    {
        $this->get('/')->assertOk()->assertSee('No channels synced yet');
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
