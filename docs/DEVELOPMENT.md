# Development

- **Stack:** PHP 8.4+ with `declare(strict_types=1)`, MariaDB 10.11+ or MySQL 8.4+, no framework and no third-party
  runtime dependencies. Only versions still maintained upstream are supported (https://endoflife.date).
- **Branches:** work on `dev`; branch from it, one commit per task, and open a pull request back into `dev`. Only
  releases go to `main`. Versions follow Semantic Versioning 2.0.0 (`src/Version.php`).
- **Tests:** `php tests/run.php`. Database tests need `GL_TEST_DB_HOST`, `GL_TEST_DB_PORT`, `GL_TEST_DB_USER` and
  `GL_TEST_DB_PASS`; without them they are skipped.
- **Static analysis:** `phpstan analyse` (level max, `phpstan.neon.dist`).

## Continuous integration

[.github/workflows/check.yml](../.github/workflows/check.yml) runs on every push to `main` and `dev`, every pull
request and manual runs: PHP and JSON syntax on every maintained PHP release, PHPStan, the tests against the oldest and
newest supported MariaDB and MySQL, and a SonarQube Cloud scan (organization `dragonsys`, project
`Dragonsys_games-list`, Automatic Analysis off). The scan is skipped with a notice while the `SONAR_TOKEN` secret is
missing.

Releases deploy themselves to the cPanel server: see [DEPLOY.md](DEPLOY.md).
