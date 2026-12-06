<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transport_modes', function (Blueprint $table) {
            $table->decimal('speed_min_kph', 6, 2)->nullable();
            $table->decimal('speed_max_kph', 6, 2)->nullable();
        });
        Schema::table('transport_rates', function (Blueprint $table) {
            $table->string('cost_kind', 30)->default('passenger_fare');
            $table->boolean('is_estimate')->default(false);
            $table->decimal('fuel_price_per_liter', 10, 2)->nullable();
            $table->decimal('fuel_liters_per_100km', 6, 2)->nullable();
            $table->unsignedSmallInteger('capacity_per_vehicle')->nullable();
        });
    }

    public function down(): void
    {
        // These fields can contain administrator revisions; do not discard them on rollback.
        throw new RuntimeException('Transport estimate metadata may contain data. Use a forward migration.');
    }
};
