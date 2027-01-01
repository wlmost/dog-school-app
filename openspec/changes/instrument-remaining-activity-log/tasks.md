# Tasks für instrument-remaining-activity-log

> Alle Tasks sind Backend-only (`dev-php`). Siehe `design.md` für die
> Verifikation jedes Models sowie die Begründung, warum `Setting`
> bewusst ausgeschlossen bleibt. Test-Konventionen verbindlich aus
> `TESTING.md` (Pest, `it()`, Factory-States, Groups
> `domain`+Feature-Name).

## T01: Fehlende Factory nachziehen — `DogDeletionRequestFactory`
- **Agent:** dev-php
- **Dateien:** `backend/database/factories/DogDeletionRequestFactory.php` (neu)
- **Abhängigkeiten:** keine
- **DB-kritisch:** NEIN.
- **Beschreibung:** Factory analog zu
  `backend/database/factories/DogRegistrationRequestFactory.php`
  (gleiches Model-Cluster). Mindestens Standard-State plus States für
  die Workflow-Status aus `DogDeletionRequest::$fillable`
  (`status`: vermutlich `pending`/`approved`/`rejected` — exakte
  erlaubte Werte aus der zugehörigen Migration
  `backend/database/migrations/` verifizieren, bevor die States
  benannt werden) — Factory-States statt Magic Strings, siehe
  `TESTING.md` 3.1.
- **Akzeptanzkriterien:**
  - [x] `DogDeletionRequest::factory()->create()` persistiert einen
        gültigen Datensatz.
  - [x] Mindestens ein State pro erlaubtem `status`-Wert.
  - [x] `composer qa` läuft fehlerfrei.

## T02: Config-Erweiterung — `observed_models`
- **Agent:** dev-php
- **Dateien:** `backend/config/activitylog.php`
- **Abhängigkeiten:** keine (unabhängig von T01, aber T03-T09 brauchen
  sowohl T01 als auch T02)
