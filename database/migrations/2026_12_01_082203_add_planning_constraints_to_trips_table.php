<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // SQLite is retained only for the existing portable feature tests.
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        $connection = DB::connection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Planning constraints require MySQL or MariaDB.');
        }

        $minimumVersion = $connection->isMaria() ? '10.2.1' : '8.0.16';

        if (version_compare($connection->getServerVersion(), $minimumVersion, '<')) {
            throw new RuntimeException('The database version does not enforce the required CHECK constraints.');
        }

        // A single ALTER is atomic on the supported MySQL target. Explicit
        // IS NOT NULL guards prevent SQL UNKNOWN from accepting half a pair.
        DB::statement('ALTER TABLE trips
            ADD CONSTRAINT trips_start_coordinates_check CHECK (
                (start_latitude IS NULL AND start_longitude IS NULL) OR
                (start_latitude IS NOT NULL AND start_longitude IS NOT NULL
                    AND start_latitude BETWEEN -90 AND 90
                    AND start_longitude BETWEEN -180 AND 180)
            ),
            ADD CONSTRAINT trips_end_coordinates_check CHECK (
                (end_latitude IS NULL AND end_longitude IS NULL) OR
                (end_latitude IS NOT NULL AND end_longitude IS NOT NULL
                    AND end_latitude BETWEEN -90 AND 90
                    AND end_longitude BETWEEN -180 AND 180)
            ),
            ADD CONSTRAINT trips_date_order_check CHECK (end_date >= start_date),
            ADD CONSTRAINT trips_input_revision_check CHECK (input_revision >= 1)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $connection = DB::connection();

        if ($connection->getDriverName() === 'sqlite') {
            return;
        }

        $drop = $connection->isMaria() ? 'DROP CONSTRAINT' : 'DROP CHECK';

        DB::statement("ALTER TABLE trips
            {$drop} trips_start_coordinates_check,
            {$drop} trips_end_coordinates_check,
            {$drop} trips_date_order_check,
            {$drop} trips_input_revision_check");
    }
};
