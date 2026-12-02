<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('itinerary_versions')->select('trip_id')->where('status', 'active')->groupBy('trip_id')
            ->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Resolve duplicate active itinerary versions before adding the active-version constraint.');
        }

        Schema::table('itinerary_versions', function (Blueprint $table) {
            $table->unsignedBigInteger('active_trip_id')->virtualAs("CASE WHEN status = 'active' THEN trip_id ELSE NULL END");
        });
        Schema::table('itinerary_versions', fn (Blueprint $table) => $table->unique('active_trip_id'));

        Schema::create('generation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('result_version_id')->nullable()->unique()->constrained('itinerary_versions')->nullOnDelete();
            $table->unsignedInteger('input_revision');
            $table->uuid('idempotency_key');
            $table->char('snapshot_hash', 64);
            $table->json('input_snapshot');
            $table->string('algorithm_version', 50);
            $table->enum('status', ['queued', 'running', 'succeeded', 'infeasible', 'failed']);
            $table->json('diagnostics')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->uuid('attempt_token')->nullable();
            $table->timestamp('lease_until')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['trip_id', 'idempotency_key']);
            $table->index(['trip_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        if (DB::table('generation_runs')->exists()) {
            throw new RuntimeException('Export generation history before rolling back itinerary generation.');
        }
        Schema::dropIfExists('generation_runs');
        Schema::table('itinerary_versions', fn (Blueprint $table) => $table->dropUnique(['active_trip_id']));
        Schema::table('itinerary_versions', fn (Blueprint $table) => $table->dropColumn('active_trip_id'));
    }
};
