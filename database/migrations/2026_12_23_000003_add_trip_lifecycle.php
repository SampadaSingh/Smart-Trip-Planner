<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->text('description')->nullable();
            $table->timestamp('archived_at')->nullable();
        });

        // "Archive" used to soft delete. Those trips are archived, not deleted.
        DB::table('trips')->whereNotNull('deleted_at')->update(['archived_at' => DB::raw('deleted_at'), 'deleted_at' => null]);

        // Every trip was saved as a draft. Ones with somewhere to go are real plans; their dates decide the rest.
        $listed = Schema::hasTable('trip_destinations');
        DB::table('trips')->where('status', 'draft')->where(fn ($query) => $query->whereNotNull('destination_id')
            ->orWhereNotNull('trekking_route_id')
            ->when($listed, fn ($query) => $query->orWhereExists(fn ($q) => $q->from('trip_destinations')->whereColumn('trip_destinations.trip_id', 'trips.id'))))
            ->update(['status' => 'planned']);
    }

    public function down(): void
    {
        DB::table('trips')->whereNotNull('archived_at')->whereNull('deleted_at')->update(['deleted_at' => DB::raw('archived_at')]);
        DB::table('trips')->whereIn('status', ['planned', 'completed'])->update(['status' => 'draft']);

        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['description', 'archived_at']);
        });
    }
};
