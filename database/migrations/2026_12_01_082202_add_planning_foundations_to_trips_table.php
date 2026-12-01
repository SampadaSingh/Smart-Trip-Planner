<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->string('timezone', 64)->default('Asia/Kathmandu');
            $table->unsignedInteger('input_revision')->default(1);
            $table->enum('route_type', ['open', 'return_to_start'])->default('open');
            $table->string('end_location_text', 180)->nullable();
            $table->decimal('start_latitude', 10, 7)->nullable();
            $table->decimal('start_longitude', 10, 7)->nullable();
            $table->decimal('end_latitude', 10, 7)->nullable();
            $table->decimal('end_longitude', 10, 7)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn([
                'timezone', 'input_revision', 'route_type', 'end_location_text',
                'start_latitude', 'start_longitude', 'end_latitude', 'end_longitude',
            ]);
        });
    }
};
