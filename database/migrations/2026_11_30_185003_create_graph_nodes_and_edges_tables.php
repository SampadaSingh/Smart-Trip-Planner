<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('graph_nodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attraction_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->foreignId('destination_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->string('node_name', 180);
            $table->enum('node_type', [
                'attraction',
                'transport_hub',
                'trailhead',
                'village',
                'viewpoint',
                'other',
            ]);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->index('node_type');
        });

        Schema::create('graph_edges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_node_id')
                ->constrained('graph_nodes')
                ->cascadeOnDelete();
            $table->foreignId('to_node_id')
                ->constrained('graph_nodes')
                ->cascadeOnDelete();
            $table->foreignId('transport_mode_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->enum('segment_type', [
                'road_vehicle',
                'urban_walk',
                'trek_access',
                'trek_stage',
                'local_exploration',
            ]);
            $table->decimal('distance_km', 10, 3)->nullable();
            $table->decimal('duration_minutes', 10, 2)->nullable();
            $table->decimal('estimated_cost', 10, 2)->nullable();
            $table->char('currency', 3)->default('NPR');
            $table->boolean('is_bidirectional')->default(true);
            $table->longText('geometry_json')->nullable();
            $table->string('source_name', 180)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->date('last_verified_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->index(['from_node_id', 'to_node_id', 'is_active']);
            $table->index(['segment_type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('graph_edges');
        Schema::dropIfExists('graph_nodes');
    }
};
