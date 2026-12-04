<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transport_modes', function (Blueprint $table) {
            $table->decimal('estimated_speed_kph', 6, 2)->nullable();
            $table->decimal('distance_factor', 4, 2)->nullable();
        });
        Schema::table('itinerary_route_segments', function (Blueprint $table) {
            $table->string('pricing_basis', 20)->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Transport estimates may be in use. Use a forward migration.');
    }
};
