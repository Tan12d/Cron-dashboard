<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\Run;
use App\Models\Schedule;
use App\Models\Script;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $user = User::factory()->create(['name' => 'Test User', 'email' => 'test@example.com']);

        $agents = Agent::factory()->count(2)->for($user)->create();

        $scripts = collect([
            ['Nightly backup', 'backup.sh', $agents[0]],
            ['Disk cleanup', 'cleanup.sh', $agents[0]],
            ['Report export', 'reports.sh', $agents[1]],
        ])->map(fn ($s) => Script::factory()->for($s[2])->create([
            'name' => $s[0],
            'script_key'=> $s[1],
        ]));

        $scripts->each(fn ($s) => Schedule::factory()->for($s)->create());

        $statuses = ['pending', 'running', 'success', 'failed', 'timeout', 'missed'];

        foreach (range(0, 19) as $i) {
            Run::factory()->for($scripts[$i % 3])->create([
                'status' => $statuses[$i % 6]
            ]);
        }
    }
}
