@extends(\UptdPelita\QueueMonitor\QueueMonitor::layout())

@section('qm-subtitle')
    Throughput and runtime recorded from your workers.
@endsection

@section('qm-actions')
    <nav class="{{ $ui('toolbar') }}" aria-label="Range">
        @foreach($ranges as $minutes => [$label])
            <a class="{{ $ui('btn btn-sm '.($minutes === $range ? 'btn-primary' : 'btn-secondary')) }}" href="{{ route('queue-monitor.metrics', ['range' => $minutes]) }}">{{ $label }}</a>
        @endforeach
    </nav>
@endsection

@section('qm-content')
    @unless($installed)
        <div class="{{ $ui('alert alert-info') }}">Run <code>php artisan migrate</code> and restart your workers to record metrics.</div>
    @endunless

    <div class="{{ $ui('section grid') }}">
        @foreach([
            ['Processed', $fmt->number($totals['processed']), $totals['per_minute'].' per minute'],
            ['Failed', $fmt->number($totals['failed']), 'final failures'],
            ['Released', $fmt->number($totals['released']), 'retried later'],
            ['Avg runtime', $fmt->milliseconds($totals['avg_runtime_ms']), 'per attempt'],
            ['Max runtime', $fmt->milliseconds($totals['max_runtime_ms']), 'slowest attempt'],
            ['Avg wait', $fmt->milliseconds($totals['avg_wait_ms']), 'dispatch → start'],
        ] as [$label, $value, $hint])
            <div class="{{ $ui('grid-item') }}">
                <div class="{{ $ui('stat') }}">
                    <div class="{{ $ui('stat-label') }}">{{ $label }}</div>
                    <div class="{{ $ui('stat-value') }}">{{ $value }}</div>
                    <div class="{{ $ui('stat-hint') }}">{{ $hint }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="{{ $ui('section card') }}">
        <div class="{{ $ui('card-header') }}"><h2 class="{{ $ui('card-title') }}">Jobs per {{ $ranges[$range][1] === 1 ? 'minute' : $ranges[$range][1].' minutes' }}</h2></div>
        <div class="{{ $ui('card-body') }}">
            @include('queue-monitor::partials.chart', ['series' => $series, 'axisFormat' => $range > 1440 ? 'M d H:i' : 'H:i'])
        </div>
    </div>

    <div class="{{ $ui('section card') }}">
        <div class="{{ $ui('card-header') }}"><h2 class="{{ $ui('card-title') }}">By queue</h2></div>
        @if($perQueue->isEmpty())
            <div class="{{ $ui('empty') }}">No data for this range.</div>
        @else
            <div class="{{ $ui('table-wrap') }}">
                <table class="{{ $ui('table') }}">
                    <thead><tr><th>Queue</th><th class="qm-num">Processed</th><th class="qm-num">Failed</th><th class="qm-num">Released</th><th class="qm-num">Avg runtime</th><th class="qm-num">Max runtime</th><th class="qm-num">Avg wait</th></tr></thead>
                    <tbody>
                    @foreach($perQueue as $row)
                        <tr>
                            <td>{{ $row->queue }}<div class="{{ $ui('muted small') }}">{{ $row->connection }}</div></td>
                            <td class="qm-num">{{ $fmt->number($row->processed) }}</td>
                            <td class="qm-num">{{ $fmt->number($row->failed) }}</td>
                            <td class="qm-num">{{ $fmt->number($row->released) }}</td>
                            <td class="qm-num">{{ $fmt->milliseconds($row->avg_runtime_ms) }}</td>
                            <td class="qm-num">{{ $fmt->milliseconds($row->runtime_max) }}</td>
                            <td class="qm-num">{{ $fmt->milliseconds($row->avg_wait_ms) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="{{ $ui('card') }}">
        <div class="{{ $ui('card-header') }}"><h2 class="{{ $ui('card-title') }}">By job class</h2><span class="{{ $ui('muted small') }}">from recorded history</span></div>
        @if($perJob->isEmpty())
            <div class="{{ $ui('empty') }}">No data for this range.</div>
        @else
            <div class="{{ $ui('table-wrap') }}">
                <table class="{{ $ui('table') }}">
                    <thead><tr><th>Job</th><th class="qm-num">Attempts</th><th class="qm-num">Completed</th><th class="qm-num">Failed</th><th class="qm-num">Released</th><th class="qm-num">Avg runtime</th><th class="qm-num">Max runtime</th><th>Last run</th></tr></thead>
                    <tbody>
                    @foreach($perJob as $row)
                        <tr>
                            <td class="qm-break"><a class="{{ $ui('link') }}" href="{{ route('queue-monitor.jobs.index', ['search' => $row->name]) }}">{{ $row->name }}</a></td>
                            <td class="qm-num">{{ $fmt->number($row->total) }}</td>
                            <td class="qm-num">{{ $fmt->number($row->completed) }}</td>
                            <td class="qm-num @if($row->failed > 0) {{ $ui('text-danger') }} @endif">{{ $fmt->number($row->failed) }}</td>
                            <td class="qm-num">{{ $fmt->number($row->released) }}</td>
                            <td class="qm-num">{{ $fmt->milliseconds($row->avg_runtime_ms) }}</td>
                            <td class="qm-num">{{ $fmt->milliseconds($row->max_runtime_ms) }}</td>
                            <td class="qm-nowrap">{{ $fmt->relative($row->last_run_at) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
