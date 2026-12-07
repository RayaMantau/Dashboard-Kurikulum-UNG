<?php

namespace Database\Factories;

use App\Enums\CurriculumStatus;
use App\Models\Course;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Document;
use App\Models\Semester;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Collection;

/**
 * @extends Factory<Curriculum>
 */
class CurriculumFactory extends Factory
{
    protected function store(Collection $results): void
    {
        foreach ($results as $curriculum) {
            if ($curriculum->version_number === null) {
                $curriculum->version_number = 1 + (int) Curriculum::query()
                    ->where('study_program_id', $curriculum->study_program_id)->max('version_number');
            }
            if ($curriculum->legacy_unfinished) {
                $curriculum->legacy_unfinished = in_array($curriculum->status, CurriculumStatus::unfinished(), true)
                    && Curriculum::query()->where('study_program_id', $curriculum->study_program_id)->where('unfinished_slot', 1)->exists();
            }
            parent::store(collect([$curriculum]));
        }
    }

    public function legacyUnfinished(): static
    {
        return $this->state(['legacy_unfinished' => true]);
    }

    public function withRatification(): static
    {
        return $this->state(['ratified_at' => '2026-01-01', 'external_document_url' => 'https://example.test/kurikulum.pdf'])
            ->has(Document::factory()->state(['document_type' => Document::RATIFICATION_DECREE]), 'documents');
    }

    public function readyForReview(): static
    {
        return $this->withRatification()->state(['total_semesters' => 1])
            ->afterCreating(function (Curriculum $curriculum): void {
                $semester = Semester::factory()->create(['curriculum_id' => $curriculum->id, 'semester_number' => 1]);
                CurriculumCourse::factory()->create([
                    'curriculum_id' => $curriculum->id, 'semester_id' => $semester->id,
                    'course_id' => Course::factory()->create(['study_program_id' => $curriculum->study_program_id])->id,
                ]);
                Document::factory()->create(['curriculum_id' => $curriculum->id]);
            });
    }

    public function definition(): array
    {
        return [
            'study_program_id' => StudyProgram::factory(),
            'name' => 'Kurikulum '.$this->faker->year(),
            'year' => $this->faker->numberBetween(2020, 2026),
            'effective_year' => $this->faker->numberBetween(2020, 2026),
            'total_sks' => 144,
            'total_semesters' => 8,
            'description' => fake()->sentence(),
            'status' => CurriculumStatus::DRAFT,
            'created_by' => User::factory(),
            'updated_by' => null,
        ];
    }
}
