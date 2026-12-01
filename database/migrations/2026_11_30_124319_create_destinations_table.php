
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('destinations', function (Blueprint $table) {
            $table->id();

            // Hierarchical destination structure
            $table->foreignId('parent_id')
                ->nullable()
                ->constrained('destinations')
                ->nullOnDelete();

            $table->string('name', 150);
            $table->string('slug', 180)->unique();

            // Country, province, district, city, town, village, area
            $table->string('destination_type', 30);

            $table->char('country_code', 2)->default('NP');
            $table->string('province', 100)->nullable();
            $table->string('district', 100)->nullable();

            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            $table->string('verification_source', 255)->nullable();
            $table->timestamp('verified_at')->nullable();

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->index(['destination_type', 'is_active']);
            $table->index(['province', 'district']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('destinations');
    }
};
