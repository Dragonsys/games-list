<?php

declare(strict_types=1);

namespace GamesList\Data;

/** Reads typed values out of a database row. */
final class Row
{
    /** @param array<array-key, mixed> $row */
    public static function int(array $row, string $column): int
    {
        $value = $row[$column] ?? null;
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            throw new \UnexpectedValueException("Column {$column} is not a whole number.");
        }
        return (int) $value;
    }

    /** @param array<array-key, mixed> $row */
    public static function intOrNull(array $row, string $column): ?int
    {
        return ($row[$column] ?? null) === null ? null : self::int($row, $column);
    }

    /** @param array<array-key, mixed> $row */
    public static function string(array $row, string $column): string
    {
        $value = $row[$column] ?? null;
        if (!is_string($value)) {
            throw new \UnexpectedValueException("Column {$column} is not text.");
        }
        return $value;
    }

    /** @param array<array-key, mixed> $row */
    public static function stringOrNull(array $row, string $column): ?string
    {
        return ($row[$column] ?? null) === null ? null : self::string($row, $column);
    }
}
