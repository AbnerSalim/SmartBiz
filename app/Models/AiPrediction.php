<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiPrediction extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'request_key',
        'device_id',
        'lighting_episode_id',
        'model_version',
        'model_scope',
        'data_origin',
        'status',
        'input_features',
        'predicted_label',
        'probabilities',
        'warning',
        'error_code',
        'error_message',
        'requested_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'input_features' => 'array',
            'probabilities' => 'array',
            'requested_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
