# T06 — Retention: `Prunable`-Trait + Scheduler-Eintrag

## Umgesetzt

- `backend/app/Models/ActivityLog.php` — `prunable()` wurde bereits in
  T01 final umgesetzt (siehe `task-T01.notes.md`); dieser Task
  verifiziert sie end-to-end über `php artisan model:prune`, keine
  Code-Änderung nötig.
- `backend/routes/console.php` — neuer Scheduler-Eintrag direkt nach
  dem bestehenden `queue:prune-failed`-Eintrag:
  `Schedule::command('model:prune --model="App\\Models\\ActivityLog"')->dailyAt('03:15')->timezone('Europe/Berlin');`.
  Der bestehende `queue:prune-failed`-Eintrag wurde nicht verändert.
- `backend/tests/Feature/ActivityLogPruningTest.php` — deckt ab:
  Einträge älter als `retention_days` werden durch
  `Artisan::call('model:prune', ['--model' => 'App\\Models\\ActivityLog'])`
  entfernt, jüngere bleiben erhalten; der Grenzfall `created_at === now()->subDays(retention_days)`
  wird gemäß der `<=`-Bedingung in `prunable()` ebenfalls entfernt;
  `php artisan schedule:list` listet den neuen Eintrag auf
  (`Artisan::call('schedule:list')` + `Artisan::output()`-Assertion).

## Entscheidungen / Abweichungen

- **`created_at` wird nicht über `factory()->create(['created_at' => ...])`
  gesetzt, sondern per `forceFill(['created_at' => ...])->save()` nach
  dem Anlegen** — `created_at` ist bewusst **nicht** in
  `ActivityLog::$fillable` enthalten (siehe `design.md`/`task-T01.notes.md`,
  "alle Spalten außer `id`/Timestamps"). Ein mass-assignment-Versuch
  über die Factory würde den Wert durch
  `Illuminate\Database\Eloquent\Model::fill()` **stillschweigend
  verwerfen** (nicht-fillable Schlüssel werden ohne
  `preventsSilentlyDiscardingAttributes()` ignoriert,
  `vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:538-540`) —
  der Test hätte sonst fälschlich mit `created_at = now()` für alle
  drei Fälle "bestanden", ohne tatsächlich etwas über Retention
  auszusagen. `forceFill()->save()` ist das im Bestand bereits
  etablierte Muster für genau diesen Fall (`tests/Feature/Api/DogApiTest.php:974-976`,
  `tests/Feature/Domain/AnnouncementModelTest.php:38,50`).

## QA

- `vendor/bin/pest tests/Feature/ActivityLogPruningTest.php` —
  3 Tests, 4 Assertions, grün (inkl. explizitem Grenzfall-Nachweis).
- `php artisan schedule:list` (lokales Docker-Setup) zeigt beide
  Einträge:
  ```
  0  2 * * *  php artisan queue:prune-failed --hours=720       Next Due: ...
  15 2 * * *  php artisan model:prune --model="App\Models\ActivityLog"  Next Due: ...
  ```
- `vendor/bin/pint --test` / `vendor/bin/phpstan analyse` auf
  `routes/console.php` — grün.

## Gesamt-QA nach allen 6 Tasks (T01-T06)

- **`composer qa`** (vollständiger Lauf: `lint` → `pint --test`,
  379 Dateien, PASS; `stan` → `phpstan analyse`, 240 Dateien, "No
  errors"; `compat-check` → `phpcs --standard=.phpcs-baseline.xml`,
  keine Ausgabe = keine Verstöße; `test` → `pest`) — **grün,
  Exit-Code 0**. Gesamtsuite: **1057 Tests bestanden, 3330 Assertions,
  3 vorbestehende, nicht mit diesem Change zusammenhängende
  Concurrency-`WARN`-Skips** (`InvoiceDunningRecorderConcurrencyTest`,
  `InvoicePaymentRecorderConcurrencyTest` — benötigen laut ihren
  eigenen Notes eine echte MVCC-Datenbank, siehe
  `feedback_sqlite_masks_postgres_transaction_bugs` in der
  Projekt-Memory; unverändert seit vor diesem Change).
- **Migrations-Lauf:** `php artisan migrate:fresh` (lokales
  Docker-Setup, **PostgreSQL**, nicht SQLite) — alle 55 Migrationen
  inkl. der neuen `2026_12_31_100000_create_activity_logs_table`
  laufen fehlerfrei durch. Zusätzlich wurde die neue Migration vor
  der Implementierung per `php artisan migrate --pretend` auf
  reine Schema-Builder-SQL ohne Postgres-/MySQL-spezifische
  Konstrukte geprüft (siehe `task-T01.notes.md`).
- **MySQL-Portabilitäts-Check — Einschränkung (wie von der
  aufrufenden Instanz vorab bekannt und zu dokumentieren):**
  `docker-compose.mysql.yml` existiert in diesem Repository **nicht**
  (`ls docker-compose*.yml` liefert nur `docker-compose.yml`). Das
  deckt sich mit der offenen Projekt-Triage/Memory-Notiz
  `project_missing_local_mysql_compose_triage` — eine lokale
  MySQL-Compose-Variante wurde nie angelegt, obwohl `CLAUDE.md`
  Abschnitt 7.1 sie referenziert. Die lokale Verifikation dieses
  Changes beschränkt sich daher auf **PostgreSQL** (`docker-compose.yml`,
  Standard-DB des Projekts) plus **SQLite** (Test-Suite,
  `phpunit.xml`, `DB_CONNECTION=sqlite`). Die eigentliche
  MySQL-Prüfung übernimmt die bestehende CI-Matrix
  (`.github/workflows/ci.yml`, `matrix.db: [mysql, postgres]`) nach
  dem Push automatisch — diese Migration verwendet ausschließlich
  portable Schema-Builder-Methoden (siehe `design.md` Abschnitt
  "DB-Portabilität" und `task-T01.notes.md`), es besteht kein
  inhaltlicher Grund zur Annahme, dass sie auf MySQL anders reagiert
  als auf Postgres. Diese Lücke ist **nicht** neu durch diesen Change
  entstanden und sollte unabhängig davon geschlossen werden (eigener
  openspec-Change, wie in der Memory-Notiz vermerkt) — hier nur als
  dokumentierte Einschränkung der lokalen Verifikation, kein Blocker
  für diesen Change.

## Akzeptanzkriterien

- [x] `model:prune --model="App\Models\ActivityLog"` entfernt nur
      Einträge älter als `config('activitylog.retention_days')`.
- [x] Der neue Scheduler-Eintrag ist `schedule:run`-kompatibel (kein
      Daemon, keine `exec`/`shell_exec`-Annahme) — Nachweis:
      `php artisan schedule:list` zeigt den neuen Eintrag.
- [x] Der bestehende `queue:prune-failed`-Eintrag bleibt unverändert.
- [x] `composer qa` läuft fehlerfrei (vollständiger Gesamtlauf, siehe
      oben).
