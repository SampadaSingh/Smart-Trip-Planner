<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('itinerary_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->enum('version_reason', ['initial', 'manual_edit', 'replan', 'regenerated', 'demo']);
            $table->enum('status', ['draft', 'active', 'superseded'])->default('draft');
            $table->decimal('total_estimated_cost', 12, 2)->nullable();
            $table->char('currency', 3)->default('NPR');
            $table->unsignedInteger('total_travel_minutes')->nullable();
            $table->decimal('total_distance_km', 10, 2)->nullable();
            $table->json('algorithm_summary_json')->nullable();
            $table->text('feasibility_summary')->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['trip_id', 'version_number']);
            $table->index(['trip_id', 'status']);
        });

        Schema::create('itinerary_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itinerary_version_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('day_number');
            $table->date('itinerary_date');
            $table->enum('day_type', ['travel', 'sightseeing', 'rest', 'trek_stage', 'mixed'])
                ->default('mixed');
            $table->string('title', 180)->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->decimal('estimated_cost', 10, 2)->nullable();
            $table->text('notes')->nullable();
            $table->unique(['itinerary_version_id', 'day_number']);
            $table->index(['itinerary_version_id', 'itinerary_date']);
        });

        Schema::create('itinerary_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itinerary_day_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attraction_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->foreignId('trekking_stage_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->unsignedSmallInteger('stop_order');
            $table->enum('stop_type', [
                'attraction',
                'meal',
                'rest',
                'transport',
                'overnight',
                'trek_stage',
                'custom',
            ]);
            $table->string('title_override', 180)->nullable();
            $table->dateTime('planned_arrival')->nullable();
            $table->dateTime('planned_departure')->nullable();
            $table->unsignedSmallInteger('visit_duration_minutes')->nullable();
            $table->decimal('travel_from_previous_minutes', 8, 2)->nullable();
            $table->decimal('travel_distance_from_previous_km', 10, 3)->nullable();
            $table->foreignId('transport_mode_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->decimal('estimated_cost', 10, 2)->nullable();
            $table->enum('status', ['planned', 'in_progress', 'completed', 'skipped', 'unavailable'])
                ->default('planned');
            $table->boolean('is_optional')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['itinerary_day_id', 'stop_order']);
            $table->index(['itinerary_day_id', 'attraction_id']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('itinerary_stops');
        Schema::dropIfExists('itinerary_days');
        Schema::dropIfExists('itinerary_versions');
    }
};
