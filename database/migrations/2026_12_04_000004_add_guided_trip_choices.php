<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->string('traveler_type', 20)->nullable();
            $table->foreignId('primary_transport_mode_id')->nullable()->constrained('transport_modes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropConstrainedForeignId('primary_transport_mode_id');
            $table->dropColumn('traveler_type');
        });
    }
};
