<?php

namespace UptdPelita\QueueMonitor\Inspectors;

use UptdPelita\QueueMonitor\Data\QueuedJob;
use UptdPelita\QueueMonitor\Enums\JobState;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Queue\DatabaseQueue;

/**
 * @property DatabaseQueue $queue
 */
class DatabaseInspector extends GenericInspector
{
    public function discoverQueues(): array
    {
        return $this->table()
            ->distinct()
            ->orderBy('queue')
            ->pluck('queue')
            ->map(fn ($queue): string => (string) $queue)
            ->push($this->defaultQueue())
            ->unique()
            ->values()
            ->all();
    }

    public function supportsBrowsing(): bool
    {
        return true;
    }

    public function jobs(string $queue, JobState $state, int $page, int $perPage): LengthAwarePaginator
    {
        $paginator = $this->stateQuery($queue, $state)
            ->orderBy('available_at')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $paginator->setCollection(
            $paginator->getCollection()->map(fn (object $row): QueuedJob => $this->toJob($row, $queue, $state))
        );

        return $paginator;
    }

    public function find(string $queue, JobState $state, string $id): ?QueuedJob
    {
        if (! ctype_digit($id)) {
            return null;
        }

        $row = $this->stateQuery($queue, $state)->where('id', (int) $id)->first();

        return $row ? $this->toJob($row, $queue, $state) : null;
    }

    public function delete(string $queue, JobState $state, string $id): bool
    {
        if (! ctype_digit($id)) {
            return false;
        }

        return $this->stateQuery($queue, $state)->where('id', (int) $id)->delete() > 0;
    }

    public function supportsClearing(): bool
    {
        return true;
    }

    protected function table(): Builder
    {
        return $this->queue->getDatabase()->table((string) ($this->config['table'] ?? 'jobs'));
    }

    protected function stateQuery(string $queue, JobState $state): Builder
    {
        $query = $this->table()->where('queue', $queue);

        return match ($state) {
            JobState::Pending => $query->whereNull('reserved_at')->where('available_at', '<=', time()),
            JobState::Delayed => $query->whereNull('reserved_at')->where('available_at', '>', time()),
            JobState::Reserved => $query->whereNotNull('reserved_at'),
        };
    }

    protected function toJob(object $row, string $queue, JobState $state): QueuedJob
    {
        return QueuedJob::fromRaw(
            raw: (string) $row->payload,
            queue: $queue,
            state: $state,
            id: (string) $row->id,
            attempts: (int) $row->attempts,
            availableAt: $row->available_at ? (int) $row->available_at : null,
            reservedAt: $row->reserved_at ? (int) $row->reserved_at : null,
        );
    }
}
