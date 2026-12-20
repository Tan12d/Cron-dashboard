<?php

namespace Database\Factories;

use App\Models\Agent;
use App\Models\Script;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Script>
 */
class ScriptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'agent_id' => Agent::factory(),
            'name' => fake()->words(2, true),
            'script_key' => fake()->unique()->lexify('????').'.sh',
            'timeout' => 300,
        ];
    }
}
