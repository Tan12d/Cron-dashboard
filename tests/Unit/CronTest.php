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

    public function test_fall_back_runs_a_fixed_time_job_once(): void
    {
        // 01:30 happens twice in New York on 7 Nov 2027: 05:30Z (EDT) and 06:30Z (EST)
        $first = CarbonImmutable::parse('2027-11-07 05:30:00', 'UTC');

        $next = Cron::nextAfter('30 1 * * *', 'America/New_York', $first, $first);

        $this->assertSame('2027-11-08 06:30:00', $next->toDateTimeString());
    }

    public function test_spring_forward_runs_the_missing_time_once(): void
    {
        // 02:30 doesn't exist in New York on 14 Mar 2027; the job fires at 03:30 EDT (07:30Z)
        $from = CarbonImmutable::parse('2027-03-13 12:00:00', 'UTC');

        $next = Cron::nextAfter('30 2 * * *', 'America/New_York', $from, CarbonImmutable::parse('2027-03-13 07:30:00', 'UTC'));

        $this->assertSame('2027-03-14 07:30:00', $next->toDateTimeString());
    }

    public function test_normal_days_are_untouched(): void
    {
        $slot = CarbonImmutable::parse('2027-01-10 20:30:00', 'UTC');

        $this->assertSame('2027-01-11 20:30:00', Cron::nextAfter('0 2 * * *', 'Asia/Kolkata', $slot, $slot)->toDateTimeString());
        $this->assertSame('2027-01-10 20:45:00', Cron::nextAfter('*/15 * * * *', 'UTC', $slot, $slot)->toDateTimeString());
    }
}
