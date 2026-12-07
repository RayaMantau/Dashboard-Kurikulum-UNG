<?php

namespace Database\Factories;

use App\Enums\MonevObligationType;
use App\Models\MonevCycle;
use App\Models\MonevObligation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MonevObligation> */
class MonevObligationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'monev_cycle_id' => MonevCycle::factory(),
            'type' => MonevObligationType::MINOR,
            'due_on' => fn (array $attributes): string => MonevCycle::findOrFail($attributes['monev_cycle_id'])
                ->anchor_on->addYearsNoOverflow($attributes['type']->yearsAfterAnchor())->toDateString(),
        ];
    }
}
