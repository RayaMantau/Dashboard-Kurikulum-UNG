<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\MonevReportAttempt;
use App\Models\MonevVerification;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MonevVerification> */
class MonevVerificationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'id' => MonevReportAttempt::factory(),
            'verified_by' => User::factory()->state(['role' => UserRole::UNIVERSITY_ADMIN, 'is_active' => true]),
            'decision' => 'verified',
            'decided_at' => now(),
        ];
    }
}
