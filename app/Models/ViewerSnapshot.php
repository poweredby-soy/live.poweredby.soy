<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ViewerSnapshot extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'viewers',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'viewers' => 'integer',
            'captured_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Stream, $this> */
    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }
}
