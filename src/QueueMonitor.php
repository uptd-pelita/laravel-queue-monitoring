<?php

namespace UptdPelita\QueueMonitor;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class QueueMonitor
{
    public const VERSION = '1.0.1';

    public const TABLE_JOBS = 'queue_monitor_jobs';

    public const TABLE_METRICS = 'queue_monitor_metrics';

    public const TABLE_WORKERS = 'queue_monitor_workers';

    public const TABLE_AUDITS = 'queue_monitor_audits';

    private static ?bool $installed = null;

    public static function db(): ConnectionInterface
    {
        return DB::connection(config('queue-monitor.database_connection'));
    }

    public static function table(string $table): Builder
    {
        return self::db()->table($table);
    }

    /**
     * Whether the package migrations have been run. Cached per process.
     */
    public static function installed(): bool
    {
        if (self::$installed !== null) {
            return self::$installed;
        }

        try {
            return self::$installed = Schema::connection(config('queue-monitor.database_connection'))
                ->hasTable(self::TABLE_AUDITS);
        } catch (Throwable) {
            return self::$installed = false;
        }
    }

    public static function flushInstalledState(): void
    {
        self::$installed = null;
    }

    public static function records(string $feature): bool
    {
        return (bool) config("queue-monitor.record.{$feature}", true) && self::installed();
    }

    /**
     * The Blade layout the dashboard pages extend.
     */
    public static function layout(): string
    {
        return config('queue-monitor.layout.view')
            ? 'queue-monitor::layouts.host'
            : 'queue-monitor::layouts.standalone';
    }

    /**
     * Cache-busting version for the bundled CSS/JS.
     */
    public static function assetVersion(): string
    {
        $assets = __DIR__.'/../resources/assets/';

        return substr(md5(self::VERSION.@filemtime($assets.'queue-monitor.css').@filemtime($assets.'queue-monitor.js')), 0, 10);
    }

    public static function embedded(): bool
    {
        return (bool) config('queue-monitor.layout.view');
    }
}
