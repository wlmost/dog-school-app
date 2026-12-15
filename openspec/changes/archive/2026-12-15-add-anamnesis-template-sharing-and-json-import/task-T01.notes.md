# T01 — Migration `anamnesis_template_shares`

## Ergebnis

Datei: `backend/database/migrations/2026_12_14_100000_create_anamnesis_template_shares_table.php`

Timestamp-Präfix `2026_12_14_100000` gewählt, da die zuletzt vorhandene
Migration `2026_08_14_140002_add_fee_invoice_id_to_invoice_dunnings_table.php`
hieß und das heutige Datum (2026-12-14) als Präfix sowohl chronologisch nach
allen bestehenden Migrationen einsortiert als auch der tatsächlichen
Implementierungszeit entspricht.

Schema exakt wie in `design.md`, Teil B, Entscheidung 1, vorgegeben:

```php
Schema::create('anamnesis_template_shares', function (Blueprint $table) {
    $table->id();
    $table->foreignId('anamnesis_template_id')->constrained()->onDelete('cascade');
    $table->foreignId('trainer_id')->constrained('users')->onDelete('cascade');
    $table->timestamps();

    $table->unique(
        ['anamnesis_template_id', 'trainer_id'],
        'anamnesis_template_shares_template_trainer_unique'
    );
});
```

Kein `declare(strict_types=1);` — Projekt-Konvention für
`backend/database/migrations/` (verifiziert: die zuletzt angelegten
Migrationen, z. B. `2026_08_12_130002_create_invoice_dunnings_table.php`,
`2026_08_14_140002_...php`, verwenden es nicht; `CLAUDE.md` Abschnitt 6
fordert `declare(strict_types=1)` explizit nur für neue Dateien unter
`backend/app/`).

## Abweichung von der Design-Vorgabe (notwendig, MySQL-Fund)

`design.md` schlägt `$table->unique(['anamnesis_template_id',
'trainer_id'])` **ohne** expliziten Index-Namen vor und behauptet, das sei
"ohne Plattform-Switch MySQL- und Postgres-kompatibel". Das ist beim
tatsächlichen Testlauf gegen MySQL **widerlegt** worden:

- Laravels automatisch generierter Index-Name lautet
  `anamnesis_template_shares_anamnesis_template_id_trainer_id_unique`
  (67 Zeichen).
- Auf Postgres (Standard-Docker-Umgebung, `php artisan migrate`) lief das
  fehlerfrei durch.
- Auf MySQL 8.0 (siehe Testprotokoll unten) schlug exakt diese Migration
  fehl: `SQLSTATE[42000]: ... Identifier name '...' is too long` — MySQL
  begrenzt Identifier auf 64 Zeichen, Postgres nicht (daher der
  unterschiedliche Befund je Treiber trotz identischem Laravel-Code).

**Fix:** expliziter, kurzer Index-Name
`anamnesis_template_shares_template_trainer_unique` (49 Zeichen) als
zweites Argument von `unique()`. Nach dem Fix lief die Migration
fehlerfrei auf beiden Treibern (siehe Testprotokoll). Kommentar im Code
dokumentiert den Grund, damit das bei zukünftigen `unique()`-Aufrufen mit
mehreren/langen Spaltennamen nicht erneut passiert.

> Hinweis für den Skeptiker/Architekten: `design.md` sollte bei
> Gelegenheit um diesen Befund ergänzt werden (die dortige
> Kompatibilitäts-Begründung "keine Postgres-/MySQL-Sonderkonstrukte" ist
> im Kern richtig, aber die Aussage "ohne Plattform-Switch
> MySQL-**und**-Postgres-kompatibel" traf ohne den expliziten Index-Namen
> nicht zu).

## Testprotokoll

### Postgres (lokale Docker-Standardumgebung, `docker compose up -d`)
- `php artisan migrate` → Migration lief fehlerfrei durch (inkl. aller
  vorherigen Migrationen).
- `php artisan migrate:rollback --step=1` → `down()`/`dropIfExists`
  funktioniert fehlerfrei.
- `php artisan migrate` (erneut) → Migration erneut fehlerfrei.
- Manueller Unique-Constraint-Test via `php artisan tinker`: zwei Inserts
  mit identischem `(anamnesis_template_id, trainer_id)`-Paar → zweiter
  Insert wirft `QueryException` (`SQLSTATE[23505]: Unique violation`).
