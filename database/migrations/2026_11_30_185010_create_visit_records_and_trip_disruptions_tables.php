<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visit_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itinerary_stop_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('action_type', [
                'started',
                'completed',
                'skipped',
                'location_updated',
                'time_corrected',
            ]);
            $table->dateTime('actual_start_at')->nullable();
            $table->dateTime('actual_end_at')->nullable();
            $table->unsignedInteger('actual_duration_minutes')->nullable();
            $table->string('reported_location_at_action', 180)->nullable();
            $table->text('user_note')->nullable();
            $table->boolean('is_simulated')->default(false);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['itinerary_stop_id', 'action_type']);
        });

        Schema::create('trip_disruptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('itinerary_version_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->foreignId('reported_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('disruption_type', [
                'delay',
                'extra_visit_time',
                'closure',
                'skip',
                'weather_concern',
                'transport_issue',
                'other',
            ]);
            $table->foreignId('affected_stop_id')
                ->nullable()
                ->constrained('itinerary_stops')
                ->nullOnDelete();
            $table->unsignedInteger('delay_minutes')->nullable();
            $table->dateTime('reported_at')->useCurrent();
            $table->string('reported_location_text', 180)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_simulated')->default(false);
            $table->index(['trip_id', 'reported_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_disruptions');
        Schema::dropIfExists('visit_records');
    }
};
