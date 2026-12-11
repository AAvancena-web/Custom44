<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Users are not seeded: create the first admin with `php artisan monitor:admin`. */
    public function run(): void
    {
        $this->call(SiteSeeder::class);
    }
}
