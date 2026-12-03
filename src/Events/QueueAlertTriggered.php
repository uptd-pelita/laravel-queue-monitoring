<?php

namespace UptdPelita\QueueMonitor\Events;

use Illuminate\Foundation\Events\Dispatchable;

class QueueAlertTriggered
{
    use Dispatchable;

    /**
     * @param  string  $rule  pending_threshold | wait_seconds_threshold | failed_threshold | no_workers
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public string $rule,
        public string $message,
        public array $context = [],
    ) {}
}
