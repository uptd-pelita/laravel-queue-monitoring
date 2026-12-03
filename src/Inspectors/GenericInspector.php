<?php

namespace UptdPelita\QueueMonitor\Inspectors;

use UptdPelita\QueueMonitor\Data\QueuedJob;
use UptdPelita\QueueMonitor\Enums\JobState;
use Illuminate\Contracts\Queue\ClearableQueue;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Counters-only inspector for drivers that cannot be browsed (SQS, Beanstalkd, ...).
 */
class GenericInspector implements QueueInspector
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected string $connectionName,
        protected Queue $queue,
        protected array $config,
    ) {}

    public function driver(): string
    {
        return (string) ($this->config['driver'] ?? 'unknown');
    }

    public function sizes(string $queue): array
    {
        $pending = method_exists($this->queue, 'pendingSize')
            ? (int) $this->queue->pendingSize($queue)
            : (int) $this->queue->size($queue);

        return [
            'pending' => $pending,
            'delayed' => method_exists($this->queue, 'delayedSize') ? (int) $this->queue->delayedSize($queue) : 0,
            'reserved' => method_exists($this->queue, 'reservedSize') ? (int) $this->queue->reservedSize($queue) : 0,
            'oldest' => method_exists($this->queue, 'creationTimeOfOldestPendingJob')
                ? $this->toTimestamp($this->queue->creationTimeOfOldestPendingJob($queue))
                : null,
        ];
    }

    public function discoverQueues(): array
    {
        return [$this->defaultQueue()];
    }

    public function supportsBrowsing(): bool
    {
        return false;
    }

    public function jobs(string $queue, JobState $state, int $page, int $perPage): LengthAwarePaginator
    {
        return new LengthAwarePaginator([], 0, $perPage, $page);
    }

    public function find(string $queue, JobState $state, string $id): ?QueuedJob
    {
        return null;
    }

    public function delete(string $queue, JobState $state, string $id): bool
    {
        return false;
    }

    public function supportsClearing(): bool
    {
        return $this->queue instanceof ClearableQueue;
    }

    public function clear(string $queue): int
    {
        return $this->queue instanceof ClearableQueue ? (int) $this->queue->clear($queue) : 0;
    }

    protected function defaultQueue(): string
    {
        return (string) ($this->config['queue'] ?? 'default');
    }

    protected function toTimestamp(mixed $value): ?int
    {
        if ($value === null || $value === false || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : (strtotime((string) $value) ?: null);
    }
}
