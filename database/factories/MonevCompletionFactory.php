<?php

namespace Database\Factories;

use App\Models\MonevCompletion;
use App\Models\MonevReportAttempt;
use App\Models\MonevVerification;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MonevCompletion> */
class MonevCompletionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'monev_verification_id' => MonevVerification::factory(),
            'id' => fn (array $attributes): int => MonevReportAttempt::findOrFail($attributes['monev_verification_id'])->monev_obligation_id,
            'completed_at' => now(),
        ];
    }
}
