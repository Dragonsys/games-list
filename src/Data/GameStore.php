<?php

declare(strict_types=1);

namespace GamesList\Data;

use Closure;
use GamesList\Icon\IconState;
use GamesList\Listing\ListingValidator;
use GamesList\Tables;
use GamesList\Time;
use PDO;

/**
 * The listed games.
 *
 * @phpstan-import-type Listing from ListingValidator
 */
final class GameStore
{
    private const string LOCK = 'gameslist_check';

    /** The order of every list of games: the newest round first, and a game with no round counts from when it joined. */
    private const string NEWEST_FIRST = ' ORDER BY COALESCE(round_starts_at, joined_at) DESC, id DESC';

    /** Every array in a listing is a JSON object (an empty `extra` too), so objects are forced. */
    public const int JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR;

    private readonly string $table;

    public function __construct(private readonly PDO $pdo, Tables $tables)
    {
        $this->table = $tables->games();
    }

    /**
     * Runs the work in one transaction: committed when it returns, rolled back when it throws.
     *
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function transaction(Closure $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Adds a game, or replaces the entry at the same address with a fresh read: the listing, the time of the read,
     * and no failures.
     *
     * @param Listing $listing
     */
    public function save(array $listing, int $now): void
    {
        $game = $listing['game'] ?? null;
        $statement = $this->pdo->prepare(
            'INSERT INTO ' . $this->table . ' (url, engine_key, engine_name, game_key, game_name, lang, signup_open, round_starts_at, listing,
                joined_at, checked_at, attempted_at, first_failed_at, last_error)
             VALUES (:url, :engine_key, :engine_name, :game_key, :game_name, :lang, :signup_open, :round_starts_at, :listing,
                :now, :now2, :now3, NULL, NULL)
             ON DUPLICATE KEY UPDATE engine_key = VALUES(engine_key), engine_name = VALUES(engine_name),
                game_key = VALUES(game_key), game_name = VALUES(game_name), lang = VALUES(lang),
                signup_open = VALUES(signup_open), round_starts_at = VALUES(round_starts_at), listing = VALUES(listing),
                checked_at = VALUES(checked_at), attempted_at = VALUES(attempted_at), first_failed_at = NULL, last_error = NULL',
        );
        $statement->execute([
            'url' => $listing['url'],
            'engine_key' => $listing['engine']['key'],
            'engine_name' => $listing['engine']['name'],
            'game_key' => $game['key'] ?? null,
            'game_name' => $game['name'] ?? null,
            'lang' => strtolower(explode('-', $listing['language'])[0]),
            'signup_open' => $listing['signup_open'] ? 1 : 0,
            'round_starts_at' => isset($listing['round']['starts_at']) ? Time::parse($listing['round']['starts_at']) : null,
            'listing' => json_encode($listing, self::JSON),
            'now' => $now,
            'now2' => $now,
            'now3' => $now,
        ]);
    }

    /** Records what the list knows about the game's icon (null when the listing has none). */
    public function setIcon(string $url, ?IconState $icon): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE ' . $this->table . ' SET icon_src = :src, icon_etag = :etag, icon_modified = :modified, icon_hash = :hash,
                icon_checked_at = :checked, icon_error = :error WHERE url = :url',
        );
        $statement->execute([
            'src' => $icon?->src,
            'etag' => $icon?->etag,
            'modified' => $icon?->modified,
            'hash' => $icon?->hash,
            'checked' => $icon?->checkedAt,
            'error' => $icon?->error,
            'url' => $url,
        ]);
    }

    public function find(string $url, bool $forUpdate = false): ?StoredGame
    {
        $statement = $this->pdo->prepare('SELECT * FROM ' . $this->table . ' WHERE url = :url' . ($forUpdate ? ' FOR UPDATE' : ''));
        $statement->execute(['url' => $url]);
        $row = $statement->fetch();
        return is_array($row) ? StoredGame::fromRow($row) : null;
    }

    /** True when there was such a game. */
    public function delete(string $url): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM ' . $this->table . ' WHERE url = :url');
        $statement->execute(['url' => $url]);
        return $statement->rowCount() > 0;
    }

    /** Records a failed read; the time of the first failure of a run is kept. */
    public function markFailure(string $url, string $reason, int $now): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE ' . $this->table . ' SET first_failed_at = COALESCE(first_failed_at, :now), attempted_at = :now2, last_error = :reason
             WHERE url = :url',
        );
        $statement->execute(['now' => $now, 'now2' => $now, 'reason' => mb_substr($reason, 0, 255, 'UTF-8'), 'url' => $url]);
    }

    public function count(): int
    {
        $count = $this->pdo->query('SELECT COUNT(*) FROM ' . $this->table);
        return $count === false ? 0 : (int) $count->fetchColumn();
    }

    /**
     * Every game, the one read longest ago first (the order the check job works in).
     *
     * @return list<StoredGame>
     */
    public function oldestFirst(): array
    {
        return $this->games('SELECT * FROM ' . $this->table . ' ORDER BY attempted_at ASC, id ASC', []);
    }

    /**
     * The games a filter lets through, newest round first. A game with no round counts from the time it joined.
     *
     * @return list<StoredGame>
     */
    public function search(Filter $filter): array
    {
        [$where, $params] = $this->where($filter);
        return $this->games('SELECT * FROM ' . $this->table . $where . self::NEWEST_FIRST, $params);
    }

    /** How many games a filter lets through. */
    public function countMatching(Filter $filter): int
    {
        [$where, $params] = $this->where($filter);
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM ' . $this->table . $where);
        $statement->execute($params);
        return (int) $statement->fetchColumn();
    }

    /**
     * One page of what search() returns, in the same order: `$limit` games, after the first `$offset`.
     *
     * @return list<StoredGame>
     */
    public function searchPage(Filter $filter, int $limit, int $offset): array
    {
        [$where, $params] = $this->where($filter);
        return $this->games(
            'SELECT * FROM ' . $this->table . $where . self::NEWEST_FIRST . ' LIMIT :page_limit OFFSET :page_offset',
            $params + ['page_limit' => max(0, $limit), 'page_offset' => max(0, $offset)],
        );
    }

    /**
     * What the filters can choose from, over every listed game.
     *
     * @return array{engines: array<string, string>, games: list<array{engine: string, key: string, name: string}>, languages: list<string>}
     */
    public function facets(): array
    {
        $engines = [];
        $games = [];
        $languages = [];
        $rows = $this->pdo->query('SELECT DISTINCT engine_key, engine_name, game_key, game_name, lang FROM ' . $this->table . ' ORDER BY engine_name, game_name');
        foreach ($rows === false ? [] : $rows->fetchAll() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $engine = Row::string($row, 'engine_key');
            $engines[$engine] ??= Row::string($row, 'engine_name');
            $game = Row::stringOrNull($row, 'game_key');
            if ($game !== null) {
                $games[$engine . '/' . $game] = ['engine' => $engine, 'key' => $game, 'name' => Row::string($row, 'game_name')];
            }
            $languages[Row::string($row, 'lang')] = true;
        }
        ksort($languages);
        return ['engines' => $engines, 'games' => array_values($games), 'languages' => array_map('strval', array_keys($languages))];
    }

    /** Takes the check job's lock; false while another run holds it. */
    public function lockChecks(): bool
    {
        $statement = $this->pdo->prepare('SELECT GET_LOCK(:name, 0)');
        $statement->execute(['name' => self::LOCK]);
        return (int) $statement->fetchColumn() === 1;
    }

    public function unlockChecks(): void
    {
        $statement = $this->pdo->prepare('SELECT RELEASE_LOCK(:name)');
        $statement->execute(['name' => self::LOCK]);
        $statement->fetchColumn();
    }

    /**
     * The WHERE clause for a filter (with its leading space, or nothing) and the values it binds.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private function where(Filter $filter): array
    {
        $where = [];
        $params = [];
        foreach (['engine' => 'engine_key', 'game' => 'game_key', 'language' => 'lang'] as $field => $column) {
            if ($filter->$field !== null) {
                $where[] = "{$column} = :{$field}";
                $params[$field] = $filter->$field;
            }
        }
        if ($filter->open) {
            $where[] = 'signup_open = 1';
        }
        return [$where === [] ? '' : ' WHERE ' . implode(' AND ', $where), $params];
    }

    /**
     * @param array<string, string|int> $params Whole numbers are bound as integers, which a LIMIT needs.
     * @return list<StoredGame>
     */
    private function games(string $sql, array $params): array
    {
        $statement = $this->pdo->prepare($sql);
        foreach ($params as $name => $value) {
            $statement->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();
        $games = [];
        foreach ($statement->fetchAll() as $row) {
            if (is_array($row)) {
                $games[] = StoredGame::fromRow($row);
            }
        }
        return $games;
    }
}
