<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('Cinema demo data was skipped in production.');

            return;
        }

        if (app()->environment('local')) {
            $this->call([
                CinemaRwandaSeeder::class,
                CinemaWorkflowDemoSeeder::class,
            ]);

            return;
        }

        $this->call(CinemaDemoSeeder::class);
    }
}
