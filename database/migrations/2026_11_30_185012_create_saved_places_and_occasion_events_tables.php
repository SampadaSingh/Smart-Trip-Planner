<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_places', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attraction_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'attraction_id']);
        });

        Schema::create('occasion_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('destination_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->string('name', 180);
            $table->enum('event_type', [
                'public_holiday',
                'festival',
                'local_event',
                'seasonal_event',
                'personal_reminder',
            ]);
            $table->date('start_date');
            $table->date('end_date');
            $table->text('description')->nullable();
            $table->string('source_name', 180)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->date('last_verified_at')->nullable();
            $table->enum('confidence_status', ['verified', 'needs_review', 'unverified'])
                ->default('needs_review');
            $table->boolean('is_visible')->default(true);
            $table->foreignId('created_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
            $table->index(['start_date', 'end_date', 'destination_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('occasion_events');
        Schema::dropIfExists('saved_places');
    }
};
