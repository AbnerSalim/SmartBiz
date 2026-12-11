<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceSetting extends Model
{
    protected $fillable = [
        'device_id',
        'operating_mode',
        'motion_timeout_seconds',
        'electricity_rate',
        'schedule_on',
        'schedule_off',
    ];

    protected function casts(): array
    {
        return [
            'motion_timeout_seconds' => 'integer',
            'electricity_rate' => 'decimal:4',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
