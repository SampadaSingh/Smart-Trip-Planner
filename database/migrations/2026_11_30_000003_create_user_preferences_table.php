<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 30)->nullable();
            $table->char('preferred_currency', 3)->default('NPR');
        });

        Schema::create('user_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('default_travel_pace', ['relaxed', 'balanced', 'packed'])->default('balanced');
            $table->char('default_currency', 3)->default('NPR');
            $table->enum('indoor_outdoor_preference', ['indoor', 'outdoor', 'mixed'])->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_preferences');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'preferred_currency']);
        });
    }
};
