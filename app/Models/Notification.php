<?php

namespace App\Models;

use App\Enums\NotificationType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notification extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'recipient_id',
        'schedule_id',
        'type',
        'message',
        'created_at',
        'read_at',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    protected function casts(): array
    {
        return [
            'recipient_id' => 'integer',
            'schedule_id' => 'integer',
            'type' => NotificationType::class,
            'created_at' => 'immutable_datetime',
            'read_at' => 'immutable_datetime',
        ];
    }
}
