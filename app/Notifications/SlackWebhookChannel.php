<?php

namespace App\Notifications;

use Illuminate\Support\Facades\Http;

/** Posts an Alert to the Slack incoming webhook in SLACK_ALERT_WEBHOOK_URL. No Slack package needed. */
class SlackWebhookChannel
{
    public function send(object $notifiable, Alert $alert): void
    {
        $url = config('services.slack.alert_webhook_url');
        if (! $url) {
            throw new \RuntimeException('Slack alert skipped: SLACK_ALERT_WEBHOOK_URL is not set.'); // reported, not fatal
        }

        Http::timeout(5)->post($url, ['text' => self::text($alert)])->throw();
    }

    public static function text(Alert $alert): string
    {
        // Slack treats < > & as markup (<!channel> pings everyone); script output must not.
        $esc = fn (string $s) => str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $s);

        $text = '*'.$esc($alert->subject)."*\n".implode("\n", array_map($esc, $alert->lines));

        return $alert->url ? $text."\n<{$alert->url}|Open in dashboard>" : $text;
    }
}
