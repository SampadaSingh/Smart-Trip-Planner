<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_estimates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('itinerary_version_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->foreignId('itinerary_day_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->enum('category', [
                'intercity_transport',
                'local_transport',
                'entrance_fee',
                'activity',
                'food',
                'accommodation',
                'permit',
                'guide',
                'miscellaneous',
            ]);
            $table->string('description')->nullable();
            $table->decimal('quantity', 10, 2)->default(1);
            $table->decimal('unit_cost', 10, 2);
            $table->decimal('total_cost', 12, 2);
            $table->char('currency', 3)->default('NPR');
            $table->string('estimate_source', 180)->nullable();
            $table->boolean('is_assumption')->default(false);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['itinerary_version_id', 'category']);
        });

        Schema::create('expense_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('itinerary_stop_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();
            $table->date('expense_date');
            $table->enum('category', [
                'transport',
                'food',
                'accommodation',
                'entrance_fee',
                'activity',
                'permit',
                'guide',
                'miscellaneous',
            ]);
            $table->string('description')->nullable();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('NPR');
            $table->timestamps();
            $table->index(['trip_id', 'expense_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_records');
        Schema::dropIfExists('expense_estimates');
    }
};
