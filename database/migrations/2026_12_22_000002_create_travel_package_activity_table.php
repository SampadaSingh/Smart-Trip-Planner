<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Which packages a traveller opened or saved; used only to rank package recommendations. */
    public function up(): void
    {
        Schema::create('travel_package_activity', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('travel_package_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('view_count')->default(0);
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('saved_at')->nullable();
            $table->unique(['user_id', 'travel_package_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_package_activity');
    }
};
