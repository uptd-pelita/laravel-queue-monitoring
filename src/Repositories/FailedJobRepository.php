<?php

namespace UptdPelita\QueueMonitor\Repositories;

use UptdPelita\QueueMonitor\Data\FailedJob;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Queue\Failed\DatabaseFailedJobProvider;
use Illuminate\Queue\Failed\DatabaseUuidFailedJobProvider;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use stdClass;

/**
 * Read access to the failed job store. Database providers are queried directly
 * (with pagination and search); other providers fall back to their all() method.
 */
class FailedJobRepository
{
    public function __construct(protected FailedJobProviderInterface $failer) {}

    public function provider(): FailedJobProviderInterface
    {
        return $this->failer;
    }

    public function queryable(): bool
    {
        return $this->failer instanceof DatabaseUuidFailedJobProvider
            || $this->failer instanceof DatabaseFailedJobProvider;
    }

    public function keyColumn(): string
    {
        return $this->failer instanceof DatabaseUuidFailedJobProvider ? 'uuid' : 'id';
    }

    /**
     * @param  array{search?: string|null, queue?: string|null, connection?: string|null}  $filters
     * @return LengthAwarePaginator<int, FailedJob>
     */
    public function paginate(array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        if ($this->queryable()) {
            $paginator = $this->filtered($filters)
                ->orderByDesc('failed_at')
                ->orderByDesc('id')
                ->paginate($perPage, ['*'], 'page', $page);

            $paginator->setCollection($paginator->getCollection()->map(fn (stdClass $row) => $this->toFailedJob($row)));

            return $paginator;
        }

        $all = $this->filterInMemory($filters);

        return new LengthAwarePaginator($all->forPage($page, $perPage)->values(), $all->count(), $perPage, $page);
    }

    public function find(string $id): ?FailedJob
    {
        $record = $this->failer->find($id);

        return $record instanceof stdClass ? $this->toFailedJob($record) : null;
    }

    /**
     * @param  array{search?: string|null, queue?: string|null, connection?: string|null}  $filters
     * @return list<string>
     */
    public function ids(array $filters = []): array
    {
        if ($this->queryable()) {
            return $this->filtered($filters)->orderBy('id')->pluck($this->keyColumn())->map(fn ($id) => (string) $id)->all();
        }

        return $this->filterInMemory($filters)->map(fn (FailedJob $job) => $job->id)->values()->all();
    }

    /**
     * @param  array{search?: string|null, queue?: string|null, connection?: string|null}  $filters
     * @return LazyCollection<int, FailedJob>
     */
    public function cursor(array $filters = []): LazyCollection
    {
        if ($this->queryable()) {
            return $this->filtered($filters)
                ->lazyByIdDesc(200, 'id')
                ->map(fn (stdClass $row) => $this->toFailedJob($row));
        }

        return LazyCollection::make(fn () => yield from $this->filterInMemory($filters));
    }

    public function count(?CarbonInterface $since = null): int
    {
        if ($this->queryable()) {
            return $this->table()->when($since, fn (Builder $query) => $query->where('failed_at', '>=', $since))->count();
        }

        return $this->allInMemory()
            ->when($since, fn (Collection $jobs) => $jobs->filter(fn (FailedJob $job) => $job->failedAt?->gte($since)))
            ->count();
    }

    /**
     * Failed job counts keyed by "connection:queue".
     *
     * @return array<string, int>
     */
    public function countsByQueue(): array
    {
        if ($this->queryable()) {
            return $this->table()
                ->select('connection', 'queue', DB::raw('count(*) as aggregate'))
                ->groupBy('connection', 'queue')
                ->get()
                ->mapWithKeys(fn (stdClass $row) => [$row->connection.':'.$row->queue => (int) $row->aggregate])
                ->all();
        }

        return $this->allInMemory()
            ->countBy(fn (FailedJob $job) => $job->connection.':'.$job->queue)
            ->all();
    }

    /**
     * Distinct queue names that have failed jobs.
     *
     * @return list<string>
     */
    public function queues(): array
    {
        return collect(array_keys($this->countsByQueue()))
            ->map(fn (string $key) => Str::after($key, ':'))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    public function forget(string $id): bool
    {
        return (bool) $this->failer->forget($id);
    }

    public function flush(?int $hours = null): void
    {
        $this->failer->flush($hours);
    }

    protected function table(): Builder
    {
        return DB::connection(config('queue.failed.database'))->table(config('queue.failed.table', 'failed_jobs'));
    }

    /**
     * @param  array{search?: string|null, queue?: string|null, connection?: string|null}  $filters
     */
    protected function filtered(array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return $this->table()
            ->when($filters['queue'] ?? null, fn (Builder $query, string $queue) => $query->where('queue', $queue))
            ->when($filters['connection'] ?? null, fn (Builder $query, string $connection) => $query->where('connection', $connection))
            ->when($search !== '', function (Builder $query) use ($search) {
                // Class names are JSON-escaped in the payload ("App\\Jobs\\X"), so backslashes become wildcards.
                $pattern = '%'.str_replace(['%', '_', '\\'], ['', '', '%'], $search).'%';

                $query->where(function (Builder $query) use ($pattern, $search) {
                    $query->where('payload', 'like', $pattern)
                        ->orWhere('exception', 'like', $pattern)
                        ->orWhere($this->keyColumn(), $search);
                });
            });
    }

    /**
     * @return Collection<int, FailedJob>
     */
    protected function allInMemory(): Collection
    {
        return collect($this->failer->all())
            ->map(fn ($record) => $this->toFailedJob((object) $record))
            ->sortByDesc(fn (FailedJob $job) => $job->failedAt?->getTimestamp() ?? 0)
            ->values();
    }

    /**
     * @param  array{search?: string|null, queue?: string|null, connection?: string|null}  $filters
     * @return Collection<int, FailedJob>
     */
    protected function filterInMemory(array $filters): Collection
    {
        $search = Str::lower(trim((string) ($filters['search'] ?? '')));

        return $this->allInMemory()
            ->when($filters['queue'] ?? null, fn (Collection $jobs, string $queue) => $jobs->where('queue', $queue))
            ->when($filters['connection'] ?? null, fn (Collection $jobs, string $connection) => $jobs->where('connection', $connection))
            ->when($search !== '', fn (Collection $jobs) => $jobs->filter(
                fn (FailedJob $job) => str_contains(Str::lower($job->name.' '.$job->exception.' '.$job->id), $search)
            ))
            ->values();
    }

    protected function toFailedJob(stdClass $record): FailedJob
    {
        return FailedJob::fromRecord($record, $this->keyColumn());
    }
}
