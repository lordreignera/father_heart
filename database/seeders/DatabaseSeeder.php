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
        $this->call(RoleSeeder::class);
        $this->call(UgandaLocationsSeeder::class);
        $this->call(TherapyDisabilityOptionsSeeder::class);
        $this->call(TherapyMusicOptionsSeeder::class);

        // Seed interactively when run from Artisan, or use credentials supplied in .env.
        // Programmatic non-interactive runs without credentials only seed application data.
        if (filled(config('admin.email')) || filled(config('admin.password')) || $this->command) {
            $this->call(SuperAdminSeeder::class);
        }
    }
}
