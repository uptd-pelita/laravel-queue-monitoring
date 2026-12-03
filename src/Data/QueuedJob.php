<?php

namespace UptdPelita\QueueMonitor\Data;

use UptdPelita\QueueMonitor\Enums\JobState;
use Carbon\CarbonImmutable;

/**
 * A job that is still on a queue (pending, delayed or reserved).
 */
final readonly class QueuedJob
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $id,
        public ?string $uuid,
        public string $name,
        public string $queue,
        public JobState $state,
        public int $attempts,
        public array $payload,
        public string $raw,
        public ?CarbonImmutable $createdAt = null,
        public ?CarbonImmutable $availableAt = null,
        public ?CarbonImmutable $reservedAt = null,
    ) {}

    public static function fromRaw(
        string $raw,
        string $queue,
        JobState $state,
        ?string $id = null,
        ?int $attempts = null,
        ?int $availableAt = null,
        ?int $reservedAt = null,
    ): self {
        $payload = json_decode($raw, true);
        $payload = is_array($payload) ? $payload : [];

        return new self(
            id: $id ?? (string) ($payload['uuid'] ?? $payload['id'] ?? md5($raw)),
            uuid: $payload['uuid'] ?? null,
            name: (string) ($payload['displayName'] ?? $payload['job'] ?? 'Unknown'),
            queue: $queue,
            state: $state,
            attempts: (int) ($attempts ?? $payload['attempts'] ?? 0),
            payload: $payload,
            raw: $raw,
            createdAt: isset($payload['createdAt']) ? CarbonImmutable::createFromTimestamp((int) $payload['createdAt']) : null,
            availableAt: $availableAt ? CarbonImmutable::createFromTimestamp($availableAt) : null,
            reservedAt: $reservedAt ? CarbonImmutable::createFromTimestamp($reservedAt) : null,
        );
    }

    /**
     * Whether this job matches the given identifier (row id, uuid or payload id).
     */
    public function matches(string $identifier): bool
    {
        return $identifier === $this->id
            || $identifier === $this->uuid
            || $identifier === (string) ($this->payload['id'] ?? '');
    }
}
