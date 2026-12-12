<?php

namespace Database\Factories;

use App\Models\MisCase;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MisCase>
 */
class MisCaseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'case_type' => fake()->randomElement(['eot', 'ipc', 'vo']),
            'noting_no' => fake()->bothify('NOT-####/??'),
            'concerned_wing' => fake()->randomElement(['Consultant', 'TM/DM', 'QS', 'Engineer', 'CID', 'PD', 'CFO']),
            'source' => 'manual',
            'status' => 'pending',
            'remarks' => null,
        ];
    }
}
