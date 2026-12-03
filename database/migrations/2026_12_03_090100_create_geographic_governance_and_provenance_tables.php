<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('place_aliases', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 24);
            $table->unsignedBigInteger('entity_id');
            $table->string('alias', 255);
            $table->string('normalized_alias', 255)->index();
            $table->string('transliteration_key', 255)->nullable()->index();
            $table->string('locale', 16)->nullable();
            $table->string('alias_type', 30)->default('alternate');
            $table->string('source_provider', 40)->nullable();
            $table->boolean('is_preferred')->default(false);
            $table->boolean('is_reviewed')->default(false);
            $table->timestamps();

            $table->index(['entity_type', 'entity_id'], 'place_aliases_entity_index');
            $table->unique(['entity_type', 'entity_id', 'normalized_alias', 'alias_type'], 'place_aliases_unique_entry');
        });

        Schema::create('place_field_provenances', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 24);
            $table->unsignedBigInteger('entity_id');
            $table->string('field_name', 64);
            $table->string('provider', 40);
            $table->string('source_url', 1000)->nullable();
            $table->string('source_identifier', 255)->nullable();
            $table->timestamp('retrieved_at')->nullable();
            $table->string('source_license', 100)->nullable();
            $table->string('data_version', 100)->nullable();
            $table->unsignedBigInteger('import_batch_id')->nullable()->index();
            $table->decimal('confidence_score', 5, 2)->default(0);
            $table->unsignedTinyInteger('precedence_rank')->default(50);
            $table->string('review_status', 30)->default('unreviewed');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('field_value_snapshot')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['entity_type', 'entity_id', 'field_name', 'is_active'], 'provenance_entity_field_active_idx');
            $table->unique(['entity_type', 'entity_id', 'field_name', 'provider'], 'provenance_entity_field_provider_unique');
        });

        Schema::create('place_review_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 24);
            $table->unsignedBigInteger('entity_id');
            $table->string('task_type', 40);
            $table->string('field_name', 64)->nullable();
            $table->text('current_value')->nullable();
            $table->text('proposed_value')->nullable();
            $table->string('proposed_provider', 40)->nullable();
            $table->string('proposed_source_url', 1000)->nullable();
            $table->string('proposed_source_license', 100)->nullable();
            $table->decimal('proposed_confidence', 5, 2)->nullable();
            $table->unsignedBigInteger('import_batch_id')->nullable()->index();
            $table->text('reason');
            $table->string('status', 30)->default('pending')->index();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resolved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->timestamps();

            $table->index(['entity_type', 'entity_id', 'status'], 'review_tasks_entity_status_idx');
            $table->index(['task_type', 'status', 'created_at'], 'review_tasks_type_status_idx');
        });

        Schema::create('place_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attraction_id')->nullable()->constrained('attractions')->cascadeOnDelete();
            $table->foreignId('destination_id')->nullable()->constrained('destinations')->cascadeOnDelete();
            $table->string('media_type', 30)->default('photo');
            $table->string('source_url', 1000);
            $table->string('local_thumbnail_path', 500)->nullable();
            $table->boolean('local_storage_permitted')->default(false);
            $table->string('license', 100);
            $table->string('license_url', 500)->nullable();
            $table->string('creator_name', 255);
            $table->string('attribution_text', 500);
            $table->string('provider', 50);
            $table->string('provider_id', 150)->nullable();
            $table->timestamp('retrieved_at')->nullable();
            $table->date('verified_at')->nullable();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('caption', 500)->nullable();
            $table->string('alt_text', 255)->nullable();
            $table->timestamps();

            $table->index(['attraction_id', 'is_active', 'is_primary'], 'place_media_attraction_idx');
            $table->index(['destination_id', 'is_active', 'is_primary'], 'place_media_destination_idx');
        });

        Schema::create('place_duplicate_candidates', function (Blueprint $table) {
            $table->id();
            $table->string('left_type', 24);
            $table->unsignedBigInteger('left_id');
            $table->string('right_type', 24);
            $table->unsignedBigInteger('right_id');
            $table->string('confidence_level', 32)->index();
            $table->decimal('match_score', 5, 2)->default(0);
            $table->decimal('distance_meters', 10, 2)->nullable();
            $table->json('match_signals')->nullable();
            $table->json('blocking_reasons')->nullable();
            $table->string('status', 30)->default('pending')->index();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->timestamps();

            $table->unique(['left_type', 'left_id', 'right_type', 'right_id'], 'duplicate_candidates_pair_unique');
            $table->index(['left_type', 'left_id', 'status'], 'duplicate_candidates_left_idx');
            $table->index(['right_type', 'right_id', 'status'], 'duplicate_candidates_right_idx');
        });

        Schema::create('data_quality_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('generated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('scope', 40)->default('full');
            $table->json('totals_json');
            $table->json('summary_json');
            $table->json('issues_json');
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_quality_audits');
        Schema::dropIfExists('place_duplicate_candidates');
        Schema::dropIfExists('place_media');
        Schema::dropIfExists('place_review_tasks');
        Schema::dropIfExists('place_field_provenances');
        Schema::dropIfExists('place_aliases');
    }
};
