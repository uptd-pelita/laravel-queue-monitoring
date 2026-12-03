<?php

namespace UptdPelita\QueueMonitor\Http\Controllers;

use UptdPelita\QueueMonitor\Repositories\FailedJobRepository;
use UptdPelita\QueueMonitor\Services\FailedJobRetrier;
use Illuminate\Bus\Batch;
use Illuminate\Bus\BatchRepository;
use Illuminate\Bus\DatabaseBatchRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Throwable;

class BatchController extends Controller
{
    public function __construct(protected BatchRepository $batches) {}

    public function index(Request $request): View
    {
        $available = $this->available();
        $perPage = $this->perPage();
        $before = $request->string('before')->toString() ?: null;
        $batches = $available ? $this->batches->get($perPage + 1, $before) : [];
        $hasMore = count($batches) > $perPage;
        $batches = array_slice($batches, 0, $perPage);

        return $this->page('batches.index', 'Batches', [
            'available' => $available,
            'batches' => $batches,
            'next' => $hasMore ? end($batches)->id : null,
            'isFirstPage' => $before === null,
        ]);
    }

    public function show(FailedJobRepository $failedJobs, string $id): View
    {
        $batch = $this->findOrFail($id);

        return $this->page('batches.show', $batch->name ?: 'Batch', [
            'batch' => $batch,
            'failedJobs' => collect($batch->failedJobIds)
                ->take(200)
                ->map(fn (string $jobId) => ['id' => $jobId, 'job' => $failedJobs->find($jobId)]),
        ]);
    }

    public function retry(FailedJobRetrier $retrier, string $id): RedirectResponse
    {
        $batch = $this->findOrFail($id);
        $result = $retrier->retryMany($batch->failedJobIds);

        $this->audit('batch.retry', null, null, $id, ['retried' => $result['retried'], 'errors' => count($result['failed'])]);

        return $this->flash(back(), "{$result['retried']} failed job(s) of the batch were pushed back onto their queue.", $result['failed'] === [] ? 'success' : 'warning');
    }

    public function cancel(string $id): RedirectResponse
    {
        $batch = $this->findOrFail($id);
        $batch->cancel();

        $this->audit('batch.cancel', null, null, $id, ['name' => $batch->name]);

        return $this->flash(back(), 'The batch was cancelled. Jobs that check $this->batch()->cancelled() will stop.');
    }

    public function destroy(string $id): RedirectResponse
    {
        $batch = $this->findOrFail($id);
        $this->batches->delete($id);

        $this->audit('batch.delete', null, null, $id, ['name' => $batch->name]);

        return $this->flash(redirect()->route('queue-monitor.batches.index'), 'The batch record was deleted.');
    }

    protected function available(): bool
    {
        if (! $this->batches instanceof DatabaseBatchRepository) {
            return true;
        }

        try {
            return Schema::connection(config('queue.batching.database'))->hasTable(config('queue.batching.table', 'job_batches'));
        } catch (Throwable) {
            return false;
        }
    }

    protected function findOrFail(string $id): Batch
    {
        $batch = $this->available() ? $this->batches->find($id) : null;

        abort_if($batch === null, 404, 'Batch not found.');

        return $batch;
    }
}
