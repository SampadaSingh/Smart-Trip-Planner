<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Published travel packages (treks, expeditions, tours, cultural tours) imported from an external
 * operator. They are kept apart from trekking_routes, whose rows feed the trek planner and maps and need
 * placed walking stages; a package may still point at the curated route it supplements.
 * Unknown values stay null and are listed in missing_fields.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travel_packages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200);
            $table->string('slug', 200)->unique();
            $table->string('package_type', 20)->index(); // trek | expedition | tour | cultural_tour
            $table->json('source_categories')->nullable(); // every source listing the package appears in
            $table->string('source_label', 120)->nullable(); // the source's own activity label
            $table->string('source_key', 60)->index();
            $table->string('source_name', 180);
            $table->string('source_url', 500);
            $table->char('source_url_hash', 64)->unique();
            $table->string('external_id', 190);
            $table->string('trip_code', 40)->nullable();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('duration_days')->nullable();
            $table->unsignedSmallInteger('duration_nights')->nullable();
            $table->string('region', 120)->nullable()->index();
            $table->string('start_name', 150)->nullable();
            $table->string('end_name', 150)->nullable();
            $table->string('difficulty', 10)->nullable()->index(); // easy | moderate | hard
            $table->string('difficulty_label', 60)->nullable(); // as published, e.g. Technical
            $table->unsignedSmallInteger('max_altitude_m')->nullable();
            $table->decimal('published_price', 10, 2)->nullable();
            $table->char('price_currency', 3)->nullable();
            $table->string('price_basis', 120)->nullable();
            $table->date('price_valid_until')->nullable();
            $table->string('best_season', 255)->nullable();
            $table->string('accommodation_summary', 255)->nullable();
            $table->string('meals_summary', 255)->nullable();
            $table->string('transport_summary', 255)->nullable();
            $table->string('permit_notes', 255)->nullable();
            $table->string('group_size', 120)->nullable();
            $table->json('inclusions')->nullable();
            $table->json('exclusions')->nullable();
            $table->json('missing_fields')->nullable();
            $table->json('import_warnings')->nullable();
            $table->unsignedSmallInteger('unresolved_stop_count')->default(0);
            $table->foreignId('linked_route_id')->nullable()->constrained('trekking_routes')->nullOnDelete();
            $table->string('import_status', 20)->index(); // created | updated | unchanged | source_changed | source_removed
            $table->string('review_status', 20)->default('pending')->index(); // pending | reviewed
            $table->boolean('is_published')->default(false)->index();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('locked_fields')->nullable(); // edited by an administrator; imports keep them
            $table->char('source_hash', 64);
            $table->char('images_hash', 64)->nullable();
            $table->timestamp('source_modified_at')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->foreignId('last_import_run_id')->nullable()->constrained('osm_import_runs')->nullOnDelete();
            $table->string('attribution', 500);
            $table->timestamps();
            $table->unique(['source_key', 'external_id']);
        });

        Schema::create('travel_package_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('travel_package_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('source_order');
            $table->unsignedSmallInteger('day_number');
            $table->string('title', 255)->nullable();
            $table->string('route_text', 255)->nullable();
            $table->string('from_name', 150)->nullable();
            $table->string('to_name', 150)->nullable();
            $table->text('description')->nullable();
            $table->string('activity', 120)->nullable();
            $table->decimal('distance_km', 8, 2)->nullable();
            $table->string('distance_text', 60)->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->string('duration_text', 60)->nullable();
            $table->unsignedSmallInteger('altitude_m')->nullable();
            $table->integer('elevation_gain_m')->nullable();
            $table->integer('elevation_loss_m')->nullable();
            $table->string('accommodation', 180)->nullable();
            $table->string('meals', 180)->nullable();
            $table->decimal('from_latitude', 10, 7)->nullable();
            $table->decimal('from_longitude', 10, 7)->nullable();
            $table->decimal('to_latitude', 10, 7)->nullable();
            $table->decimal('to_longitude', 10, 7)->nullable();
            $table->json('unresolved_stops')->nullable();
            $table->json('missing_fields')->nullable();
            $table->string('source_url', 520);
            $table->unique(['travel_package_id', 'source_order']);
        });

        // Remote references only: no image file is stored by the application.
        Schema::create('travel_package_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('travel_package_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('source_order');
            $table->unsignedSmallInteger('day_number')->nullable();
            $table->string('image_url', 500);
            $table->char('image_url_hash', 64);
            $table->string('thumbnail_url', 500)->nullable();
            $table->string('source_page_url', 500);
            $table->text('caption')->nullable();
            $table->text('alt_text')->nullable();
            $table->string('creator', 255)->nullable();
            $table->string('license', 60)->nullable();
            $table->string('license_url', 255)->nullable();
            $table->string('provider', 180);
            $table->boolean('is_primary')->default(false);
            $table->boolean('local_storage_permitted')->default(false);
            $table->unique(['travel_package_id', 'image_url_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_package_images');
        Schema::dropIfExists('travel_package_days');
        Schema::dropIfExists('travel_packages');
    }
};
