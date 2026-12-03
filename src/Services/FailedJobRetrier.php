<?php

namespace UptdPelita\QueueMonitor\Services;

use UptdPelita\QueueMonitor\Data\FailedJob;
use UptdPelita\QueueMonitor\Repositories\FailedJobRepository;
use DateTimeInterface;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Queue\Events\JobRetryRequested;
use Illuminate\Queue\QueueManager;
use RuntimeException;
use Throwable;

/**
 * Pushes failed jobs back onto their queue. Mirrors Illuminate\Queue\Console\RetryCommand,
 * with an optional target queue.
 */
class FailedJobRetrier
{
    public function __construct(
        protected FailedJobRepository $failedJobs,
        protected QueueManager $queues,
        protected Dispatcher $events,
    ) {}

    public function retry(FailedJob $job, ?string $targetQueue = null): void
    {
        if (! is_array(config("queue.connections.{$job->connection}"))) {
            throw new RuntimeException("Queue connection [{$job->connection}] is not configured.");
        }

        $this->events->dispatch(new JobRetryRequested($job->record));

        $queue = $this->queues->connection($job->connection);
        $queueName = $targetQueue ?: $job->queue;
        $payload = $this->refreshRetryUntil($this->resetAttempts($job->raw));

        $queue->pushRaw($payload, $queueName, $this->queueableOptions($queue, $job, $queueName));

        $this->failedJobs->forget($job->id);
    }

    /**
     * @param  iterable<string>  $ids
     * @return array{retried: int, failed: array<string, string>}
     */
    public function retryMany(iterable $ids, ?string $targetQueue = null): array
    {
        $retried = 0;
        $errors = [];

        foreach ($ids as $id) {
            $job = $this->failedJobs->find((string) $id);

            if (! $job) {
                $errors[(string) $id] = 'Not found.';

                continue;
            }

            try {
                $this->retry($job, $targetQueue);
                $retried++;
            } catch (Throwable $exception) {
                report($exception);
                $errors[(string) $id] = $exception->getMessage();
            }
        }

        return ['retried' => $retried, 'failed' => $errors];
    }

    protected function resetAttempts(string $payload): string
    {
        $decoded = json_decode($payload, true);

        if (! is_array($decoded)) {
            return $payload;
        }

        if (isset($decoded['attempts'])) {
            $decoded['attempts'] = 0;
        }

        return json_encode($decoded);
    }

    protected function refreshRetryUntil(string $payload): string
    {
        $decoded = json_decode($payload, true);

        if (! is_array($decoded) || ! isset($decoded['data']['command'])) {
            return $payload;
        }

        $instance = $this->instanceFromPayload($decoded);

        if (is_object($instance) && ! $instance instanceof \__PHP_Incomplete_Class && method_exists($instance, 'retryUntil')) {
            $retryUntil = $instance->retryUntil();

            $decoded['retryUntil'] = $retryUntil instanceof DateTimeInterface ? $retryUntil->getTimestamp() : $retryUntil;
        }

        return json_encode($decoded);
    }

    /**
     * @return array<string, mixed>
     */
    protected function queueableOptions(mixed $queue, FailedJob $job, string $queueName): array
    {
        if (! method_exists($queue, 'getQueueableOptions') || ! isset($job->payload['data']['command'])) {
            return [];
        }

        return $queue->getQueueableOptions($this->instanceFromPayload($job->payload), $queueName, $job->raw);
    }

    /**
     * Restores the job instance exactly like queue:retry does. The payload comes from the
     * application's own failed job store, never from user input.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function instanceFromPayload(array $payload): mixed
    {
        $command = (string) $payload['data']['command'];

        if (str_starts_with($command, 'O:')) {
            return unserialize($command);
        }

        if (app()->bound(Encrypter::class)) {
            return unserialize(app(Encrypter::class)->decrypt($command));
        }

        throw new RuntimeException('Unable to extract job payload.');
    }
}
