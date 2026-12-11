<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('motion_events', function (Blueprint $table) {
            $table->uuid('event_uuid')->nullable();
            $table->uuid('episode_id')->nullable()->index();
            $table->uuid('device_session_id')->nullable();
            $table->unsignedBigInteger('event_sequence')->nullable();
            $table->timestamp('device_event_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->string('operating_mode')->nullable();
            $table->unsignedInteger('motion_timeout_seconds')->nullable();
            $table->string('timestamp_sync_status')->nullable();
            $table->unique(
                ['device_id', 'event_uuid'],
                'motion_events_device_event_uuid_unique'
            );
            $table->unique(
                ['device_id', 'device_session_id', 'event_sequence'],
                'motion_events_device_session_sequence_unique'
            );
        });

        Schema::table('relay_events', function (Blueprint $table) {
            $table->uuid('event_uuid')->nullable();
            $table->uuid('episode_id')->nullable()->index();
            $table->uuid('device_session_id')->nullable();
            $table->unsignedBigInteger('event_sequence')->nullable();
            $table->timestamp('device_event_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->string('operating_mode')->nullable();
            $table->unsignedInteger('motion_timeout_seconds')->nullable();
            $table->string('timestamp_sync_status')->nullable();
            $table->unique(
                ['device_id', 'event_uuid'],
                'relay_events_device_event_uuid_unique'
            );
            $table->unique(
                ['device_id', 'device_session_id', 'event_sequence'],
                'relay_events_device_session_sequence_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('motion_events', function (Blueprint $table) {
            $table->dropUnique('motion_events_device_event_uuid_unique');
            $table->dropUnique('motion_events_device_session_sequence_unique');
            $table->dropIndex(['episode_id']);
            $table->dropColumn([
                'event_uuid',
                'episode_id',
                'device_session_id',
                'event_sequence',
                'device_event_at',
                'received_at',
                'operating_mode',
                'motion_timeout_seconds',
                'timestamp_sync_status',
            ]);
        });

        Schema::table('relay_events', function (Blueprint $table) {
            $table->dropUnique('relay_events_device_event_uuid_unique');
            $table->dropUnique('relay_events_device_session_sequence_unique');
            $table->dropIndex(['episode_id']);
            $table->dropColumn([
                'event_uuid',
                'episode_id',
                'device_session_id',
                'event_sequence',
                'device_event_at',
                'received_at',
                'operating_mode',
                'motion_timeout_seconds',
                'timestamp_sync_status',
            ]);
        });
    }
};
