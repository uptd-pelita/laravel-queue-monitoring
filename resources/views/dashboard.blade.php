@extends(\UptdPelita\QueueMonitor\QueueMonitor::layout())

@section('qm-subtitle')
    {{ $snapshots->count() }} queue(s) on {{ $snapshots->pluck('connection')->unique()->count() }} connection(s) · refreshed {{ now()->format('H:i:s') }}
@endsection

@section('qm-actions')
    @can('manageQueueMonitor')
        @if($allPaused)
            <form method="post" action="{{ route('queue-monitor.resume-all') }}" class="qm-inline-form">
                @csrf
                <button type="submit" class="{{ $ui('btn btn-success') }}">Resume all</button>
            </form>
        @else
            <form method="post" action="{{ route('queue-monitor.pause-all') }}" class="qm-inline-form"
                  data-qm-confirm="Workers on every connection stop taking new jobs until you resume. Running jobs finish normally."
                  data-qm-confirm-title="Pause all queues" data-qm-confirm-button="Pause all">
                @csrf
                <button type="submit" class="{{ $ui('btn btn-warning') }}">Pause all</button>
            </form>
        @endif
        <form method="post" action="{{ route('queue-monitor.restart-workers') }}" class="qm-inline-form"
              data-qm-confirm="Every queue worker exits after finishing its current job. Workers are only started again if a process manager (Supervisor, systemd, Docker restart policy) runs them."
              data-qm-confirm-title="Stop / restart workers" data-qm-confirm-button="Send restart signal">
            @csrf
            <button type="submit" class="{{ $ui('btn btn-danger') }}">Restart workers</button>
        </form>
    @endcan
@endsection

@section('qm-content')
    @unless(\UptdPelita\QueueMonitor\QueueMonitor::installed())
        <div class="{{ $ui('alert alert-info') }}">Run <code>php artisan migrate</code> and restart your workers to enable job history, metrics, the worker list and the audit log.</div>
    @endunless

    <div id="qm-dashboard-live" data-qm-live>
        @if($allPaused)
            <div class="{{ $ui('alert alert-warning') }}">All queues are paused. No worker takes new jobs until you click <strong>Resume all</strong>.</div>
        @endif

        <div class="{{ $ui('section grid') }}">
            @foreach([
                ['Pending', $fmt->number($totals['pending']), 'max wait '.$fmt->seconds($totals['max_wait_seconds'])],
                ['Delayed', $fmt->number($totals['delayed']), 'scheduled for later'],
                ['Running', $fmt->number($totals['reserved']), 'reserved by workers'],
                ['Failed', $fmt->number($totals['failed']), $fmt->number($totals['failed_last_hour']).' in the last hour'],
                ['Processed / hour', $fmt->number($metrics['processed']), $metrics['per_minute'].'/min · avg '.$fmt->milliseconds($metrics['avg_runtime_ms'])],
                ['Workers', $fmt->number($totals['workers']), $totals['busy_workers'].' busy'],
            ] as [$label, $value, $hint])
                <div class="{{ $ui('grid-item') }}">
                    <div class="{{ $ui('stat') }}">
                        <div class="{{ $ui('stat-label') }}">{{ $label }}</div>
                        <div class="{{ $ui('stat-value') }} @if($label === 'Failed' && $totals['failed'] > 0) {{ $ui('text-danger') }} @endif">{{ $value }}</div>
                        <div class="{{ $ui('stat-hint') }}">{{ $hint }}</div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="{{ $ui('section card') }}">
            <div class="{{ $ui('card-header') }}">
                <h2 class="{{ $ui('card-title') }}">Throughput · last 60 minutes</h2>
                <a class="{{ $ui('link small') }}" href="{{ route('queue-monitor.metrics') }}">All metrics</a>
            </div>
            <div class="{{ $ui('card-body') }}">
                @include('queue-monitor::partials.chart', ['series' => $series])
            </div>
        </div>

        <div class="{{ $ui('section card') }}">
            <div class="{{ $ui('card-header') }}">
                <h2 class="{{ $ui('card-title') }}">Queues</h2>
            </div>
            @if($snapshots->isEmpty())
                <div class="{{ $ui('empty') }}">No queues are monitored. Configure <code>queue-monitor.connections</code>.</div>
            @else
                <div class="{{ $ui('table-wrap') }}">
                    <table class="{{ $ui('table') }}">
                        <thead>
                        <tr>
                            <th>Queue</th>
                            <th>Status</th>
                            <th class="qm-num">Pending</th>
                            <th class="qm-num">Delayed</th>
                            <th class="qm-num">Running</th>
                            <th class="qm-num">Failed</th>
                            <th>Oldest wait</th>
                            <th class="qm-num">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($snapshots as $snapshot)
                            <tr>
                                <td>
                                    <a class="{{ $ui('link') }}" href="{{ route('queue-monitor.queues.show', ['connection' => $snapshot->connection, 'queue' => $snapshot->queue]) }}">{{ $snapshot->queue }}</a>
                                    <div class="{{ $ui('muted small') }}">{{ $snapshot->connection }} · {{ $snapshot->driver }}</div>
                                </td>
                                <td>
                                    @if($snapshot->error)
                                        <span class="{{ $ui('badge badge-danger') }}" title="{{ $snapshot->error }}">Unreachable</span>
                                    @elseif($snapshot->paused || $allPaused)
                                        <span class="{{ $ui('badge badge-warning') }}">Paused</span>
                                    @else
                                        <span class="{{ $ui('badge badge-success') }}">Active</span>
                                    @endif
                                </td>
                                <td class="qm-num">{{ $fmt->number($snapshot->pending) }}</td>
                                <td class="qm-num">{{ $fmt->number($snapshot->delayed) }}</td>
                                <td class="qm-num">{{ $fmt->number($snapshot->reserved) }}</td>
                                <td class="qm-num">
                                    @if($snapshot->failed > 0)
                                        <a class="{{ $ui('link text-danger') }}" href="{{ route('queue-monitor.failed.index', ['queue' => $snapshot->queue, 'connection' => $snapshot->connection]) }}">{{ $fmt->number($snapshot->failed) }}</a>
                                    @else
                                        0
                                    @endif
                                </td>
                                <td class="qm-nowrap">{{ $fmt->seconds($snapshot->waitSeconds()) }}</td>
                                <td>
                                    <div class="qm-row-actions">
                                        <a class="{{ $ui('btn btn-secondary btn-sm') }}" href="{{ route('queue-monitor.queues.show', ['connection' => $snapshot->connection, 'queue' => $snapshot->queue]) }}">View</a>
                                        @unless($snapshot->error)
                                            @include('queue-monitor::partials.queue-actions', ['snapshot' => $snapshot, 'compact' => true])
                                        @endunless
                                    </div>
                                </td>
                            </tr>
                            @if($snapshot->error)
                                <tr>
                                    <td colspan="8" class="{{ $ui('small text-danger') }}">{{ \Illuminate\Support\Str::limit($snapshot->error, 300) }}</td>
                                </tr>
                            @endif
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
