<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('max_daily_travel_minutes')->nullable();
            $table->enum('indoor_outdoor_preference', ['indoor', 'outdoor', 'mixed'])->default('mixed');
            $table->unsignedSmallInteger('max_travel_between_stops_minutes')->nullable();
            $table->boolean('include_meal_breaks')->default(true);
            $table->boolean('include_rest_breaks')->default(true);
            $table->string('preferred_transport_notes', 500)->nullable();
            $table->enum('trekking_experience', ['beginner', 'intermediate', 'experienced'])->nullable();
            $table->enum('trekking_difficulty', ['easy', 'moderate', 'hard'])->nullable();
            $table->decimal('max_walking_hours_per_day', 4, 2)->nullable();
            $table->decimal('max_daily_distance_km', 6, 2)->nullable();
            $table->string('rest_acclimatization_preference', 100)->nullable();
            $table->boolean('scenic_detours')->default(false);
            $table->timestamps();
        });

        Schema::create('trip_transport_modes', function (Blueprint $table) {
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transport_mode_id')->constrained()->restrictOnDelete();
            $table->primary(['trip_id', 'transport_mode_id']);
        });

        Schema::create('trip_interests', function (Blueprint $table) {
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('interest_tags')->restrictOnDelete();
            $table->decimal('importance_weight', 6, 4)->nullable();
            $table->enum('preference_level', ['low', 'medium', 'high'])->nullable();
            $table->primary(['trip_id', 'tag_id']);
        });

        Schema::create('trip_attraction_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attraction_id')->constrained()->restrictOnDelete();
            $table->enum('preference_type', ['must_visit', 'preferred', 'excluded']);
            $table->string('notes')->nullable();
            $table->unique(['trip_id', 'attraction_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_attraction_preferences');
        Schema::dropIfExists('trip_interests');
        Schema::dropIfExists('trip_transport_modes');
        Schema::dropIfExists('trip_preferences');
    }
};
