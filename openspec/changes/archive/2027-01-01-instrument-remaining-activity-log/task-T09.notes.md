# T09: Vollständiger QA-Lauf + Abschluss-Verifikation

## Art der Task

Reine Abschluss-Verifikation, keine Produktivcode-Änderung. Geänderte
Dateien in diesem Commit: `tasks.md` (Checkboxen T09) und diese
Notes-Datei.

## 1. `composer qa` (Gesamtlauf)

Ausgeführt in der laufenden Docker-Umgebung (`docker compose exec php
composer qa`), DB-Treiber dieser Umgebung: PostgreSQL 16
(`docker-compose.yml`, Service `postgres`).

```
docker compose exec php composer qa
```

Ergebnis: **Exit-Code 0**, alle vier Teilschritte grün.

- `lint` (Pint, `--test`): `PASS ... 406 files`
- `stan` (Larastan/PHPStan, `analyse --memory-limit=1G`): `[OK] No
  errors` (241/241 Dateien geprüft)
- `compat-check` (`phpcs --standard=.phpcs-baseline.xml`, effektiv
  PHP-8.2-Kompatibilität gegen `app/`, `database/`, `config/`,
  `routes/`): keine Ausgabe außer Xdebug-Rauschen → 0 Verstöße.
- `test` (Pest, `--no-coverage`): **1156 passed, 3 skipped** (3612
  Assertions), Laufzeit 47.88s. Die 3 "skipped" sind bekannte,
  dokumentierte Concurrency-Tests
  (`Tests\Concurrency\Domain\Invoice\InvoiceDunningRecorderConcurrencyTest`,
  `Tests\Concurrency\Domain\Payment\InvoicePaymentRecorderConcurrencyTest`),
  die laut eigenem Skip-Grund eine echte MVCC-Datenbank brauchen und auf
  SQLite (Test-Default für die Unit-Suite dieser Datei, siehe
  `task-T02.notes.md` im Vorgänger-Change `add-activity-log-infrastructure`)
  übersprungen werden — vorbestehendes Verhalten, nicht durch diesen
  Change verursacht.

Alle 30 `ActivityLog`-Testdateien liefen grün im Gesamtlauf — die 11 aus
`instrument-core-activity-log` sowie die 14 Fachmodell-Tests und der
Negativ-Test aus T02–T08 dieses Changes:

```
PASS  Tests\Feature\Domain\ActivityLog\AnamnesisAnswerActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\AnamnesisQuestionActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\AnamnesisResponseActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\AnamnesisTemplateActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\AnnouncementActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\BookingActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\CourseActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\CourseRunActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\CreditPackageActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\CustomerActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\CustomerCreditActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\DogActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\DogAttachmentActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\DogDeletionRequestActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\DogRegistrationRequestActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\InvoiceActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\InvoiceDunningActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\InvoiceItemActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\PaymentActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\PricingItemActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\SettingNotObservedTest
PASS  Tests\Feature\Domain\ActivityLog\TrainingAttachmentActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\TrainingLogActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\TrainingSessionActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\UserActivityLogTest
PASS  Tests\Feature\Domain\ActivityLog\VaccinationActivityLogTest
```

(Plus `Tests\Unit\Models\ActivityLogTest`,
`Tests\Unit\Services\ActivityLogRecorderTest`,
`Tests\Feature\ActivityLogObserverTest`,
`Tests\Feature\ActivityLogPruningTest`,
`Tests\Feature\Api\AuthActivityLogTest`,
`Tests\Feature\Api\AuthorizationActivityLogTest` — alle `PASS`, aber
außerhalb des Scopes dieses Changes, vorbestehend aus
`add-activity-log-infrastructure`/`instrument-core-activity-log`.)

## 2. DB-Portabilitäts-Lauf (CLAUDE.md Abschnitt 7.1, "Vor User-Gate 2")

