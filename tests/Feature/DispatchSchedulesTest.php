<?php

namespace Tests\Feature;

use App\Console\Commands\DispatchSchedules;
use App\Models\Run;
use App\Models\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DispatchSchedulesTest extends TestCase
{
    use RefreshDatabase;

    private function scheduleDueAt(string $utc, array $attrs = []): Schedule
    {
        $schedule = Schedule::factory()->create($attrs + ['cron_expression' => '0 2 * * *', 'timezone' => 'UTC']);
        $schedule->forceFill(['next_run_at' => Carbon::parse($utc, 'UTC')])->save();

        return $schedule;
    }

    public function test_due_schedule_creates_pending_run_and_advances(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 02:00:30', 'UTC'));
        $schedule = $this->scheduleDueAt('2027-01-10 02:00:00');

        $this->artisan('schedules:dispatch')->assertSuccessful();

        $run = Run::sole();
        $this->assertSame('pending', $run->fresh()->status);
        $this->assertSame($schedule->id, $run->schedule_id);
        $this->assertSame($schedule->script_id, $run->script_id);
        $this->assertSame('2027-01-10 02:00:00', $run->scheduled_for->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-11 02:00:00', $schedule->fresh()->next_run_at->format('Y-m-d H:i:s'));
    }

    public function test_schedule_not_yet_due_is_left_alone(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 01:59:00', 'UTC'));
        $schedule = $this->scheduleDueAt('2027-01-10 02:00:00');

        $this->artisan('schedules:dispatch')->assertSuccessful();

        $this->assertSame(0, Run::count());
        $this->assertSame('2027-01-10 02:00:00', $schedule->fresh()->next_run_at->format('Y-m-d H:i:s'));
    }

    public function test_running_dispatch_twice_adds_one_run(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 02:00:30', 'UTC'));
        $this->scheduleDueAt('2027-01-10 02:00:00');

        $this->artisan('schedules:dispatch');
        $this->artisan('schedules:dispatch');

        $this->assertSame(1, Run::count());
    }

    public function test_two_dispatchers_holding_the_same_schedule_add_one_run(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 02:00:30', 'UTC'));
        $schedule = $this->scheduleDueAt('2027-01-10 02:00:00');
        $copyA = Schedule::find($schedule->id);
        $copyB = Schedule::find($schedule->id); // both loaded before either dispatched
        $command = app(DispatchSchedules::class);

        $this->assertTrue($command->dispatchOne($copyA, now()));
        $this->assertFalse($command->dispatchOne($copyB, now()));
        $this->assertSame(1, Run::count());
    }

    public function test_existing_run_for_the_slot_is_not_duplicated(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 02:00:30', 'UTC'));
        $schedule = $this->scheduleDueAt('2027-01-10 02:00:00');
        Run::factory()->create(['script_id' => $schedule->script_id, 'schedule_id' => $schedule->id,
            'scheduled_for' => Carbon::parse('2027-01-10 02:00:00', 'UTC')]);

        $this->artisan('schedules:dispatch')->assertSuccessful();

        $this->assertSame(1, Run::count());
        $this->assertSame('2027-01-11 02:00:00', $schedule->fresh()->next_run_at->format('Y-m-d H:i:s'));
    }

    public function test_disabled_schedule_is_skipped(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 02:00:30', 'UTC'));
        $this->scheduleDueAt('2027-01-10 02:00:00', ['enabled' => false]);

        $this->artisan('schedules:dispatch');

        $this->assertSame(0, Run::count());
    }

    public function test_next_run_respects_the_schedule_timezone(): void
    {
        // 02:00 in Kolkata is 20:30 UTC the day before
        $this->travelTo(Carbon::parse('2027-01-09 20:30:10', 'UTC'));
        $schedule = $this->scheduleDueAt('2027-01-09 20:30:00', ['timezone' => 'Asia/Kolkata']);

        $this->artisan('schedules:dispatch');

        $this->assertSame('2027-01-10 20:30:00', $schedule->fresh()->next_run_at->format('Y-m-d H:i:s'));
    }

    public function test_downtime_gives_one_catch_up_run_not_hundreds(): void
    {
        // every-minute schedule, dispatcher was down for 3 hours
        $this->travelTo(Carbon::parse('2027-01-10 05:00:20', 'UTC'));
        $schedule = $this->scheduleDueAt('2027-01-10 02:00:00', ['cron_expression' => '* * * * *']);

        $this->artisan('schedules:dispatch');

        $this->assertSame(1, Run::count());
        $this->assertSame('2027-01-10 05:01:00', $schedule->fresh()->next_run_at->format('Y-m-d H:i:s'));
    }

    public function test_dst_fall_back_dispatches_a_daily_job_once(): void
    {
        $this->travelTo(Carbon::parse('2027-11-07 05:30:10', 'UTC')); // 01:30 EDT, first of two 01:30s
        $schedule = $this->scheduleDueAt('2027-11-07 05:30:00', ['cron_expression' => '30 1 * * *', 'timezone' => 'America/New_York']);

        $this->artisan('schedules:dispatch');
        $this->travelTo(Carbon::parse('2027-11-07 06:30:10', 'UTC')); // 01:30 EST, the repeat
        $this->artisan('schedules:dispatch');

        $this->assertSame(1, Run::count());
        $this->assertSame('2027-11-08 06:30:00', $schedule->fresh()->next_run_at->format('Y-m-d H:i:s'));
    }
}
