<?php

namespace UptdPelita\QueueMonitor\Inspectors;

use UptdPelita\QueueMonitor\Data\QueuedJob;
use UptdPelita\QueueMonitor\Enums\JobState;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Queue\RedisQueue;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Reads the Laravel Redis queue structures:
 * queues:{name} (list, pending), queues:{name}:delayed and queues:{name}:reserved (sorted sets scored by timestamp).
 *
 * @property RedisQueue $queue
 */
class RedisInspector extends GenericInspector
{
    /**
     * Upper bound of entries scanned when looking up a single job by id.
     */
    protected const FIND_SCAN_LIMIT = 10000;

    protected const FIND_CHUNK = 500;

    public function discoverQueues(): array
    {
        $keys = $this->redis()->keys('queues:*');

        return collect(is_array($keys) ? $keys : [])
            ->map(fn (string $key): string => trim(Str::between($key, 'queues:', ':'), '{}'))
            ->push($this->defaultQueue())
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    public function supportsBrowsing(): bool
    {
        return true;
    }

    public function supportsClearing(): bool
    {
        return true;
    }

    public function jobs(string $queue, JobState $state, int $page, int $perPage): LengthAwarePaginator
    {
        $offset = max(0, ($page - 1) * $perPage);
        $key = $this->key($queue, $state);

        if ($state === JobState::Pending) {
            $total = (int) $this->redis()->llen($key);
            $items = collect($this->redis()->lrange($key, $offset, $offset + $perPage - 1) ?: [])
                ->map(fn (string $raw): QueuedJob => QueuedJob::fromRaw($raw, $queue, $state));
        } else {
            $total = (int) $this->redis()->zcard($key);
            $items = $this->scored($key, $offset, $perPage)
                ->map(fn (array $entry): QueuedJob => $this->fromScored($entry, $queue, $state));
        }

        return new LengthAwarePaginator($items->values(), $total, $perPage, $page);
    }

    public function find(string $queue, JobState $state, string $id): ?QueuedJob
    {
        $key = $this->key($queue, $state);

        for ($offset = 0; $offset < self::FIND_SCAN_LIMIT; $offset += self::FIND_CHUNK) {
            if ($state === JobState::Pending) {
                $chunk = $this->redis()->lrange($key, $offset, $offset + self::FIND_CHUNK - 1) ?: [];

                foreach ($chunk as $raw) {
                    $job = QueuedJob::fromRaw($raw, $queue, $state);

                    if ($job->matches($id)) {
                        return $job;
                    }
                }
            } else {
                $chunk = $this->scored($key, $offset, self::FIND_CHUNK);

                foreach ($chunk as $entry) {
                    $job = $this->fromScored($entry, $queue, $state);

                    if ($job->matches($id)) {
                        return $job;
                    }
                }

                $chunk = $chunk->all();
            }

            if (count($chunk) < self::FIND_CHUNK) {
                break;
            }
        }

        return null;
    }

    public function delete(string $queue, JobState $state, string $id): bool
    {
        $job = $this->find($queue, $state, $id);

        if (! $job) {
            return false;
        }

        $key = $this->key($queue, $state);

        $removed = $state === JobState::Pending
            ? $this->redis()->lrem($key, 1, $job->raw)
            : $this->redis()->zrem($key, $job->raw);

        return (int) $removed > 0;
    }

    protected function redis(): Connection
    {
        return $this->queue->getConnection();
    }

    protected function key(string $queue, JobState $state): string
    {
        $base = $this->redis()->isCluster() && ! Connection::hasHashTag($queue)
            ? 'queues:{'.$queue.'}'
            : 'queues:'.$queue;

        return match ($state) {
            JobState::Pending => $base,
            JobState::Delayed => $base.':delayed',
            JobState::Reserved => $base.':reserved',
        };
    }

    /**
     * @return Collection<int, array{0: string, 1: int}>
     */
    protected function scored(string $key, int $offset, int $count): Collection
    {
        $result = $this->redis()->zrangebyscore($key, '-inf', '+inf', [
            'withscores' => true,
            'limit' => [$offset, $count],
        ]) ?: [];

        return collect($result)->map(fn ($score, $raw): array => [(string) $raw, (int) $score])->values();
    }

    /**
     * @param  array{0: string, 1: int}  $entry
     */
    protected function fromScored(array $entry, string $queue, JobState $state): QueuedJob
    {
        [$raw, $score] = $entry;

        return QueuedJob::fromRaw(
            raw: $raw,
            queue: $queue,
            state: $state,
            availableAt: $state === JobState::Delayed ? $score : null,
            // The reserved score is the reservation expiry, i.e. reserved time + retry_after.
            reservedAt: $state === JobState::Reserved ? $score - (int) ($this->config['retry_after'] ?? 90) : null,
        );
    }
}