**Befund:** `docker-compose.mysql.yml` existiert im Repo weiterhin
**nicht** (`ls docker-compose*.yml` → nur `docker-compose.yml`, einziger
DB-Service darin ist `postgres:16-alpine`). Das ist keine neue Lücke
dieses Changes, sondern bereits als offener Triage-Eintrag dokumentiert:
`openspec/triage/20261215-1000-missing-local-mysql-compose.md`
("Fehlende lokale MySQL-Docker-Umgebung"). Befund unverändert aktuell
(verifiziert per `git log --all --oneline -- docker-compose.mysql.yml`
→ keine Treffer). Identischer Befund wie bereits in
`openspec/changes/archive/2027-01-01-instrument-core-activity-log/task-T07.notes.md`
(Vorgänger-Change, T07) dokumentiert.

**Konsequenz für T09:** Der in CLAUDE.md Abschnitt 7.1 vorgeschriebene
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
  gegen **PostgreSQL** ab (laufender Docker-Service
  `dog-school-postgres`, Standard-DB dieser lokalen Umgebung) — grün,
  siehe Abschnitt 1.
- Die GitHub-Actions-CI (`.github/workflows/ci.yml:14-45`) führt die
  Backend-Tests bereits in einer `matrix.db`-Pipeline mit `mysql` und
  `pgsql` aus (Job-Name `Backend tests (${{ matrix.db }})`) und deckt
  MySQL-Kompatibilität **nach dem Push** automatisch ab. Dieser Change
  enthält keine Migration und keine raw-SQL-Ergänzung (T01: eine neue
  Factory, T02: reine Config-Erweiterung, T03–T08: reine Testdateien)
  — das MySQL-Risiko ist strukturell niedrig, wird aber nicht durch
  einen lokalen Lauf bestätigt.
- **Nicht durchgeführt, da nicht möglich:** lokaler `migrate:fresh` +
  Testlauf gegen einen lokalen MySQL-Container. Das Schließen dieser
  Lücke ist Gegenstand des offenen Triage-Eintrags
  `20261215-1000-missing-local-mysql-compose.md` und kein
  Produktivcode-Task dieses Changes — daher hier nicht nachgebaut
  (kein Erfinden einer Compose-Datei ohne eigenen Change/Review).

**Empfehlung an Architekt/User:** Die fehlende lokale
MySQL-Docker-Umgebung bleibt eine bekannte, bereits erfasste
Infrastruktur-Lücke, jetzt zum zweiten Mal in Folge (auch im
Vorgänger-Change `instrument-core-activity-log`, T07) als Risiko
niedrig eingestuft, aber weiterhin ungeschlossen. Für diesen konkreten
Change ist das Risiko durch (a) Config-/Test-only-Charakter der
Änderung und (b) bestehende CI-Matrix-Abdeckung nach dem Push als
niedrig einzustufen.

## 3. Manuelle Verifikation `observed_models`

Per `php artisan tinker`:

```
count=25
App\Models\Booking
App\Models\Course
App\Models\CourseRun
App\Models\Customer
App\Models\Dog
App\Models\Invoice
App\Models\InvoiceDunning
App\Models\InvoiceItem
App\Models\Payment
App\Models\User
App\Models\Vaccination
App\Models\AnamnesisAnswer
App\Models\AnamnesisQuestion
App\Models\AnamnesisResponse
App\Models\AnamnesisTemplate
App\Models\Announcement
App\Models\CreditPackage
App\Models\CustomerCredit
App\Models\DogAttachment
App\Models\DogDeletionRequest
App\Models\DogRegistrationRequest
App\Models\PricingItem
App\Models\TrainingAttachment
App\Models\TrainingLog
App\Models\TrainingSession
Setting present: no
ActivityLog present: no
InvoiceDeletionLog present: no
```

- Genau 25 Einträge: die 11 Core-Models aus `instrument-core-activity-log`
  (`Booking`, `Course`, `CourseRun`, `Customer`, `Dog`, `Invoice`,
  `InvoiceDunning`, `InvoiceItem`, `Payment`, `User`, `Vaccination`) plus
  die 14 Models aus diesem Change (`AnamnesisAnswer`, `AnamnesisQuestion`,
  `AnamnesisResponse`, `AnamnesisTemplate`, `Announcement`,
  `CreditPackage`, `CustomerCredit`, `DogAttachment`,
  `DogDeletionRequest`, `DogRegistrationRequest`, `PricingItem`,
  `TrainingAttachment`, `TrainingLog`, `TrainingSession`) —
  deckungsgleich mit `backend/config/activitylog.php:49-75`.
