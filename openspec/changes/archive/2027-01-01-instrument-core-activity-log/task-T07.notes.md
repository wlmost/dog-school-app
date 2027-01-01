# T07: Spec-Delta-Konsistenz + vollständiger QA-Lauf

## Art der Task

Reine Abschluss-Verifikation, keine Produktivcode-Änderung. Geänderte
Dateien in diesem Commit: `tasks.md` (Checkboxen T07) und diese
Notes-Datei.

## 1. `composer qa` (Gesamtlauf)

Ausgeführt in der laufenden Docker-Umgebung (`docker compose exec php
composer qa`), DB-Treiber dieser Umgebung: PostgreSQL 16
(`docker-compose.yml`, Service `postgres`).

```
docker compose exec php composer qa
```

Ergebnis: **Exit-Code 0**, alle vier Teilschritte grün.

- `lint` (Pint, `--test`): `PASS ... 390 files`
- `stan` (Larastan/PHPStan): `[OK] No errors`
- `compat-check` (phpcs gegen `.phpcs-baseline.xml`, effektiv
  PHP-8.2-Kompatibilität): keine Ausgabe außer Xdebug-Rauschen → 0
  Verstöße. Separat nochmal isoliert laufen lassen
  (`composer compat-check`) zur Bestätigung — ebenfalls Exit 0, keine
  Befunde.
- `test` (Pest): **1103 passed, 3 skipped** (3461 Assertions),
  Laufzeit 44.12s. Die 3 "skipped" sind bekannte, dokumentierte
  Concurrency-Tests
  (`Tests\Concurrency\Domain\Invoice\InvoiceDunningRecorderConcurrencyTest`,
  `Tests\Concurrency\Domain\Payment\InvoicePaymentRecorderConcurrencyTest`),
  die laut eigenem Skip-Grund eine echte MVCC-Datenbank brauchen und auf
  SQLite (Test-Default) übersprungen werden — nicht durch diesen Change
  verursacht, vorbestehendes Verhalten (siehe `task-T02.notes.md` des
  Vorgänger-Changes `add-activity-log-infrastructure`, referenziert im
  Skip-Grund selbst).

Alle 11 neuen/erweiterten `ActivityLog`-Testdateien aus T02–T06 liefen
grün mit im Gesamtlauf:

```
PASS  Tests\Feature\Domain\ActivityLog\BookingActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\CourseActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\CourseRunActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\CustomerActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\DogActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\InvoiceActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\InvoiceDunningActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\InvoiceItemActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\PaymentActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\UserActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\VaccinationActivityLogTest
```

## 2. DB-Portabilitäts-Lauf (CLAUDE.md Abschnitt 7.1, "Vor User-Gate 2")

**Befund:** `docker-compose.mysql.yml` existiert im Repo **nicht**
(`ls docker-compose*.yml` → nur `docker-compose.yml`, einziger
DB-Service darin ist `postgres:16-alpine`). Das ist keine neue Lücke
dieses Changes, sondern bereits als offener Triage-Eintrag dokumentiert:
`openspec/triage/20261215-1000-missing-local-mysql-compose.md`
("Fehlende lokale MySQL-Docker-Umgebung"). Der dort beschriebene Befund
ist unverändert aktuell (verifiziert per `git log --all --
docker-compose.mysql.yml` → keine Treffer).

**Konsequenz für T07:** Der in CLAUDE.md Abschnitt 7.1 vorgeschriebene
lokale Befehl

```bash
docker compose -f docker-compose.yml -f docker-compose.mysql.yml up -d
docker compose exec app php artisan migrate:fresh
docker compose exec app composer test
```

ist **lokal nicht ausführbar** (fehlende Compose-Datei). Dies wird hier
explizit als bekannte Lücke dokumentiert statt stillschweigend
übersprungen oder erfunden.

**Ersatz-Abdeckung, tatsächlich durchgeführt/verifiziert:**

- Der oben dokumentierte `composer qa`-Lauf deckt die volle Testsuite
  gegen **PostgreSQL** ab (laufender Docker-Service `dog-school-postgres`,
  Standard-DB dieser lokalen Umgebung) — grün, siehe Abschnitt 1.
