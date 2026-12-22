# Roadmap

Was für Plakette geplant ist. Erledigtes wandert von hier ins [CHANGELOG](CHANGELOG.md).

Stand: Version 1.13.0, 2026-12-22

## Geplant

### PHP 8.3 als Mindestversion (mit dem nächsten Update)
Wird beim nächsten Plugin-Update miterledigt. Dafür allein erscheint keine neue Version.

PHP 8.2 bekommt nur noch bis zum 31.12.2026 Sicherheitsupdates. Plakette unterstützt keine Versionen ohne Sicherheitsupdates
(Entscheidung vom 22.12.2026).
- `Requires PHP` in `plakette.php` und `readme.txt`, `requires_php` in `class-updater.php` (zwei Stellen), README, `docs/DEVELOPING.md`, `CLAUDE.md`
- Tests und GitHub-Action: 8.3 und die neueste von WordPress unterstützte Version statt 8.2 und 8.4
- Websites mit PHP 8.2 behalten ihre letzte Plakette-Version und bekommen keine Updates mehr

## Zuletzt erledigt

- **Hintergrundbilder aus CSS-Dateien erkennen** (1.13.0): über die Browser-Messung, siehe `docs/DEVELOPING.md`.
