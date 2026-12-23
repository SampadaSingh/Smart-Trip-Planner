<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nepali travellers pay a different rate from the foreigner price a package is imported with. The local
 * price is kept apart from travel_packages, so a re-import never overwrites it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('nationality', 10)->nullable()); // nepali | foreigner

        Schema::create('travel_package_local_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('travel_package_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('min_npr');
            $table->unsignedInteger('max_npr')->nullable();
            $table->string('source_name', 180);
            $table->string('source_url', 500)->nullable();
            $table->date('checked_on');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_package_local_prices');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('nationality'));
    }
};
