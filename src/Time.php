<?php

declare(strict_types=1);

namespace GamesList;

/** Times: whole seconds since 1970 (UTC) inside the list, ISO 8601 with a Z in listings and the feed. */
final class Time
{
    public static function iso(int $time): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $time);
    }

    /** A time as shown to people, such as `2026-12-29 17:09 UTC`. */
    public static function display(int $time): string
    {
        return gmdate('Y-m-d H:i', $time) . ' UTC';
    }

    /** Reads `2027-01-28T17:09:00Z` (a fraction of a second is allowed and dropped); null when it is anything else. */
    public static function parse(string $iso): ?int
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.\d{1,9})?Z$/D', $iso, $m) !== 1) {
            return null;
        }
        [$year, $month, $day, $hour, $minute, $second] = array_map('intval', array_slice($m, 1, 6));
        if ($year < 1970 || !checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }
        $time = gmmktime($hour, $minute, $second, $month, $day, $year);
        return $time === false ? null : $time;
    }
}
