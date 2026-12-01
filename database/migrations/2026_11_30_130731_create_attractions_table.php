
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attractions', function (Blueprint $table) {
            $table->id();

            // Relationship with destinations
            $table->foreignId('destination_id')
                ->constrained('destinations')
                ->restrictOnDelete();

            // Basic attraction information
            $table->string('name', 180);
            $table->string('slug', 200);
            $table->string('place_type', 80);
            $table->text('description')->nullable();

            // Location coordinates
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            // Planning information
            $table->unsignedSmallInteger('estimated_visit_minutes')
                ->nullable();

            $table->decimal('entrance_fee', 10, 2)->nullable();
            $table->char('fee_currency', 3)->default('NPR');

            $table->string('indoor_outdoor', 20)->nullable();
            $table->string('difficulty_level', 30)->nullable();

            // OpenStreetMap identification
            $table->string('osm_type', 20)->nullable();
            $table->unsignedBigInteger('osm_id')->nullable();

            // Data source and synchronization
            $table->string('source_provider', 30)->default('osm');
            $table->string('source_url', 500)->nullable();
            $table->json('osm_tags')->nullable();
            $table->timestamp('last_synced_at')->nullable();

            // Data quality and verification
            $table->string('data_source', 30)->default('osm');
            $table->string('verification_status', 30)
                ->default('unverified');

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            // Prevent duplicate slugs within a destination
            $table->unique(
                ['destination_id', 'slug'],
                'attractions_destination_slug_unique'
            );

            // Prevent importing the same OSM object twice
            $table->unique(
                ['osm_type', 'osm_id'],
                'attractions_osm_identity_unique'
            );

            $table->index(['destination_id', 'is_active']);
            $table->index(['place_type', 'is_active']);
            $table->index('verification_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attractions');
    }
};
