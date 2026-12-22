<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(DestinationSeeder::class);
        $this->call(RoadTransportModeSeeder::class);
        $this->call(InterestTagSeeder::class);

        if (app()->environment(['local', 'testing'])) {
            $this->call(DemoUserSeeder::class);
            $this->call(DemoTripSeeder::class);
        }
    }
}
