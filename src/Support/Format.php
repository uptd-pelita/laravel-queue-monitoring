<?php

namespace UptdPelita\QueueMonitor\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Small display formatters shared by the dashboard views.
 */
class Format
{
    public function milliseconds(int|float|string|null $milliseconds): string
    {
        if ($milliseconds === null || $milliseconds === '') {
            return '—';
        }

        $milliseconds = (float) $milliseconds;

        return match (true) {
            $milliseconds < 1000 => round($milliseconds).' ms',
            $milliseconds < 60000 => round($milliseconds / 1000, 2).' s',
            default => $this->seconds((int) round($milliseconds / 1000)),
        };
    }

    public function seconds(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        if ($seconds < 60) {
            return $seconds.'s';
        }

        if ($seconds < 3600) {
            return intdiv($seconds, 60).'m '.($seconds % 60).'s';
        }

        if ($seconds < 86400) {
            return intdiv($seconds, 3600).'h '.intdiv($seconds % 3600, 60).'m';
        }

        return intdiv($seconds, 86400).'d '.intdiv($seconds % 86400, 3600).'h';
    }

    public function number(int|float|string|null $value): string
    {
        return number_format((float) $value, is_float($value) && floor($value) != $value ? 1 : 0);
    }

    public function datetime(DateTimeInterface|string|int|null $value): string
    {
        $date = $this->date($value);

        return $date ? $date->format('Y-m-d H:i:s') : '—';
    }

    public function relative(DateTimeInterface|string|int|null $value): string
    {
        $date = $this->date($value);

        return $date ? $date->diffForHumans() : '—';
    }

    protected function date(DateTimeInterface|string|int|null $value): ?CarbonImmutable
    {
        return match (true) {
            $value === null, $value === '' => null,
            $value instanceof DateTimeInterface => CarbonImmutable::instance($value)->setTimezone(config('app.timezone')),
            is_int($value) => CarbonImmutable::createFromTimestamp($value, config('app.timezone')),
            default => CarbonImmutable::parse($value)->setTimezone(config('app.timezone')),
        };
    }
}
