<?php

namespace UptdPelita\QueueMonitor\Http\Controllers;

use UptdPelita\QueueMonitor\QueueMonitor;
use UptdPelita\QueueMonitor\Repositories\WorkerRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class WorkerController extends Controller
{
    public function __construct(protected WorkerRepository $workers) {}

    public function index(): View
    {
        return $this->page('workers', 'Workers', [
            'workers' => $this->workers->all(),
            'installed' => QueueMonitor::installed(),
            'recording' => (bool) config('queue-monitor.record.workers'),
        ]);
    }

    public function stop(string $id): RedirectResponse
    {
        $worker = $this->workers->all()->firstWhere('id', $id);

        abort_if($worker === null, 404, 'Worker not found.');

        $this->workers->requestStop($id);
        $this->audit('worker.stop', $worker->connection, $worker->queue, $id);

        return $this->flash(back(), "Stop requested for worker {$id}. It exits after its current job; a process manager may start a new one.");
    }

    public function forgetOffline(): RedirectResponse
    {
        $offline = $this->workers->all()->where('online', false);

        $offline->each(fn (object $worker) => $this->workers->remove($worker->id));

        return $this->flash(back(), $offline->count().' offline worker(s) removed from the list.');
    }
}
