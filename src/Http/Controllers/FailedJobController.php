<?php

namespace UptdPelita\QueueMonitor\Http\Controllers;

use UptdPelita\QueueMonitor\Data\FailedJob;
use UptdPelita\QueueMonitor\QueueMonitor;
use UptdPelita\QueueMonitor\Repositories\FailedJobRepository;
use UptdPelita\QueueMonitor\Repositories\JobHistoryRepository;
use UptdPelita\QueueMonitor\Services\FailedJobRetrier;
use UptdPelita\QueueMonitor\Support\PayloadPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class FailedJobController extends Controller
{
    /**
     * Upper bound of jobs handled by one bulk request.
     */
    protected const BULK_LIMIT = 5000;

    public function __construct(protected FailedJobRepository $failedJobs) {}

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        return $this->page('failed.index', 'Failed jobs', [
            'jobs' => $this->failedJobs->paginate($filters, $this->currentPage($request), $this->perPage())->withQueryString(),
            'filters' => $filters,
            'queues' => $this->failedJobs->queues(),
            'filtered' => array_filter($filters) !== [],
        ]);
    }

    public function show(PayloadPresenter $presenter, JobHistoryRepository $history, string $id): View
    {
        $job = $this->findOrFail($id);
        $uuid = $job->payload['uuid'] ?? null;

        return $this->page('failed.show', $job->name, [
            'job' => $job,
            'presented' => $presenter->present($job->payload),
            'exception' => $presenter->maskText($job->exception),
            'attempts' => $uuid && QueueMonitor::installed() ? $history->attempts((string) $uuid) : collect(),
        ]);
    }

    public function retry(Request $request, FailedJobRetrier $retrier, string $id): RedirectResponse
    {
        $job = $this->findOrFail($id);
        $target = $this->targetQueue($request);

        try {
            $retrier->retry($job, $target);
        } catch (Throwable $exception) {
            report($exception);

            return $this->flash(back(), 'Retry failed: '.$exception->getMessage(), 'danger');
        }

        $this->audit('failed.retry', $job->connection, $target ?? $job->queue, $id, ['job' => $job->name]);

        return $this->flash(
            redirect()->route('queue-monitor.failed.index'),
            "Job {$job->name} was pushed back onto {$job->connection}:".($target ?? $job->queue).'.',
        );
    }

    public function retryMany(Request $request, FailedJobRetrier $retrier): RedirectResponse
    {
        $ids = $this->selectedIds($request);

        if ($ids === []) {
            return $this->flash(back(), 'Select at least one failed job.', 'warning');
        }

        $target = $this->targetQueue($request);
        $result = $retrier->retryMany($ids, $target);

        $this->audit('failed.retry-many', null, $target, null, [
            'requested' => count($ids),
            'retried' => $result['retried'],
            'errors' => count($result['failed']),
            'scope' => $request->input('scope', 'selected'),
        ]);

        $message = "{$result['retried']} job(s) pushed back onto their queue.";

        if ($result['failed'] !== []) {
            $message .= ' '.count($result['failed']).' could not be retried: '.Arr::first($result['failed']);
        }

        return $this->flash(back(), $message, $result['failed'] === [] ? 'success' : 'warning');
    }

    public function forgetMany(Request $request): RedirectResponse
    {
        $ids = $this->selectedIds($request);

        if ($ids === []) {
            return $this->flash(back(), 'Select at least one failed job.', 'warning');
        }

        $deleted = collect($ids)->filter(fn (string $id) => $this->failedJobs->forget($id))->count();
        $this->audit('failed.forget-many', null, null, null, ['deleted' => $deleted, 'scope' => $request->input('scope', 'selected')]);

        return $this->flash(back(), "{$deleted} failed job(s) deleted.");
    }

    public function destroy(string $id): RedirectResponse
    {
        $job = $this->findOrFail($id);

        $this->failedJobs->forget($id);
        $this->audit('failed.forget', $job->connection, $job->queue, $id, ['job' => $job->name]);

        return $this->flash(redirect()->route('queue-monitor.failed.index'), 'The failed job was deleted.');
    }

    public function flush(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'confirm' => ['required', 'string', 'in:FLUSH'],
            'hours' => ['nullable', 'integer', 'min:1', 'max:87600'],
        ], ['confirm.in' => 'Type FLUSH to confirm.']);

        $hours = isset($validated['hours']) ? (int) $validated['hours'] : null;
        $before = $this->failedJobs->count();

        $this->failedJobs->flush($hours);

        $deleted = $before - $this->failedJobs->count();
        $this->audit('failed.flush', null, null, null, array_filter(['hours' => $hours, 'deleted' => $deleted]));

        return $this->flash(
            redirect()->route('queue-monitor.failed.index'),
            $hours ? "Deleted {$deleted} failed job(s) older than {$hours} hour(s)." : "Deleted all {$deleted} failed job(s).",
        );
    }

    public function export(Request $request, PayloadPresenter $presenter): StreamedResponse
    {
        $filters = $this->filters($request);
        $this->audit('failed.export', null, $filters['queue'], null, array_filter($filters));

        return response()->streamDownload(function () use ($filters, $presenter) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'connection', 'queue', 'job', 'attempts', 'failed_at', 'exception'], escape: '');

            foreach ($this->failedJobs->cursor($filters) as $job) {
                fputcsv($out, array_map($this->csvSafe(...), [
                    $job->id,
                    $job->connection,
                    $job->queue,
                    $job->name,
                    (string) $job->attempts(),
                    $job->failedAt?->toDateTimeString() ?? '',
                    $presenter->maskText($job->exceptionSummary(1000)),
                ]), escape: '');
            }

            fclose($out);
        }, 'failed-jobs-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{search: string|null, queue: string|null, connection: string|null}
     */
    protected function filters(Request $request): array
    {
        return [
            'search' => $request->string('search')->trim()->limit(200, '')->toString() ?: null,
            'queue' => $request->string('queue')->trim()->toString() ?: null,
            'connection' => $request->string('connection')->trim()->toString() ?: null,
        ];
    }

    /**
     * Ids from the checkboxes, or every id matching the filters when scope=filtered.
     *
     * @return list<string>
     */
    protected function selectedIds(Request $request): array
    {
        if ($request->input('scope') === 'filtered') {
            return array_slice($this->failedJobs->ids($this->filters($request)), 0, self::BULK_LIMIT);
        }

        $ids = $request->validate(['ids' => ['nullable', 'array', 'max:'.self::BULK_LIMIT], 'ids.*' => ['string', 'max:255']])['ids'] ?? [];

        return array_values(array_unique(array_map('strval', $ids)));
    }

    protected function targetQueue(Request $request): ?string
    {
        $target = $request->validate(['target_queue' => ['nullable', 'string', 'max:255', 'regex:/^[^\s\/]+$/']])['target_queue'] ?? null;

        return $target ?: null;
    }

    protected function findOrFail(string $id): FailedJob
    {
        $job = $this->failedJobs->find($id);

        abort_if($job === null, 404, 'Failed job not found.');

        return $job;
    }

    /**
     * Prevents spreadsheet formula injection.
     */
    protected function csvSafe(string $value): string
    {
        return in_array(substr($value, 0, 1), ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
