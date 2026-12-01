<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->foreignId('destination_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->foreignId('start_location_id')
                ->nullable()
                ->constrained('attractions')
                ->nullOnDelete();
            $table->string('start_location_text', 180)->nullable();
            $table->foreignId('end_location_id')
                ->nullable()
                ->constrained('attractions')
                ->nullOnDelete();
            $table->time('daily_start_time')->default('08:00:00');
            $table->time('daily_end_time')->default('18:00:00');
            $table->unsignedSmallInteger('traveler_count')->default(1);
            $table->enum('budget_flexibility', ['strict', 'flexible'])->default('flexible');
            $table->enum('travel_pace', ['relaxed', 'balanced', 'packed'])->default('balanced');
            $table->text('notes')->nullable();
            $table->index(['destination_id', 'status']);
        });

        Schema::table('user_preferences', function (Blueprint $table) {
            $table->foreignId('default_transport_mode_id')
                ->nullable()
                ->constrained('transport_modes')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('user_preferences', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_transport_mode_id');
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->dropIndex(['destination_id', 'status']);
            $table->dropConstrainedForeignId('destination_id');
            $table->dropConstrainedForeignId('start_location_id');
            $table->dropConstrainedForeignId('end_location_id');
            $table->dropColumn([
                'start_location_text',
                'daily_start_time',
                'daily_end_time',
                'traveler_count',
                'budget_flexibility',
                'travel_pace',
                'notes',
            ]);
        });
    }
};
