<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attractions', function (Blueprint $table) {
            $table->char('fee_currency', 3)->nullable()->default(null)->change();
        });
        DB::table('attractions')
            ->where('source_provider', 'wikidata')
            ->whereNull('entrance_fee')
            ->update(['fee_currency' => null]);
    }

    public function down(): void
    {
        if (DB::table('attractions')->whereNull('fee_currency')->exists()) {
            throw new RuntimeException('Cannot restore a required fee currency while unpriced attractions exist.');
        }
        Schema::table('attractions', function (Blueprint $table) {
            $table->char('fee_currency', 3)->default('NPR')->nullable(false)->change();
        });
    }
};
