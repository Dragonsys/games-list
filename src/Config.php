<?php

declare(strict_types=1);

namespace GamesList;

/** The list's settings: config/config.php with config/local.php laid over it. */
final class Config
{
    /** @param array<string, mixed> $values */
    private function __construct(private readonly array $values)
    {
    }

    public static function load(string $root): self
    {
        $values = self::file($root . '/config/config.php');
        $local = $root . '/config/local.php';
        if (is_file($local)) {
            /** @var array<string, mixed> $values */
            $values = array_replace_recursive($values, self::file($local));
        }
        return new self($values);
    }

    /** @param array<string, mixed> $values */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    public function string(string $path): string
    {
        $value = $this->value($path);
        if (!is_string($value)) {
            throw new \LogicException("The setting {$path} must be text.");
        }
        return $value;
    }

    public function int(string $path): int
    {
        $value = $this->value($path);
        if (!is_int($value)) {
            throw new \LogicException("The setting {$path} must be a whole number.");
        }
        return $value;
    }

    /** A whole number setting, or null when it is missing or not a whole number (for settings that have a fallback). */
    public function optionalInt(string $path): ?int
    {
        $found = false;
        $value = $this->find($path, $found);
        return $found && is_int($value) ? $value : null;
    }

    /** A text setting, or null when it is missing or not text (for settings that have a fallback). */
    public function optionalString(string $path): ?string
    {
        $found = false;
        $value = $this->find($path, $found);
        return $found && is_string($value) ? $value : null;
    }

    /** A true/false setting, or null when it is missing or not a real boolean (for settings that have a fallback). */
    public function optionalBool(string $path): ?bool
    {
        $found = false;
        $value = $this->find($path, $found);
        return $found && is_bool($value) ? $value : null;
    }

    private function value(string $path): mixed
    {
        $found = false;
        $value = $this->find($path, $found);
        if (!$found) {
            throw new \LogicException("The setting {$path} is missing.");
        }
        return $value;
    }

    private function find(string $path, bool &$found): mixed
    {
        $value = $this->values;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                $found = false;
                return null;
            }
            $value = $value[$key];
        }
        $found = true;
        return $value;
    }

    /** @return array<string, mixed> */
    private static function file(string $file): array
    {
        $values = require $file;
        if (!is_array($values)) {
            throw new \RuntimeException("{$file} must return an array.");
        }
        /** @var array<string, mixed> $values */
        return $values;
    }
}
