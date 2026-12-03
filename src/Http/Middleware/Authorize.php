<?php

namespace UptdPelita\QueueMonitor\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires the "viewQueueMonitor" gate for every dashboard request and the
 * "manageQueueMonitor" gate for every request that changes state.
 */
class Authorize
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Gate::allows('viewQueueMonitor', [$request]), 403);

        if (! $request->isMethodSafe()) {
            abort_unless(Gate::allows('manageQueueMonitor', [$request]), 403);
        }

        return $next($request);
    }
}
