@extends(\UptdPelita\QueueMonitor\QueueMonitor::layout())

@section('qm-subtitle')
    Job batches dispatched with <code>Bus::batch()</code>.
@endsection

@section('qm-content')
    @if(! $available)
        <div class="{{ $ui('alert alert-info') }}">The job batches table does not exist. Create it with <code>php artisan make:queue-batches-table</code> and <code>php artisan migrate</code>.</div>
    @else
        <div class="{{ $ui('card') }}">
            @if($batches === [])
                <div class="{{ $ui('empty') }}">No batches.</div>
            @else
                <div class="{{ $ui('table-wrap') }}">
                    <table class="{{ $ui('table') }}">
                        <thead>
                        <tr>
                            <th>Batch</th>
                            <th>Status</th>
                            <th style="min-width:10rem">Progress</th>
                            <th class="qm-num">Total</th>
                            <th class="qm-num">Pending</th>
                            <th class="qm-num">Failed</th>
                            <th>Created</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($batches as $batch)
                            @php($status = $batch->cancelled() ? 'cancelled' : ($batch->finished() ? 'finished' : ($batch->hasFailures() ? 'failed' : 'running')))
                            <tr>
                                <td>
                                    <a class="{{ $ui('link') }}" href="{{ route('queue-monitor.batches.show', $batch->id) }}">{{ $batch->name ?: 'Unnamed batch' }}</a>
                                    <div class="{{ $ui('muted mono') }}">{{ $batch->id }}</div>
                                </td>
                                <td><span class="{{ $ui->statusBadge($status) }}">{{ ucfirst($status) }}</span></td>
                                <td>
                                    <div class="{{ $ui('progress') }}" role="progressbar" aria-valuenow="{{ $batch->progress() }}" aria-valuemin="0" aria-valuemax="100">
                                        <div class="{{ $ui('progress-bar') }}" style="width: {{ $batch->progress() }}%"></div>
                                    </div>
                                    <div class="{{ $ui('muted small') }}">{{ $batch->progress() }}%</div>
                                </td>
                                <td class="qm-num">{{ $fmt->number($batch->totalJobs) }}</td>
                                <td class="qm-num">{{ $fmt->number($batch->pendingJobs) }}</td>
                                <td class="qm-num">{{ $fmt->number($batch->failedJobs) }}</td>
                                <td class="qm-nowrap" title="{{ $fmt->datetime($batch->createdAt) }}">{{ $fmt->relative($batch->createdAt) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="{{ $ui('pagination') }}">
                    <span>
                        @unless($isFirstPage)
                            <a class="{{ $ui('btn btn-secondary btn-sm') }}" href="{{ route('queue-monitor.batches.index') }}">Newest</a>
                        @endunless
                    </span>
                    @if($next)
                        <a class="{{ $ui('btn btn-secondary btn-sm') }}" href="{{ route('queue-monitor.batches.index', ['before' => $next]) }}">Older</a>
                    @endif
                </div>
            @endif
        </div>
    @endif
@endsection
