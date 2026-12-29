-- The games list's tables. scripts/install.php runs this file, with {prefix} replaced by the db.prefix setting (`gl_` unless it is changed);
-- every statement is safe to run again.

CREATE TABLE IF NOT EXISTS {prefix}games (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- The game's address; the key of the entry. Binary collation: the path of an address is case-sensitive.
    url VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    engine_key VARCHAR(40) NOT NULL,
    engine_name VARCHAR(80) NOT NULL,
    game_key VARCHAR(40) NULL,
    game_name VARCHAR(80) NULL,
    -- The language's first part, in lower case (`de` for `de-AT`), for filtering.
    lang VARCHAR(8) NOT NULL,
    signup_open TINYINT(1) NOT NULL,
    -- The round's start, for sorting; null when the listing has no round or no start.
    round_starts_at BIGINT UNSIGNED NULL,
    -- The listing as last read (normalised JSON); the pages and the feed are built from it.
    listing MEDIUMTEXT NOT NULL,
    joined_at BIGINT UNSIGNED NOT NULL,
    -- The last successful read.
    checked_at BIGINT UNSIGNED NOT NULL,
    -- The last read tried, successful or not: the check job reads the oldest first.
    attempted_at BIGINT UNSIGNED NOT NULL,
    -- When the current run of failed reads began; null while the game answers.
    first_failed_at BIGINT UNSIGNED NULL,
    last_error VARCHAR(255) NULL,
    -- The address the stored icon came from (the listing's `icon`); the icon is fetched once and kept in storage/icons.
    icon_src VARCHAR(255) NULL,
    icon_etag VARCHAR(255) NULL,
    icon_modified VARCHAR(64) NULL,
    -- SHA-256 of the stored PNG; null when no icon is stored (the fetch failed, see icon_error).
    icon_hash CHAR(64) CHARACTER SET ascii NULL,
    -- When the icon was last fetched or checked.
    icon_checked_at BIGINT UNSIGNED NULL,
    icon_error VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY games_url (url),
    KEY games_engine (engine_key, game_key),
    KEY games_attempted (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reads started from the join, leave, register and unregister calls, counted per client (a hash of the address) in fixed windows.
CREATE TABLE IF NOT EXISTS {prefix}rate_limits (
    ip_hash CHAR(64) CHARACTER SET ascii NOT NULL,
    window_start BIGINT UNSIGNED NOT NULL,
    hits INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (ip_hash, window_start),
    KEY rate_limits_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
