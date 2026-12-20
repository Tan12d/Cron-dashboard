<?php

namespace Database\Factories;

use App\Models\Schedule;
use App\Models\Script;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Schedule>
 */
class ScheduleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'script_id' => Script::factory(),
            'cron_expression' => '0 2 * * *',
            'timezone' => 'Asia/Kolkata',
            'enabled' => true,
        ];
    }
}
