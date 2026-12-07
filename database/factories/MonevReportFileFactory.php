<?php

namespace Database\Factories;

use App\Models\MonevReportAttempt;
use App\Models\MonevReportFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MonevReportFile> */
class MonevReportFileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'monev_report_attempt_id' => MonevReportAttempt::factory(),
            'position' => 0,
            'original_name' => 'laporan.pdf',
            'path' => fn (array $attributes): string => 'monev-reports/'.MonevReportAttempt::findOrFail($attributes['monev_report_attempt_id'])->monev_obligation_id.'/'.fake()->uuid().'/'.$attributes['position'].'.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 100,
        ];
    }
}
