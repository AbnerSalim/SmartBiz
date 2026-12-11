<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MotionEvent extends Model
{
    protected $fillable = [
        'device_id',
        'motion_detected',
        'detected_at',
        'data_origin',
        'event_uuid',
        'episode_id',
        'device_session_id',
        'event_sequence',
        'device_event_at',
        'received_at',
        'operating_mode',
        'motion_timeout_seconds',
        'timestamp_sync_status',
    ];

    protected function casts(): array
    {
        return [
            'motion_detected' => 'boolean',
            'detected_at' => 'datetime',
            'event_sequence' => 'integer',
            'device_event_at' => 'datetime',
            'received_at' => 'datetime',
            'motion_timeout_seconds' => 'integer',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
