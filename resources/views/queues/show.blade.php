@extends(\UptdPelita\QueueMonitor\QueueMonitor::layout())

@section('qm-subtitle')
    Connection <strong>{{ $connection }}</strong> · driver {{ $snapshot->driver }}
    @if($snapshot->paused) · <span class="{{ $ui('badge badge-warning') }}">Paused</span> @endif
@endsection

@section('qm-actions')
    <a class="{{ $ui('btn btn-secondary') }}" href="{{ route('queue-monitor.dashboard') }}">Back</a>
    @unless($snapshot->error)
        @include('queue-monitor::partials.queue-actions', ['snapshot' => $snapshot, 'withDuration' => true])
    @endunless
@endsection

@section('qm-content')
    @php($routeParams = ['connection' => $connection, 'queue' => $queue])
    <div id="qm-queue-live" data-qm-live>
        @if($error)
            <div class="{{ $ui('alert alert-danger') }}">This queue cannot be read: {{ $error }}</div>
        @endif

        <div class="{{ $ui('section grid') }}">
            @foreach([
                ['Pending', $fmt->number($snapshot->pending)],
                ['Delayed', $fmt->number($snapshot->delayed)],
                ['Running', $fmt->number($snapshot->reserved)],
                ['Failed', $fmt->number($snapshot->failed)],
                ['Oldest wait', $fmt->seconds($snapshot->waitSeconds())],
            ] as [$label, $value])
                <div class="{{ $ui('grid-item') }}">
                    <div class="{{ $ui('stat') }}">
                        <div class="{{ $ui('stat-label') }}">{{ $label }}</div>
                        <div class="{{ $ui('stat-value') }}">{{ $value }}</div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="{{ $ui('section card') }}">
            <div class="{{ $ui('card-header') }}">
                <h2 class="{{ $ui('card-title') }}">Throughput · last 60 minutes</h2>
            </div>
            <div class="{{ $ui('card-body') }}">
                @include('queue-monitor::partials.chart', ['series' => $series])
            </div>
        </div>

        <div class="{{ $ui('section card') }}">
            <div class="{{ $ui('card-body') }}" style="padding-bottom:0">
                <nav class="{{ $ui('tabs') }}" aria-label="Job state">
                    @foreach(\UptdPelita\QueueMonitor\Enums\JobState::cases() as $tab)
                        @php($tabCount = match ($tab) { \UptdPelita\QueueMonitor\Enums\JobState::Pending => $snapshot->pending, \UptdPelita\QueueMonitor\Enums\JobState::Delayed => $snapshot->delayed, \UptdPelita\QueueMonitor\Enums\JobState::Reserved => $snapshot->reserved })
                        <a class="{{ $ui($tab === $state ? 'tab-active' : 'tab') }}" href="{{ route('queue-monitor.queues.show', $routeParams + ['state' => $tab->value]) }}">
                            {{ $tab->label() }} <span class="{{ $ui('badge badge-neutral') }}">{{ $fmt->number($tabCount) }}</span>
                        </a>
                    @endforeach
                </nav>
            </div>

            @if(! $snapshot->browsable)
                <div class="{{ $ui('empty') }}">The {{ $snapshot->driver }} driver does not allow listing individual jobs. Counters above are still live.</div>
            @elseif($jobs === null || $jobs->isEmpty())
                <div class="{{ $ui('empty') }}">No {{ strtolower($state->label()) }} jobs on this queue.</div>
            @else
                <div class="{{ $ui('table-wrap') }}">
                    <table class="{{ $ui('table') }}">
                        <thead>
                        <tr>
                            <th>Job</th>
                            <th class="qm-num">Attempts</th>
                            <th>Dispatched</th>
                            <th>{{ $state === \UptdPelita\QueueMonitor\Enums\JobState::Reserved ? 'Reserved' : 'Available' }}</th>
                            <th class="qm-num">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($jobs as $job)
                            @php($jobParams = $routeParams + ['state' => $state->value, 'job' => $job->id])
                            <tr>
                                <td>
                                    <a class="{{ $ui('link') }}" href="{{ route('queue-monitor.queues.job', $jobParams) }}">{{ $job->name }}</a>
                                    <div class="{{ $ui('muted mono') }}">{{ $job->uuid ?? $job->id }}</div>
                                </td>
                                <td class="qm-num">{{ $job->attempts }}</td>
                                <td class="qm-nowrap" title="{{ $fmt->datetime($job->createdAt) }}">{{ $fmt->relative($job->createdAt) }}</td>
                                <td class="qm-nowrap">
                                    @if($state === \UptdPelita\QueueMonitor\Enums\JobState::Reserved)
                                        <span title="{{ $fmt->datetime($job->reservedAt) }}">{{ $fmt->relative($job->reservedAt) }}</span>
                                    @else
                                        <span title="{{ $fmt->datetime($job->availableAt) }}">{{ $job->availableAt ? $fmt->relative($job->availableAt) : 'now' }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="qm-row-actions">
                                        <a class="{{ $ui('btn btn-secondary btn-sm') }}" href="{{ route('queue-monitor.queues.job', $jobParams) }}">Details</a>
                                        @can('manageQueueMonitor')
                                            <form method="post" action="{{ route('queue-monitor.queues.jobs.destroy', $jobParams) }}" class="qm-inline-form"
                                                  data-qm-confirm="Delete {{ $job->name }} from {{ $connection }}:{{ $queue }}? The job will never run. This cannot be undone."
                                                  data-qm-confirm-title="Delete job" data-qm-confirm-button="Delete job">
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
    </div>
@endsection
