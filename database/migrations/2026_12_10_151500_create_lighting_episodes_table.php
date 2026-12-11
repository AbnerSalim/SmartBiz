<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lighting_episodes', function (Blueprint $table) {
            $table->uuid('episode_id')->primary();
            $table->foreignId('device_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->string('source')->nullable();
            $table->string('status')->default('pending');
            $table->string('metadata_status')->default('unknown');
            $table->string('metadata_reason')->nullable();
            $table->string('operating_mode')->nullable();
            $table->unsignedInteger('motion_timeout_seconds')->nullable();
            $table->uuid('started_event_uuid')->nullable();
            $table->uuid('completed_event_uuid')->nullable();
            $table->timestamp('device_started_at')->nullable();
            $table->timestamp('device_completed_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['device_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lighting_episodes');
    }
};
