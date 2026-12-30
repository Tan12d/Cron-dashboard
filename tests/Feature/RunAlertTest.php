<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AlertRule;
use App\Models\Run;
use App\Models\Script;
use App\Notifications\Alert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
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

    public function test_failed_run_posts_to_slack(): void
    {
        Notification::swap(new \Illuminate\Notifications\ChannelManager(app())); // real sending, fake HTTP
        Http::fake();
        config(['services.slack.alert_webhook_url' => 'https://hooks.slack.test/abc']);
        AlertRule::create(['script_id' => $this->script->id, 'channel' => 'slack']);

        $this->report('failed', ['stderr' => 'boom <!channel> & more'])->assertNoContent();

        Http::assertSentCount(1);
        Http::assertSent(fn ($req) => $req->url() === 'https://hooks.slack.test/abc'
            && str_contains($req['text'], '*[Cron] Nightly backup failed*')
            && str_contains($req['text'], 'boom &lt;!channel&gt; &amp; more')
            && ! str_contains($req['text'], '<!channel>'));
    }

    public function test_slack_error_does_not_break_the_report(): void
    {
        Notification::swap(new \Illuminate\Notifications\ChannelManager(app())); // real sending, fake HTTP
        Exceptions::fake();
        Http::fake(['*' => Http::response('no_service', 404)]);
        config(['services.slack.alert_webhook_url' => 'https://hooks.slack.test/abc']);
        AlertRule::create(['script_id' => $this->script->id, 'channel' => 'slack']);

        $this->report('failed')->assertNoContent();

        Exceptions::assertReported(\Illuminate\Http\Client\RequestException::class);
    }

    public function test_missing_webhook_url_is_reported_not_fatal(): void
    {
        Notification::swap(new \Illuminate\Notifications\ChannelManager(app())); // real sending, fake HTTP
        Exceptions::fake();
        Http::fake();
        config(['services.slack.alert_webhook_url' => null]);
        AlertRule::create(['script_id' => $this->script->id, 'channel' => 'slack']);

        $this->report('failed')->assertNoContent();

        Http::assertNothingSent();
        Exceptions::assertReported(fn (\RuntimeException $e) => str_contains($e->getMessage(), 'SLACK_ALERT_WEBHOOK_URL'));
    }

    public function test_repeat_failures_alert_once_then_recovery_once(): void
    {
        AlertRule::create(['script_id' => $this->script->id, 'channel' => 'mail']);
        $owner = $this->script->agent->user;

        $this->report('failed');
        $this->report('timeout');
        $this->report('failed');
        Notification::assertSentToTimes($owner, Alert::class, 1);

        $this->report('success');
        $this->report('success');
        Notification::assertSentToTimes($owner, Alert::class, 2);
        Notification::assertSentTo($owner, Alert::class, fn (Alert $a) => $a->subject === '[Cron] Nightly backup recovered');

        $this->report('failed'); // new streak
        Notification::assertSentToTimes($owner, Alert::class, 3);
    }

    public function test_streak_is_judged_per_rule(): void
    {
        // Missed-only rule: an earlier failure it never heard about must not swallow the missed alert.
        AlertRule::create(['script_id' => $this->script->id, 'channel' => 'mail', 'on_fail' => false, 'on_missed' => true]);
        $this->report('failed');
        Notification::assertNothingSent();

        $missed = Run::factory()->create(['script_id' => $this->script->id, 'status' => 'pending', 'started_at' => null, 'finished_at' => null]);
        $missed->forceFill(['created_at' => now()->subHour()])->save();
        $this->artisan('runs:expire');

        Notification::assertSentToTimes($this->script->agent->user, Alert::class, 1);
    }
}
