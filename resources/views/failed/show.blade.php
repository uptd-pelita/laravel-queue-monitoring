@extends(\UptdPelita\QueueMonitor\QueueMonitor::layout())

@section('qm-subtitle')
    Failed {{ $fmt->relative($job->failedAt) }} on {{ $job->connection }}:{{ $job->queue }}
@endsection

@section('qm-actions')
    <a class="{{ $ui('btn btn-secondary') }}" href="{{ route('queue-monitor.failed.index') }}">Back</a>
    @can('manageQueueMonitor')
        <form method="post" action="{{ route('queue-monitor.failed.retry', $job->id) }}" class="qm-inline-form {{ $ui('toolbar') }}">
            @csrf
            <input type="text" name="target_queue" class="{{ $ui('input') }}" style="width:12rem" placeholder="{{ $job->queue }}" aria-label="Retry onto queue (optional)" title="Leave empty to retry on the original queue">
            <button type="submit" class="{{ $ui('btn btn-primary') }}">Retry</button>
        </form>
        <form method="post" action="{{ route('queue-monitor.failed.destroy', $job->id) }}" class="qm-inline-form"
              data-qm-confirm="Delete the failed record of {{ $job->name }}? It cannot be retried afterwards."
              data-qm-confirm-title="Delete failed job" data-qm-confirm-button="Delete">
            @csrf
            @method('DELETE')
            <button type="submit" class="{{ $ui('btn btn-danger') }}">Delete</button>
        </form>
    @endcan
@endsection

@section('qm-content')
    <div class="qm-split">
        <div class="qm-stack">
            <div class="{{ $ui('card') }}">
                <div class="{{ $ui('card-header') }}"><h2 class="{{ $ui('card-title') }}">Exception</h2></div>
                <div class="{{ $ui('card-body') }}">
                    <p class="{{ $ui('text-danger') }} qm-break" style="margin-top:0"><strong>{{ $job->exceptionSummary(500) }}</strong></p>
                    @include('queue-monitor::partials.code', ['id' => 'qm-exception', 'content' => $exception])
                </div>
            </div>
            @if($presented['command'] !== null || $presented['command_note'])
                <div class="{{ $ui('card') }}">
                    <div class="{{ $ui('card-header') }}"><h2 class="{{ $ui('card-title') }}">Job data</h2></div>
                    <div class="{{ $ui('card-body') }}">
                        @if($presented['command_note'])
                            <div class="{{ $ui('alert alert-info') }}">{{ $presented['command_note'] }}</div>
                        @endif
                        @if($presented['command'] !== null)
                            @include('queue-monitor::partials.code', ['id' => 'qm-job-data', 'content' => $presented['command']])
                        @endif
                    </div>
                </div>
            @endif
            <div class="{{ $ui('card') }}">
                <div class="{{ $ui('card-header') }}"><h2 class="{{ $ui('card-title') }}">Payload</h2></div>
                <div class="{{ $ui('card-body') }}">
                    @include('queue-monitor::partials.code', ['id' => 'qm-payload', 'content' => $presented['payload']])
                </div>
            </div>
        </div>
        <div class="qm-stack">
            <div class="{{ $ui('card') }}">
                <div class="{{ $ui('card-header') }}"><h2 class="{{ $ui('card-title') }}">Details</h2></div>
                <div class="{{ $ui('card-body') }}">
                    <dl class="{{ $ui('dl') }}">
                        @foreach([
                            'ID' => $job->id,
                            'UUID' => $job->payload['uuid'] ?? '—',
                            'Job' => $job->name,
                            'Connection' => $job->connection,
                            'Queue' => $job->queue,
                            'Attempts' => $job->attempts() ?: '—',
                            'Max tries' => $job->payload['maxTries'] ?? '—',
                            'Timeout' => isset($job->payload['timeout']) ? $job->payload['timeout'].'s' : '—',
                            'Dispatched' => isset($job->payload['createdAt']) ? $fmt->datetime((int) $job->payload['createdAt']) : '—',
                            'Failed at' => $fmt->datetime($job->failedAt),
                        ] as $term => $value)
                            <dt class="{{ $ui('dt') }}">{{ $term }}</dt>
                            <dd class="{{ $ui('dd') }}">{{ $value }}</dd>
                        @endforeach
                    </dl>
                </div>
            </div>
            @if($attempts->isNotEmpty())
                <div class="{{ $ui('card') }}">
                    <div class="{{ $ui('card-header') }}"><h2 class="{{ $ui('card-title') }}">Recorded attempts</h2></div>
                    <div class="{{ $ui('table-wrap') }}">
                        <table class="{{ $ui('table') }}">
                            <thead><tr><th>#</th><th>Status</th><th class="qm-num">Runtime</th><th>Finished</th></tr></thead>
                            <tbody>
                            @foreach($attempts as $attempt)
                                <tr>
                                    <td><a class="{{ $ui('link') }}" href="{{ route('queue-monitor.jobs.show', $attempt->id) }}">{{ $attempt->attempts }}</a></td>
                                    <td><span class="{{ $ui->statusBadge($attempt->status) }}">{{ ucfirst($attempt->status) }}</span></td>
                                    <td class="qm-num">{{ $fmt->milliseconds($attempt->runtime_ms) }}</td>
                                    <td class="qm-nowrap">{{ $fmt->relative($attempt->finished_at) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
