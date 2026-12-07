<?php

namespace Database\Factories;

use App\Models\MonevObligation;
use App\Models\MonevReportAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MonevReportAttempt> */
class MonevReportAttemptFactory extends Factory
{
    public function definition(): array
    {
        return [
            'monev_obligation_id' => MonevObligation::factory(),
            'attempt_number' => 1,
            'submitted_by' => User::factory(),
            'submitted_at' => now(),
            'activity_on' => '2026-01-01',
            'outcome' => 'no_changes',
        ];
    }
}
