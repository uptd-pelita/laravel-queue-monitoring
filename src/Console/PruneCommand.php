<?php

namespace UptdPelita\QueueMonitor\Console;

use UptdPelita\QueueMonitor\QueueMonitor;
use UptdPelita\QueueMonitor\Repositories\AuditRepository;
use UptdPelita\QueueMonitor\Repositories\JobHistoryRepository;
use UptdPelita\QueueMonitor\Repositories\MetricsRepository;
use UptdPelita\QueueMonitor\Repositories\WorkerRepository;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'queue-monitor:prune')]
class PruneCommand extends Command
{
    protected $signature = 'queue-monitor:prune
                            {--history= : Hours of job history to keep}
                            {--metrics= : Hours of metrics to keep}
                            {--audits= : Hours of audit log to keep}';

    protected $description = 'Delete old queue monitor history, metrics, audit entries and stale workers';

    public function handle(JobHistoryRepository $history, MetricsRepository $metrics, AuditRepository $audits, WorkerRepository $workers): int
    {
        if (! QueueMonitor::installed()) {
            $this->components->warn('Queue monitor tables are missing. Run "php artisan migrate" first.');

            return self::SUCCESS;
        }

        $retention = (array) config('queue-monitor.retention', []);

        $results = [
            'history' => $history->prune((int) ($this->option('history') ?? $retention['history'] ?? 72)),
            'metrics' => $metrics->prune((int) ($this->option('metrics') ?? $retention['metrics'] ?? 168)),
            'audits' => $audits->prune((int) ($this->option('audits') ?? $retention['audits'] ?? 2160)),
            'workers' => $workers->pruneOffline((int) ($retention['workers'] ?? 24)),
        ];

        foreach ($results as $name => $deleted) {
            $this->components->twoColumnDetail($name, $deleted.' deleted');
        }

        return self::SUCCESS;
    }
}
