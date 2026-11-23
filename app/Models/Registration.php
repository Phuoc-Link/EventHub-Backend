<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Registration extends Model
{
    protected $fillable = [
        'user_id',
        'schedule_id',
        'registered_at',
        'cancelled_at',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        // Chỉ đăng ký chưa bị hủy mới được tính vào sức chứa của buổi.
        return $query->whereNull('registrations.cancelled_at');
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'schedule_id' => 'integer',
            'registered_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }
}