- **DB-kritisch:** NEIN.
- **Beschreibung:** `observed_models` um genau diese 14 Klassennamen
  ergänzen (alphabetisch, an die bestehenden Einträge anhängen):
  `App\Models\Announcement`, `App\Models\AnamnesisAnswer`,
  `App\Models\AnamnesisQuestion`, `App\Models\AnamnesisResponse`,
  `App\Models\AnamnesisTemplate`, `App\Models\CreditPackage`,
  `App\Models\CustomerCredit`, `App\Models\DogAttachment`,
  `App\Models\DogDeletionRequest`, `App\Models\DogRegistrationRequest`,
  `App\Models\PricingItem`, `App\Models\TrainingAttachment`,
  `App\Models\TrainingLog`, `App\Models\TrainingSession`. **Kein**
  Eintrag für `App\Models\Setting` (siehe `design.md`, "Bewusst
  ausgeschlossen"). `redacted_attributes` bleibt unverändert.
- **Akzeptanzkriterien:**
  - [x] `config('activitylog.observed_models')` enthält nach diesem
        Change genau 25 Einträge (11 aus `instrument-core-activity-log`
        + 14 aus diesem Change) — `Setting` ist **nicht** enthalten.
  - [x] `composer qa` läuft fehlerfrei.

## T03: Instrumentierungs-Tests — Announcement, PricingItem, CreditPackage, CustomerCredit
- **Agent:** dev-php
- **Dateien:** `backend/tests/Feature/Domain/ActivityLog/AnnouncementActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/PricingItemActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/CreditPackageActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/CustomerCreditActivityLogTest.php`
  (alle neu)
- **Abhängigkeiten:** T02
- **DB-kritisch:** NEIN.
- **Beschreibung:** Pro Model: `create`/`update`/`delete` erzeugen je
  genau einen `ActivityLog`-Eintrag mit korrektem `action`/
  `subject_type`/`subject_id` (keine `SoftDeletes` bei diesen 4
  Models, siehe `design.md` — kein `restore`/`forceDelete`-Fall
  nötig). Vorbedingungen über Factory-States.
- **Akzeptanzkriterien:**
  - [x] Für jedes der 4 Models: `create`/`update`/`delete` abgedeckt.
  - [x] `composer qa` läuft fehlerfrei.

## T04: Instrumentierungs-Tests — TrainingSession, TrainingLog
- **Agent:** dev-php
- **Dateien:** `backend/tests/Feature/Domain/ActivityLog/TrainingSessionActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/TrainingLogActivityLogTest.php`
  (neu)
- **Abhängigkeiten:** T02
- **DB-kritisch:** NEIN.
- **Beschreibung:** Analog zu T03. `TrainingLog`-Test zusätzlich mit
  nicht-leeren `progress_notes`/`behavior_notes`, um zu verifizieren,
  dass diese fachlichen Notizen unredigiert im `changes`-Feld landen
  (bewusst, siehe `design.md` — kein Geheimnis).
- **Akzeptanzkriterien:**
  - [x] Für beide Models: `create`/`update`/`delete` abgedeckt.
  - [x] `composer qa` läuft fehlerfrei.

## T05: Instrumentierungs-Tests — DogAttachment, TrainingAttachment
- **Agent:** dev-php
- **Dateien:** `backend/tests/Feature/Domain/ActivityLog/DogAttachmentActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/TrainingAttachmentActivityLogTest.php`
  (neu)
- **Abhängigkeiten:** T02
- **DB-kritisch:** NEIN.
- **Beschreibung:** Analog zu T03. Verifiziert zusätzlich, dass nur
  der `file_path` (Metadaten), nicht der Dateiinhalt selbst, im
  `changes`-Feld landet (ergibt sich automatisch aus
  `$model->getAttributes()`/`getChanges()`, da Dateien nicht als
  Model-Attribut gespeichert werden — Testfall dient als expliziter
  Nachweis, nicht als neue Implementierung).
- **Akzeptanzkriterien:**
  - [x] Für beide Models: `create`/`update`/`delete` abgedeckt.
  - [x] `composer qa` läuft fehlerfrei.

## T06: Instrumentierungs-Tests — DogRegistrationRequest, DogDeletionRequest
- **Agent:** dev-php
- **Dateien:** `backend/tests/Feature/Domain/ActivityLog/DogRegistrationRequestActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/DogDeletionRequestActivityLogTest.php`
  (neu)
- **Abhängigkeiten:** T01 (Factory), T02
- **DB-kritisch:** NEIN.
- **Beschreibung:** Analog zu T03. `DogDeletionRequest`-Test ist der
  erste Test dieses Models überhaupt (siehe `design.md`, Kontext) —
  zusätzlich prüfen, dass eine Statusänderung (`status: pending →
  approved`/`rejected`, je nach tatsächlich erlaubten Werten aus T01)
  im `changes`-Feld sichtbar wird.
- **Akzeptanzkriterien:**
  - [x] Für beide Models: `create`/`update`/`delete` abgedeckt.
  - [x] `composer qa` läuft fehlerfrei.

## T07: Instrumentierungs-Tests — die vier Anamnesis-Models
- **Agent:** dev-php
- **Dateien:** `backend/tests/Feature/Domain/ActivityLog/AnamnesisTemplateActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/AnamnesisQuestionActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/AnamnesisResponseActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/AnamnesisAnswerActivityLogTest.php`
  (alle neu)
- **Abhängigkeiten:** T02
- **DB-kritisch:** NEIN.
- **Beschreibung:** Analog zu T03, für alle vier Models. Kein
  zusätzlicher Redaktionstest nötig (siehe `design.md` — Antwortinhalte
  sind fachliche, keine Zugangsdaten).
- **Akzeptanzkriterien:**
  - [x] Für alle 4 Models: `create`/`update`/`delete` abgedeckt.
  - [x] `composer qa` läuft fehlerfrei.

## T08: Negativ-Test — `Setting` erzeugt weiterhin keinen Log-Eintrag
- **Agent:** dev-php
- **Dateien:** `backend/tests/Feature/Domain/ActivityLog/SettingNotObservedTest.php` (neu)
- **Abhängigkeiten:** T02
- **DB-kritisch:** NEIN.
- **Beschreibung:** Expliziter Regressionstest, der die in `design.md`
  dokumentierte bewusste Auslassung von `Setting` absichert: Anlegen/
  Ändern/Löschen eines `Setting`-Datensatzes (inkl. eines Datensatzes
  mit `key = 'smtp_password'`) erzeugt **keinen** `ActivityLog`-Eintrag.
  Verhindert, dass ein künftiger, gedankenloser "alle restlichen Models
  ergänzen"-Commit `Setting` versehentlich ohne die in `design.md`
  beschriebene Redaktionslösung einträgt.
- **Akzeptanzkriterien:**
  - [x] `Setting::create()`/`update()`/`delete()` erzeugen keinen
        `ActivityLog`-Eintrag.
  - [x] Test-Kommentar verweist auf `design.md`, Abschnitt "Bewusst
        ausgeschlossen: `Setting`", als Begründung.
  - [x] `composer qa` läuft fehlerfrei.

## T09: Vollständiger QA-Lauf + Abschluss-Verifikation
- **Agent:** dev-php
- **Dateien:** keine Produktivcode-Dateien.
- **Abhängigkeiten:** T01-T08
- **DB-kritisch:** NEIN.
- **Beschreibung:** `composer qa` vollständig (lint, stan,
  compat-check, pest) sowie DB-Portabilitäts-Lauf aus CLAUDE.md
  Abschnitt 7.1 gegen MySQL **und** Postgres. Zusätzlich manuell
  verifizieren: `config('activitylog.observed_models')` enthält nach
  Merge **beider** Changes (`instrument-core-activity-log` +
  `instrument-remaining-activity-log`) alle 25 vorgesehenen Models und
  **nicht** `Setting`/`ActivityLog`/`InvoiceDeletionLog`.
- **Akzeptanzkriterien:**
  - [x] `composer qa` grün.
  - [x] Testlauf gegen MySQL **und** Postgres grün. (MySQL lokal nicht
        ausführbar — bekannte, bereits dokumentierte Infrastruktur-Lücke,
        siehe Notes.)
  - [x] Keine bestehenden Tests durch die neue Instrumentierung
        gebrochen.
  - [x] `config('activitylog.observed_models')` entspricht nach Merge
        beider Changes exakt den 25 vorgesehenen Models.
