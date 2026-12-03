<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Dashboard Route
    |--------------------------------------------------------------------------
    |
    | The URI prefix, optional domain and middleware for every dashboard route.
    | Access is additionally guarded by the "viewQueueMonitor" gate, and every
    | mutating action by the "manageQueueMonitor" gate (see the README).
    |
    */

    'enabled' => env('QUEUE_MONITOR_ENABLED', true),

    'path' => env('QUEUE_MONITOR_PATH', 'queue-monitor'),

    'domain' => env('QUEUE_MONITOR_DOMAIN'),

    'middleware' => ['web'],

    /*
    | Throttle applied to every mutating (POST / DELETE) dashboard request.
    */
    'action_throttle' => '60,1',

    /*
    |--------------------------------------------------------------------------
    | Monitored Connections
    |--------------------------------------------------------------------------
    |
    | Map of queue connection name => list of queue names, or "*" to discover
    | queue names automatically (database: distinct "queue" column, redis: the
    | "queues:*" keys). When empty, the default queue connection is monitored.
    |
    | Example:
    |   'redis' => ['default', 'emails'],
    |   'database' => '*',
    |
    */

    'connections' => [],

    /*
    | Connections that are never monitored or recorded.
    */
    'ignore_connections' => ['sync', 'null', 'deferred', 'background', 'failover'],

    /*
    | Job classes (display names) that are never recorded in history/metrics.
    */
    'ignore_jobs' => [],

    /*
    |--------------------------------------------------------------------------
    | Appearance
    |--------------------------------------------------------------------------
    |
    | theme: "bootstrap", "tailwind" or "custom".
    |   - bootstrap: Bootstrap 5.3 loaded from "assets.bootstrap".
    |   - tailwind:  Tailwind 4 browser build loaded from "assets.tailwind".
    |                For production, compile the package views with your own
    |                Tailwind build and set "assets.tailwind" to null.
    |   - custom:    the package's own stylesheet. Its colours follow CSS
    |                variables, so it adopts a host design system when the host
    |                exposes compatible tokens (e.g. --bg-primary, --text-default).
    |
    | classes: override the CSS classes of any UI element per theme, for
    | example ['custom' => ['btn-primary' => 'my-btn my-btn--primary']].
    |
    | layout.view: null renders a standalone page. Set it to a host Blade layout
    | (e.g. "layouts.app") to render the dashboard inside the host application;
    | the content is placed in "layout.section" and the page title is passed as
    | the "$title" variable.
    |
    */

    'theme' => env('QUEUE_MONITOR_THEME', 'custom'),

    'classes' => [
        'bootstrap' => [],
        'tailwind' => [],
        'custom' => [],
    ],

    'layout' => [
        'view' => null,
        'section' => 'content',
    ],

    'assets' => [
        'bootstrap' => 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css',
        'tailwind' => 'https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4',
        'stylesheets' => [],
    ],

    'dark_mode' => true,

    /*
    | Seconds between automatic dashboard refreshes. 0 disables polling.
    */
    'polling' => 5,

    'per_page' => 25,

    /*
    |--------------------------------------------------------------------------
    | Payload Masking
    |--------------------------------------------------------------------------
    |
    | Values whose key contains one of these fragments (case-insensitive) are
    | replaced with "********" whenever a payload is displayed or exported.
    | Payloads are never unserialized for display.
    |
    */

    'mask_keys' => [
        'password', 'secret', 'token', 'api_key', 'apikey', 'authorization',
        'cookie', 'private_key', 'credit_card', 'card_number', 'cvv', 'pin',
    ],

    /*
    |--------------------------------------------------------------------------
    | Recording
    |--------------------------------------------------------------------------
    |
    | The package listens to queue worker events to build job history, minute
    | metrics and the live worker list. Each processed job costs a few small
    | writes; disable what you do not need on very high-throughput queues.
    | Recording requires the migrations and a restart of your queue workers.
    |
    */

    'database_connection' => env('QUEUE_MONITOR_DB_CONNECTION'),

    'record' => [
        'history' => env('QUEUE_MONITOR_RECORD_HISTORY', true),
        'metrics' => env('QUEUE_MONITOR_RECORD_METRICS', true),
        'workers' => env('QUEUE_MONITOR_RECORD_WORKERS', true),
    ],

    'heartbeat_seconds' => 10,

    /*
    | A worker is shown as offline when it has not reported for this long.
    */
    'worker_offline_after' => 60,

    /*
    | Retention used by "queue-monitor:prune", in hours.
    */
    'retention' => [
        'history' => 72,
        'metrics' => 24 * 7,
        'audits' => 24 * 90,
        'workers' => 24,
    ],

    /*
    | Register "queue-monitor:prune" (hourly) and "queue-monitor:check"
    | (every minute, only when alerts are enabled) with the scheduler.
    */
    'schedule' => true,

    /*
    |--------------------------------------------------------------------------
    | Alerts
    |--------------------------------------------------------------------------
    |
    | "queue-monitor:check" evaluates these rules. A triggered rule dispatches
    | the UptdPelita\QueueMonitor\Events\QueueAlertTriggered event and notifies the
    | configured mail addresses and webhook (Slack-compatible JSON {"text"}).
    | Set a threshold to null to disable that rule.
    |
    */

    'alerts' => [
        'enabled' => env('QUEUE_MONITOR_ALERTS', false),
        'mail' => array_filter(explode(',', (string) env('QUEUE_MONITOR_ALERT_MAIL', ''))),
        'webhook' => env('QUEUE_MONITOR_ALERT_WEBHOOK'),
        'cooldown_minutes' => 15,
        'pending_threshold' => 1000,
        'wait_seconds_threshold' => 300,
        'failed_threshold' => 10,
        'failed_window_minutes' => 5,
        'no_workers' => true,
    ],

];
