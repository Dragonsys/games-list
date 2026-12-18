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

    private function value(string $path): mixed
    {
        $value = $this->values;
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                throw new \LogicException("The setting {$path} is missing.");
            }
            $value = $value[$key];
        }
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
