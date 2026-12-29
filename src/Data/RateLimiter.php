<?php

declare(strict_types=1);

namespace GamesList\Data;

use GamesList\Tables;
use PDO;

/** Counts reads per client in fixed windows, so the join, leave, register and unregister calls cannot be used to make many outgoing requests. */
final class RateLimiter
{
    private readonly string $table;

    public function __construct(
        private readonly PDO $pdo,
        Tables $tables,
        private readonly int $window,
        private readonly int $max,
    ) {
        $this->table = $tables->rateLimits();
    }

    /** Counts one use for this client; false once the client has used up the window. */
    public function allow(string $ip, int $now): bool
    {
        $start = intdiv($now, $this->window) * $this->window;
        $key = self::client($ip);
        $this->pdo->prepare(
            'INSERT INTO ' . $this->table . ' (ip_hash, window_start, hits) VALUES (:hash, :start, 1)
             ON DUPLICATE KEY UPDATE hits = hits + 1',
        )->execute(['hash' => $key, 'start' => $start]);
        $statement = $this->pdo->prepare('SELECT hits FROM ' . $this->table . ' WHERE ip_hash = :hash AND window_start = :start');
        $statement->execute(['hash' => $key, 'start' => $start]);
        return (int) $statement->fetchColumn() <= $this->max;
    }

    /** Forgets the windows that are over. */
    public function purge(int $now): void
    {
        $this->pdo->prepare('DELETE FROM ' . $this->table . ' WHERE window_start < :before')
            ->execute(['before' => $now - 2 * $this->window]);
    }

    /** A hash of the client; an IPv6 address counts by its /64, so changing the end of it does not start a new count. */
    public static function client(string $ip): string
    {
        $binary = @inet_pton($ip);
        if ($binary === false) {
            return hash('sha256', $ip);
        }
        return hash('sha256', strlen($binary) === 16 ? substr($binary, 0, 8) : $binary);
    }
}
