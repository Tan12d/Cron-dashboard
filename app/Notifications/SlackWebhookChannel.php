<?php

namespace App\Notifications;

use Illuminate\Support\Facades\Http;

/** Posts an Alert to the Slack incoming webhook in SLACK_ALERT_WEBHOOK_URL. Wired up on Day 31. */
class SlackWebhookChannel
{
    public function send(object $notifiable, Alert $alert): void
    {
    }
}
