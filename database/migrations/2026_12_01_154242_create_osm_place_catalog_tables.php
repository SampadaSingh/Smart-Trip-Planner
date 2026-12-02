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
        Schema::create('place_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name', 150);
            $table->timestamps();
        });
        Schema::create('places', function (Blueprint $table) {
            $table->id();
            $table->string('osm_type', 10);
            $table->unsignedBigInteger('osm_id');
            $table->string('name', 255);
            $table->string('name_en', 255)->nullable()->index();
            $table->string('name_ne', 255)->nullable()->index();
            $table->json('names')->nullable();
            $table->foreignId('place_category_id')->constrained()->restrictOnDelete();
            $table->string('subcategory', 100)->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('coordinate_source', 40);
            $table->text('address')->nullable();
            $table->char('country_code', 2);
            $table->string('city', 180)->nullable();
            $table->text('description')->nullable();
            $table->text('opening_hours')->nullable();
            $table->text('website')->nullable();
            $table->string('phone', 200)->nullable();
            $table->string('email', 255)->nullable();
            $table->json('osm_tags');
            $table->json('geometry');
            $table->unsignedTinyInteger('geometry_rank');
            $table->unsignedInteger('osm_version')->nullable();
            $table->timestamp('osm_updated_at')->nullable();
            $table->timestamp('imported_at');
            $table->timestamp('last_synced_at');
            $table->timestamps();
            $table->unique(['osm_type', 'osm_id']);
            $table->index('name');
            $table->index(['city', 'id']);
            $table->index(['place_category_id', 'id']);
            $table->index(['latitude', 'longitude']);
            $table->index(['country_code', 'name']);
        });
        Schema::create('osm_import_logs', function (Blueprint $table) {
            $table->id();
            $table->string('source_file');
            $table->unsignedBigInteger('source_bytes');
            $table->char('source_sha256', 64)->nullable();
            $table->char('country_code', 2);
            $table->string('status', 20)->index();
            $table->json('statistics');
            $table->json('samples');
            $table->text('error')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('heartbeat_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE places ADD CONSTRAINT places_coordinates_check CHECK (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180), ADD CONSTRAINT places_identity_check CHECK (osm_type IN ('node','way','relation') AND osm_id > 0)");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('osm_import_logs');
        Schema::dropIfExists('places');
        Schema::dropIfExists('place_categories');
    }
};
