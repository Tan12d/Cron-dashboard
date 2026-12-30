<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class SchedulerRegistrationTest extends TestCase
{
    public function test_dispatch_expire_and_agent_check_run_every_minute(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->mapWithKeys(fn ($e) => [trim(str($e->command)->after('artisan')->replace(["'", '"'], '')) => $e]);

        foreach (['schedules:dispatch', 'runs:expire', 'agents:check'] as $command) {
            $this->assertTrue($events->has($command), "$command is not scheduled");
            $this->assertSame('* * * * *', $events[$command]->expression);
            $this->assertTrue($events[$command]->withoutOverlapping);
        }

        $this->assertTrue($events->has('model:prune'), 'model:prune is not scheduled');
        $this->assertSame('0 0 * * *', $events['model:prune']->expression);
    }
}
