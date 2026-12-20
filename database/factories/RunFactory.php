<?php

namespace Database\Factories;

use App\Models\Run;
use App\Models\Script;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Run>
 */
class RunFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = fake()->dateTimeBetween('-7 days');

        return [
            'script_id' => Script::factory(),
            'status' => 'success',
            'started_at' => $start,
            'finished_at' => (clone $start)->modify('+5 seconds'),
            'duration_ms' => 5000,
            'exit_code' => 0,
            'stdout' => fake()->sentence(),
        ];
    }
}
