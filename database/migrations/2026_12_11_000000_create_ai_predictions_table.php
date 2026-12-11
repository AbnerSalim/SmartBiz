<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_predictions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->uuid('request_key')->unique();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('lighting_episode_id')->nullable();
            $table->string('model_version')->nullable();
            $table->string('model_scope');
            $table->string('data_origin');
            $table->string('status')->default('pending');
            $table->json('input_features');
            $table->string('predicted_label')->nullable();
            $table->json('probabilities')->nullable();
            $table->text('warning');
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['device_id', 'completed_at']);
            $table->index(['lighting_episode_id', 'model_version']);
            $table->index(['status', 'requested_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_predictions');
    }
};
