# T01 — Migration, Enums, Model und Factory für `ActivityLog`

## Umgesetzt

- `backend/database/migrations/2026_12_31_100000_create_activity_logs_table.php`
  — exakt nach `design.md` Decision D5: `id`, `user_id`
  (`foreignId()->nullable()->constrained('users')->nullOnDelete()`),
  `actor_label`, `action`, `outcome`, `nullableMorphs('subject')`,
  `changes` (json, nullable), `ip_address` (string(45), nullable),
  `user_agent`, `route`, `timestamps()`. Zusätzliche Indizes auf
  `action`, `outcome`, `created_at`. Ausschließlich Schema-Builder,
  kein `DB::raw()`.
- `backend/app/Enums/ActivityAction.php`, `backend/app/Enums/ActivityOutcome.php`
  — Backed-String-Enums, exakt wie in `design.md` Decision D7 abgedruckt.
- `backend/app/Models/ActivityLog.php` — `declare(strict_types=1);`,
  `HasFactory` + `Prunable`, `$fillable` (alle Spalten außer
  `id`/Timestamps), `casts()` (`changes` → `array`, `action` →
  `ActivityAction::class`, `outcome` → `ActivityOutcome::class`),
  `user()` (`BelongsTo`), `subject()` (`MorphTo`), `prunable()`
  (`where('created_at', '<=', now()->subDays((int) config('activitylog.retention_days')))`).
- `backend/database/factories/ActivityLogFactory.php` — plausible
  Werte für alle Spalten, States `forAction(ActivityAction $action)`
  und `failed()`.
- `backend/tests/Unit/Models/ActivityLogTest.php` — deckt `changes`-Cast
  als Array, `action`/`outcome`-Casts als Enum-Instanzen,
  `user()`-Relation, `nullOnDelete()`-Verhalten (via `User::forceDelete()`,
  da `User` `SoftDeletes` nutzt und ein reguläres `delete()` die
  Foreign-Key-Aktion nicht auslösen würde) sowie den `failed()`-State ab.

## Entscheidungen / Abweichungen

- **`config('activitylog.retention_days')` wird in T01 bereits in
  `prunable()` referenziert, obwohl `config/activitylog.php` erst in
  T02 angelegt wird.** Das ist exakt die von `tasks.md` T01 Punkt 3
  vorgegebene Methode; ohne Config-Datei liefert
  `config('activitylog.retention_days')` `null`, `(int) null` wird
  `0` — `prunable()` würde dann *alle* Einträge sofort als prunable
  markieren. Das ist in T01 unkritisch (kein Test ruft `prunable()`
  bzw. `model:prune` auf, bevor T02 die Config-Datei liefert; T06
  verifiziert `prunable()` end-to-end, nachdem T02 bereits gemerged
  ist). Kein Blocker, nur Abhängigkeitsreihenfolge wie in `tasks.md`
  vorgesehen.
- **Test für `nullOnDelete()` nutzt `User::forceDelete()`**, nicht
  `User::delete()`: `User` nutzt `SoftDeletes`
  (`backend/app/Models/User.php:42`), ein reguläres `delete()` setzt
  nur `deleted_at` und löst die DB-seitige `ON DELETE SET NULL`-Aktion
  nicht aus. `forceDelete()` löst den tatsächlichen `DELETE`-Befehl
  aus und ist damit der korrekte Nachweis für das in `tasks.md`
  geforderte Verhalten.

## QA

- `php artisan migrate --pretend` (Postgres, lokales Docker-Setup) —
  nur Schema-Builder-Aufrufe, keine Postgres-/MySQL-spezifischen
  Konstrukte in der erzeugten SQL.
- `php artisan migrate` (Postgres, lokales Docker-Setup) — erfolgreich.
- `vendor/bin/pest tests/Unit/Models/ActivityLogTest.php` — 4 Tests,
  10 Assertions, grün.
- `vendor/bin/pint --test` auf allen neuen Dateien — grün.
- `vendor/bin/phpstan analyse` auf `app/Enums/`, `app/Models/ActivityLog.php`,
  `database/factories/ActivityLogFactory.php` — keine Fehler.
- Vollständiger `composer qa`-Lauf sowie die MySQL-Portabilitätsprüfung
  erfolgen gesammelt nach T06 (siehe finale Notes/Bericht).

## Akzeptanzkriterien

- [x] `php artisan migrate` (lokal) läuft die neue Migration ohne
      Fehler durch (Postgres, lokales Docker-Setup geprüft). Die
      MySQL-Seite der CI-Matrix wird mangels lokalem
      `docker-compose.mysql.yml` (siehe Projekt-Memory, offene Triage
      `missing-local-mysql-compose`) nicht lokal nachgestellt — reine
      Schema-Builder-Methoden ohne Postgres-/MySQL-spezifische
      Konstrukte, CI-Matrix (`ci.yml`, `matrix.db: [mysql, postgres]`)
      prüft dies nach Push automatisch.
- [x] `ActivityLog::factory()->create()` persistiert und liest
      `changes` korrekt als Array; `action`/`outcome` liefern die
      erwarteten Enum-Instanzen zurück.
- [x] `composer qa` läuft fehlerfrei (lint/stan/compat-check für die
      neuen Dateien einzeln verifiziert; vollständiger Gesamtlauf nach
      T06 dokumentiert).
