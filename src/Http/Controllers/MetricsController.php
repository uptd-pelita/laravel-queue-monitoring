<?php

namespace UptdPelita\QueueMonitor\Http\Controllers;

use UptdPelita\QueueMonitor\QueueMonitor;
use UptdPelita\QueueMonitor\Repositories\MetricsRepository;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class MetricsController extends Controller
{
    /**
     * Selectable ranges in minutes => [label, minutes per chart bar].
     */
    public const RANGES = [
        60 => ['Last hour', 1],
        360 => ['Last 6 hours', 6],
        1440 => ['Last 24 hours', 24],
        10080 => ['Last 7 days', 168],
    ];

    public function __invoke(Request $request, MetricsRepository $metrics): View
    {
        $minutes = (int) $request->integer('range', 60);
        $minutes = array_key_exists($minutes, self::RANGES) ? $minutes : 60;
        [, $barMinutes] = self::RANGES[$minutes];

        return $this->page('metrics', 'Metrics', [
            'range' => $minutes,
            'ranges' => self::RANGES,
            'totals' => $metrics->totals($minutes),
            'series' => $this->group($metrics->series($minutes), $barMinutes),
            'perQueue' => $metrics->perQueue($minutes),
            'perJob' => $metrics->perJob(max(1, (int) ceil($minutes / 60))),
            'installed' => QueueMonitor::installed(),
        ]);
    }

    /**
     * Merges consecutive minute buckets into bars of N minutes.
     *
     * @param  list<array{bucket: CarbonImmutable, processed: int, failed: int, avg_runtime_ms: int}>  $series
     * @return list<array{bucket: CarbonImmutable, processed: int, failed: int, avg_runtime_ms: int}>
     */
    protected function group(array $series, int $size): array
    {
        if ($size <= 1) {
            return $series;
        }

        return collect($series)->chunk($size)->map(fn ($chunk) => [
            'bucket' => $chunk->first()['bucket'],
            'processed' => $chunk->sum('processed'),
            'failed' => $chunk->sum('failed'),
            'avg_runtime_ms' => (int) round($chunk->where('avg_runtime_ms', '>', 0)->avg('avg_runtime_ms') ?? 0),
        ])->values()->all();
    }
}
