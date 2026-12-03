<?php

namespace UptdPelita\QueueMonitor\Services;

use UptdPelita\QueueMonitor\Events\QueueAlertTriggered;
use UptdPelita\QueueMonitor\Notifications\QueueAlertNotification;
use UptdPelita\QueueMonitor\Repositories\FailedJobRepository;
use UptdPelita\QueueMonitor\Repositories\WorkerRepository;
use UptdPelita\QueueMonitor\Support\Format;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Evaluates the alert rules from config('queue-monitor.alerts').
 */
class AlertChecker
{
    public function __construct(
        protected QueueRegistry $registry,
        protected FailedJobRepository $failedJobs,
        protected WorkerRepository $workers,
        protected Format $format,
    ) {}

    /**
     * Alerts whose conditions currently hold, before cooldown filtering.
     *
     * @return list<QueueAlertTriggered>
     */
    public function evaluate(): array
    {
        $config = (array) config('queue-monitor.alerts', []);
        $alerts = [];
        $snapshots = $this->registry->snapshots();
        $onlineWorkers = $this->workers->online();

        foreach ($snapshots as $snapshot) {
            $context = ['connection' => $snapshot->connection, 'queue' => $snapshot->queue];

            if ($snapshot->error !== null) {
                $alerts[] = new QueueAlertTriggered('unreachable', "Queue {$snapshot->key()} cannot be read: {$snapshot->error}", $context);

                continue;
            }

            if (($threshold = $config['pending_threshold'] ?? null) !== null && $snapshot->pending >= (int) $threshold) {
                $alerts[] = new QueueAlertTriggered('pending_threshold', "Queue {$snapshot->key()} has {$snapshot->pending} pending jobs (threshold {$threshold}).", $context + ['pending' => $snapshot->pending]);
            }

            $wait = $snapshot->waitSeconds();

            if (($threshold = $config['wait_seconds_threshold'] ?? null) !== null && $wait !== null && $wait >= (int) $threshold && ! $snapshot->paused) {
                $alerts[] = new QueueAlertTriggered('wait_seconds_threshold', "The oldest job on {$snapshot->key()} has waited {$this->format->seconds($wait)} (threshold {$this->format->seconds((int) $threshold)}).", $context + ['wait_seconds' => $wait]);
            }

            $hasWorker = $onlineWorkers->contains(fn (object $worker) => $worker->connection === $snapshot->connection
                && in_array($snapshot->queue, array_map('trim', explode(',', (string) $worker->queue)), true));

            if (($config['no_workers'] ?? false) && $snapshot->pending > 0 && ! $snapshot->paused && ! $hasWorker) {
                $alerts[] = new QueueAlertTriggered('no_workers', "Queue {$snapshot->key()} has {$snapshot->pending} pending jobs but no online worker.", $context);
            }
        }

        if (($threshold = $config['failed_threshold'] ?? null) !== null) {
            $minutes = max(1, (int) ($config['failed_window_minutes'] ?? 5));
            $failed = $this->failedJobs->count(now()->subMinutes($minutes));

            if ($failed >= (int) $threshold) {
                $alerts[] = new QueueAlertTriggered('failed_threshold', "{$failed} jobs failed in the last {$minutes} minutes (threshold {$threshold}).", ['failed' => $failed]);
            }
        }

        return $alerts;
    }

    /**
     * Evaluates the rules and notifies about alerts that are not in cooldown.
     *
     * @return list<QueueAlertTriggered>
     */
    public function check(): array
    {
        $cooldown = max(1, (int) config('queue-monitor.alerts.cooldown_minutes', 15));

        $alerts = array_values(array_filter(
            $this->evaluate(),
            fn (QueueAlertTriggered $alert) => Cache::add($this->cooldownKey($alert), true, now()->addMinutes($cooldown)),
        ));

        if ($alerts === []) {
            return [];
        }

        foreach ($alerts as $alert) {
            event($alert);
        }

        $this->notify($alerts);

        return $alerts;
    }

    /**
     * @param  list<QueueAlertTriggered>  $alerts
     */
    protected function notify(array $alerts): void
    {
        $mail = array_values(array_filter((array) config('queue-monitor.alerts.mail', [])));

        if ($mail !== []) {
            try {
                Notification::route('mail', $mail)->notify(new QueueAlertNotification($alerts));
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        if ($webhook = config('queue-monitor.alerts.webhook')) {
            $text = '*'.config('app.name')." queue alert*\n".implode("\n", array_map(fn ($alert) => '• '.$alert->message, $alerts));

            try {
                Http::timeout(10)->asJson()->post($webhook, [
                    'text' => $text,
                    'alerts' => array_map(fn ($alert) => ['rule' => $alert->rule, 'message' => $alert->message, 'context' => $alert->context], $alerts),
                ])->throw();
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    protected function cooldownKey(QueueAlertTriggered $alert): string
    {
        return 'queue-monitor:alert:'.$alert->rule.':'.md5(json_encode([$alert->context['connection'] ?? null, $alert->context['queue'] ?? null]));
    }
}
