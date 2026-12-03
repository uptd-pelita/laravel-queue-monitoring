<?php

namespace UptdPelita\QueueMonitor\Http\Controllers;

use UptdPelita\QueueMonitor\QueueMonitor;
use UptdPelita\QueueMonitor\Repositories\FailedJobRepository;
use UptdPelita\QueueMonitor\Repositories\JobHistoryRepository;
use UptdPelita\QueueMonitor\Support\PayloadPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class JobHistoryController extends Controller
{
    public function __construct(protected JobHistoryRepository $history) {}

    public function index(Request $request): View
    {
        $filters = [
            'search' => $request->string('search')->trim()->limit(200, '')->toString() ?: null,
            'status' => $request->string('status')->toString() ?: null,
            'queue' => $request->string('queue')->toString() ?: null,
        ];

        return $this->page('jobs.index', 'Recent jobs', [
            'jobs' => $this->history->paginate($filters, $this->currentPage($request), $this->perPage())->withQueryString(),
            'filters' => $filters,
            'queues' => $this->history->queues(),
            'statuses' => JobHistoryRepository::STATUSES,
            'installed' => QueueMonitor::installed(),
            'recording' => (bool) config('queue-monitor.record.history'),
        ]);
    }

    public function show(PayloadPresenter $presenter, FailedJobRepository $failedJobs, int $id): View
    {
        $job = $this->history->find($id);

        abort_if($job === null, 404);

        $failed = null;

        if ($job->status === 'failed' && $job->uuid && $failedJobs->keyColumn() === 'uuid') {
            $failed = $failedJobs->find((string) $job->uuid);
        }

        return $this->page('jobs.show', $job->name, [
            'job' => $job,
            'exception' => $job->exception ? $presenter->maskText($job->exception) : null,
            'attempts' => $job->uuid ? $this->history->attempts((string) $job->uuid) : collect([$job]),
            'failed' => $failed,
        ]);
    }
}
