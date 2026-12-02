<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('attractions', function (Blueprint $table) {
            $table->string('fee_basis', 30)->nullable();
            $table->text('fee_source_notes')->nullable();
            $table->text('duration_source_notes')->nullable();
            $table->text('coordinate_notes')->nullable();
            $table->date('coordinates_verified_at')->nullable();
            $table->string('hours_status', 20)->default('unknown');
            $table->string('hours_timezone', 64)->nullable();
            $table->text('hours_source_notes')->nullable();
            $table->date('hours_verified_at')->nullable();
        });
        Schema::table('attraction_tags', fn (Blueprint $table) => $table->decimal('weight', 5, 4)->nullable());
        // Existing tag associations have no invented weight; they remain incomplete.
        foreach (['attraction_opening_hours' => 'day_of_week', 'attraction_date_exceptions' => 'exception_date'] as $name => $scope) {
            Schema::table($name, function (Blueprint $table) use ($scope) {
                $table->unsignedTinyInteger('interval_order')->default(0);
                $table->boolean('closes_next_day')->default(false);
                $table->boolean('is_all_day')->default(false);
                $table->unique(['attraction_id', $scope, 'interval_order'], $scope === 'day_of_week' ? 'opening_hours_intervals_unique' : 'date_exception_intervals_unique');
            });
            // Install the new prefix index before dropping the FK's old supporting key.
            Schema::table($name, fn (Blueprint $table) => $table->dropUnique(['attraction_id', $scope]));
        }
        Schema::table('transport_modes', fn (Blueprint $table) => $table->string('routing_profile', 50)->nullable());
        Schema::table('transport_rates', function (Blueprint $table) {
            $table->string('fare_basis', 30)->nullable();
            $table->date('verified_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('attractions')->where(fn ($query) => $query->whereNotNull('fee_basis')->orWhereNotNull('fee_source_notes')->orWhereNotNull('duration_source_notes')->orWhereNotNull('coordinate_notes')->orWhereNotNull('coordinates_verified_at')->orWhere('hours_status', '!=', 'unknown')->orWhereNotNull('hours_timezone')->orWhereNotNull('hours_source_notes')->orWhereNotNull('hours_verified_at'))->exists()
            || DB::table('attraction_tags')->whereNotNull('weight')->exists()
            || DB::table('transport_modes')->whereNotNull('routing_profile')->exists()
            || DB::table('transport_rates')->whereNotNull('fare_basis')->orWhereNotNull('verified_at')->exists()) {
            throw new RuntimeException('Cannot roll back reviewed planning metadata without losing data. Use a forward migration.');
        }
        foreach (['attraction_opening_hours' => 'day_of_week', 'attraction_date_exceptions' => 'exception_date'] as $name => $scope) {
            if (DB::table($name)->where('closes_next_day', true)->orWhere('is_all_day', true)->exists()
                || DB::table($name)->select('attraction_id', $scope)->groupBy('attraction_id', $scope)->havingRaw('COUNT(*) > 1')->exists()) {
                throw new RuntimeException('Cannot roll back multiple schedule intervals without losing data. Use a forward migration.');
            }
        }
        foreach (['attraction_opening_hours' => 'day_of_week', 'attraction_date_exceptions' => 'exception_date'] as $name => $scope) {
            Schema::table($name, function (Blueprint $table) use ($scope) {
                $table->unique(['attraction_id', $scope]);
                $table->dropUnique($scope === 'day_of_week' ? 'opening_hours_intervals_unique' : 'date_exception_intervals_unique');
                $table->dropColumn(['interval_order', 'closes_next_day', 'is_all_day']);
            });
        }
        Schema::table('transport_rates', fn (Blueprint $table) => $table->dropColumn(['fare_basis', 'verified_at']));
        Schema::table('transport_modes', fn (Blueprint $table) => $table->dropColumn('routing_profile'));
        Schema::table('attraction_tags', fn (Blueprint $table) => $table->dropColumn('weight'));
        Schema::table('attractions', fn (Blueprint $table) => $table->dropColumn(['fee_basis', 'fee_source_notes', 'duration_source_notes', 'coordinate_notes', 'coordinates_verified_at', 'hours_status', 'hours_timezone', 'hours_source_notes', 'hours_verified_at']));
    }
};
