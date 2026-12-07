<?php

namespace Database\Factories;

use App\Enums\CurriculumStatus;
use App\Models\Curriculum;
use App\Models\MonevCycle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MonevCycle> */
class MonevCycleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'anchor_curriculum_id' => Curriculum::factory()->withRatification()->state(['status' => CurriculumStatus::PUBLISHED, 'published_at' => now()]),
            'study_program_id' => fn (array $attributes): int => Curriculum::findOrFail($attributes['anchor_curriculum_id'])->study_program_id,
            'anchor_on' => '2026-01-01',
        ];
    }
}
