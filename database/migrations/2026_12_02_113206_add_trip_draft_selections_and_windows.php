<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_destinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('destination_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->unique(['trip_id', 'destination_id']);
            $table->unique(['trip_id', 'sequence']);
        });
        Schema::create('trip_day_availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->boolean('is_rest_day')->default(false);
            $table->unique(['trip_id', 'date']);
        });
        Schema::table('trip_attraction_preferences', function (Blueprint $table) {
            // Preserve legacy priorities without inventing a selected route.
            $table->boolean('is_selected')->default(false);
            $table->unsignedSmallInteger('stop_order')->nullable();
            $table->unique(['trip_id', 'stop_order']);
        });
    }

    public function down(): void
    {
        if (DB::table('trip_destinations')->exists() || DB::table('trip_day_availabilities')->exists()
            || DB::table('trip_attraction_preferences')->where('is_selected', true)->orWhereNotNull('stop_order')->exists()) {
            throw new RuntimeException('Cannot roll back trip draft storage without losing data.');
        }
        Schema::table('trip_attraction_preferences', function (Blueprint $table) {
            $table->dropUnique(['trip_id', 'stop_order']);
            $table->dropColumn(['is_selected', 'stop_order']);
        });
        Schema::dropIfExists('trip_day_availabilities');
        Schema::dropIfExists('trip_destinations');
    }
};
