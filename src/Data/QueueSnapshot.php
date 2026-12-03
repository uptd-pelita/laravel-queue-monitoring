<?php

namespace UptdPelita\QueueMonitor\Data;

/**
 * Point-in-time counters for a single connection + queue.
 */
final readonly class QueueSnapshot
{
    public function __construct(
        public string $connection,
        public string $driver,
        public string $queue,
        public int $pending = 0,
        public int $delayed = 0,
        public int $reserved = 0,
        public int $failed = 0,
        public ?int $oldestPendingAt = null,
        public bool $paused = false,
        public bool $browsable = false,
        public bool $clearable = false,
        public ?string $error = null,
    ) {}

    public function key(): string
    {
        return $this->connection.':'.$this->queue;
    }

    public function total(): int
    {
        return $this->pending + $this->delayed + $this->reserved;
    }

    /**
     * Seconds the oldest pending job has been waiting.
     */
    public function waitSeconds(): ?int
    {
        return $this->oldestPendingAt ? max(0, time() - $this->oldestPendingAt) : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'connection' => $this->connection,
            'driver' => $this->driver,
            'queue' => $this->queue,
            'pending' => $this->pending,
            'delayed' => $this->delayed,
            'reserved' => $this->reserved,
            'failed' => $this->failed,
            'total' => $this->total(),
            'wait_seconds' => $this->waitSeconds(),
            'paused' => $this->paused,
            'error' => $this->error,
        ];
    }
}
