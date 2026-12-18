# Changelog

All notable changes are listed here. Versions follow [Semantic Versioning 2.0.0](https://semver.org/).

## Unreleased (0.1.0-dev)

### Added

- CI on every push and pull request (syntax, PHPStan, tests against MariaDB and MySQL, SonarQube Cloud), and a deploy
  that uploads each published release to the cPanel server over SSH with rsync
  ([#1](https://github.com/Dragonsys/games-list/issues/1)).
