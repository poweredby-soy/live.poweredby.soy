<?php

namespace App\Models;

use App\Enums\StreamStatus;
use Database\Factories\ChannelFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Channel extends Model
{
    /** @use HasFactory<ChannelFactory> */
    use HasFactory;

    protected $fillable = [
        'handle',
        'youtube_id',
        'uploads_playlist_id',
        'title',
        'thumbnail_url',
    ];

    /** Channels listed in config('streams.channels'). Handles are case-insensitive on YouTube. */
    #[Scope]
    protected function followed(Builder $query): void
    {
        $handles = array_map(fn (string $h) => Str::lower(Str::start(trim($h), '@')), config('streams.channels'));

        $query->whereIn(DB::raw('lower(handle)'), $handles);
    }

    /** @return HasMany<Stream, $this> */
    public function streams(): HasMany
    {
        return $this->hasMany(Stream::class);
    }

    /** @return HasOne<Stream, $this> */
    public function liveStream(): HasOne
    {
        return $this->hasOne(Stream::class)
            ->where('status', StreamStatus::Live)
            ->latestOfMany('started_at');
    }

    /** @return HasOne<Stream, $this> */
    public function nextStream(): HasOne
    {
        return $this->hasOne(Stream::class)
            ->ofMany(['scheduled_start_at' => 'min'], function ($query) {
                $query->upcoming();
            });
    }

    /** @return HasOne<Stream, $this> */
    public function lastStream(): HasOne
    {
        return $this->hasOne(Stream::class)
            ->ofMany(['ended_at' => 'max'], function ($query) {
                $query->where('status', StreamStatus::Ended);
            });
    }

    public function displayName(): string
    {
        return $this->title ?? $this->handle;
    }

    public function url(): string
    {
        return 'https://www.youtube.com/'.$this->handle;
    }
}
