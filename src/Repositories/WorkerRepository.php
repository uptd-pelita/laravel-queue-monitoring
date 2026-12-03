<?php

namespace UptdPelita\QueueMonitor\Repositories;

use UptdPelita\QueueMonitor\QueueMonitor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class WorkerRepository
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function heartbeat(string $id, array $attributes): void
    {
        // "started_at" is only written on insert so it keeps the worker's real start time.
        $updateColumns = array_values(array_diff(array_keys($attributes), ['started_at']));
        $updateColumns[] = 'last_seen_at';

        QueueMonitor::table(QueueMonitor::TABLE_WORKERS)->upsert(
            [array_merge($attributes, ['id' => $id, 'last_seen_at' => now()])],
            ['id'],
            $updateColumns,
        );
    }

    public function remove(string $id): void
    {
        QueueMonitor::table(QueueMonitor::TABLE_WORKERS)->where('id', $id)->delete();
    }

    /**
     * All known workers, newest first, with a computed "online" flag.
     *
     * @return Collection<int, object>
     */
    public function all(): Collection
    {
        if (! QueueMonitor::installed()) {
            return collect();
        }

        $offlineAfter = (int) config('queue-monitor.worker_offline_after', 60);

        return QueueMonitor::table(QueueMonitor::TABLE_WORKERS)
            ->orderBy('hostname')
            ->orderBy('pid')
            ->get()
            ->map(function (object $worker) use ($offlineAfter): object {
                $lastSeen = CarbonImmutable::parse($worker->last_seen_at);
                $busyUntil = $worker->busy_until ? CarbonImmutable::parse($worker->busy_until) : null;

                // A worker running a long job cannot report, so it stays online until its job timeout.
                $worker->online = $lastSeen->gt(now()->subSeconds($offlineAfter))
                    || ($worker->status === 'busy' && $busyUntil?->isFuture());
                $worker->stop_requested = $this->stopRequested($worker->id);

                return $worker;
            });
    }

    /**
     * @return Collection<int, object>
     */
    public function online(): Collection
    {
        return $this->all()->where('online', true)->values();
    }

    /**
     * Queue names workers have reported for the given connection.
     *
     * @return list<string>
     */
    public function observedQueues(string $connection): array
    {
        return $this->online()
            ->where('connection', $connection)
            ->flatMap(fn (object $worker): array => explode(',', (string) $worker->queue))
            ->map(fn (string $queue): string => trim($queue))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function requestStop(string $id): void
    {
        Cache::put($this->stopKey($id), true, now()->addHours(2));
    }

    public function stopRequested(string $id): bool
    {
        return (bool) Cache::get($this->stopKey($id), false);
    }

    public function clearStopRequest(string $id): void
    {
        Cache::forget($this->stopKey($id));
    }

    public function pruneOffline(int $hours): int
    {
        return QueueMonitor::table(QueueMonitor::TABLE_WORKERS)
            ->where('last_seen_at', '<', now()->subHours($hours))
            ->delete();
    }

    protected function stopKey(string $id): string
    {
        return 'queue-monitor:worker-stop:'.$id;
    }
}
