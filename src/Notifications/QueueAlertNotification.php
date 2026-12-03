<?php

namespace UptdPelita\QueueMonitor\Notifications;

use UptdPelita\QueueMonitor\Events\QueueAlertTriggered;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QueueAlertNotification extends Notification
{
    /**
     * @param  list<QueueAlertTriggered>  $alerts
     */
    public function __construct(public array $alerts) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->error()
            ->subject('['.config('app.name').'] Queue alert: '.count($this->alerts).' issue(s)')
            ->greeting('Queue alert');

        foreach ($this->alerts as $alert) {
            $message->line($alert->message);
        }

        return $message->action('Open queue monitor', route('queue-monitor.dashboard'));
    }
}
