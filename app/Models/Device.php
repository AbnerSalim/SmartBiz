<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Device extends Model
{
    protected $fillable = [
        'device_name',
        'device_code',
        'is_online',
        'last_seen_at',
        'firmware_version',
        'bulb_wattage',
    ];

    protected function casts(): array
    {
        return [
            'is_online' => 'boolean',
            'last_seen_at' => 'datetime',
            'bulb_wattage' => 'decimal:2',
        ];
    }

    public function motionEvents(): HasMany
    {
        return $this->hasMany(MotionEvent::class);
    }

    public function deviceCommands(): HasMany
    {
        return $this->hasMany(DeviceCommand::class);
    }

    public function relayEvents(): HasMany
    {
        return $this->hasMany(RelayEvent::class);
    }

    public function lightingEpisodes(): HasMany
    {
        return $this->hasMany(LightingEpisode::class);
    }

    public function deviceSetting(): HasOne
    {
        return $this->hasOne(DeviceSetting::class);
    }

    public function energyRecords(): HasMany
    {
        return $this->hasMany(EnergyRecord::class);
    }
}
