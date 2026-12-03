<?php

namespace UptdPelita\QueueMonitor\Services;

use UptdPelita\QueueMonitor\Data\QueueSnapshot;
use UptdPelita\QueueMonitor\Inspectors\InspectorFactory;
use UptdPelita\QueueMonitor\Inspectors\QueueInspector;
use UptdPelita\QueueMonitor\Repositories\FailedJobRepository;
use UptdPelita\QueueMonitor\Repositories\WorkerRepository;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Resolves which connection/queue pairs are monitored and builds their snapshots.
 */
class QueueRegistry
{
    /**
     * @var array<string, list<string>>|null
     */
    protected ?array $resolved = null;

    /**
     * @var array<string, string>
     */
    protected array $discoveryErrors = [];

    public function __construct(
        protected InspectorFactory $inspectors,
        protected FailedJobRepository $failedJobs,
        protected WorkerRepository $workers,
    ) {}

    /**
     * Monitored connection names mapped to their queue names.
     *
     * @return array<string, list<string>>
     */
    public function all(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $resolved = [];

        foreach ($this->configuredConnections() as $connection => $queues) {
            try {
                $names = $queues === '*'
                    ? Cache::remember("queue-monitor:discovered:{$connection}", 15, fn () => $this->inspector($connection)->discoverQueues())
                    : array_map('strval', (array) $queues);
            } catch (Throwable $exception) {
                $this->discoveryErrors[$connection] = $exception->getMessage();
                $names = [(string) config("queue.connections.{$connection}.queue", 'default')];
            }

            $names = array_merge($names, $this->safely(fn () => $this->workers->observedQueues($connection), []));

            $resolved[$connection] = collect($names)->filter()->unique()->sort()->values()->all();
        }

        return $this->resolved = $resolved;
    }

    public function isMonitored(string $connection, string $queue): bool
    {
        return in_array($queue, $this->all()[$connection] ?? [], true);
    }

    public function isConnection(string $connection): bool
    {
        return array_key_exists($connection, $this->all());
    }

    public function inspector(string $connection): QueueInspector
    {
        return $this->inspectors->make($connection);
    }

    public function driver(string $connection): string
    {
        return (string) config("queue.connections.{$connection}.driver", 'unknown');
    }

    /**
     * @return list<QueueSnapshot>
     */
    public function snapshots(): array
    {
        $failed = $this->safely(fn () => $this->failedJobs->countsByQueue(), []);
        $snapshots = [];

        foreach ($this->all() as $connection => $queues) {
            foreach ($queues as $queue) {
                $snapshots[] = $this->snapshot($connection, $queue, $failed);
            }
        }

        return $snapshots;
    }

    /**
     * @param  array<string, int>|null  $failedCounts
     */
    public function snapshot(string $connection, string $queue, ?array $failedCounts = null): QueueSnapshot
    {
        $failedCounts ??= $this->safely(fn () => $this->failedJobs->countsByQueue(), []);
        $failed = (int) ($failedCounts[$connection.':'.$queue] ?? 0);
        $paused = $this->isPaused($connection, $queue);

        try {
            $inspector = $this->inspector($connection);
            $sizes = $inspector->sizes($queue);

            return new QueueSnapshot(
                connection: $connection,
                driver: $inspector->driver(),
                queue: $queue,
                pending: $sizes['pending'],
                delayed: $sizes['delayed'],
                reserved: $sizes['reserved'],
                failed: $failed,
                oldestPendingAt: $sizes['oldest'],
                paused: $paused,
                browsable: $inspector->supportsBrowsing(),
                clearable: $inspector->supportsClearing(),
            );
        } catch (Throwable $exception) {
            return new QueueSnapshot(
                connection: $connection,
                driver: $this->driver($connection),
                queue: $queue,
                failed: $failed,
                paused: $paused,
                error: $this->discoveryErrors[$connection] ?? $exception->getMessage(),
            );
        }
    }

    /**
     * Whether the queue itself is paused (ignores the global pause flag).
     */
    public function isPaused(string $connection, string $queue): bool
    {
        // Same cache keys as Illuminate\Queue\QueueManager::pause() / pauseAll().
        return (bool) $this->safely(fn () => Cache::get("illuminate:queue:paused:{$connection}:{$queue}"), false);
    }

    public function allPaused(): bool
    {
        return (bool) $this->safely(fn () => Cache::get('illuminate:queues:paused'), false);
    }

    /**
     * @return array<string, mixed>
     */
    protected function configuredConnections(): array
    {
        $configured = (array) config('queue-monitor.connections', []);

        if ($configured === []) {
            $configured = [(string) config('queue.default') => '*'];
        }

        $ignored = (array) config('queue-monitor.ignore_connections', []);

        return collect($configured)
            ->reject(fn ($queues, $connection) => in_array($connection, $ignored, true)
                || ! is_array(config("queue.connections.{$connection}"))
                || in_array(config("queue.connections.{$connection}.driver"), $ignored, true))
            ->all();
    }

    /**
     * @template TValue
     *
     * @param  callable(): TValue  $callback
     * @param  TValue  $default
     * @return TValue
     */
    protected function safely(callable $callback, mixed $default): mixed
    {
        try {
            return $callback();
        } catch (Throwable) {
            return $default;
        }
    }
}
