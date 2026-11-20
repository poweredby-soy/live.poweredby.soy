<?php

namespace Database\Factories;

use App\Models\Channel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Channel>
 */
class ChannelFactory extends Factory
{
    public function definition(): array
    {
        $id = 'UC'.fake()->regexify('[A-Za-z0-9_-]{22}');

        return [
            'handle' => '@'.fake()->unique()->userName(),
            'youtube_id' => $id,
            'uploads_playlist_id' => 'UU'.substr($id, 2),
            'title' => fake()->name(),
            'thumbnail_url' => null,
        ];
    }

    public function unresolved(): static
    {
        return $this->state([
            'youtube_id' => null,
            'uploads_playlist_id' => null,
            'title' => null,
        ]);
    }
}