- `composer qa` (lint/Pint, phpstan/Larastan, phpcs
  `.phpcs-baseline.xml`-Compat-Check, Pest-Testsuite) → grün, exit code 0,
  901 passed / 3 skipped (die 3 Skips sind bereits vor dieser Task
  dokumentierte Concurrency-Tests, die eine echte MVCC-DB brauchen — siehe
  `task-T02.notes.md` eines früheren Changes, unabhängig von T01).

### MySQL-Portabilitätstest
**Abweichung von der in `CLAUDE.md` Abschnitt 7.1 beschriebenen
Vorgehensweise (`docker-compose.yml` + `docker-compose.mysql.yml`):** Die
Datei `docker-compose.mysql.yml` existiert **nicht** im Repository (nur
`docker-compose.yml`). Die MySQL-Verifikation aus dem archivierten Change
`2026-05-13-ci-db-matrix` wurde ausschließlich als **CI-Matrix**
(`.github/workflows/ci.yml:21-45`, Service-Container `mysql:8.0`)
umgesetzt, nicht als lokale Docker-Compose-Datei — das lokale
Pre-Flight-Tooling aus `CLAUDE.md` 7.1 wurde für dieses Projekt also nie
angelegt (vermutlich die in `CLAUDE.md` Abschnitt 4.2 selbst erwähnte
Lücke: "Migrations-Test: ... Falls noch nicht eingerichtet: das ist ein
eigener openspec-Change wert").

Um das Akzeptanzkriterium trotzdem **ehrlich** zu verifizieren (nicht nur
zu behaupten), wurde ein einmaliger, nicht committeter MySQL-8.0-Container
manuell gestartet (identische Parameter wie der CI-Service:
`mysql:8.0`, `MYSQL_DATABASE=dog_school_test`,
`MYSQL_USER=test_user`/`test_password`), im selben Docker-Netzwerk wie der
Projekt-`php`-Container (`dog-school-app_dog-school-network`), und per
`DB_CONNECTION=mysql`/`DB_HOST=...`-Env-Override auf den bestehenden
`php`-Container angesprochen (`pdo_mysql`/`mysqlnd` sind dort bereits
installiert). Der Container wurde nach dem Test wieder entfernt
(`docker rm -f`); es wurden keine neuen Dateien im Repo angelegt.

- `php artisan migrate:fresh --force` (MySQL) → **erster Lauf schlug fehl**
  mit dem oben beschriebenen "Identifier name ... is too long"-Fehler
  genau an dieser Migration. Nach dem Fix (expliziter Index-Name): lief
  fehlerfrei durch, alle 51 Migrationen inkl. der neuen.
- `php artisan migrate:rollback --step=1` (MySQL) → `down()` fehlerfrei.
- `php artisan migrate --force` (MySQL, erneut) → fehlerfrei.
- Unique-Constraint-Test via `tinker` (MySQL): zweiter Insert → `SQLSTATE
  [23000]: Integrity constraint violation: 1062 Duplicate entry '1-1' for
  key 'anamnesis_template_shares.anamnesis_template_shares_template_trai...'`
  — Constraint greift korrekt.
- `composer test` komplett gegen MySQL → **904 passed (2869 assertions)**,
  **0 skipped** (die 3 zuvor auf Postgres übersprungenen
  Concurrency-Tests liefen auf MySQL vollständig durch, da sie eine echte
  MVCC-DB benötigen — bestätigt zusätzlich die MySQL-Portabilität
  unabhängig von T01).

## Offene Punkte

- `design.md` enthält für diese Migration eine unvollständige
  Kompatibilitäts-Aussage (siehe oben) — Korrektur-Vorschlag an
  Architekt/Skeptiker weitergeben, betrifft aber nur die Dokumentation,
  nicht den jetzt verifiziert korrekten Code.
- Die fehlende `docker-compose.mysql.yml` ist ein projektweites
  Tooling-Gap (nicht Teil von T01, nicht in `tasks.md`/`design.md`
  dieses Changes beauftragt) — empfohlen als eigener
  Triage-/Folge-Eintrag, damit künftige DB-kritische Tasks nicht jedes
  Mal einen Ad-hoc-Container von Hand aufsetzen müssen.
