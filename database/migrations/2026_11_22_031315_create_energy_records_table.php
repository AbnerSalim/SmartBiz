
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('energy_records', function (Blueprint $table) {
            $table->id();

            $table->foreignId('device_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->date('record_date');

            $table->unsignedBigInteger('relay_on_seconds')
                ->default(0);

            $table->decimal('energy_kwh', 12, 6)->default(0);
            $table->decimal('estimated_cost', 12, 4)->default(0);

            $table->timestamps();

            $table->unique(['device_id', 'record_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('energy_records');
    }
};