- `App\Models\Setting` ist **nicht** enthalten — bestätigt die bewusste
  Auslassung (siehe `design.md`, "Bewusst ausgeschlossen: `Setting`").
- `App\Models\ActivityLog` ist **nicht** enthalten (würde sonst sich
  selbst beobachten).
- `App\Models\InvoiceDeletionLog` ist **nicht** enthalten (eigenes,
  spezialisiertes Audit-Log aus dem Invoice-Cleanup-Change, kein
  generisches `ActivityLog`-Ziel).

## 4. Bestandsschutz — explizit geprüfte Tests

Im Gesamtlauf (Abschnitt 1) mitgelaufen und grün, u. a.: sämtliche
`Tests\Feature\Api\*`, `Tests\Feature\*ApiTest` (Trainer, Training Log,
Training Session, Vaccination, Training Attachment, ...),
`Tests\Unit\Models\*`, `Tests\Unit\Services\ActivityLogRecorderTest`,
sowie die vorbestehenden `ActivityLog`-Infrastruktur-Tests
(`ActivityLogTest`, `ActivityLogObserverTest`, `ActivityLogPruningTest`,
`AuthActivityLogTest`, `AuthorizationActivityLogTest`). Keiner dieser
Bestandstests wurde durch die Instrumentierung (T01–T08) gebrochen —
Gesamtergebnis: **1156 passed, 3 skipped (vorbestehend), 0 failed**.

## 5. Spec-Delta-Konsistenz

Geprüft:
`openspec/changes/instrument-remaining-activity-log/specs/activity-log-infrastructure/spec.md`
gegen den tatsächlichen Implementierungsstand nach T01–T08.

- Scenario "Die verbleibenden 14 Fachmodelle sind ab diesem Change
  ebenfalls beobachtet" (spec.md Zeile 22-33): deckungsgleich mit
  `backend/config/activitylog.php` — alle 14 genannten Klassennamen
  (`Announcement`, `PricingItem`, `CreditPackage`, `CustomerCredit`,
  `TrainingSession`, `TrainingLog`, `DogAttachment`,
  `TrainingAttachment`, `DogRegistrationRequest`,
  `DogDeletionRequest`, `AnamnesisAnswer`, `AnamnesisQuestion`,
  `AnamnesisResponse`, `AnamnesisTemplate`) sind in `observed_models`
  enthalten, siehe Abschnitt 3. Jedes dieser Models hat ein
  `create`/`update`/`delete`-Testtripel in T03–T07, alle grün.
- Scenario "`Setting` bleibt bewusst unbeobachtet" (spec.md Zeile
  35-46): deckungsgleich mit `SettingNotObservedTest` (T08) und der
  Abwesenheit von `Setting` in `observed_models` (Abschnitt 3).
- Die geerbten Requirements aus `instrument-core-activity-log`
  ("Beobachtetes Model erzeugt beim Anlegen einen Log-Eintrag",
  "Nicht beobachtetes Model erzeugt keinen Log-Eintrag") bleiben durch
  dieses MODIFIED-Delta unverändert gültig und sind durch die
  Bestandstests weiterhin abgedeckt.

**Ergebnis:** Spec-Delta ist konsistent mit der fertigen Implementierung.
Keine Korrektur am Spec-Delta nötig (T09 ändert laut Task-Scope auch
keine Spec-Dateien).

```
openspec validate instrument-remaining-activity-log --strict
→ "Change 'instrument-remaining-activity-log' is valid" (Exit 0)
```

## Annahmen / Abweichungen

- Der in CLAUDE.md Abschnitt 7.1 geforderte lokale MySQL-Matrix-Lauf
  konnte mangels `docker-compose.mysql.yml` nicht durchgeführt werden
  (siehe Abschnitt 2). Das ist eine bereits dokumentierte, vorbestehende
  Infrastruktur-Lücke (Triage
  `20261215-1000-missing-local-mysql-compose.md`), keine durch diesen
  Change verursachte Regression.
- `.gitignore`-Änderung und `.claude/settings.json` im Arbeitsverzeichnis
  (laut `git status` zu Beginn der Session) sind **nicht** Teil dieser
  Task und wurden nicht angefasst oder committet.
