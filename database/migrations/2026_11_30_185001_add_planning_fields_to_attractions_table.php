<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attractions', function (Blueprint $table) {
            $table->foreignId('category_id')
                ->nullable()
                ->after('destination_id')
                ->constrained('attraction_categories')
                ->nullOnDelete();
            $table->decimal('quality_score', 5, 2)->nullable();
            $table->decimal('popularity_score', 5, 2)->nullable();
            $table->text('accessibility_notes')->nullable();
            $table->text('seasonal_notes')->nullable();
            $table->string('image_path')->nullable();
            $table->string('source_name', 180)->nullable();
            $table->date('last_verified_at')->nullable();
            $table->index(['category_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('attractions', function (Blueprint $table) {
            $table->dropIndex(['category_id', 'is_active']);
            $table->dropConstrainedForeignId('category_id');
            $table->dropColumn([
                'quality_score',
                'popularity_score',
                'accessibility_notes',
                'seasonal_notes',
                'image_path',
                'source_name',
                'last_verified_at',
            ]);
        });
    }
};
