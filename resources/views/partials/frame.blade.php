@php
    $flash = session(\UptdPelita\QueueMonitor\Http\Controllers\Controller::FLASH_KEY);
    $failedCount = rescue(fn () => app(\UptdPelita\QueueMonitor\Repositories\FailedJobRepository::class)->count(), 0, false);
    $navItems = [
        ['route' => 'queue-monitor.dashboard', 'active' => ['queue-monitor.dashboard', 'queue-monitor.queues.*'], 'label' => 'Dashboard'],
        ['route' => 'queue-monitor.jobs.index', 'active' => ['queue-monitor.jobs.*'], 'label' => 'Recent jobs'],
        ['route' => 'queue-monitor.failed.index', 'active' => ['queue-monitor.failed.*'], 'label' => 'Failed jobs', 'count' => $failedCount],
        ['route' => 'queue-monitor.batches.index', 'active' => ['queue-monitor.batches.*'], 'label' => 'Batches'],
        ['route' => 'queue-monitor.metrics', 'active' => ['queue-monitor.metrics'], 'label' => 'Metrics'],
        ['route' => 'queue-monitor.workers.index', 'active' => ['queue-monitor.workers.*'], 'label' => 'Workers'],
        ['route' => 'queue-monitor.audit', 'active' => ['queue-monitor.audit'], 'label' => 'Audit log'],
    ];
@endphp

<div class="{{ $ui('topbar') }}">
    <a class="{{ $ui('brand') }}" href="{{ route('queue-monitor.dashboard') }}">Queue monitor</a>
    <div class="{{ $ui('toolbar') }}">
        <button type="button" class="qm-live" data-qm-live-toggle aria-pressed="true" title="Toggle automatic refresh">
            <span class="qm-live__dot" aria-hidden="true"></span><span data-qm-live-label>Live</span>
        </button>
        @if(config('queue-monitor.dark_mode', true) && ! \UptdPelita\QueueMonitor\QueueMonitor::embedded())
            <button type="button" class="{{ $ui('btn btn-secondary btn-sm') }}" data-qm-dark-toggle title="Toggle dark mode">Theme</button>
        @endif
    </div>
</div>

<nav class="{{ $ui('nav') }}" aria-label="Queue monitor">
    @foreach($navItems as $item)
        @php($isActive = request()->routeIs(...$item['active']))
        <a href="{{ route($item['route']) }}" class="{{ $ui($isActive ? 'nav-link-active' : 'nav-link') }}" @if($isActive) aria-current="page" @endif>
            {{ $item['label'] }}
            @if(! empty($item['count']))
                <span class="{{ $ui('badge badge-danger') }}">{{ $fmt->number($item['count']) }}</span>
            @endif
        </a>
    @endforeach
</nav>

@if($flash)
    <div class="{{ $ui('alert alert-'.($flash['type'] ?? 'success')) }}" role="status">{{ $flash['message'] }}</div>
@endif

@if($errors->any())
    <div class="{{ $ui('alert alert-danger') }}" role="alert">{{ $errors->first() }}</div>
@endif

<div class="{{ $ui('header') }}">
    <div>
        <h1 class="{{ $ui('title') }}">{{ $pageTitle ?? 'Queue monitor' }}</h1>
        @hasSection('qm-subtitle')
            <p class="{{ $ui('subtitle') }}">@yield('qm-subtitle')</p>
        @endif
    </div>
    @hasSection('qm-actions')
        <div class="{{ $ui('toolbar') }}">@yield('qm-actions')</div>
    @endif
</div>

@yield('qm-content')

<dialog id="qm-confirm" class="qm-native-dialog {{ $ui('dialog') }}" aria-labelledby="qm-confirm-title">
    <div class="qm-dialog__inner">
        <h2 class="qm-dialog__title" id="qm-confirm-title" data-qm-confirm-title>Please confirm</h2>
        <p class="qm-dialog__message" data-qm-confirm-message></p>
        <div data-qm-confirm-input-wrap hidden>
            <label class="{{ $ui('label') }}" for="qm-confirm-field">Type <code data-qm-confirm-expected></code> to confirm</label>
            <input type="text" id="qm-confirm-field" class="{{ $ui('input') }}" autocomplete="off" spellcheck="false" data-qm-confirm-field>
        </div>
        <div class="qm-dialog__footer">
            <button type="button" class="{{ $ui('btn btn-secondary') }}" data-qm-confirm-cancel>Cancel</button>
            <button type="button" class="{{ $ui('btn btn-danger-solid') }}" data-qm-confirm-ok>Confirm</button>
        </div>
    </div>
</dialog>
