<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attraction_tags', function (Blueprint $table) {
            $table->foreignId('attraction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('interest_tags')->restrictOnDelete();
            $table->primary(['attraction_id', 'tag_id']);
        });

        Schema::create('attraction_opening_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attraction_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week');
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->boolean('is_closed')->default(false);
            $table->string('notes')->nullable();
            $table->unique(['attraction_id', 'day_of_week']);
        });

        Schema::create('attraction_date_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attraction_id')->constrained()->cascadeOnDelete();
            $table->date('exception_date');
            $table->boolean('is_closed')->default(false);
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->string('reason')->nullable();
            $table->string('source_url', 500)->nullable();
            $table->date('verified_at')->nullable();
            $table->unique(['attraction_id', 'exception_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attraction_date_exceptions');
        Schema::dropIfExists('attraction_opening_hours');
        Schema::dropIfExists('attraction_tags');
    }
};
