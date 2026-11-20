<?php

namespace App\Models;

use App\Enums\StreamStatus;
use Database\Factories\StreamFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stream extends Model
{
    /** @use HasFactory<StreamFactory> */
    use HasFactory;

    /**
     * Scheduled streams this many minutes past their start time without
     * going live are treated as stale and hidden.
     */
    public const STALE_AFTER_MINUTES = 30;

    protected $fillable = [
        'video_id',
        'title',
        'thumbnail_url',
        'status',
        'scheduled_start_at',
        'started_at',
        'ended_at',
        'viewers',
        'peak_viewers',
        'total_views',
        'views_checked_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => StreamStatus::class,
            'scheduled_start_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'viewers' => 'integer',
            'peak_viewers' => 'integer',
            'total_views' => 'integer',
            'views_checked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Channel, $this> */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    /** @return HasMany<ViewerSnapshot, $this> */
    public function snapshots(): HasMany
    {
        return $this->hasMany(ViewerSnapshot::class);
    }

    /** Scheduled streams that haven't gone stale. */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        $query->where('status', StreamStatus::Upcoming)
            ->where('scheduled_start_at', '>=', now()->subMinutes(self::STALE_AFTER_MINUTES));
    }

    /**
     * Recently ended streams whose view count is still climbing from replays
     * and hasn't been refreshed in the last hour.
     */
    #[Scope]
    protected function viewsDue(Builder $query): void
    {
        $query->where('status', StreamStatus::Ended)
            ->where('ended_at', '>=', now()->subDays(7))
            ->where(fn ($q) => $q->whereNull('views_checked_at')->orWhere('views_checked_at', '<', now()->subHour()));
    }

    /** Streams of channels currently listed in config. */
    #[Scope]
    protected function ofFollowedChannels(Builder $query): void
    {
        $query->whereIn('channel_id', Channel::followed()->select('id'));
    }

    /** Streams whose status can still change and so need polling. */
    #[Scope]
    protected function tracked(Builder $query): void
    {
        $query->whereIn('status', [StreamStatus::Upcoming, StreamStatus::Live]);
    }

    /** "Today 19:25", "Tomorrow 14:00", "Sun 22 Nov 14:00" in the given timezone. */
    public function scheduledLabel(string $tz): string
    {
        $at = $this->scheduled_start_at->setTimezone($tz);
        $today = now($tz)->startOfDay();

        $day = match (true) {
            $at->isSameDay($today) => 'Today',
            $at->isSameDay($today->copy()->addDay()) => 'Tomorrow',
            default => $at->format('D j M'),
        };

        return $day.' '.$at->format('H:i');
    }

    /** "1h 47m", or the running time so far for a live stream. */
    public function durationLabel(): ?string
    {
        if ($this->started_at === null) {
            return null;
        }

        $minutes = (int) $this->started_at->diffInMinutes($this->ended_at ?? now());

        return $minutes >= 60 ? intdiv($minutes, 60).'h '.($minutes % 60).'m' : $minutes.'m';
    }

    public function url(): string
    {
        return 'https://www.youtube.com/watch?v='.$this->video_id;
    }
}
