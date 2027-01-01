# Notes: T06 — Instrumentierungs-Tests — DogRegistrationRequest, DogDeletionRequest

**Agent:** dev-php
**Status:** abgeschlossen

## Umgesetzt

- `backend/tests/Feature/Domain/ActivityLog/DogRegistrationRequestActivityLogTest.php`
  (neu): `create`/`update`/`delete` analog zum in T03-T05 etablierten
  Muster (`PricingItemActivityLogTest.php` etc. als Vorlage), plus ein
  zusätzlicher Test, der eine Statusänderung `pending → approved`
  vornimmt und prüft, dass `status` unredigiert (Klartext `'approved'`)
  im `changes`-Feld des `ActivityLog`-Eintrags landet.
- `backend/tests/Feature/Domain/ActivityLog/DogDeletionRequestActivityLogTest.php`
  (neu) — der laut `tasks.md`/`design.md` **erste Test dieses Models
  überhaupt**: `create`/`update`/`delete` sowie zwei zusätzliche Tests
  für die Statusänderungen `pending → approved` und `pending →
  rejected`, jeweils mit Prüfung, dass `status` unredigiert im
  `changes`-Feld sichtbar wird. Alle Tests nutzen die in T01 angelegte
  `DogDeletionRequestFactory` mit explizitem `->pending()`-State als
  Ausgangszustand (statt sich auf den impliziten Default zu verlassen,
  siehe `TESTING.md` 3.1 — Factory-States statt Magic Strings/implizite
  Annahmen).

## Abgleich mit Bestandscode (keine Annahmen aus dem Gedächtnis)

- `backend/database/factories/DogRegistrationRequestFactory.php` besitzt
  **kein** `pending()`-State (nur `approved()`/`rejected()`); der
  Default-State setzt bereits `status => 'pending'`
  (`DogRegistrationRequestFactory.php:39`). Der Statusänderungs-Test für
  `DogRegistrationRequest` nutzt daher `factory()->create(['status' =>
  'pending'])` statt eines nicht existierenden `->pending()`-Aufrufs —
  vor dem Schreiben des Tests verifiziert, um keinen
  `Call to undefined method`-Fehler zu riskieren.
- `backend/database/factories/DogDeletionRequestFactory.php` (aus T01)
  besitzt dagegen einen expliziten `pending()`-State
  (`DogDeletionRequestFactory.php:41-48`) — dort verwendet, wie von T01
  für T06 vorgesehen (siehe `task-T01.notes.md`, Abschnitt "Hinweis für
  nachfolgende Tasks").
- Beide Models erlauben laut Migration/Model-PHPDoc exakt
  `pending`/`approved`/`rejected` als `status`-Werte
  (`backend/app/Models/DogRegistrationRequest.php:30`,
  `backend/app/Models/DogDeletionRequest.php:23`) — keine Redaktion für
  `status` konfiguriert (`backend/config/activitylog.php`,
  `redacted_attributes` unverändert aus T02), daher ist die erwartete
  unredigierte Sichtbarkeit im `changes`-Feld korrekt angenommen.
- `backend/config/activitylog.php:69-70` bestätigt, dass beide Models
  bereits aus T02 in `observed_models` enthalten sind — keine weitere
  Config-Änderung in T06 nötig.

## PHP-Kompatibilität (CLAUDE.md Abschnitt 4.1)

Reine Pest-Testdateien, `declare(strict_types=1)`, keine PHP-8.3/8.4-
Features. `composer compat-check` (Teil von `composer qa`) lief
fehlerfrei durch (s. u.).

## SQL/DB (CLAUDE.md Abschnitt 4.2)

Keine Migration, kein raw SQL — ausschließlich Eloquent
(`Model::factory()`, `->create()`, `->update()`, `->delete()`) sowie
die bestehende `ActivityLog`-Query-API. T06 ist laut `tasks.md`
"DB-kritisch: NEIN".

## Lokale Tests (Docker, siehe CLAUDE.md Abschnitt 5/7.1)

Ausgeführt via `docker compose exec php composer qa` (Postgres als
DB-Treiber, siehe `docker-compose.yml`):

- `vendor/bin/pint --test` → PASS (401 Dateien inkl. der 2 neuen
  Testdateien).
- `vendor/bin/phpstan analyse --memory-limit=1G` → `[OK] No errors`
  (241 Dateien).
- `vendor/bin/phpcs --standard=.phpcs-baseline.xml app/ database/
  config/ routes/` → Exit-Code 0, keine Ausgabe.
- `vendor/bin/pest --no-coverage` → 1141 passed (3575 assertions), 3
  skipped (vorbestehende, unveränderte Concurrency-Tests, die eine
  echte MVCC-Datenbank brauchen — unabhängig von T06), 0 failed.
  Insbesondere:
  - `Tests\Feature\Domain\ActivityLog\DogDeletionRequestActivityLogTest`
    — 5/5 grün.
  - `Tests\Feature\Domain\ActivityLog\DogRegistrationRequestActivityLogTest`
    — 4/4 grün.
- `docker compose exec php composer qa` insgesamt: Exit-Code 0.

**MySQL-Matrix-Lauf (CLAUDE.md Abschnitt 7.1):** nicht in T06
durchgeführt — laut `tasks.md` ist T09 ("Vollständiger QA-Lauf +
Abschluss-Verifikation") der dafür vorgesehene Abschluss-Task für den
gesamten Change.

## Abweichungen von der Spec

Keine inhaltliche Abweichung. Einzige Präzisierung: Der in der
Task-Beschreibung als "je nach tatsächlich erlaubten Werten aus T01"
offen gelassene Umfang der Statusänderungs-Tests wurde für
`DogDeletionRequest` **beide** erlaubten Zielwerte (`approved` **und**
`rejected`) abgedeckt, da T01 beide States bereitstellt und die
Akzeptanzkriterien keinen Grund zur Einschränkung auf nur einen Wert
nennen. Für `DogRegistrationRequest` wurde exemplarisch `approved`
getestet (Modell-Vorbild für das Muster; `design.md` verlangt den
Statuswechsel-Nachweis explizit nur für `DogDeletionRequest` als "erster
Test dieses Models").

## Hinweis für Reviewer/Tester

- Beide neue Testdateien verwenden `uses()->group('domain', ...)` mit
  kebab-case-Gruppennamen (`dog-registration-request`,
  `dog-deletion-request`), konsistent mit T03-T05.
- Kein Bestandscode angepasst — reine Test-Ergänzung.
