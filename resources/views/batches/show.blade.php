@extends(\UptdPelita\QueueMonitor\QueueMonitor::layout())

@php($status = $batch->cancelled() ? 'cancelled' : ($batch->finished() ? 'finished' : ($batch->hasFailures() ? 'failed' : 'running')))

@section('qm-subtitle')
    <span class="{{ $ui->statusBadge($status) }}">{{ ucfirst($status) }}</span> · {{ $batch->progress() }}% processed
@endsection

@section('qm-actions')
    <a class="{{ $ui('btn btn-secondary') }}" href="{{ route('queue-monitor.batches.index') }}">Back</a>
    @can('manageQueueMonitor')
        @if($batch->failedJobs > 0)
            <form method="post" action="{{ route('queue-monitor.batches.retry', $batch->id) }}" class="qm-inline-form">
                @csrf
                <button type="submit" class="{{ $ui('btn btn-primary') }}">Retry failed jobs</button>
            </form>
        @endif
        @if(! $batch->finished() && ! $batch->cancelled())
            <form method="post" action="{{ route('queue-monitor.batches.cancel', $batch->id) }}" class="qm-inline-form"
                  data-qm-confirm="Cancel this batch? Jobs that check $this->batch()->cancelled() stop; others still run."
                  data-qm-confirm-title="Cancel batch" data-qm-confirm-button="Cancel batch">
                @csrf
                <button type="submit" class="{{ $ui('btn btn-warning') }}">Cancel batch</button>
            </form>
        @endif
        <form method="post" action="{{ route('queue-monitor.batches.destroy', $batch->id) }}" class="qm-inline-form"
              data-qm-confirm="Delete this batch record? Queued jobs of the batch are not removed."
              data-qm-confirm-title="Delete batch" data-qm-confirm-button="Delete">
            @csrf
            @method('DELETE')
            <button type="submit" class="{{ $ui('btn btn-danger') }}">Delete</button>
        </form>
    @endcan
@endsection

@section('qm-content')
    <div class="qm-split">
        <div class="{{ $ui('card') }}">
            <div class="{{ $ui('card-header') }}"><h2 class="{{ $ui('card-title') }}">Failed jobs ({{ $fmt->number($batch->failedJobs) }})</h2></div>
            @if($failedJobs->isEmpty())
                <div class="{{ $ui('empty') }}">No failed jobs in this batch.</div>
            @else
                <div class="{{ $ui('table-wrap') }}">
                    <table class="{{ $ui('table') }}">
                        <thead><tr><th>Job</th><th>Exception</th></tr></thead>
                        <tbody>
                        @foreach($failedJobs as $entry)
                            <tr>
                                <td>
                                    @if($entry['job'])
                                        <a class="{{ $ui('link') }}" href="{{ route('queue-monitor.failed.show', $entry['job']->id) }}">{{ $entry['job']->name }}</a>
                                    @else
                                        <span class="{{ $ui('muted') }}">Record no longer exists</span>
                                    @endif
                                    <div class="{{ $ui('muted mono') }}">{{ $entry['id'] }}</div>
                                </td>
                                <td class="{{ $ui('small text-danger') }}">{{ $entry['job']?->exceptionSummary() }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        <div class="{{ $ui('card') }}">
            <div class="{{ $ui('card-header') }}"><h2 class="{{ $ui('card-title') }}">Details</h2></div>
            <div class="{{ $ui('card-body') }}">
                <div class="{{ $ui('progress') }}" style="margin-bottom:1rem"><div class="{{ $ui('progress-bar') }}" style="width: {{ $batch->progress() }}%"></div></div>
                <dl class="{{ $ui('dl') }}">
                    @foreach([
                        'ID' => $batch->id,
                        'Name' => $batch->name ?: '—',
                        'Total jobs' => $fmt->number($batch->totalJobs),
                        'Processed' => $fmt->number($batch->processedJobs()),
                        'Pending' => $fmt->number($batch->pendingJobs),
                        'Failed' => $fmt->number($batch->failedJobs),
                        'Created' => $fmt->datetime($batch->createdAt),
                        'Finished' => $fmt->datetime($batch->finishedAt),
                        'Cancelled' => $fmt->datetime($batch->cancelledAt),
                        'Allows failures' => ($batch->options['allowFailures'] ?? false) ? 'Yes' : 'No',
                    ] as $term => $value)
                        <dt class="{{ $ui('dt') }}">{{ $term }}</dt>
                        <dd class="{{ $ui('dd') }}">{{ $value }}</dd>
                    @endforeach
                </dl>
            </div>
        </div>
    </div>
@endsection
