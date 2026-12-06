<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('destinations', function (Blueprint $table) {
            $table->string('canonical_name', 180)->nullable();
            $table->string('normalized_name', 180)->nullable()->index();
            $table->string('municipality', 120)->nullable();
            $table->decimal('bbox_south', 10, 7)->nullable();
            $table->decimal('bbox_west', 10, 7)->nullable();
            $table->decimal('bbox_north', 10, 7)->nullable();
            $table->decimal('bbox_east', 10, 7)->nullable();
            $table->json('service_area_geojson')->nullable();
            $table->string('official_website', 500)->nullable();
            $table->string('authority_reference', 255)->nullable();
            $table->string('wikidata_id', 64)->nullable()->index();
            $table->unsignedBigInteger('geonames_id')->nullable()->index();
            $table->string('osm_type', 20)->nullable();
            $table->unsignedBigInteger('osm_id')->nullable();
            $table->string('data_source', 40)->default('manual');
            $table->string('source_license', 100)->nullable();
            $table->unsignedBigInteger('import_batch_id')->nullable()->index();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('status', 30)->default('active')->index();
            $table->string('readiness_status', 30)->default('imported')->index();
            $table->decimal('quality_score', 5, 2)->nullable();
            $table->json('completeness_details')->nullable();
            $table->timestamp('last_human_reviewed_at')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->text('stale_reason')->nullable();
            $table->timestamp('stale_detected_at')->nullable();
            $table->index(['osm_type', 'osm_id'], 'destinations_osm_identity_index');
        });

        Schema::table('attractions', function (Blueprint $table) {
            $table->string('canonical_name', 180)->nullable();
            $table->string('normalized_name', 180)->nullable()->index();
            $table->string('local_name', 255)->nullable();
            $table->string('geometry_type', 30)->nullable();
            $table->json('geometry_json')->nullable();
            $table->string('short_description', 500)->nullable();
            $table->text('visitor_notes')->nullable();
            $table->string('email', 255)->nullable();
            $table->string('contact_notes', 500)->nullable();
            $table->string('child_suitability', 20)->default('unknown');
            $table->string('elderly_suitability', 20)->default('unknown');
            $table->string('mobility_suitability', 20)->default('unknown');
            $table->string('wheelchair_accessible', 20)->default('unknown');
            $table->date('fee_verified_at')->nullable();
            $table->unsignedBigInteger('geonames_id')->nullable()->index();
            $table->string('official_source_id', 120)->nullable()->index();
            $table->string('ntb_reference', 120)->nullable();
            $table->string('source_license', 100)->nullable();
            $table->unsignedBigInteger('import_batch_id')->nullable()->index();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->decimal('confidence_score', 5, 2)->nullable();
            $table->string('readiness_status', 30)->default('draft')->index();
            $table->json('completeness_details')->nullable();
            $table->boolean('is_stale')->default(false)->index();
            $table->timestamp('stale_detected_at')->nullable();
            $table->text('stale_reason')->nullable();
            $table->timestamp('last_human_reviewed_at')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejected_reason')->nullable();
            $table->foreignId('merged_into_attraction_id')->nullable()->constrained('attractions')->nullOnDelete();
            $table->index('wikidata_id', 'attractions_wikidata_index');
        });

        Schema::table('osm_import_runs', function (Blueprint $table) {
            $table->string('source_provider', 40)->default('osm');
            $table->timestamp('source_timestamp')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->boolean('is_dry_run')->default(false);
            $table->string('snapshot_version', 100)->nullable();
            $table->json('error_report')->nullable();
        });

        Schema::table('osm_import_logs', function (Blueprint $table) {
            $table->unsignedInteger('duration_ms')->nullable();
            $table->boolean('is_dry_run')->default(false);
            $table->json('error_report')->nullable();
        });

        Schema::table('admin_activity_logs', function (Blueprint $table) {
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('metadata')->nullable();
        });

        Schema::table('places', function (Blueprint $table) {
            $table->string('wikidata_id', 64)->nullable()->index();
            $table->unsignedBigInteger('geonames_id')->nullable()->index();
            $table->string('normalized_name', 255)->nullable()->index();
            $table->string('source_license', 100)->default('ODbL-1.0');
            $table->timestamp('last_seen_at')->nullable();
            $table->boolean('is_stale')->default(false)->index();
            $table->timestamp('stale_detected_at')->nullable();
            $table->unsignedBigInteger('merged_into_place_id')->nullable()->index();
        });

        $this->backfillExistingRecords();
    }

    public function down(): void
    {
        Schema::table('places', function (Blueprint $table) {
            $table->dropIndex(['wikidata_id']);
            $table->dropIndex(['geonames_id']);
            $table->dropIndex(['normalized_name']);
            $table->dropIndex(['is_stale']);
            $table->dropIndex(['merged_into_place_id']);
            $table->dropColumn([
                'wikidata_id', 'geonames_id', 'normalized_name', 'source_license',
                'last_seen_at', 'is_stale', 'stale_detected_at', 'merged_into_place_id',
            ]);
        });

        Schema::table('admin_activity_logs', function (Blueprint $table) {
            $table->dropColumn(['old_values', 'new_values', 'metadata']);
        });

        Schema::table('osm_import_logs', function (Blueprint $table) {
            $table->dropColumn(['duration_ms', 'is_dry_run', 'error_report']);
        });

        Schema::table('osm_import_runs', function (Blueprint $table) {
            $table->dropColumn(['source_provider', 'source_timestamp', 'duration_ms', 'is_dry_run', 'snapshot_version', 'error_report']);
        });

        Schema::table('attractions', function (Blueprint $table) {
            $table->dropIndex('attractions_wikidata_index');
            $table->dropIndex(['normalized_name']);
            $table->dropIndex(['geonames_id']);
            $table->dropIndex(['official_source_id']);
            $table->dropIndex(['import_batch_id']);
            $table->dropIndex(['readiness_status']);
            $table->dropIndex(['is_stale']);
            $table->dropConstrainedForeignId('reviewed_by_user_id');
            $table->dropConstrainedForeignId('merged_into_attraction_id');
            $table->dropColumn([
                'canonical_name', 'normalized_name', 'local_name', 'geometry_type', 'geometry_json',
                'short_description', 'visitor_notes', 'email', 'contact_notes',
                'child_suitability', 'elderly_suitability', 'mobility_suitability', 'wheelchair_accessible',
                'fee_verified_at', 'geonames_id', 'official_source_id', 'ntb_reference', 'source_license',
                'import_batch_id', 'first_seen_at', 'last_seen_at', 'confidence_score',
                'readiness_status', 'completeness_details', 'is_stale', 'stale_detected_at', 'stale_reason',
                'last_human_reviewed_at', 'rejected_reason',
            ]);
        });

        Schema::table('destinations', function (Blueprint $table) {
            $table->dropIndex('destinations_osm_identity_index');
            $table->dropIndex(['normalized_name']);
            $table->dropIndex(['wikidata_id']);
            $table->dropIndex(['geonames_id']);
            $table->dropIndex(['import_batch_id']);
            $table->dropIndex(['status']);
            $table->dropIndex(['readiness_status']);
            $table->dropConstrainedForeignId('reviewed_by_user_id');
            $table->dropColumn([
                'canonical_name', 'normalized_name', 'municipality',
                'bbox_south', 'bbox_west', 'bbox_north', 'bbox_east', 'service_area_geojson',
                'official_website', 'authority_reference', 'wikidata_id', 'geonames_id',
                'osm_type', 'osm_id', 'data_source', 'source_license', 'import_batch_id',
                'first_seen_at', 'last_seen_at', 'status', 'readiness_status',
                'quality_score', 'completeness_details', 'last_human_reviewed_at',
                'rejection_reason', 'stale_reason', 'stale_detected_at',
            ]);
        });
    }

    private function backfillExistingRecords(): void
    {
        DB::table('destinations')->orderBy('id')->chunkById(200, function ($rows): void {
            foreach ($rows as $row) {
                $osmType = null;
                $osmId = null;
                if (is_string($row->source_url) && preg_match('#^https?://(?:www\.)?openstreetmap\.org/(node|way|relation)/(\d+)#i', $row->source_url, $match)) {
                    $osmType = strtolower($match[1]);
                    $osmId = (int) $match[2];
                }
                $normalized = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $row->name) ?? (string) $row->name));
                $isOsm = $osmId !== null || stripos((string) $row->verification_source, 'openstreetmap') !== false || stripos((string) $row->verification_source, 'osm') !== false;
                $status = $row->is_active ? 'active' : 'archived';
                $readiness = $row->verified_at !== null
                    ? ($row->is_active ? 'verified' : 'archived')
                    : ($isOsm ? 'imported' : 'draft');

                DB::table('destinations')->where('id', $row->id)->update([
                    'canonical_name' => $row->name,
                    'normalized_name' => $normalized,
                    'osm_type' => $osmType,
                    'osm_id' => $osmId,
                    'data_source' => $isOsm ? 'osm' : 'manual',
                    'source_license' => $isOsm ? 'ODbL-1.0' : null,
                    'first_seen_at' => $row->created_at,
                    'last_seen_at' => $row->updated_at,
                    'status' => $status,
                    'readiness_status' => $readiness,
                    'last_human_reviewed_at' => $row->verified_at,
                ]);
            }
        });

        DB::table('attractions')->orderBy('id')->chunkById(200, function ($rows): void {
            foreach ($rows as $row) {
                $normalized = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $row->name) ?? (string) $row->name));
                $readiness = match (true) {
                    ! $row->is_active && $row->verification_status === 'verified' => 'archived',
                    ! $row->is_active => 'archived',
                    $row->verification_status === 'verified' => 'verified',
                    $row->verification_status === 'needs_review' => 'needs_review',
                    ($row->data_source ?? 'osm') === 'osm' => 'imported',
                    default => 'draft',
                };
                $isOsm = ($row->source_provider ?? $row->data_source) === 'osm';

                DB::table('attractions')->where('id', $row->id)->update([
                    'canonical_name' => $row->name,
                    'normalized_name' => $normalized,
                    'source_license' => $isOsm ? 'ODbL-1.0' : null,
                    'first_seen_at' => $row->created_at,
                    'last_seen_at' => $row->last_synced_at ?? $row->updated_at,
                    'readiness_status' => $readiness,
                    'last_human_reviewed_at' => $row->last_verified_at ? $row->last_verified_at.' 00:00:00' : null,
                ]);
            }
        });
    }
};
