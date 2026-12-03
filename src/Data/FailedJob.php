<?php

namespace UptdPelita\QueueMonitor\Data;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use stdClass;

/**
 * A record from the failed job store.
 */
final readonly class FailedJob
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $id,
        public string $connection,
        public string $queue,
        public string $name,
        public array $payload,
        public string $raw,
        public string $exception,
        public ?CarbonImmutable $failedAt,
        public stdClass $record,
    ) {}

    public static function fromRecord(stdClass $record, string $keyColumn): self
    {
        $raw = (string) ($record->payload ?? '');
        $payload = json_decode($raw, true);
        $payload = is_array($payload) ? $payload : [];

        return new self(
            id: (string) ($record->{$keyColumn} ?? $record->id),
            connection: (string) ($record->connection ?? ''),
            queue: (string) ($record->queue ?? ''),
            name: (string) ($payload['displayName'] ?? $payload['job'] ?? 'Unknown'),
            payload: $payload,
            raw: $raw,
            exception: (string) ($record->exception ?? ''),
            failedAt: empty($record->failed_at) ? null : CarbonImmutable::parse($record->failed_at),
            record: $record,
        );
    }

    public function exceptionSummary(int $limit = 160): string
    {
        return Str::limit(trim(strtok($this->exception, "\n") ?: ''), $limit);
    }

    public function attempts(): int
    {
        return (int) ($this->payload['attempts'] ?? 0);
    }
}
