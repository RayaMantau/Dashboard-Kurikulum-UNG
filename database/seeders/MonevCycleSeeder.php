<?php

namespace Database\Seeders;

use App\Enums\CurriculumStatus;
use App\Models\Curriculum;
use App\Services\Curriculum\MonevCycleService;
use Illuminate\Database\Seeder;
use RuntimeException;

class MonevCycleSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new RuntimeException('Seeder siklus Monev memerlukan SQLite in-memory pada lingkungan testing.');
        }

        $curriculum = Curriculum::factory()->withRatification()->create(['status' => CurriculumStatus::PUBLISHED, 'published_at' => now()]);
        app(MonevCycleService::class)->initialize($curriculum->studyProgram, $curriculum);
    }
}
