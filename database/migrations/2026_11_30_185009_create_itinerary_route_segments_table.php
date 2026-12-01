<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('itinerary_route_segments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itinerary_version_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->foreignId('from_stop_id')
                ->constrained('itinerary_stops')
                ->cascadeOnDelete();
            $table->foreignId('to_stop_id')
                ->constrained('itinerary_stops')
                ->cascadeOnDelete();
            $table->enum('segment_type', [
                'road_vehicle',
                'urban_walk',
                'trek_access',
                'trek_stage',
                'local_exploration',
            ]);
            $table->decimal('distance_km', 10, 3)->nullable();
            $table->decimal('duration_minutes', 8, 2)->nullable();
            $table->decimal('estimated_cost', 10, 2)->nullable();
            $table->longText('geometry_json')->nullable();
            $table->string('routing_provider', 100)->nullable();
            $table->string('routing_profile', 100)->nullable();
            $table->dateTime('retrieved_at')->nullable();
            $table->enum('route_status', ['available', 'estimated', 'unavailable', 'stale']);
            $table->string('notes', 500)->nullable();
            $table->index(['itinerary_version_id', 'route_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('itinerary_route_segments');
    }
};
