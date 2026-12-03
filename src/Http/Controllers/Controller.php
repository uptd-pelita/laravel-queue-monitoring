<?php

namespace UptdPelita\QueueMonitor\Http\Controllers;

use UptdPelita\QueueMonitor\Repositories\AuditRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

abstract class Controller extends BaseController
{
    public const FLASH_KEY = 'queue_monitor_status';

    /**
     * @param  array<string, mixed>  $data
     */
    protected function page(string $view, string $title, array $data = []): View
    {
        return view('queue-monitor::'.$view, array_merge($data, ['title' => $title.' · Queue monitor', 'pageTitle' => $title]));
    }

    protected function perPage(): int
    {
        return max(5, min(200, (int) config('queue-monitor.per_page', 25)));
    }

    protected function currentPage(Request $request): int
    {
        return max(1, (int) $request->integer('page', 1));
    }

    protected function flash(RedirectResponse $redirect, string $message, string $type = 'success'): RedirectResponse
    {
        return $redirect->with(self::FLASH_KEY, ['type' => $type, 'message' => $message]);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function audit(string $action, ?string $connection = null, ?string $queue = null, ?string $target = null, array $meta = []): void
    {
        app(AuditRepository::class)->log($action, $connection, $queue, $target, $meta);
    }
}
