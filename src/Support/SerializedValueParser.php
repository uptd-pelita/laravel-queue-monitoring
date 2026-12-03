<?php

namespace UptdPelita\QueueMonitor\Support;

use InvalidArgumentException;

/**
 * Reads PHP's serialize() format into plain arrays for display, WITHOUT calling
 * unserialize(). No class is ever loaded or instantiated, so displaying a payload
 * cannot trigger object injection.
 *
 * Objects become ['@class' => 'Name', 'property' => value, ...].
 */
class SerializedValueParser
{
    protected const MAX_DEPTH = 32;

    protected string $input = '';

    protected int $position = 0;

    public function parse(string $serialized): mixed
    {
        $this->input = $serialized;
        $this->position = 0;

        $value = $this->readValue(0);

        if ($this->position !== strlen($this->input)) {
            throw new InvalidArgumentException('Unexpected trailing data.');
        }

        return $value;
    }

    protected function readValue(int $depth): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException('Value is nested too deeply.');
        }

        $type = $this->input[$this->position] ?? '';

        return match ($type) {
            'N' => $this->readNull(),
            'b' => (bool) $this->readScalar(),
            'i' => (int) $this->readScalar(),
            'd' => (float) $this->readScalar(),
            's' => $this->readString(),
            'S' => $this->readString(),
            'a' => $this->readArray($depth),
            'O' => $this->readObject($depth),
            'C' => $this->readCustomObject(),
            'E' => '[enum] '.$this->readString(),
            'r', 'R' => '[reference #'.$this->readScalar().']',
            default => throw new InvalidArgumentException("Unknown type [{$type}] at offset {$this->position}."),
        };
    }

    protected function readNull(): null
    {
        $this->expect('N;');

        return null;
    }

    protected function readScalar(): string
    {
        $this->position += 2; // "x:"
        $end = $this->find(';');
        $value = substr($this->input, $this->position, $end - $this->position);
        $this->position = $end + 1;

        return $value;
    }

    protected function readString(): string
    {
        $this->position += 2; // "s:"
        $length = $this->readLength(':');
        $this->expect('"');
        $value = substr($this->input, $this->position, $length);

        if (strlen($value) !== $length) {
            throw new InvalidArgumentException('String length mismatch.');
        }

        $this->position += $length;
        $this->expect('";');

        return $value;
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function readArray(int $depth): array
    {
        $this->position += 2; // "a:"
        $count = $this->readLength(':');
        $this->expect('{');

        $items = [];

        for ($i = 0; $i < $count; $i++) {
            $key = $this->readValue($depth + 1);
            $items[is_int($key) ? $key : (string) $key] = $this->readValue($depth + 1);
        }

        $this->expect('}');

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    protected function readObject(int $depth): array
    {
        $this->position += 2; // "O:"
        $class = $this->readClassName();
        $count = $this->readLength(':');
        $this->expect('{');

        $object = ['@class' => $class];

        for ($i = 0; $i < $count; $i++) {
            $name = (string) $this->readValue($depth + 1);
            $object[$this->propertyName($name)] = $this->readValue($depth + 1);
        }

        $this->expect('}');

        return $object;
    }

    /**
     * @return array<string, string>
     */
    protected function readCustomObject(): array
    {
        $this->position += 2; // "C:"
        $class = $this->readClassName();
        $length = $this->readLength(':');
        $this->expect('{');
        $data = substr($this->input, $this->position, $length);
        $this->position += $length;
        $this->expect('}');

        return ['@class' => $class, '@data' => $data];
    }

    protected function readClassName(): string
    {
        $length = $this->readLength(':');
        $this->expect('"');
        $class = substr($this->input, $this->position, $length);
        $this->position += $length;
        $this->expect('":');

        return $class;
    }

    protected function readLength(string $terminator): int
    {
        $end = $this->find($terminator);
        $length = substr($this->input, $this->position, $end - $this->position);

        if (! ctype_digit($length)) {
            throw new InvalidArgumentException('Invalid length.');
        }

        $this->position = $end + 1;

        return (int) $length;
    }

    /**
     * Strips the visibility markers from serialized property names ("\0*\0name", "\0Class\0name").
     */
    protected function propertyName(string $name): string
    {
        if (str_starts_with($name, "\0")) {
            $parts = explode("\0", $name);

            return (string) end($parts);
        }

        return $name;
    }

    protected function expect(string $token): void
    {
        if (substr($this->input, $this->position, strlen($token)) !== $token) {
            throw new InvalidArgumentException("Expected [{$token}] at offset {$this->position}.");
        }

        $this->position += strlen($token);
    }

    protected function find(string $needle): int
    {
        $position = strpos($this->input, $needle, $this->position);

        if ($position === false) {
            throw new InvalidArgumentException("Missing [{$needle}].");
        }

        return $position;
    }
}
