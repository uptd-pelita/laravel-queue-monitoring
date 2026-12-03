<?php

namespace UptdPelita\QueueMonitor\Console;

use UptdPelita\QueueMonitor\Services\AlertChecker;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'queue-monitor:check')]
class CheckCommand extends Command
{
    protected $signature = 'queue-monitor:check {--dry-run : Show alerts without notifying or applying the cooldown}';

    protected $description = 'Evaluate queue alert rules and send notifications';

    public function handle(AlertChecker $checker): int
    {
        $alerts = $this->option('dry-run') ? $checker->evaluate() : $checker->check();

        if ($alerts === []) {
            $this->components->info('No alerts.');

            return self::SUCCESS;
        }

        foreach ($alerts as $alert) {
            $this->components->warn("[{$alert->rule}] {$alert->message}");
        }

        return self::SUCCESS;
    }
}
