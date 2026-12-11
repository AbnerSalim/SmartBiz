
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();

            $table->string('device_name');
            $table->string('device_code')->unique();
            $table->string('token_hash', 64)->unique();

            $table->boolean('is_online')->default(false);
            $table->timestamp('last_seen_at')->nullable();

            $table->string('firmware_version')->nullable();

            $table->decimal('bulb_wattage', 8, 2)->default(5.00);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
