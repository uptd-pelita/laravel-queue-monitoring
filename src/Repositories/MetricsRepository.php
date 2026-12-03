<?php

namespace UptdPelita\QueueMonitor\Repositories;

use UptdPelita\QueueMonitor\QueueMonitor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Per-minute counters per connection + queue, plus job-class statistics from history.
 */
class MetricsRepository
{
    public function record(string $connection, string $queue, string $status, int $runtimeMs, int $waitMs): void
    {
        $db = QueueMonitor::db();
        $grammar = $db->getQueryGrammar();
        $column = fn (string $name): string => $grammar->wrap(QueueMonitor::TABLE_METRICS.'.'.$name);

        $processed = (int) ($status === 'completed');
        $failed = (int) ($status === 'failed');
        $released = (int) ($status === 'released');
        $maxFunction = $db->getDriverName() === 'sqlite' ? 'MAX' : 'GREATEST';

        QueueMonitor::table(QueueMonitor::TABLE_METRICS)->upsert([[
            'bucket' => now()->startOfMinute(),
            'connection' => $connection,
            'queue' => $queue,
            'processed' => $processed,
            'failed' => $failed,
            'released' => $released,
            'runtime_total_ms' => $runtimeMs,
            'runtime_max_ms' => $runtimeMs,
            'wait_total_ms' => $waitMs,
        ]], ['bucket', 'connection', 'queue'], [
            'processed' => DB::raw($column('processed').' + '.$processed),
            'failed' => DB::raw($column('failed').' + '.$failed),
            'released' => DB::raw($column('released').' + '.$released),
            'runtime_total_ms' => DB::raw($column('runtime_total_ms').' + '.$runtimeMs),
            'runtime_max_ms' => DB::raw($maxFunction.'('.$column('runtime_max_ms').', '.$runtimeMs.')'),
            'wait_total_ms' => DB::raw($column('wait_total_ms').' + '.$waitMs),
        ]);
    }

    /**
     * Totals for the last N minutes.
     *
     * @return array{processed: int, failed: int, released: int, avg_runtime_ms: int|null, max_runtime_ms: int, avg_wait_ms: int|null, per_minute: float}
     */
    public function totals(int $minutes = 60): array
    {
        $row = QueueMonitor::installed()
            ? QueueMonitor::table(QueueMonitor::TABLE_METRICS)
                ->where('bucket', '>=', now()->startOfMinute()->subMinutes($minutes - 1))
                ->selectRaw('sum(processed) as processed, sum(failed) as failed, sum(released) as released, sum(runtime_total_ms) as runtime, max(runtime_max_ms) as runtime_max, sum(wait_total_ms) as wait')
                ->first()
            : null;

        $processed = (int) ($row->processed ?? 0);
        $finished = $processed + (int) ($row->failed ?? 0) + (int) ($row->released ?? 0);

        return [
            'processed' => $processed,
            'failed' => (int) ($row->failed ?? 0),
            'released' => (int) ($row->released ?? 0),
            'avg_runtime_ms' => $finished > 0 ? (int) round(((int) $row->runtime) / $finished) : null,
            'max_runtime_ms' => (int) ($row->runtime_max ?? 0),
            'avg_wait_ms' => $finished > 0 ? (int) round(((int) $row->wait) / $finished) : null,
            'per_minute' => round($processed / max(1, $minutes), 1),
        ];
    }

    /**
     * One entry per minute for the last N minutes, oldest first, gaps filled with zeros.
     *
     * @return list<array{bucket: CarbonImmutable, processed: int, failed: int, avg_runtime_ms: int}>
     */
    public function series(int $minutes = 60, ?string $connection = null, ?string $queue = null): array
    {
        $start = CarbonImmutable::now()->startOfMinute()->subMinutes($minutes - 1);

        $rows = QueueMonitor::installed()
            ? QueueMonitor::table(QueueMonitor::TABLE_METRICS)
                ->where('bucket', '>=', $start)
                ->when($connection, fn ($query) => $query->where('connection', $connection))
                ->when($queue, fn ($query) => $query->where('queue', $queue))
                ->groupBy('bucket')
                ->selectRaw('bucket, sum(processed) as processed, sum(failed) as failed, sum(released) as released, sum(runtime_total_ms) as runtime')
                ->get()
                ->keyBy(fn (object $row): string => CarbonImmutable::parse($row->bucket)->format('Y-m-d H:i'))
            : collect();

        $series = [];

        for ($i = 0; $i < $minutes; $i++) {
            $bucket = $start->addMinutes($i);
            $row = $rows->get($bucket->format('Y-m-d H:i'));
            $finished = (int) ($row->processed ?? 0) + (int) ($row->failed ?? 0) + (int) ($row->released ?? 0);

            $series[] = [
                'bucket' => $bucket,
                'processed' => (int) ($row->processed ?? 0),
                'failed' => (int) ($row->failed ?? 0),
                'avg_runtime_ms' => $finished > 0 ? (int) round(((int) $row->runtime) / $finished) : 0,
            ];
        }

        return $series;
    }

    /**
     * Throughput per connection + queue for the last N minutes.
     *
     * @return Collection<int, object>
     */
    public function perQueue(int $minutes = 60): Collection
    {
        if (! QueueMonitor::installed()) {
            return collect();
        }

        return QueueMonitor::table(QueueMonitor::TABLE_METRICS)
            ->where('bucket', '>=', now()->startOfMinute()->subMinutes($minutes - 1))
            ->groupBy('connection', 'queue')
            ->selectRaw('connection, queue, sum(processed) as processed, sum(failed) as failed, sum(released) as released, sum(runtime_total_ms) as runtime, max(runtime_max_ms) as runtime_max, sum(wait_total_ms) as wait')
            ->orderBy('connection')
            ->orderBy('queue')
            ->get()
            ->map(function (object $row): object {
                $finished = (int) $row->processed + (int) $row->failed + (int) $row->released;
                $row->avg_runtime_ms = $finished > 0 ? (int) round($row->runtime / $finished) : null;
                $row->avg_wait_ms = $finished > 0 ? (int) round($row->wait / $finished) : null;

                return $row;
            });
    }

    /**
     * Statistics per job class from recorded history.
     *
     * @return Collection<int, object>
     */
    public function perJob(int $hours = 24): Collection
    {
        if (! QueueMonitor::installed()) {
            return collect();
        }

        return QueueMonitor::table(QueueMonitor::TABLE_JOBS)
            ->where('finished_at', '>=', now()->subHours($hours))
            ->groupBy('name')
            ->selectRaw("name, count(*) as total, sum(case when status = 'completed' then 1 else 0 end) as completed, sum(case when status = 'failed' then 1 else 0 end) as failed, sum(case when status = 'released' then 1 else 0 end) as released, avg(runtime_ms) as avg_runtime_ms, max(runtime_ms) as max_runtime_ms, max(finished_at) as last_run_at")
            ->orderByDesc('total')
            ->limit(200)
            ->get();
    }

    public function prune(int $hours): int
    {
        return QueueMonitor::table(QueueMonitor::TABLE_METRICS)->where('bucket', '<', now()->subHours($hours))->delete();
    }
}
