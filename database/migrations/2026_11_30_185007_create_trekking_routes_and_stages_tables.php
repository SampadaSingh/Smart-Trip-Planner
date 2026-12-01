<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trekking_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('destination_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->string('name', 180);
            $table->string('slug', 200)->unique();
            $table->text('description')->nullable();
            $table->foreignId('start_attraction_id')
                ->nullable()
                ->constrained('attractions')
                ->nullOnDelete();
            $table->foreignId('end_attraction_id')
                ->nullable()
                ->constrained('attractions')
                ->nullOnDelete();
            $table->enum('difficulty', ['easy', 'moderate', 'hard', 'unknown'])->default('unknown');
            $table->unsignedSmallInteger('typical_days')->nullable();
            $table->text('season_notes')->nullable();
            $table->text('permit_notes')->nullable();
            $table->string('source_name', 180)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->date('last_verified_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('trekking_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trekking_route_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('stage_order');
            $table->foreignId('from_attraction_id')
                ->nullable()
                ->constrained('attractions')
                ->nullOnDelete();
            $table->foreignId('to_attraction_id')
                ->nullable()
                ->constrained('attractions')
                ->nullOnDelete();
            $table->foreignId('overnight_attraction_id')
                ->nullable()
                ->constrained('attractions')
                ->nullOnDelete();
            $table->decimal('distance_km', 8, 2)->nullable();
            $table->unsignedInteger('walking_duration_minutes')->nullable();
            $table->integer('elevation_gain_m')->nullable();
            $table->integer('elevation_loss_m')->nullable();
            $table->enum('difficulty', ['easy', 'moderate', 'hard', 'unknown'])->default('unknown');
            $table->text('rest_notes')->nullable();
            $table->text('water_notes')->nullable();
            $table->longText('geometry_json')->nullable();
            $table->string('source_name', 180)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->date('last_verified_at')->nullable();
            $table->unique(['trekking_route_id', 'stage_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trekking_stages');
        Schema::dropIfExists('trekking_routes');
    }
};
