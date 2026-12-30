<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Notifications\Alert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CheckAgentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->freezeSecond();
    }

    public function test_silent_agent_alerts_once(): void
    {
        $agent = Agent::factory()->create(['name' => 'nas', 'last_seen_at' => now()->subSeconds(301)]);

        $this->artisan('agents:check')->assertSuccessful();
        $this->artisan('agents:check')->assertSuccessful();

        Notification::assertSentToTimes($agent->user, Alert::class, 1);
        Notification::assertSentTo($agent->user, Alert::class, fn (Alert $a, $ch) => $a->subject === '[Cron] Agent nas is silent' && $ch === ['mail']);
        $this->assertNotNull($agent->fresh()->dead_alerted_at);
    }

    public function test_recent_never_seen_and_revoked_agents_are_left_alone(): void
    {
        Agent::factory()->create(['last_seen_at' => now()->subSeconds(60)]);
        Agent::factory()->create(['last_seen_at' => null]);
        Agent::factory()->create(['last_seen_at' => now()->subDay()])->forceFill(['revoked_at' => now()])->save();

        $this->artisan('agents:check');

        Notification::assertNothingSent();
    }

    public function test_agent_coming_back_sends_one_recovery_and_can_alert_again(): void
    {
        $agent = Agent::factory()->create(['name' => 'nas', 'last_seen_at' => now()->subHour()]);
        $this->artisan('agents:check');

        $agent->forceFill(['last_seen_at' => now()->addSecond()])->save(); // heartbeat
        $this->artisan('agents:check');
        $this->artisan('agents:check');

        Notification::assertSentToTimes($agent->user, Alert::class, 2);
        Notification::assertSentTo($agent->user, Alert::class, fn (Alert $a) => $a->subject === '[Cron] Agent nas is back');
        $this->assertNull($agent->fresh()->dead_alerted_at);

        $this->travel(301)->seconds();
        $this->artisan('agents:check');
        Notification::assertSentToTimes($agent->user, Alert::class, 3);
    }

    public function test_slack_too_when_webhook_is_set(): void
    {
        config(['services.slack.alert_webhook_url' => 'https://hooks.slack.test/abc']);
        $agent = Agent::factory()->create(['last_seen_at' => now()->subHour()]);

        $this->artisan('agents:check');

        Notification::assertSentToTimes($agent->user, Alert::class, 2);
        Notification::assertSentTo($agent->user, Alert::class, fn (Alert $a, $ch) => $ch === [\App\Notifications\SlackWebhookChannel::class]);
    }
}
