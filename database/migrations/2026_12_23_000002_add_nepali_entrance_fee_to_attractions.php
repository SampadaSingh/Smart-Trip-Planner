<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Entrance fees were recorded as the foreigner ticket. The Nepali ticket is stored beside it, in the same
 * currency. Rows already in the database take the Nepali price their own source note states.
 */
return new class extends Migration
{
    /** Exact words of a seeded source note => the Nepali adult ticket it states. */
    private const STATED = [
        'NPR 150 per Nepali visitor' => 150,
        'Indian and Nepali nationals free' => 0,
        'NPR 100 for SAARC nationals, free for Nepalis' => 0,
        'NPR 50 for SAARC nationals, free for Nepalis' => 0,
        'NPR 500 BIMSTEC, free for Nepalis' => 0,
        'NPR 200 Nepali, NPR 50 Nepali student' => 200,
        'NPR 25 Nepali, NPR 10 Nepali students' => 25,
        'Nepali free in square' => 0,
        'NPR 30 Nepali, NPR 15 student card' => 30,
        'NPR 250 Nepali adult' => 250,
        'Nepali & under 10 free' => 0,
        'NPR 100 SAARC, Nepali free' => 0,
        'NPR 10 Nepali (under 10 free)' => 10,
    ];

    /**
     * Imported places that carry no fee yet: slug => [standard, Nepali (null when not stated), source note].
     * Copied from the verified catalog seeder; a fee that is already recorded is never replaced.
     */
    private const UNPRICED = [
        'boudhanath' => [400, 0, 'Nepal Tourism Board heritage fee schedule: NPR 400 for foreign and Chinese nationals, NPR 100 for SAARC nationals, free for Nepalis and children under 10. https://ntb.gov.np/en/plan-your-trip/before-you-come/heritage-site-entry-fees'],
        'swayambhunath' => [200, 0, 'Nepal Tourism Board heritage fee schedule: NPR 200 for foreign and Chinese nationals, NPR 50 for SAARC nationals, free for Nepalis and children under 10. https://ntb.gov.np/en/plan-your-trip/before-you-come/heritage-site-entry-fees'],
        'narayanhiti-palace' => [1000, 200, 'Narayanhiti Palace Museum official rates: NPR 1,000 non-SAARC foreign visitors, NPR 500 SAARC/Chinese, NPR 200 Nepali, NPR 50 Nepali student, free under age 9 and seniors. https://www.narayanhitipalacemuseum.com/about/museum-information/'],
        'patan-museum' => [1000, 30, 'Patan Museum / NTB official fees: NPR 1,000 non-SAARC foreigners, NPR 500 SAARC/Chinese/BIMSTEC, NPR 30 Nepali, NPR 15 student card. https://www.patanmuseum.gov.np/content/35/2020/81731799/'],
        'bhaktapur-durbar-square' => [2000, 0, 'Bhaktapur Municipality adjusted non-SAARC entry fee to NPR 2,000 (USD 15) effective 17 July 2025; SAARC & Chinese NPR 500; Nepali & under 10 free. (NTB legacy table still displays NPR 1,800.) Official counter closing hours require confirmation.'],
        'changu-narayan-temple' => [300, 0, 'NTB heritage fee table: NPR 300 foreign/Chinese nationals, NPR 100 SAARC, Nepali free. Official opening hours remain unconfirmed on municipal website.'],
        'davis-falls' => [30, null, 'Pokhara Tourism official destination page lists ticket as NPR 30. https://tourism.pokharamun.gov.np/destinations/3'],
    ];

    public function up(): void
    {
        Schema::table('attractions', fn (Blueprint $table) => $table->decimal('nepali_entrance_fee', 10, 2)->nullable()->after('entrance_fee'));

        // Partial upgrade schemas may not have the fee description columns yet.
        if (! Schema::hasColumns('attractions', ['fee_basis', 'fee_source_notes'])) {
            return;
        }

        foreach (self::STATED as $words => $fee) {
            DB::table('attractions')->where('fee_currency', 'NPR')->whereNull('nepali_entrance_fee')
                ->where('fee_source_notes', 'like', '%'.$words.'%')->update(['nepali_entrance_fee' => $fee]);
        }
        foreach (self::UNPRICED as $slug => [$standard, $nepali, $note]) {
            DB::table('attractions')->where('slug', $slug)->whereNull('entrance_fee')->update([
                'entrance_fee' => $standard, 'nepali_entrance_fee' => $nepali, 'fee_currency' => 'NPR',
                'fee_basis' => 'per_person', 'fee_source_notes' => $note,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('attractions', fn (Blueprint $table) => $table->dropColumn('nepali_entrance_fee'));
    }
};
