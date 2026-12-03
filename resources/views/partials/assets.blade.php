@php($assetVersion = \UptdPelita\QueueMonitor\QueueMonitor::assetVersion())
@if($ui->name() === 'bootstrap' && config('queue-monitor.assets.bootstrap'))
    <link rel="stylesheet" href="{{ config('queue-monitor.assets.bootstrap') }}" crossorigin="anonymous">
@endif
@if($ui->name() === 'tailwind' && config('queue-monitor.assets.tailwind'))
    <script src="{{ config('queue-monitor.assets.tailwind') }}" crossorigin="anonymous"></script>
    <style type="text/tailwindcss">@custom-variant dark (&:where(.dark, .dark *));</style>
@endif
@foreach((array) config('queue-monitor.assets.stylesheets', []) as $stylesheet)
    <link rel="stylesheet" href="{{ $stylesheet }}">
@endforeach
<link rel="stylesheet" href="{{ route('queue-monitor.asset', ['file' => 'queue-monitor.css', 'v' => $assetVersion]) }}">
<script src="{{ route('queue-monitor.asset', ['file' => 'queue-monitor.js', 'v' => $assetVersion]) }}" defer></script>
