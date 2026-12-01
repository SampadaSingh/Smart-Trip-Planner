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
        if (DB::table('attractions')->whereRaw('NOT ((latitude IS NULL AND longitude IS NULL) OR (latitude IS NOT NULL AND longitude IS NOT NULL AND latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180))')->exists()
            || DB::table('attractions')->whereRaw("NOT ((osm_type IS NULL AND osm_id IS NULL) OR (osm_type IS NOT NULL AND osm_id IS NOT NULL AND osm_type IN ('node','way','relation') AND osm_id > 0))")->exists()) {
            throw new RuntimeException('Existing attractions contain incomplete or invalid coordinates/OSM identities. Review those rows before applying geographic metadata.');
        }

        Schema::table('attractions', function (Blueprint $table) {
            $table->string('subcategory', 100)->nullable();
            $table->text('address')->nullable();
            $table->text('opening_hours')->nullable();
            $table->string('website', 1000)->nullable();
            $table->string('phone', 200)->nullable();
            $table->string('wikidata_id', 100)->nullable();
            $table->string('wikipedia', 500)->nullable();
            $table->string('coordinate_source', 30)->nullable();
            $table->json('curated_fields')->nullable();
            $table->json('osm_snapshot')->nullable();
            $table->index(['is_active', 'latitude', 'longitude'], 'attractions_active_coordinates_index');
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            // Refuse invalid legacy data instead of silently repairing source records.
            Schema::getConnection()->statement("ALTER TABLE attractions ADD CONSTRAINT attractions_coordinate_pair_check CHECK ((latitude IS NULL AND longitude IS NULL) OR (latitude IS NOT NULL AND longitude IS NOT NULL AND latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180)), ADD CONSTRAINT attractions_osm_identity_check CHECK ((osm_type IS NULL AND osm_id IS NULL) OR (osm_type IS NOT NULL AND osm_id IS NOT NULL AND osm_type IN ('node','way','relation') AND osm_id > 0))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            Schema::getConnection()->statement('ALTER TABLE attractions DROP CHECK attractions_coordinate_pair_check, DROP CHECK attractions_osm_identity_check');
        }

        Schema::table('attractions', function (Blueprint $table) {
            $table->dropIndex('attractions_active_coordinates_index');
            $table->dropColumn(['subcategory', 'address', 'opening_hours', 'website', 'phone', 'wikidata_id', 'wikipedia', 'coordinate_source', 'curated_fields', 'osm_snapshot']);
        });
    }
};
