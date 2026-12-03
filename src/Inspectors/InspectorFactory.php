<?php

namespace UptdPelita\QueueMonitor\Inspectors;

use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\QueueManager;
use Illuminate\Queue\RedisQueue;
use InvalidArgumentException;

class InspectorFactory
{
    /**
     * @var array<string, QueueInspector>
     */
    protected array $inspectors = [];

    public function __construct(protected QueueManager $manager) {}

    public function make(string $connection): QueueInspector
    {
        if (isset($this->inspectors[$connection])) {
            return $this->inspectors[$connection];
        }

        $config = config("queue.connections.{$connection}");

        if (! is_array($config)) {
            throw new InvalidArgumentException("Queue connection [{$connection}] is not configured.");
        }

        $queue = $this->manager->connection($connection);

        return $this->inspectors[$connection] = match (true) {
            $queue instanceof RedisQueue => new RedisInspector($connection, $queue, $config),
            $queue instanceof DatabaseQueue => new DatabaseInspector($connection, $queue, $config),
            default => new GenericInspector($connection, $queue, $config),
        };
    }
}
