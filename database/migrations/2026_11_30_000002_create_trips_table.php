<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 180);
            $table->enum('trip_type', ['city', 'intercity', 'hiking', 'trekking'])->default('city');
            $table->date('start_date');
            $table->date('end_date');
            $table->enum('status', ['draft', 'planned', 'ongoing', 'completed', 'cancelled'])->default('draft');
            $table->decimal('budget_amount', 12, 2)->nullable();
            $table->char('budget_currency', 3)->default('NPR');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['user_id', 'status', 'start_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trips');
    }
};
