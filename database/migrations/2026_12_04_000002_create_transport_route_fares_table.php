<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transport_route_fares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transport_mode_id')->constrained()->restrictOnDelete();
            $table->string('source_record_id', 50);
            $table->char('content_hash', 64);
            $table->string('origin', 150);
            $table->string('origin_key', 150);
            $table->string('destination', 150);
            $table->string('destination_key', 150);
            $table->string('route_details', 500);
            $table->decimal('distance_km', 9, 2);
            $table->decimal('previous_fare', 10, 2)->nullable();
            $table->decimal('normal_fare', 10, 2);
            $table->decimal('deluxe_fare', 10, 2)->nullable();
            $table->decimal('super_deluxe_fare', 10, 2)->nullable();
            $table->char('currency', 3)->default('NPR');
            $table->string('fare_basis', 20)->default('per_person');
            $table->string('evidence_type', 20)->default('official');
            $table->string('validity_status', 20)->default('pending');
            $table->boolean('is_active')->default(true);
            $table->string('source_name', 150);
            $table->string('source_url', 500);
            $table->string('source_notice_url', 500)->nullable();
            $table->date('source_publication_date')->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->date('last_verified_at');
            $table->timestamps();

            $table->unique(['transport_mode_id', 'source_record_id', 'content_hash'], 'route_fare_source_version_unique');
            $table->index(['transport_mode_id', 'origin_key', 'destination_key', 'validity_status'], 'route_fare_match_index');
        });
        foreach (['itinerary_route_segments', 'expense_estimates'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('pricing_rule_type', 30)->nullable();
                $table->unsignedBigInteger('pricing_rule_id')->nullable();
                $table->string('price_evidence_type', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (DB::table('transport_route_fares')->exists()
            || DB::table('expense_estimates')->whereNotNull('pricing_rule_id')->exists()
            || DB::table('itinerary_route_segments')->whereNotNull('pricing_rule_id')->exists()) {
            throw new RuntimeException('Imported fare history exists. Use a forward migration.');
        }
        Schema::dropIfExists('transport_route_fares');
        foreach (['itinerary_route_segments', 'expense_estimates'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['pricing_rule_type', 'pricing_rule_id', 'price_evidence_type']);
            });
        }
    }
};
