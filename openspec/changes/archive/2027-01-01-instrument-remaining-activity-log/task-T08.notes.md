# Notes: T08 — Negativ-Test — `Setting` erzeugt weiterhin keinen Log-Eintrag

**Agent:** dev-php
**Status:** abgeschlossen

## Umgesetzt

- `backend/tests/Feature/Domain/ActivityLog/SettingNotObservedTest.php` (neu)

Drei Tests: `create`, `update` (inkl. eines Datensatzes mit
`key = 'smtp_password'`, siehe Akzeptanzkriterium) und `delete`. Jeder
Test prüft sowohl über `assertDatabaseMissing('activity_logs', ...)`
als auch über `ActivityLog::query()->where('subject_type',
Setting::class)->count()` (Pest-`expect()`), dass **kein**
`ActivityLog`-Eintrag für `Setting` entsteht. Der Datei-Kopfkommentar
verweist wörtlich auf `openspec/changes/instrument-remaining-activity-log/design.md`,
Abschnitt "Bewusst ausgeschlossen: Setting", als Begründung für die
Auslassung (Akzeptanzkriterium 2).

Keine Factory für `Setting` verwendet — es existiert keine
`SettingFactory` (`ls backend/database/factories/ | grep -i Setting`
→ kein Treffer, trotz `use HasFactory` in `backend/app/Models/Setting.php:28`).
Da T08 laut `tasks.md` keine Factory-Ergänzung vorsieht (anders als T01
für `DogDeletionRequest`) und die Migration
(`backend/database/migrations/2026_01_05_144724_create_settings_table.php:14-21`)
nur `key` als Pflichtfeld ohne Default definiert, wurde direkt
`Setting::create([...])` mit allen in den `$fillable`-Feldern
relevanten Werten verwendet — kein neuer Produktivcode, reine
Test-Ergänzung, passend zu "DB-kritisch: NEIN".

## Abgleich mit Bestandscode (keine Annahmen aus dem Gedächtnis)

- `backend/config/activitylog.php:30-43,50-73`: `Setting::class` ist
  nicht in `observed_models` enthalten (verifiziert durch Lesen der
  vollständigen Liste) — der Config-Kommentar selbst referenziert
  bereits `design.md`, Abschnitt "Bewusst ausgeschlossen: `Setting`".
- `backend/database/seeders/SettingsSeeder.php:44` bestätigt die in
  `design.md` beschriebene Existenz des Schlüssels `smtp_password` als
  echtes Geheimnis im generischen `value`-Feld — als Testfall für das
  zweite Akzeptanzkriterium übernommen.
- Group-Namenskonvention: Die übrigen Dateien unter
  `backend/tests/Feature/Domain/ActivityLog/*.php` verwenden durchgängig
  `uses()->group('domain', '<model-in-kebab-case>')` (z. B.
  `'announcement'`, `'anamnesis-template'`). Zunächst versehentlich
  `'activitylog'` gewählt, nach Gegenprüfung auf `'setting'` korrigiert
  — passt zur bestehenden `'setting'`-Group aus
  `backend/tests/Feature/Api/SettingsValidationTest.php` u. a.
  (`vendor/bin/pest --group=setting` lief vor und nach der Korrektur
  grün, 36 Tests).

## PHP-Kompatibilität (CLAUDE.md Abschnitt 4.1)

Reine Pest-Testdatei, `declare(strict_types=1)`, keine PHP-8.3/8.4-
Features. `composer compat-check` (Teil von `composer qa`) lief
fehlerfrei durch.

## SQL/DB (CLAUDE.md Abschnitt 4.2)

Keine Migration, kein raw SQL — ausschließlich Eloquent
(`Setting::create()`, `->update()`, `->delete()`) sowie die bestehende
`ActivityLog`-Query-API. T08 ist laut `tasks.md` "DB-kritisch: NEIN".

## Lokale Tests (Docker, siehe CLAUDE.md Abschnitt 5/7.1)

Ausgeführt via `docker compose exec php composer qa` (Postgres als
DB-Treiber im lokalen Docker-Setup):

- `vendor/bin/pint --test` → PASS (406 Dateien inkl. der neuen
  Testdatei).
- `vendor/bin/phpstan analyse --memory-limit=1G` → `[OK] No errors`.
- `composer compat-check` (PHPCompatibility, testVersion 8.2) → keine
  Verstöße.
- `vendor/bin/pest --no-coverage` → 1156 passed (3612 assertions), 3
  skipped (vorbestehende, unveränderte Concurrency-Tests, die eine
  echte MVCC-Datenbank brauchen — unabhängig von T08), 0 failed.
- Gezielter Lauf `--group=setting`: 36 passed (77 assertions), darunter
  die 3 neuen Tests aus `SettingNotObservedTest.php`.
- `docker compose exec php composer qa` insgesamt: Exit-Code 0.

**MySQL-Matrix-Lauf (CLAUDE.md Abschnitt 7.1):** nicht in T08
durchgeführt — laut `tasks.md` ist T09 ("Vollständiger QA-Lauf +
Abschluss-Verifikation") der dafür vorgesehene Abschluss-Task für den
gesamten Change.

## Abweichungen von der Spec

Keine. Task-Beschreibung und Akzeptanzkriterien wurden vollständig wie
spezifiziert umgesetzt.

## Hinweis für Reviewer/Tester

- Test-Datei verwendet `uses()->group('domain', 'setting')`, konsistent
  mit der bestehenden `'setting'`-Gruppe in anderen Setting-Tests.
- Kein Bestandscode/Config angepasst — reine Test-Ergänzung, die die
  in T02 getroffene Entscheidung (Setting nicht in `observed_models`)
  regressionssicher macht.
