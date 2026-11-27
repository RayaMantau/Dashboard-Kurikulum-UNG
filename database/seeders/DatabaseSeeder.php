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
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Seeder demo hanya boleh dijalankan pada lingkungan local atau testing.');
        }

        $this->call([
            DashboardKurikulumSeeder::class,
        ]);
    }
}
