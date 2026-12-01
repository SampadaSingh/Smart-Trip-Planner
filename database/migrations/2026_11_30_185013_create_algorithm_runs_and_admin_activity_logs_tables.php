<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('algorithm_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('itinerary_version_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->enum('algorithm_name', [
                'weighted_scoring',
                'tsp_2opt',
                'dijkstra',
                'scheduler',
                'replanning',
            ]);
            $table->json('input_summary_json')->nullable();
            $table->json('output_summary_json')->nullable();
            $table->decimal('initial_cost', 12, 3)->nullable();
            $table->decimal('final_cost', 12, 3)->nullable();
            $table->unsignedInteger('execution_time_ms')->nullable();
            $table->unsignedInteger('iterations_or_swaps')->nullable();
            $table->enum('status', ['success', 'failed', 'partial']);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['trip_id', 'algorithm_name']);
        });

        Schema::create('admin_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('action', 100);
            $table->string('entity_type', 100);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->text('description')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['admin_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_activity_logs');
        Schema::dropIfExists('algorithm_runs');
    }
};
