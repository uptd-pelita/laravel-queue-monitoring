@extends(\UptdPelita\QueueMonitor\QueueMonitor::layout())

@section('qm-subtitle')
    Every action taken from this dashboard (kept {{ (int) (config('queue-monitor.retention.audits') / 24) }} days).
@endsection

@section('qm-content')
    @unless($installed)
        <div class="{{ $ui('alert alert-info') }}">Run <code>php artisan migrate</code> to store the audit log. Actions are still written to the application log.</div>
    @endunless

    <div class="{{ $ui('section card') }}">
        <div class="{{ $ui('card-body') }}">
            <form method="get" action="{{ route('queue-monitor.audit') }}" class="qm-filters">
                <div class="qm-grow">
                    <label class="{{ $ui('label') }}" for="qm-search">Search</label>
                    <input type="search" id="qm-search" name="search" value="{{ $filters['search'] }}" class="{{ $ui('input') }}" placeholder="User, queue or target">
                </div>
                <div>
                    <label class="{{ $ui('label') }}" for="qm-action">Action</label>
                    <select id="qm-action" name="action" class="{{ $ui('select') }}">
                        <option value="">Any action</option>
                        @foreach($actions as $action)
                            <option value="{{ $action }}" @selected($filters['action'] === $action)>{{ $action }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="{{ $ui('toolbar') }}">
                    <button type="submit" class="{{ $ui('btn btn-primary') }}">Filter</button>
                    @if(array_filter($filters))
                        <a class="{{ $ui('btn btn-secondary') }}" href="{{ route('queue-monitor.audit') }}">Reset</a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="{{ $ui('card') }}">
        @if($entries->isEmpty())
            <div class="{{ $ui('empty') }}">No actions recorded.</div>
        @else
            <div class="{{ $ui('table-wrap') }}">
                <table class="{{ $ui('table') }}">
                    <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Queue</th><th>Target</th><th>Details</th><th>IP</th></tr></thead>
                    <tbody>
                    @foreach($entries as $entry)
                        <tr>
                            <td class="qm-nowrap" title="{{ $fmt->relative($entry->created_at) }}">{{ $fmt->datetime($entry->created_at) }}</td>
                            <td>{{ $entry->user_name ?? 'Guest' }}</td>
                            <td><span class="{{ $ui('badge badge-neutral') }}">{{ $entry->action }}</span></td>
                            <td class="qm-nowrap">{{ $entry->connection ? $entry->connection.':' : '' }}{{ $entry->queue ?? '—' }}</td>
                            <td class="{{ $ui('mono') }} qm-break">{{ $entry->target ?? '—' }}</td>
                            <td class="{{ $ui('mono') }} qm-break">{{ $entry->meta ?? '' }}</td>
                            <td class="{{ $ui('mono') }}">{{ $entry->ip }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @include('queue-monitor::partials.pagination', ['paginator' => $entries])
        @endif
    </div>
@endsection
