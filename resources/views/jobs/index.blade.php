@extends(\UptdPelita\QueueMonitor\QueueMonitor::layout())

@section('qm-subtitle')
    Finished job attempts recorded from your workers (kept {{ config('queue-monitor.retention.history') }} hours).
@endsection

@section('qm-content')
    @if(! $installed)
        <div class="{{ $ui('alert alert-info') }}">Run <code>php artisan migrate</code> and restart your workers to record job history.</div>
    @elseif(! $recording)
        <div class="{{ $ui('alert alert-warning') }}">History recording is disabled (<code>queue-monitor.record.history</code>).</div>
    @endif

    <div class="{{ $ui('section card') }}">
        <div class="{{ $ui('card-body') }}">
            <form method="get" action="{{ route('queue-monitor.jobs.index') }}" class="qm-filters">
                <div class="qm-grow">
                    <label class="{{ $ui('label') }}" for="qm-search">Search</label>
                    <input type="search" id="qm-search" name="search" value="{{ $filters['search'] }}" class="{{ $ui('input') }}" placeholder="Job class, exception text or UUID">
                </div>
                <div>
                    <label class="{{ $ui('label') }}" for="qm-status">Status</label>
                    <select id="qm-status" name="status" class="{{ $ui('select') }}">
                        <option value="">Any status</option>
                        @foreach($statuses as $status)
                            <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="{{ $ui('label') }}" for="qm-queue">Queue</label>
                    <select id="qm-queue" name="queue" class="{{ $ui('select') }}">
                        <option value="">All queues</option>
                        @foreach($queues as $queueName)
                            <option value="{{ $queueName }}" @selected($filters['queue'] === $queueName)>{{ $queueName }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="{{ $ui('toolbar') }}">
                    <button type="submit" class="{{ $ui('btn btn-primary') }}">Filter</button>
                    @if(array_filter($filters))
                        <a class="{{ $ui('btn btn-secondary') }}" href="{{ route('queue-monitor.jobs.index') }}">Reset</a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="{{ $ui('card') }}">
        @if($jobs->isEmpty())
            <div class="{{ $ui('empty') }}">No recorded jobs yet.</div>
        @else
            <div class="{{ $ui('table-wrap') }}">
                <table class="{{ $ui('table') }}">
                    <thead>
                    <tr>
                        <th>Job</th>
                        <th>Status</th>
                        <th>Queue</th>
                        <th class="qm-num">Attempt</th>
                        <th class="qm-num">Wait</th>
                        <th class="qm-num">Runtime</th>
                        <th>Finished</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($jobs as $job)
                        <tr>
                            <td>
                                <a class="{{ $ui('link') }}" href="{{ route('queue-monitor.jobs.show', $job->id) }}">{{ $job->name }}</a>
                                @if($job->exception)
                                    <span class="qm-truncate {{ $ui('small text-danger') }}">{{ \Illuminate\Support\Str::limit($job->exception, 160) }}</span>
                                @endif
                            </td>
                            <td><span class="{{ $ui->statusBadge($job->status) }}">{{ ucfirst($job->status) }}</span></td>
                            <td class="qm-nowrap">{{ $job->queue }}<div class="{{ $ui('muted small') }}">{{ $job->connection }}</div></td>
                            <td class="qm-num">{{ $job->attempts }}</td>
                            <td class="qm-num">{{ $fmt->milliseconds($job->wait_ms) }}</td>
                            <td class="qm-num">{{ $fmt->milliseconds($job->runtime_ms) }}</td>
                            <td class="qm-nowrap" title="{{ $fmt->datetime($job->finished_at) }}">{{ $fmt->relative($job->finished_at) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @include('queue-monitor::partials.pagination', ['paginator' => $jobs])
        @endif
    </div>
@endsection
