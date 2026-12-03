@extends(\UptdPelita\QueueMonitor\QueueMonitor::layout())

@section('qm-subtitle')
    <span class="{{ $ui->statusBadge($job->status) }}">{{ ucfirst($job->status) }}</span>
    on {{ $job->connection }}:{{ $job->queue }} · finished {{ $fmt->relative($job->finished_at) }}
@endsection

@section('qm-actions')
    <a class="{{ $ui('btn btn-secondary') }}" href="{{ route('queue-monitor.jobs.index') }}">Back</a>
    @if($failed)
        <a class="{{ $ui('btn btn-primary') }}" href="{{ route('queue-monitor.failed.show', $failed->id) }}">Open failed job</a>
    @endif
@endsection

@section('qm-content')
    <div class="qm-split">
        <div class="qm-stack">
            @if($exception)
                <div class="{{ $ui('card') }}">
                    <div class="{{ $ui('card-header') }}"><h2 class="{{ $ui('card-title') }}">Exception</h2></div>
                    <div class="{{ $ui('card-body') }}">
                        @include('queue-monitor::partials.code', ['id' => 'qm-exception', 'content' => $exception])
                        @if($job->status === 'failed' && ! $failed)
                            <p class="{{ $ui('muted small') }}">The full stack trace and payload are in the failed job store, unless the record was retried or deleted.</p>
                        @endif
                    </div>
                </div>
            @endif
            <div class="{{ $ui('card') }}">
                <div class="{{ $ui('card-header') }}"><h2 class="{{ $ui('card-title') }}">All recorded attempts</h2></div>
                <div class="{{ $ui('table-wrap') }}">
                    <table class="{{ $ui('table') }}">
                        <thead><tr><th>#</th><th>Status</th><th>Worker</th><th class="qm-num">Wait</th><th class="qm-num">Runtime</th><th>Started</th></tr></thead>
                        <tbody>
                        @foreach($attempts as $attempt)
                            <tr>
                                <td>
                                    @if((int) $attempt->id === (int) $job->id)
                                        <strong>{{ $attempt->attempts }}</strong>
                                    @else
                                        <a class="{{ $ui('link') }}" href="{{ route('queue-monitor.jobs.show', $attempt->id) }}">{{ $attempt->attempts }}</a>
                                    @endif
                                </td>
                                <td><span class="{{ $ui->statusBadge($attempt->status) }}">{{ ucfirst($attempt->status) }}</span></td>
                                <td class="{{ $ui('mono') }}">{{ $attempt->worker }}</td>
                                <td class="qm-num">{{ $fmt->milliseconds($attempt->wait_ms) }}</td>
                                <td class="qm-num">{{ $fmt->milliseconds($attempt->runtime_ms) }}</td>
                                <td class="qm-nowrap">{{ $fmt->datetime($attempt->started_at) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="{{ $ui('card') }}">
            <div class="{{ $ui('card-header') }}"><h2 class="{{ $ui('card-title') }}">Details</h2></div>
            <div class="{{ $ui('card-body') }}">
                <dl class="{{ $ui('dl') }}">
                    @foreach([
                        'Job' => $job->name,
                        'UUID' => $job->uuid ?? '—',
                        'Queue job ID' => $job->job_id ?? '—',
                        'Connection' => $job->connection,
                        'Queue' => $job->queue,
                        'Status' => ucfirst($job->status),
                        'Attempt' => $job->attempts,
                        'Worker' => $job->worker ?? '—',
                        'Dispatched' => $fmt->datetime($job->queued_at),
                        'Started' => $fmt->datetime($job->started_at),
                        'Finished' => $fmt->datetime($job->finished_at),
                        'Wait' => $fmt->milliseconds($job->wait_ms),
                        'Runtime' => $fmt->milliseconds($job->runtime_ms),
                    ] as $term => $value)
                        <dt class="{{ $ui('dt') }}">{{ $term }}</dt>
                        <dd class="{{ $ui('dd') }}">{{ $value }}</dd>
                    @endforeach
                </dl>
            </div>
        </div>
    </div>
@endsection
