<?php

namespace UptdPelita\QueueMonitor\Enums;

enum JobState: string
{
    case Pending = 'pending';
    case Delayed = 'delayed';
    case Reserved = 'reserved';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Delayed => 'Delayed',
            self::Reserved => 'Running',
        };
    }
}
