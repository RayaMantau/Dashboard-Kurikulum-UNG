<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\RpsDocument;
use App\Models\Semester;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** @extends Factory<RpsDocument> */
class RpsDocumentFactory extends Factory
{
    public const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    public function definition(): array
    {
        return [
            'curriculum_course_id' => function (): int {
                $curriculum = Curriculum::factory()->create();

                return CurriculumCourse::factory()->create([
                    'curriculum_id' => $curriculum->id,
                    'semester_id' => Semester::factory()->for($curriculum),
                    'course_id' => Course::factory()->for($curriculum->studyProgram),
                ])->id;
            },
            'file_path' => fn (array $attributes): string => 'rps/'.$attributes['curriculum_course_id'].'/'.Str::uuid().'.pdf',
            'file_name' => 'rps-sintetis.pdf',
            'file_type' => 'application/pdf',
            'file_size' => strlen(self::PDF),
        ];
    }

    public function withPdf(): static
    {
        return $this->afterCreating(function (RpsDocument $document): void {
            Storage::disk('documents')->put($document->file_path, self::PDF, 'private');
        });
    }
}
