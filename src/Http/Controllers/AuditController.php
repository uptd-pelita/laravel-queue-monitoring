<?php

namespace UptdPelita\QueueMonitor\Http\Controllers;

use UptdPelita\QueueMonitor\QueueMonitor;
use UptdPelita\QueueMonitor\Repositories\AuditRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function __invoke(Request $request, AuditRepository $audits): View
    {
        $filters = [
            'action' => $request->string('action')->toString() ?: null,
            'search' => $request->string('search')->trim()->limit(200, '')->toString() ?: null,
        ];

        return $this->page('audit', 'Audit log', [
            'entries' => $audits->paginate($filters, $this->currentPage($request), $this->perPage())->withQueryString(),
            'filters' => $filters,
            'actions' => $audits->actions(),
            'installed' => QueueMonitor::installed(),
        ]);
    }
}
