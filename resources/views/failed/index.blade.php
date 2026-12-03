@extends(\UptdPelita\QueueMonitor\QueueMonitor::layout())

@section('qm-subtitle')
    {{ $fmt->number($jobs->total()) }} failed job(s){{ $filtered ? ' match the filters' : '' }}
@endsection

@section('qm-actions')
    <a class="{{ $ui('btn btn-secondary') }}" href="{{ route('queue-monitor.failed.export', array_filter($filters)) }}">Export CSV</a>
    @can('manageQueueMonitor')
        @if($jobs->total() > 0)
            <form method="post" action="{{ route('queue-monitor.failed.retry-many') }}" class="qm-inline-form"
                  data-qm-confirm="Push {{ $fmt->number($jobs->total()) }} failed job(s){{ $filtered ? ' matching the filters' : '' }} back onto their queue?"
                  data-qm-confirm-title="Retry {{ $filtered ? 'filtered' : 'all' }} jobs" data-qm-confirm-button="Retry jobs">
                @csrf
                <input type="hidden" name="scope" value="filtered">
                @foreach(array_filter($filters) as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <button type="submit" class="{{ $ui('btn btn-primary') }}">Retry {{ $filtered ? 'filtered' : 'all' }}</button>
            </form>
            <form method="post" action="{{ route('queue-monitor.failed.flush') }}" class="qm-inline-form {{ $ui('toolbar') }}"
                  data-qm-confirm="Permanently delete failed job records from the failed job store. They cannot be retried afterwards."
                  data-qm-confirm-title="Flush failed jobs" data-qm-confirm-input="FLUSH" data-qm-confirm-button="Flush">
                @csrf
                <select name="hours" class="{{ $ui('select') }}" style="width:auto" aria-label="Which failed jobs to flush">
                    <option value="">All failed jobs</option>
                    <option value="24">Older than 24 hours</option>
                    <option value="72">Older than 3 days</option>
                    <option value="168">Older than 7 days</option>
                    <option value="720">Older than 30 days</option>
                </select>
                <button type="submit" class="{{ $ui('btn btn-danger') }}">Flush</button>
            </form>
        @endif
    @endcan
@endsection

@section('qm-content')
    <div class="{{ $ui('section card') }}">
        <div class="{{ $ui('card-body') }}">
            <form method="get" action="{{ route('queue-monitor.failed.index') }}" class="qm-filters">
                <div class="qm-grow">
                    <label class="{{ $ui('label') }}" for="qm-search">Search</label>
                    <input type="search" id="qm-search" name="search" value="{{ $filters['search'] }}" class="{{ $ui('input') }}" placeholder="Job class, exception text or ID">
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
                @if($filters['connection'])
                    <input type="hidden" name="connection" value="{{ $filters['connection'] }}">
                @endif
                <div class="{{ $ui('toolbar') }}">
                    <button type="submit" class="{{ $ui('btn btn-primary') }}">Filter</button>
                    @if($filtered)
                        <a class="{{ $ui('btn btn-secondary') }}" href="{{ route('queue-monitor.failed.index') }}">Reset</a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="{{ $ui('card') }}">
        @if($jobs->isEmpty())
            <div class="{{ $ui('empty') }}">{{ $filtered ? 'No failed jobs match the filters.' : 'No failed jobs. Nice.' }}</div>
        @else
            @can('manageQueueMonitor')
                <form method="post" id="qm-bulk" class="{{ $ui('card-header') }}" action="{{ route('queue-monitor.failed.retry-many') }}">
                    @csrf
                    <div class="{{ $ui('toolbar') }}">
                        <span class="{{ $ui('muted small') }}"><span data-qm-selected-count>0</span> selected</span>
                        <input type="text" name="target_queue" class="{{ $ui('input') }}" style="width:14rem" placeholder="Retry onto queue (optional)" aria-label="Target queue for retry">
                        <button type="submit" class="{{ $ui('btn btn-primary btn-sm') }}" data-qm-needs-selection disabled>Retry selected</button>
                        <button type="submit" class="{{ $ui('btn btn-danger btn-sm') }}" data-qm-needs-selection disabled
                                formaction="{{ route('queue-monitor.failed.forget-many') }}"
                                data-qm-confirm="Delete the selected failed job records? They cannot be retried afterwards."
                                data-qm-confirm-title="Delete selected" data-qm-confirm-button="Delete">Delete selected</button>
                    </div>
                </form>
            @endcan
            <div class="{{ $ui('table-wrap') }}">
                <table class="{{ $ui('table') }}">
                    <thead>
                    <tr>
                        @can('manageQueueMonitor')
                            <th style="width:1%"><input type="checkbox" class="{{ $ui('checkbox') }}" data-qm-check-all aria-label="Select all on this page"></th>
                        @endcan
                        <th>Job</th>
                        <th>Queue</th>
                        <th class="qm-num">Attempts</th>
                        <th>Failed</th>
                        <th class="qm-num">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($jobs as $job)
                        <tr>
                            @can('manageQueueMonitor')
                                <td><input type="checkbox" class="{{ $ui('checkbox') }}" name="ids[]" value="{{ $job->id }}" form="qm-bulk" data-qm-check aria-label="Select {{ $job->name }}"></td>
                            @endcan
                            <td>
                                <a class="{{ $ui('link') }}" href="{{ route('queue-monitor.failed.show', $job->id) }}">{{ $job->name }}</a>
                                <span class="qm-truncate {{ $ui('small text-danger') }}" title="{{ $job->exceptionSummary(500) }}">{{ $job->exceptionSummary() }}</span>
                            </td>
                            <td class="qm-nowrap">{{ $job->queue }}<div class="{{ $ui('muted small') }}">{{ $job->connection }}</div></td>
                            <td class="qm-num">{{ $job->attempts() ?: '—' }}</td>
                            <td class="qm-nowrap" title="{{ $fmt->datetime($job->failedAt) }}">{{ $fmt->relative($job->failedAt) }}</td>
                            <td>
                                <div class="qm-row-actions">
                                    <a class="{{ $ui('btn btn-secondary btn-sm') }}" href="{{ route('queue-monitor.failed.show', $job->id) }}">Details</a>
                                    @can('manageQueueMonitor')
                                        <form method="post" action="{{ route('queue-monitor.failed.retry', $job->id) }}" class="qm-inline-form">
                                            @csrf
                                            <button type="submit" class="{{ $ui('btn btn-primary btn-sm') }}">Retry</button>
                                        </form>
                                        <form method="post" action="{{ route('queue-monitor.failed.destroy', $job->id) }}" class="qm-inline-form"
                                              data-qm-confirm="Delete the failed record of {{ $job->name }}? It cannot be retried afterwards."
                                              data-qm-confirm-title="Delete failed job" data-qm-confirm-button="Delete">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="{{ $ui('btn btn-danger btn-sm') }}">Delete</button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @include('queue-monitor::partials.pagination', ['paginator' => $jobs])
        @endif
    </div>
@endsection
