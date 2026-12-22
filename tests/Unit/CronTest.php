<?php

namespace Test\Unit;

use App\Support\Cron;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class CronTest extends TestCase
{
    public function test_next_runs_are_utc(): void 
    {
        $from = CarbonImmutable::parse('2026-12-14 10:07:00', 'UTC');

        $this->assertSame('2026-12-14 10:15:00', Cron::nextRuns('*/15 * * * *', 'UTC', $from)[0]->toDateTimeString());
        $this->assertSame('2026-12-14 20:30:00', Cron::nextRuns('0 2 * * *', 'Asia/Kolkata', $from)[0]->toDateTimeString());
        $this->assertCount(3, Cron::nextRuns('0 * * * *', 'UTC', $from, 3));
    }

    public function test_bad_or_impossible_expressions_give_nothing(): void 
    {
        $this->assertSame([], Cron::nextRuns('not cron', 'UTC', now()));
        $this->assertSame([], Cron::nextRuns('0 0 32 2 *', 'UTC', now()));
    }
}