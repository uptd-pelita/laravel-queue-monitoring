<?php

namespace UptdPelita\QueueMonitor\Listeners;

use UptdPelita\QueueMonitor\QueueMonitor;
use UptdPelita\QueueMonitor\Repositories\JobHistoryRepository;
use UptdPelita\QueueMonitor\Repositories\MetricsRepository;
use UptdPelita\QueueMonitor\Repositories\WorkerRepository;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Support\Str;
use Throwable;

/**
 * Records job history, minute metrics and worker heartbeats from queue worker events.
 *
 * Registered as a singleton: a worker process handles one job at a time, so the
 * in-flight job is kept in memory and written once when it finishes.
 */
class QueueEventSubscriber
{
    /**
     * @var array{key: string, connection: string, queue: string, name: string, uuid: string|null, job_id: string|null, attempts: int, started: float, queued_at: int|null, exception: string|null}|null
     */
    protected ?array $current = null;

    protected int $processed = 0;

    protected ?string $workerConnection = null;

    protected ?string $workerQueue = null;

    protected ?CarbonImmutable $workerStartedAt = null;

    protected float $lastHeartbeatAt = 0;

    protected ?string $lastHeartbeatStatus = null;

    protected float $lastStopCheckAt = 0;

    protected bool $oneShotCleanupRegistered = false;

