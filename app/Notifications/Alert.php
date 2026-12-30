<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** One alert, sent through one channel ('mail' or 'slack'). Sent synchronously: there is no queue worker. */
class Alert extends Notification
{
    /** @param  list<string>  $lines */
    public function __construct(
        public string $subject,
        public array $lines,
        public string $channel = 'mail',
        public ?string $url = null,
    ) {}

    public function via(object $notifiable): array
    {
        return [$this->channel === 'slack' ? SlackWebhookChannel::class : 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject);
        foreach ($this->lines as $line) {
            $mail->line($line); // escaped by the mail template; script output is untrusted
        }

        return $this->url ? $mail->action('Open in dashboard', $this->url) : $mail;
    }
}
