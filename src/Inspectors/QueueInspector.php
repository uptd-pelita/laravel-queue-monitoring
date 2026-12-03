<?php

namespace UptdPelita\QueueMonitor\Inspectors;

use UptdPelita\QueueMonitor\Data\QueuedJob;
use UptdPelita\QueueMonitor\Enums\JobState;
use Illuminate\Pagination\LengthAwarePaginator;

interface QueueInspector
{
    public function driver(): string;

    /**
     * @return array{pending: int, delayed: int, reserved: int, oldest: int|null}
     */
    public function sizes(string $queue): array;

    /**
     * @return list<string>
     */
    public function discoverQueues(): array;

    public function supportsBrowsing(): bool;

    /**
     * @return LengthAwarePaginator<int, QueuedJob>
     */
    public function jobs(string $queue, JobState $state, int $page, int $perPage): LengthAwarePaginator;

    public function find(string $queue, JobState $state, string $id): ?QueuedJob;

    public function delete(string $queue, JobState $state, string $id): bool;

    public function supportsClearing(): bool;

    public function clear(string $queue): int;
}
