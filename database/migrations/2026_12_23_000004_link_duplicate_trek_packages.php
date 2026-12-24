<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Pairs packages with the mapped route of the same walk, so each shows once. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (config('trek_route_links', []) as $externalId => $slug) {
            $route = DB::table('trekking_routes')->where('slug', $slug)->where('source_type', 'curated')->value('id');
            if ($route !== null) {
                DB::table('travel_packages')->where('external_id', $externalId)->whereNull('linked_route_id')->update(['linked_route_id' => $route]);
            }
        }
    }

    public function down(): void
    {
        DB::table('travel_packages')->whereIn('external_id', array_keys(config('trek_route_links', [])))->update(['linked_route_id' => null]);
    }
};
