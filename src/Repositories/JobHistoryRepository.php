<?php

namespace UptdPelita\QueueMonitor\Repositories;

use UptdPelita\QueueMonitor\QueueMonitor;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Finished job attempts recorded from worker events.
 */
class JobHistoryRepository
{
    public const STATUSES = ['completed', 'failed', 'released'];

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function insert(array $attributes): void
    {
        QueueMonitor::table(QueueMonitor::TABLE_JOBS)->insert($attributes);
    }

    /**
     * @param  array{search?: string|null, status?: string|null, queue?: string|null, connection?: string|null}  $filters
     */
    public function paginate(array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        if (! QueueMonitor::installed()) {
            return new LengthAwarePaginator([], 0, $perPage, $page);
        }

        $search = trim((string) ($filters['search'] ?? ''));

        return QueueMonitor::table(QueueMonitor::TABLE_JOBS)
            ->when(in_array($filters['status'] ?? null, self::STATUSES, true), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['queue'] ?? null, fn (Builder $query, string $queue) => $query->where('queue', $queue))
            ->when($filters['connection'] ?? null, fn (Builder $query, string $connection) => $query->where('connection', $connection))
            ->when($search !== '', function (Builder $query) use ($search) {
                $pattern = '%'.str_replace(['%', '_'], '', $search).'%';

                $query->where(fn (Builder $query) => $query
                    ->where('name', 'like', $pattern)
                    ->orWhere('uuid', $search)
                    ->orWhere('exception', 'like', $pattern));
            })
            ->orderByDesc('id')
            ->paginate($perPage, ['id', 'uuid', 'connection', 'queue', 'name', 'status', 'attempts', 'worker', 'wait_ms', 'runtime_ms', 'exception', 'started_at', 'finished_at'], 'page', $page);
    }

    public function find(int $id): ?object
    {
        return QueueMonitor::installed()
            ? QueueMonitor::table(QueueMonitor::TABLE_JOBS)->where('id', $id)->first()
            : null;
    }

    /**
     * Other recorded attempts of the same job.
     *
     * @return Collection<int, object>
     */
    public function attempts(string $uuid): Collection
    {
        return QueueMonitor::table(QueueMonitor::TABLE_JOBS)->where('uuid', $uuid)->orderBy('id')->get();
    }

    /**
     * @return list<string>
     */
    public function queues(): array
    {
        if (! QueueMonitor::installed()) {
            return [];
        }

        return QueueMonitor::table(QueueMonitor::TABLE_JOBS)->distinct()->orderBy('queue')->pluck('queue')->all();
    }

    public function prune(int $hours): int
    {
        return QueueMonitor::table(QueueMonitor::TABLE_JOBS)->where('finished_at', '<', now()->subHours($hours))->delete();
    }
}
