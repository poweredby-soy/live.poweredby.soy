<?php

namespace Database\Factories;

use App\Enums\StreamStatus;
use App\Models\Channel;
use App\Models\Stream;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Stream>
 */
class StreamFactory extends Factory
{
    public function definition(): array
    {
        return [
            'channel_id' => Channel::factory(),
            'video_id' => fake()->unique()->regexify('[A-Za-z0-9_-]{11}'),
            'title' => fake()->sentence(),
            'status' => StreamStatus::Ended,
            'scheduled_start_at' => now()->subHours(3),
            'started_at' => now()->subHours(3),
            'ended_at' => now()->subHour(),
            'viewers' => null,
            'peak_viewers' => fake()->numberBetween(10, 500),
        ];
    }

    public function upcoming(): static
    {
        return $this->state([
            'status' => StreamStatus::Upcoming,
            'scheduled_start_at' => now()->addDay(),
            'started_at' => null,
            'ended_at' => null,
            'peak_viewers' => null,
        ]);
    }

    public function live(): static
    {
        return $this->state([
            'status' => StreamStatus::Live,
            'started_at' => now()->subHour(),
            'ended_at' => null,
            'viewers' => 120,
            'peak_viewers' => 150,
        ]);
    }
}
