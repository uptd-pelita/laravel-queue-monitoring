<?php

namespace UptdPelita\QueueMonitor\Http\Controllers;

use UptdPelita\QueueMonitor\Enums\JobState;
use UptdPelita\QueueMonitor\Repositories\MetricsRepository;
use UptdPelita\QueueMonitor\Services\QueueRegistry;
use UptdPelita\QueueMonitor\Support\PayloadPresenter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\Rule;
use Throwable;

class QueueController extends Controller
{
    public function __construct(protected QueueRegistry $registry, protected QueueManager $queues) {}

    public function show(Request $request, MetricsRepository $metrics, string $connection, string $queue): View
    {
        $this->ensureConnection($connection);

        $state = JobState::tryFrom((string) $request->query('state', 'pending')) ?? JobState::Pending;
        $snapshot = $this->registry->snapshot($connection, $queue);
        $jobs = null;
        $error = $snapshot->error;

        if ($snapshot->browsable && $error === null) {
            try {
                $jobs = $this->registry->inspector($connection)
                    ->jobs($queue, $state, $this->currentPage($request), $this->perPage())
                    ->withPath($request->url())
                    ->appends(['state' => $state->value]);
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->page('queues.show', "{$connection} · {$queue}", [
            'connection' => $connection,
            'queue' => $queue,
            'snapshot' => $snapshot,
            'state' => $state,
            'jobs' => $jobs,
            'error' => $error,
            'series' => $metrics->series(60, $connection, $queue),
        ]);
    }

    public function job(PayloadPresenter $presenter, string $connection, string $queue, string $state, string $job): View
    {
        $this->ensureConnection($connection);

        $jobState = JobState::from($state);
        $queuedJob = $this->registry->inspector($connection)->find($queue, $jobState, $job);

        abort_if($queuedJob === null, 404, 'The job is no longer on this queue.');

        return $this->page('queues.job', $queuedJob->name, [
            'connection' => $connection,
            'queue' => $queue,
            'job' => $queuedJob,
            'presented' => $presenter->present($queuedJob->payload),
        ]);
    }

    public function destroyJob(string $connection, string $queue, string $state, string $job): RedirectResponse
    {
        $this->ensureConnection($connection);

        $deleted = $this->registry->inspector($connection)->delete($queue, JobState::from($state), $job);

        if ($deleted) {
            $this->audit('job.delete', $connection, $queue, $job, ['state' => $state]);
        }

        return $this->flash(
            redirect()->route('queue-monitor.queues.show', ['connection' => $connection, 'queue' => $queue, 'state' => $state]),
            $deleted ? 'The job was deleted from the queue.' : 'The job was not found. It may have been processed already.',
            $deleted ? 'success' : 'warning',
        );
    }

    public function pause(Request $request, string $connection, string $queue): RedirectResponse
    {
        $this->ensureConnection($connection);

        $minutes = $request->validate(['minutes' => ['nullable', 'integer', 'min:1', 'max:10080']])['minutes'] ?? null;

        $minutes
            ? $this->queues->pauseFor($connection, $queue, now()->addMinutes((int) $minutes))
            : $this->queues->pause($connection, $queue);

        $this->audit('queue.pause', $connection, $queue, null, array_filter(['minutes' => $minutes]));

        return $this->flash(back(), $minutes
            ? "Queue {$connection}:{$queue} is paused for {$minutes} minute(s). Running jobs finish normally."
            : "Queue {$connection}:{$queue} is paused. Running jobs finish normally.");
    }

    public function resume(string $connection, string $queue): RedirectResponse
    {
        $this->ensureConnection($connection);

        $this->queues->resume($connection, $queue);
        $this->audit('queue.resume', $connection, $queue);

        return $this->flash(back(), "Queue {$connection}:{$queue} is resumed.");
    }

    public function clear(Request $request, string $connection, string $queue): RedirectResponse
    {
        $this->ensureConnection($connection);

        $request->validate(['confirm' => ['required', 'string', Rule::in([$queue])]], [
            'confirm.in' => 'Type the queue name exactly to confirm.',
        ]);

        $inspector = $this->registry->inspector($connection);

        abort_unless($inspector->supportsClearing(), 422, 'This queue driver does not support clearing.');

        $deleted = $inspector->clear($queue);
        $this->audit('queue.clear', $connection, $queue, null, ['deleted' => $deleted]);

        return $this->flash(
            redirect()->route('queue-monitor.dashboard'),
            "Deleted {$deleted} job(s) from {$connection}:{$queue}. Failed jobs were not touched.",
        );
    }

    public function pauseAll(): RedirectResponse
    {
        $this->queues->pauseAll();
        $this->audit('queues.pause-all');

        return $this->flash(back(), 'All queues are paused. Running jobs finish normally.');
    }

    public function resumeAll(): RedirectResponse
    {
        $this->queues->resumeAll();
        $this->audit('queues.resume-all');

        return $this->flash(back(), 'All queues are resumed. Queues that were paused individually stay paused.');
    }

    public function restartWorkers(): RedirectResponse
    {
        Artisan::call('queue:restart');
        $this->audit('workers.restart');

        return $this->flash(back(), 'Restart signal sent. Each worker exits after its current job; your process manager (Supervisor, systemd, Docker) starts it again.');
    }

    protected function ensureConnection(string $connection): void
    {
        abort_unless($this->registry->isConnection($connection), 404, 'This queue connection is not monitored.');
    }
}
