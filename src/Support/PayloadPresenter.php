<?php

namespace UptdPelita\QueueMonitor\Support;

use Throwable;

/**
 * Prepares job payloads for display: masks sensitive values and decodes the
 * serialized command without unserializing it.
 */
class PayloadPresenter
{
    public const MASK = '********';

    protected const MAX_PARSE_BYTES = 1048576;

    public function __construct(protected SerializedValueParser $parser) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{payload: string, command: string|null, command_note: string|null, display_name: string|null}
     */
    public function present(array $payload): array
    {
        $command = $payload['data']['command'] ?? null;
        $commandView = null;
        $note = null;

        if (is_string($command)) {
            $payload['data']['command'] = '[see "Job data" below]';

            if (! str_starts_with($command, 'O:')) {
                $note = 'The job data is encrypted (ShouldBeEncrypted) and is not displayed.';
                $payload['data']['command'] = '[encrypted]';
            } elseif (strlen($command) > self::MAX_PARSE_BYTES) {
                $note = 'The job data is larger than 1 MB and is not displayed.';
            } else {
                try {
                    $commandView = $this->json($this->mask($this->parser->parse($command)));
                } catch (Throwable) {
                    $note = 'The job data could not be decoded. Showing the masked serialized string.';
                    $commandView = $this->maskSerialized($command);
                }
            }
        }

        return [
            'payload' => $this->json($this->mask($payload)),
            'command' => $commandView,
            'command_note' => $note,
            'display_name' => $payload['displayName'] ?? null,
        ];
    }

    public function mask(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            $value[$key] = is_string($key) && $key !== '@class' && $this->isSensitive($key)
                ? self::MASK
                : $this->mask($item);
        }

        return $value;
    }

    public function isSensitive(string $key): bool
    {
        $key = strtolower($key);

        foreach ((array) config('queue-monitor.mask_keys', []) as $fragment) {
            if ($fragment !== '' && str_contains($key, strtolower((string) $fragment))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Masks "key";s:N:"value" pairs in a raw serialized string (fallback only).
     */
    public function maskSerialized(string $serialized): string
    {
        $masked = preg_replace_callback(
            '/(s:\d+:"([^"]*)";)s:\d+:"(.*?)";/s',
            fn (array $match): string => $this->isSensitive($match[2])
                ? $match[1].'s:'.strlen(self::MASK).':"'.self::MASK.'";'
                : $match[0],
            $serialized,
        );

        return str_replace("\0", '\0', $masked ?? $serialized);
    }

    /**
     * Masks sensitive "key: value" or "key=value" fragments in exception text.
     */
    public function maskText(string $text): string
    {
        $fragments = array_filter(array_map(fn ($fragment) => preg_quote((string) $fragment, '/'), (array) config('queue-monitor.mask_keys', [])));

        if ($fragments === []) {
            return $text;
        }

        return preg_replace(
            '/(["\']?[\w-]*(?:'.implode('|', $fragments).')[\w-]*["\']?\s*(?:=>|=|:)\s*)(["\']?)[^\s,"\'&}]+\2/i',
            '$1$2'.self::MASK.'$2',
            $text,
        ) ?? $text;
    }

    protected function json(mixed $value): string
    {
        return (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }
}
