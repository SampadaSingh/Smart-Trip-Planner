<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transport_modes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('mode_code', 50)->unique();
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('transport_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transport_mode_id')
                ->constrained()
                ->restrictOnDelete();
            $table->foreignId('destination_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->enum('rate_method', [
                'fixed',
                'per_km',
                'base_plus_per_km',
                'per_person',
            ]);
            $table->decimal('base_fare', 10, 2)->default(0);
            $table->decimal('rate_per_km', 10, 2)->default(0);
            $table->decimal('minimum_fare', 10, 2)->nullable();
            $table->char('currency', 3)->default('NPR');
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->text('source_notes')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index(['transport_mode_id', 'destination_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_rates');
        Schema::dropIfExists('transport_modes');
    }
};
