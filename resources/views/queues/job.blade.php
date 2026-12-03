@extends(\UptdPelita\QueueMonitor\QueueMonitor::layout())

@section('qm-subtitle')
    {{ $job->state->label() }} on {{ $connection }}:{{ $queue }}
@endsection

@section('qm-actions')
    <a class="{{ $ui('btn btn-secondary') }}" href="{{ route('queue-monitor.queues.show', ['connection' => $connection, 'queue' => $queue, 'state' => $job->state->value]) }}">Back to queue</a>
    @can('manageQueueMonitor')
        <form method="post" action="{{ route('queue-monitor.queues.jobs.destroy', ['connection' => $connection, 'queue' => $queue, 'state' => $job->state->value, 'job' => $job->id]) }}" class="qm-inline-form"
              data-qm-confirm="Delete {{ $job->name }} from {{ $connection }}:{{ $queue }}? The job will never run. This cannot be undone."
              data-qm-confirm-title="Delete job" data-qm-confirm-button="Delete job">
            @csrf
            @method('DELETE')
            <button type="submit" class="{{ $ui('btn btn-danger') }}">Delete job</button>
        </form>
    @endcan
@endsection

@section('qm-content')
    <div class="qm-split">
        <div class="qm-stack">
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
                    @include('queue-monitor::partials.code', ['id' => 'qm-job-payload', 'content' => $presented['payload']])
                </div>
            </div>
        </div>
        <div class="{{ $ui('card') }}">
            <div class="{{ $ui('card-header') }}"><h2 class="{{ $ui('card-title') }}">Details</h2></div>
            <div class="{{ $ui('card-body') }}">
                <dl class="{{ $ui('dl') }}">
                    @foreach([
                        'ID' => $job->id,
                        'UUID' => $job->uuid ?? '—',
                        'Job' => $job->name,
                        'Connection' => $connection,
                        'Queue' => $queue,
                        'State' => $job->state->label(),
                        'Attempts' => $job->attempts,
                        'Max tries' => $job->payload['maxTries'] ?? '—',
                        'Timeout' => isset($job->payload['timeout']) ? $job->payload['timeout'].'s' : '—',
                        'Dispatched' => $fmt->datetime($job->createdAt),
                        'Available at' => $fmt->datetime($job->availableAt),
                        'Reserved at' => $fmt->datetime($job->reservedAt),
                    ] as $term => $value)
                        <dt class="{{ $ui('dt') }}">{{ $term }}</dt>
                        <dd class="{{ $ui('dd') }}">{{ $value }}</dd>
                    @endforeach
                </dl>
            </div>
        </div>
    </div>
@endsection
