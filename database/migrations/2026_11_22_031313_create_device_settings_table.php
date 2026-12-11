
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_settings', function (Blueprint $table) {
            $table->id();

            $table->foreignId('device_id')
                ->unique()
                ->constrained()
                ->cascadeOnDelete();

            $table->string('operating_mode')->default('AUTO');

            $table->unsignedInteger('motion_timeout_seconds')
                ->default(30);

            $table->decimal('electricity_rate', 10, 4)
                ->default(0);

            $table->time('schedule_on')->nullable();
            $table->time('schedule_off')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_settings');
    }
};
