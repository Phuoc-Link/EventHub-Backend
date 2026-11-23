<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    protected $fillable = [
        'creator_id',
        'title',
        'description',
        'image_url',
        'cancelled_at',
        'version',
    ];

    protected $attributes = [
        'version' => 1,
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    protected function casts(): array
    {
        return [
            'creator_id' => 'integer',
            'cancelled_at' => 'immutable_datetime',
            'version' => 'integer',
        ];
    }
}