    public function __construct(
        protected JobHistoryRepository $history,
        protected MetricsRepository $metrics,
        protected WorkerRepository $workers,
    ) {}

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Looping::class => 'onLooping',
            JobProcessing::class => 'onJobProcessing',
            JobProcessed::class => 'onJobProcessed',
            JobExceptionOccurred::class => 'onJobExceptionOccurred',
            JobReleasedAfterException::class => 'onJobReleasedAfterException',
            JobFailed::class => 'onJobFailed',
            WorkerStopping::class => 'onWorkerStopping',
        ];
    }

    public function onLooping(Looping $event): void
    {
        if ($this->ignoredConnection((string) $event->connectionName)) {
            return;
        }

        $this->workerConnection = (string) $event->connectionName;
        $this->workerQueue = (string) $event->queue;
        $this->workerStartedAt ??= CarbonImmutable::now();

        $this->heartbeat('idle');
        $this->stopIfRequested();
    }

    public function onJobProcessing(JobProcessing $event): void
    {
        $job = $event->job;
        $connection = (string) $event->connectionName;
        $name = $this->jobName($job);

        if ($this->ignoredConnection($connection) || $this->ignoredJob($name)) {
            $this->current = null;

            return;
        }

        $payload = $job->payload();

        $this->current = [
            'key' => $this->jobKey($job),
            'connection' => $connection,
            'queue' => (string) $job->getQueue(),
            'name' => $name,
            'uuid' => $job->uuid(),
            'job_id' => $job->getJobId() === null ? null : (string) $job->getJobId(),
            'attempts' => max(1, (int) $job->attempts()),
            'started' => microtime(true),
            'queued_at' => isset($payload['createdAt']) ? (int) $payload['createdAt'] : null,
            'exception' => null,
        ];

        if ($this->workerConnection === null) {
            // No Looping event yet: a one-shot process (queue:work --once, queue:listen).
            // It never sends WorkerStopping, so remove its row when the process ends.
            $this->workerConnection = $connection;
            $this->workerQueue = (string) $job->getQueue();
            $this->registerOneShotCleanup();
        }

        $this->workerStartedAt ??= CarbonImmutable::now();

        $timeout = (int) ($job->timeout() ?: config("queue.connections.{$connection}.retry_after", 3600));
        $this->heartbeat('busy', $name, CarbonImmutable::now()->addSeconds($timeout + 60));
    }

    public function onJobProcessed(JobProcessed $event): void
    {
        if (! $this->isCurrent($event->job)) {
            return;
        }

        $status = match (true) {
            $event->job->hasFailed() => 'failed',
            $event->job->isReleased() => 'released',
            default => 'completed',
        };

        $this->finish($status);
    }

    public function onJobExceptionOccurred(JobExceptionOccurred $event): void
    {
        if ($this->isCurrent($event->job)) {
            $this->current['exception'] = $this->describe($event->exception);
        }
    }

    public function onJobReleasedAfterException(JobReleasedAfterException $event): void
    {
        if ($this->isCurrent($event->job)) {
            $this->finish('released');
        }
    }

    public function onJobFailed(JobFailed $event): void
    {
        $exception = $this->describe($event->exception);

        if ($this->isCurrent($event->job)) {
            $this->finish('failed', $exception);

            return;
        }

        // The job failed without passing through JobProcessing in this process.
        $connection = (string) $event->connectionName;
        $name = $this->jobName($event->job);

        if ($this->ignoredConnection($connection) || $this->ignoredJob($name)) {
            return;
        }

        $this->current = [
            'key' => $this->jobKey($event->job),
            'connection' => $connection,
            'queue' => (string) $event->job->getQueue(),
            'name' => $name,
            'uuid' => $event->job->uuid(),
            'job_id' => $event->job->getJobId() === null ? null : (string) $event->job->getJobId(),
            'attempts' => max(1, (int) $event->job->attempts()),
            'started' => microtime(true),
            'queued_at' => null,
            'exception' => $exception,
        ];

        $this->finish('failed', $exception);
    }

    public function onWorkerStopping(WorkerStopping $event): void
    {
        if ($this->workerConnection === null || ! QueueMonitor::records('workers')) {
            return;
        }

        $this->attempt(fn () => $this->workers->remove($this->workerId()));
    }

    protected function finish(string $status, ?string $exception = null): void
    {
        $job = $this->current;
        $this->current = null;

        if ($job === null) {
            return;
        }

        $runtimeMs = (int) round((microtime(true) - $job['started']) * 1000);
        $waitMs = $job['queued_at'] && $job['attempts'] === 1
            ? max(0, (int) round(($job['started'] - $job['queued_at']) * 1000))
            : null;

        if (QueueMonitor::records('history')) {
            $this->attempt(fn () => $this->history->insert([
                'uuid' => $job['uuid'],
                'job_id' => $job['job_id'] ? Str::limit($job['job_id'], 250, '') : null,
                'connection' => $job['connection'],
                'queue' => $job['queue'],
                'name' => Str::limit($job['name'], 250, ''),
                'status' => $status,
                'attempts' => $job['attempts'],
                'worker' => $this->workerId(),
                'wait_ms' => $waitMs,
                'runtime_ms' => $runtimeMs,
                'exception' => $exception ?? $job['exception'],
                'queued_at' => $job['queued_at'] ? CarbonImmutable::createFromTimestamp($job['queued_at']) : null,
                'started_at' => CarbonImmutable::createFromTimestamp((int) $job['started']),
                'finished_at' => CarbonImmutable::now(),
            ]));
        }

        if (QueueMonitor::records('metrics')) {
            $this->attempt(fn () => $this->metrics->record($job['connection'], $job['queue'], $status, $runtimeMs, $waitMs ?? 0));
        }

        $this->processed++;
        $this->heartbeat('idle');
    }

    /**
     * Writes the worker row, throttled to "heartbeat_seconds". A change to idle is written
     * after at least one second, so a stream of short jobs does not cause a write per job.
     */
    protected function heartbeat(string $status, ?string $currentJob = null, ?CarbonImmutable $busyUntil = null): void
    {
        if ($this->workerConnection === null || ! QueueMonitor::records('workers')) {
            return;
        }

        $now = microtime(true);
        $elapsed = $now - $this->lastHeartbeatAt;
        $interval = max(1, (int) config('queue-monitor.heartbeat_seconds', 10));

        // Becoming busy is always written: a long job cannot report again until it ends.
        $changed = $status !== $this->lastHeartbeatStatus;

        if ($elapsed < $interval && ! ($changed && ($status === 'busy' || $elapsed >= 1))) {
            return;
        }

        $this->lastHeartbeatAt = $now;
        $this->lastHeartbeatStatus = $status;

        $this->attempt(fn () => $this->workers->heartbeat($this->workerId(), [
            'hostname' => Str::limit((string) gethostname(), 250, ''),
            'pid' => (int) getmypid(),
            'connection' => $this->workerConnection,
            'queue' => Str::limit((string) $this->workerQueue, 250, ''),
            'status' => $status,
            'current_job' => $currentJob ? Str::limit($currentJob, 250, '') : null,
            'jobs_processed' => $this->processed,
            'memory_mb' => (int) round(memory_get_usage(true) / 1048576),
            'started_at' => $this->workerStartedAt,
            'job_started_at' => $status === 'busy' ? CarbonImmutable::now() : null,
            'busy_until' => $busyUntil,
        ]));
    }

    /**
     * Stops this worker between jobs when requested from the dashboard.
     */
    protected function stopIfRequested(): void
    {
        $now = microtime(true);

        if ($now - $this->lastStopCheckAt < 3 || ! QueueMonitor::records('workers')) {
            return;
        }

        $this->lastStopCheckAt = $now;
        $id = $this->workerId();

        if (! $this->attempt(fn () => $this->workers->stopRequested($id))) {
            return;
        }

        $this->attempt(function () use ($id) {
            $this->workers->clearStopRequest($id);
            $this->workers->remove($id);
        });

        // SIGTERM lets queue:work exit gracefully; we are between jobs here.
        if (function_exists('posix_kill') && defined('SIGTERM')) {
            posix_kill((int) getmypid(), SIGTERM);

            return;
        }

        exit(0);
    }

    protected function registerOneShotCleanup(): void
    {
        if ($this->oneShotCleanupRegistered || ! app()->runningInConsole() || app()->runningUnitTests()) {
            return;
        }

        $this->oneShotCleanupRegistered = true;

        app()->terminating(function () {
            if (QueueMonitor::records('workers')) {
                $this->attempt(fn () => $this->workers->remove($this->workerId()));
            }
        });
    }

    protected function isCurrent(Job $job): bool
    {
        return $this->current !== null && $this->current['key'] === $this->jobKey($job);
    }

    protected function jobKey(Job $job): string
    {
        return (string) ($job->uuid() ?? $job->getJobId() ?? spl_object_id($job));
    }

    protected function jobName(Job $job): string
    {
        try {
            return (string) $job->resolveName();
        } catch (Throwable) {
            return (string) ($job->payload()['displayName'] ?? 'Unknown');
        }
    }

    protected function ignoredConnection(string $connection): bool
    {
        $ignored = (array) config('queue-monitor.ignore_connections', []);

        return in_array($connection, $ignored, true)
            || in_array(config("queue.connections.{$connection}.driver"), $ignored, true);
    }

    protected function ignoredJob(string $name): bool
    {
        return in_array($name, (array) config('queue-monitor.ignore_jobs', []), true);
    }

    protected function describe(Throwable $exception): string
    {
        return Str::limit(get_class($exception).': '.$exception->getMessage(), 2000);
    }

    protected function workerId(): string
    {
        return gethostname().':'.getmypid();
    }

    /**
     * Monitoring must never break job processing.
     */
    protected function attempt(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
