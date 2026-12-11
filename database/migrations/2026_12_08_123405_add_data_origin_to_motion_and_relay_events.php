
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('motion_events', function (Blueprint $table) {
            $table->string('data_origin')
                ->default('esp32');
        });

        Schema::table('relay_events', function (Blueprint $table) {
            $table->string('data_origin')
                ->default('esp32');
        });
    }

    public function down(): void
    {
        Schema::table('motion_events', function (Blueprint $table) {
            $table->dropColumn('data_origin');
        });

        Schema::table('relay_events', function (Blueprint $table) {
            $table->dropColumn('data_origin');
        });
    }
};
