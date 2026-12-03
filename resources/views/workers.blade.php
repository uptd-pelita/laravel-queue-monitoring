@extends(\UptdPelita\QueueMonitor\QueueMonitor::layout())

@section('qm-subtitle')
    Processes running <code>queue:work</code> that report a heartbeat every {{ config('queue-monitor.heartbeat_seconds') }}s.
@endsection

@section('qm-actions')
    @can('manageQueueMonitor')
        @if($workers->where('online', false)->isNotEmpty())
            <form method="post" action="{{ route('queue-monitor.workers.forget-offline') }}" class="qm-inline-form">
                @csrf
                @method('DELETE')
                <button type="submit" class="{{ $ui('btn btn-secondary') }}">Remove offline</button>
            </form>
        @endif
        <form method="post" action="{{ route('queue-monitor.restart-workers') }}" class="qm-inline-form"
              data-qm-confirm="Every queue worker exits after finishing its current job. Workers are only started again if a process manager (Supervisor, systemd, Docker restart policy) runs them."
              data-qm-confirm-title="Stop / restart all workers" data-qm-confirm-button="Send restart signal">
            @csrf
            <button type="submit" class="{{ $ui('btn btn-danger') }}">Restart all workers</button>
        </form>
    @endcan
@endsection

@section('qm-content')
    @if(! $installed)
        <div class="{{ $ui('alert alert-info') }}">Run <code>php artisan migrate</code> and restart your workers to see them here.</div>
    @elseif(! $recording)
        <div class="{{ $ui('alert alert-warning') }}">Worker recording is disabled (<code>queue-monitor.record.workers</code>).</div>
    @endif

    <div id="qm-workers-live" data-qm-live>
        <div class="{{ $ui('card') }}">
            @if($workers->isEmpty())
                <div class="{{ $ui('empty') }}">No workers have reported yet. Start one with <code>php artisan queue:work</code> (restart existing workers after installing).</div>
            @else
                <div class="{{ $ui('table-wrap') }}">
                    <table class="{{ $ui('table') }}">
                        <thead>
                        <tr>
                            <th>Worker</th>
                            <th>Status</th>
                            <th>Queues</th>
                            <th>Current job</th>
                            <th class="qm-num">Processed</th>
                            <th class="qm-num">Memory</th>
                            <th>Started</th>
                            <th>Last seen</th>
                            <th class="qm-num">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($workers as $worker)
                            @php($status = ! $worker->online ? 'offline' : ($worker->stop_requested ? 'stopping' : $worker->status))
                            <tr>
                                <td class="{{ $ui('mono') }}">{{ $worker->hostname }}<div class="{{ $ui('muted small') }}">pid {{ $worker->pid }}</div></td>
                                <td><span class="{{ $ui->statusBadge($status) }}">{{ ucfirst($status) }}</span></td>
                                <td>{{ $worker->queue }}<div class="{{ $ui('muted small') }}">{{ $worker->connection }}</div></td>
                                <td class="qm-break">
                                    @if($worker->status === 'busy' && $worker->current_job)
                                        {{ $worker->current_job }}
                                        <div class="{{ $ui('muted small') }}">since {{ $fmt->relative($worker->job_started_at) }}</div>
                                    @else
                                        <span class="{{ $ui('muted') }}">—</span>
                                    @endif
                                </td>
                                <td class="qm-num">{{ $fmt->number($worker->jobs_processed) }}</td>
                                <td class="qm-num">{{ $worker->memory_mb }} MB</td>
                                <td class="qm-nowrap">{{ $fmt->relative($worker->started_at) }}</td>
                                <td class="qm-nowrap" title="{{ $fmt->datetime($worker->last_seen_at) }}">{{ $fmt->relative($worker->last_seen_at) }}</td>
                                <td>
                                    <div class="qm-row-actions">
                                        @can('manageQueueMonitor')
                                            @if($worker->online && ! $worker->stop_requested)
                                                <form method="post" action="{{ route('queue-monitor.workers.stop', $worker->id) }}" class="qm-inline-form"
                                                      data-qm-confirm="Stop worker {{ $worker->id }}? It exits after its current job. A process manager may start a replacement."
                                                      data-qm-confirm-title="Stop worker" data-qm-confirm-button="Stop worker">
                                                    @csrf
                                                    <button type="submit" class="{{ $ui('btn btn-danger btn-sm') }}">Stop</button>
                                                </form>
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