- Die GitHub-Actions-CI (`.github/workflows/ci.yml:14-21`) führt die
  Backend-Tests bereits in einer `matrix.db`-Pipeline mit `mysql` und
  `pgsql` aus (Job-Name `Backend tests (${{ matrix.db }})`). Diese
  Matrix deckt MySQL-Kompatibilität **nach dem Push** automatisch ab,
  wie in CLAUDE.md Abschnitt 7.1 selbst angemerkt ("Die CI-Matrix
  übernimmt das nach dem Push noch einmal automatisch"). Dieser Change
  enthält keine Migration und keine raw-SQL-Ergänzung (reine
  Config-Erweiterung in T01, reine Testdateien in T02–T06) — das
  MySQL-Risiko ist also strukturell niedrig, wird aber nicht durch
  einen lokalen Lauf bestätigt.
- **Nicht durchgeführt, da nicht möglich:** lokaler `migrate:fresh` +
  Testlauf gegen einen lokalen MySQL-Container. Das Schließen dieser
  Lücke ist Gegenstand des offenen Triage-Eintrags
  `20261215-1000-missing-local-mysql-compose.md` und kein
  Produktivcode-Task dieses Changes — daher hier nicht nachgebaut
  (kein Erfinden einer Compose-Datei ohne eigenen Change/Review).

**Empfehlung an Architekt/User:** Die fehlende lokale
MySQL-Docker-Umgebung bleibt eine bekannte, bereits erfasste
Infrastruktur-Lücke. Für diesen konkreten Change ist das Risiko durch
(a) Config-only-Charakter der Änderung und (b) bestehende
CI-Matrix-Abdeckung nach dem Push als niedrig einzustufen.

## 3. Bestandsschutz — explizit geprüfte Tests

Im Gesamtlauf (Abschnitt 1) mitgelaufen und grün:

- `Tests\Feature\AuthenticationTest` — `PASS`
- `Tests\Feature\AuthorizationTest` — `PASS`
- Invoice-/Payment-bezogene Feature-Tests: `Tests\Feature\Api\InvoicePaymentApiTest`,
  `Tests\Feature\Api\InvoiceDunningApiTest`,
  `Tests\Feature\Api\InvoiceDunningCancelInteractionTest`,
  `Tests\Feature\Api\InvoiceDunningFullFlowTest`,
  `Tests\Feature\Api\InvoiceDunningMailFailureTest`,
  `Tests\Feature\Api\InvoiceDunningPaymentInteractionTest`,
  `Tests\Feature\Api\InvoiceCleanupApiTest`,
  `Tests\Feature\Domain\Invoice\InvoiceDunningRecorderTest`,
  `Tests\Feature\InvoiceDunningNoticeMailTest`,
  `Tests\Unit\Models\InvoiceTest`, `Tests\Unit\Models\InvoiceDunningTest`
  — alle `PASS`.

Keiner dieser Bestandstests wurde durch die Instrumentierung (T01–T06)
gebrochen.

## 4. Spec-Delta-Konsistenz

Geprüft: `openspec/changes/instrument-core-activity-log/specs/activity-log-infrastructure/spec.md`
gegen den tatsächlichen Implementierungsstand nach T01–T06.

- **`backend/config/activitylog.php`** enthält exakt die 11 im Spec-Delta
  genannten Klassennamen (`Booking`, `Course`, `CourseRun`, `Customer`,
  `Dog`, `Invoice`, `InvoiceDunning`, `InvoiceItem`, `Payment`, `User`,
  `Vaccination`) — deckungsgleich mit dem Scenario "`Customer`, `Dog`,
  `Course`, `CourseRun`, `Booking`, `Invoice`, `InvoiceItem`, `Payment`,
  `InvoiceDunning`, `User` und `Vaccination` sind ab diesem Change
  beobachtet" (spec.md Zeile 22-27).
- `redacted_attributes` enthält `password`, `remember_token`,
  `bank_iban`, `bank_bic` — deckungsgleich mit dem Requirement
  "Sensible Attribute werden vor dem Speichern redigiert" inkl. der
  beiden Szenarien zu Passwort- und SEPA-Redaktion sowie dem
  Gegenbeispiel `bank_account_holder` (unredigiert) und `role`
  (unredigiert).
- Das Scenario "Restliche Fachmodelle sind weiterhin nicht beobachtet"
  (Announcement, PricingItem, CreditPackage, CustomerCredit,
  TrainingSession, TrainingLog, DogAttachment, TrainingAttachment,
  DogRegistrationRequest, DogDeletionRequest, die vier
  Anamnesis-Models) ist weiterhin zutreffend: keines dieser
  Klassennamen steht in `observed_models` (siehe Config-Auszug oben).
  Der Schwester-Change `instrument-remaining-activity-log` (bereits als
  Change-Verzeichnis angelegt, siehe `git status`) greift das separat
  auf — kein Überlapp in diesem Change.
- Alle Testfälle aus T02–T06 (siehe PASS-Liste Abschnitt 1) bilden
  exakt die in spec.md beschriebenen Szenarien ab (`created`/`updated`/
  `deleted` je Model, `restored`/`forceDeleted` für `Dog`/`User`,
  Redaktionsnachweise, Rollenänderungs-Nachweis).

**Ergebnis:** Spec-Delta ist konsistent mit der fertigen Implementierung.
Keine Korrektur am Spec-Delta nötig (T07 ändert laut Task-Scope auch
keine Spec-Dateien).

`openspec validate instrument-core-activity-log --strict` → **"Change
'instrument-core-activity-log' is valid"** (Exit 0).

## Annahmen / Abweichungen

- Der in CLAUDE.md Abschnitt 7.1 geforderte lokale MySQL-Matrix-Lauf
  konnte mangels `docker-compose.mysql.yml` nicht durchgeführt werden
  (siehe Abschnitt 2). Das ist eine bereits dokumentierte, vorbestehende
  Infrastruktur-Lücke (Triage `20261215-1000-missing-local-mysql-compose.md`),
  keine durch diesen Change verursachte Regression. Architekt/User
  sollten bei Bedarf entscheiden, ob dieser Triage-Eintrag priorisiert
  wird, bevor weitere DB-kritische Changes anstehen.
- `.gitignore`-Änderung, `.claude/settings.json` und der Ordner
  `openspec/changes/instrument-remaining-activity-log/` im
  Arbeitsverzeichnis sind **nicht** Teil dieser Task und wurden nicht
  angefasst oder committet (gehören zu anderer/laufender Arbeit).
