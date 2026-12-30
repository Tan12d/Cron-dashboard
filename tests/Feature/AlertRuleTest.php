<?php

namespace Tests\Feature;

use App\Models\AlertRule;
use App\Models\Script;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlertRuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_rule_is_saved_for_own_script(): void
    {
        $script = Script::factory()->create();

        $this->actingAs($script->agent->user)
            ->post('/alert-rules', ['script_id' => $script->id, 'channel' => 'mail', 'on_fail' => '1'])
            ->assertRedirect('/alert-rules');

        $rule = AlertRule::sole();
        $this->assertSame($script->id, $rule->script_id);
        $this->assertTrue($rule->on_fail);
        $this->assertFalse($rule->on_missed); // unchecked box
    }

    public function test_cannot_attach_rule_to_another_users_script(): void
    {
        $other = Script::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post('/alert-rules', ['script_id' => $other->id, 'channel' => 'mail'])
            ->assertSessionHasErrors('script_id');
    }

    public function test_one_rule_per_script_and_channel_and_channel_is_checked(): void
    {
        $script = Script::factory()->create();
        AlertRule::create(['script_id' => $script->id, 'channel' => 'mail']);
        $user = $script->agent->user;

        $this->actingAs($user)->post('/alert-rules', ['script_id' => $script->id, 'channel' => 'mail'])
            ->assertSessionHasErrors('channel');
        $this->actingAs($user)->post('/alert-rules', ['script_id' => $script->id, 'channel' => 'sms'])
            ->assertSessionHasErrors('channel');
        $this->actingAs($user)->post('/alert-rules', ['script_id' => $script->id, 'channel' => 'slack'])
            ->assertSessionHasNoErrors();
    }

    public function test_others_cannot_see_edit_or_delete_a_rule(): void
    {
        $rule = AlertRule::create(['script_id' => Script::factory()->create()->id, 'channel' => 'mail']);
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get('/alert-rules')->assertOk()->assertDontSee($rule->script->name);
        $this->actingAs($stranger)->get("/alert-rules/{$rule->id}/edit")->assertForbidden();
        $this->actingAs($stranger)->delete("/alert-rules/{$rule->id}")->assertForbidden();
        $this->assertModelExists($rule);
    }

    public function test_owner_can_update_and_delete(): void
    {
        $rule = AlertRule::create(['script_id' => Script::factory()->create()->id, 'channel' => 'mail', 'on_fail' => true]);
        $user = $rule->script->agent->user;

        $this->actingAs($user)->get('/alert-rules')->assertSee($rule->script->name);
        $this->actingAs($user)->get('/alert-rules/create')->assertOk()->assertSee($rule->script->name);
        $this->actingAs($user)->get("/alert-rules/{$rule->id}/edit")->assertOk()->assertSee('Missed run');
        $this->actingAs($user)->put("/alert-rules/{$rule->id}", ['script_id' => $rule->script_id, 'channel' => 'mail', 'on_missed' => '1'])
            ->assertRedirect('/alert-rules');
        $this->assertFalse($rule->fresh()->on_fail);
        $this->assertTrue($rule->fresh()->on_missed);

        $this->actingAs($user)->delete("/alert-rules/{$rule->id}")->assertRedirect('/alert-rules');
        $this->assertModelMissing($rule);
    }
}
