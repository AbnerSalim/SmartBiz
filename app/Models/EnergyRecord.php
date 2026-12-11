<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnergyRecord extends Model
{
    protected $fillable = [
        'device_id',
        'record_date',
        'relay_on_seconds',
        'energy_kwh',
        'estimated_cost',
    ];

    protected function casts(): array
    {
        return [
            'record_date' => 'date',
            'relay_on_seconds' => 'integer',
            'energy_kwh' => 'decimal:6',
            'estimated_cost' => 'decimal:4',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
