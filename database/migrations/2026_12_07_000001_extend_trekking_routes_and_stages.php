<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trekking and hiking routes: a route is an ordered list of stages, each grouped into a route day.
 * Stage endpoints are named stops with coordinates (usually matched to an imported OSM place).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trekking_routes', function (Blueprint $table) {
            $table->string('route_type', 10)->default('trek')->after('slug')->index(); // trek | hike
            $table->string('region', 120)->nullable()->after('route_type');
            $table->string('start_name', 150)->nullable();
            $table->string('end_name', 150)->nullable();
            $table->unsignedSmallInteger('max_altitude_m')->nullable();
            $table->decimal('total_distance_km', 8, 2)->nullable();
            $table->text('access_notes')->nullable();
            $table->string('readiness_status', 30)->default('imported')->index();
        });

        Schema::table('trekking_stages', function (Blueprint $table) {
            $table->unsignedSmallInteger('day_number')->default(1)->after('stage_order');
            $table->string('travel_mode', 10)->default('walk')->after('day_number'); // walk | jeep | flight | rest
            $table->string('from_name', 150)->nullable();
            $table->string('to_name', 150)->nullable();
            $table->decimal('from_latitude', 10, 7)->nullable();
            $table->decimal('from_longitude', 10, 7)->nullable();
            $table->decimal('to_latitude', 10, 7)->nullable();
            $table->decimal('to_longitude', 10, 7)->nullable();
            $table->foreignId('from_place_id')->nullable()->constrained('places')->nullOnDelete();
            $table->foreignId('to_place_id')->nullable()->constrained('places')->nullOnDelete();
            $table->unsignedSmallInteger('max_altitude_m')->nullable();
            $table->unsignedSmallInteger('overnight_altitude_m')->nullable();
            $table->string('geometry_source', 30)->nullable(); // walking_router | straight_line
            $table->text('stage_notes')->nullable();
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->foreignId('trekking_route_id')->nullable()->after('trip_type')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropConstrainedForeignId('trekking_route_id');
        });
        Schema::table('trekking_stages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('from_place_id');
            $table->dropConstrainedForeignId('to_place_id');
            $table->dropColumn(['day_number', 'travel_mode', 'from_name', 'to_name', 'from_latitude', 'from_longitude', 'to_latitude',
                'to_longitude', 'max_altitude_m', 'overnight_altitude_m', 'geometry_source', 'stage_notes']);
        });
        Schema::table('trekking_routes', function (Blueprint $table) {
            $table->dropIndex(['route_type']);
            $table->dropIndex(['readiness_status']);
            $table->dropColumn(['route_type', 'region', 'start_name', 'end_name', 'max_altitude_m', 'total_distance_km', 'access_notes', 'readiness_status']);
        });
    }
};
