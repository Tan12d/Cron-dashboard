<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AlertRule;
use App\Models\Run;
use App\Models\Script;
use App\Notifications\Alert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RunAlertTest extends TestCase
{
    use RefreshDatabase;

    private Script $script;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $agent = Agent::factory()->create(['token_hash' => hash('sha256', 'abc')]);
        $this->script = Script::factory()->create(['agent_id' => $agent->id, 'name' => 'Nightly backup']);
    }

    private function report(string $status, array $extra = [])
    {
        $run = Run::factory()->create([
            'script_id' => $this->script->id, 'status' => 'running', 'started_at' => now(),
            'finished_at' => null, 'exit_code' => null, 'stdout' => null, 'stderr' => null,
        ]);

        return $this->withToken('abc')->postJson('/api/agent/runs', ['run_id' => $run->id, 'status' => $status] + $extra);
    }

    public function test_failed_run_sends_one_email_to_the_owner(): void
    {
        AlertRule::create(['script_id' => $this->script->id, 'channel' => 'mail', 'on_fail' => true]);

        $this->report('failed', ['exit_code' => 2, 'stderr' => "line 1\ndisk full"])->assertNoContent();

        $owner = $this->script->agent->user;
        Notification::assertSentToTimes($owner, Alert::class, 1);
        Notification::assertSentTo($owner, Alert::class, function (Alert $alert, array $channels) {
            $mail = $alert->toMail($this->script->agent->user);

            return $channels === ['mail']
                && $mail->subject === '[Cron] Nightly backup failed'
                && str_contains(implode("\n", $mail->introLines), 'exit code 2')
                && str_contains(implode("\n", $mail->introLines), 'disk full');
        });
    }

    public function test_success_sends_nothing(): void
    {
        AlertRule::create(['script_id' => $this->script->id, 'channel' => 'mail']);

        $this->report('success')->assertNoContent();

        Notification::assertNothingSent();
    }

    public function test_no_rule_or_rule_without_on_fail_sends_nothing(): void
    {
        $this->report('failed')->assertNoContent();
        AlertRule::create(['script_id' => $this->script->id, 'channel' => 'mail', 'on_fail' => false]);
        $this->report('timeout')->assertNoContent();

        Notification::assertNothingSent();
    }

    public function test_expired_run_alerts_as_timeout(): void
    {
        AlertRule::create(['script_id' => $this->script->id, 'channel' => 'mail']);
        Run::factory()->create([
            'script_id' => $this->script->id, 'status' => 'running', 'started_at' => now()->subHour(),
            'finished_at' => null, 'exit_code' => null, 'stderr' => null,
        ]);

        $this->artisan('runs:expire')->assertSuccessful();

        Notification::assertSentTo($this->script->agent->user, Alert::class,
            fn (Alert $a) => $a->subject === '[Cron] Nightly backup timeout');
    }

    public function test_broken_mail_does_not_break_the_report(): void
    {
        Exceptions::fake();
        Notification::swap(new class { public function send(...$a) { throw new \RuntimeException('smtp down'); } });
        AlertRule::create(['script_id' => $this->script->id, 'channel' => 'mail']);

        $this->report('failed')->assertNoContent();

        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'smtp down');
    }
}
