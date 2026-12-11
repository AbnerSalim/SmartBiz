<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LightingEpisode extends Model
{
    protected $primaryKey = 'episode_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'episode_id',
        'device_id',
        'source',
        'status',
        'metadata_status',
        'metadata_reason',
        'operating_mode',
        'motion_timeout_seconds',
        'started_event_uuid',
        'completed_event_uuid',
        'device_started_at',
        'device_completed_at',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'motion_timeout_seconds' => 'integer',
            'device_started_at' => 'datetime',
            'device_completed_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
