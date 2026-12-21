<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive columns for web-sourced trekking package references (catalog:import-trek-references).
 *
 * Imported packages are ordinary trekking_routes rows marked source_type = web_reference. They start
 * unpublished and unverified, so they are reference data until an administrator reviews them.
 * Published package prices stay separate from estimated costs and from the traveller's actual expenses.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trekking_routes', function (Blueprint $table) {
            $table->string('source_type', 20)->default('curated')->index(); // curated | web_reference | manual
            $table->string('external_id', 150)->nullable()->index();
            $table->foreignId('linked_route_id')->nullable()->constrained('trekking_routes')->nullOnDelete();
            $table->decimal('published_price', 10, 2)->nullable();
            $table->char('price_currency', 3)->nullable();
            $table->string('price_basis', 255)->nullable();
            $table->string('accommodation_summary', 255)->nullable();
            $table->string('meals_summary', 255)->nullable();
            $table->string('transport_summary', 255)->nullable();
            $table->json('inclusions')->nullable();
            $table->json('exclusions')->nullable();
            $table->string('import_status', 30)->nullable()->index();
            $table->timestamp('imported_at')->nullable();
            $table->char('source_hash', 64)->nullable();
            $table->json('verified_fields')->nullable();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('trekking_stages', function (Blueprint $table) {
            $table->string('title', 180)->nullable();
            $table->text('description')->nullable();
            $table->string('activity', 80)->nullable();
            $table->string('accommodation', 150)->nullable();
            $table->string('meals', 150)->nullable();
        });

        Schema::table('user_preferences', function (Blueprint $table) {
            $table->string('preferred_trek_difficulty', 10)->nullable(); // easy | moderate | hard
        });
    }

    public function down(): void
    {
        Schema::table('user_preferences', function (Blueprint $table) {
            $table->dropColumn('preferred_trek_difficulty');
        });
        Schema::table('trekking_stages', function (Blueprint $table) {
            $table->dropColumn(['title', 'description', 'activity', 'accommodation', 'meals']);
        });
        Schema::table('trekking_routes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by_user_id');
            $table->dropConstrainedForeignId('linked_route_id');
            $table->dropIndex(['source_type']);
            $table->dropIndex(['external_id']);
            $table->dropIndex(['import_status']);
            $table->dropColumn(['source_type', 'external_id', 'published_price', 'price_currency', 'price_basis',
                'accommodation_summary', 'meals_summary', 'transport_summary', 'inclusions', 'exclusions',
                'import_status', 'imported_at', 'source_hash', 'verified_fields']);
        });
    }
};
