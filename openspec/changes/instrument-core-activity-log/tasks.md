# Tasks für instrument-core-activity-log

> Alle Tasks sind Backend-only (`dev-php`). Siehe `design.md` für die
> Verifikation jedes einzelnen Models gegen den tatsächlichen Code.
> Test-Konventionen verbindlich aus `TESTING.md` (Pest, `it()`,
> Factory-States, Groups `domain`+Feature-Name, da reine
> DB-Geschäftslogik ohne HTTP-Endpunkt getestet wird).

## T01: Config-Erweiterung — `observed_models` + `redacted_attributes`
- **Agent:** dev-php
- **Dateien:** `backend/config/activitylog.php`
- **Abhängigkeiten:** keine
- **DB-kritisch:** NEIN (reine Config, keine Migration).
- **Beschreibung:**
  1. `observed_models` um genau diese 11 Klassennamen ergänzen (eine
     Zeile pro Model, alphabetisch): `App\Models\Booking`,
     `App\Models\Course`, `App\Models\CourseRun`, `App\Models\Customer`,
     `App\Models\Dog`, `App\Models\Invoice`, `App\Models\InvoiceDunning`,
     `App\Models\InvoiceItem`, `App\Models\Payment`, `App\Models\User`,
     `App\Models\Vaccination`.
  2. `redacted_attributes` um `'bank_iban'`, `'bank_bic'` ergänzen
     (siehe `design.md` Entscheidung D1). `'password'`,
     `'remember_token'` bleiben unverändert erhalten.
  3. Den Kommentarblock über `observed_models` aktualisieren: der
     Hinweis "Intentionally empty..." ist jetzt falsch und muss auf den
     tatsächlichen Stand (11 Models beobachtet, Rest folgt in
     `instrument-remaining-activity-log`) korrigiert werden.
- **Akzeptanzkriterien:**
  - [x] `config('activitylog.observed_models')` enthält genau die 11
        genannten Klassennamen, keine weiteren.
  - [x] `config('activitylog.redacted_attributes')` enthält
        `password`, `remember_token`, `bank_iban`, `bank_bic`.
  - [x] `composer qa` läuft fehlerfrei.

## T02: Instrumentierungs-Tests für Customer, Dog, Course, CourseRun, Booking
- **Agent:** dev-php
- **Dateien:** `backend/tests/Feature/Domain/ActivityLog/CustomerActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/DogActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/CourseActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/CourseRunActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/BookingActivityLogTest.php`
  (alle neu)
- **Abhängigkeiten:** T01
- **DB-kritisch:** NEIN.
- **Beschreibung:** Pro Model ein Testfall-Set (`uses()->group('domain',
  '<model>')`, `RefreshDatabase`):
  1. `create` erzeugt genau einen `ActivityLog`-Eintrag mit
     `action = created`, `outcome = success`, korrektem `subject_type`
     (`Model::class`) und `subject_id`.
  2. `update` erzeugt genau einen Eintrag mit `action = updated`, und
     `changes` enthält nur die tatsächlich geänderten Spalten
     (`$model->getChanges()`-Semantik).
  3. `delete` erzeugt genau einen Eintrag mit `action = deleted`.
  4. Für `Dog` zusätzlich: `restore()` (nach Soft-Delete) und
     `forceDelete()` erzeugen je einen Eintrag mit `action = restored`
     bzw. `force_deleted` (einziges `SoftDeletes`-Model dieser Gruppe,
     siehe `design.md`).
  5. Jeweils benötigte Vorbedingungen über Factory-States aufbauen
     (z. B. `User::factory()->customer()->create()` →
     `Customer::factory()->create(['user_id' => $user->id])`), keine
     Magic Strings (`TESTING.md` Abschnitt 3.1).
- **Akzeptanzkriterien:**
  - [x] Für jedes der 5 Models: `create`/`update`/`delete` erzeugen je
        genau einen korrekten `ActivityLog`-Eintrag.
  - [x] `Dog`: `restore`/`forceDelete` zusätzlich abgedeckt.
  - [x] Kein Test nutzt Magic-String-Rollen; alle nutzen
        Factory-States.
  - [x] `composer qa` läuft fehlerfrei.

## T03: Instrumentierungs-Tests für Invoice, InvoiceItem
- **Agent:** dev-php
- **Dateien:** `backend/tests/Feature/Domain/ActivityLog/InvoiceActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/InvoiceItemActivityLogTest.php`
  (neu)
- **Abhängigkeiten:** T01
- **DB-kritisch:** NEIN.
- **Beschreibung:** Analog zu T02 (`create`/`update`/`delete`, keine
  `SoftDeletes` bei `Invoice`/`InvoiceItem`, daher keine
  `restore`/`forceDelete`-Fälle). Zusätzlich ein Testfall, der eine
  `InvoiceItem`-Preisänderung (`unit_price`) isoliert vom
  zugehörigen `Invoice`-Header erzeugt und verifiziert, dass dafür ein
  eigener `ActivityLog`-Eintrag mit `subject_type = App\Models\InvoiceItem`
  entsteht (Nachweis für `design.md` Entscheidung D2 — kein blinder
  Fleck bei reinen Positions-Änderungen).
- **Akzeptanzkriterien:**
  - [x] `Invoice`: `create`/`update`/`delete` erzeugen je genau einen
        Eintrag.
  - [x] `InvoiceItem`: `create`/`update`/`delete` erzeugen je genau
        einen eigenen Eintrag, unabhängig vom `Invoice`-Header.
  - [x] `composer qa` läuft fehlerfrei.

## T04: Instrumentierungs-Tests für Payment, InvoiceDunning, Vaccination
- **Agent:** dev-php
- **Dateien:** `backend/tests/Feature/Domain/ActivityLog/PaymentActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/InvoiceDunningActivityLogTest.php`,
  `backend/tests/Feature/Domain/ActivityLog/VaccinationActivityLogTest.php`
  (neu)
- **Abhängigkeiten:** T01
- **DB-kritisch:** NEIN.
- **Beschreibung:** Analog zu T02. Zusätzlich für `Payment`: ein
  expliziter Testfall, der nachweist, dass `transaction_id` **nicht**
  redigiert wird (bewusst, siehe `design.md` Kontext zu `Payment` —
  keine Kartendaten, kein Geheimnis) — Regressionsschutz gegen eine
  künftige versehentliche Über-Redaktion, die die Nützlichkeit des
  Protokolls für Zahlungs-Nachverfolgung zunichtemachen würde.
- **Akzeptanzkriterien:**
  - [x] Für jedes der 3 Models: `create`/`update`/`delete` erzeugen je
        genau einen korrekten Eintrag.
  - [x] `Payment`: `transaction_id` erscheint im `changes`-Feld im
        Klartext (nicht redigiert).
  - [x] `composer qa` läuft fehlerfrei.

## T05: Instrumentierungs-Tests für User inkl. Rollenänderung + Redaktions-Nachweis
- **Agent:** dev-php
- **Dateien:** `backend/tests/Feature/Domain/ActivityLog/UserActivityLogTest.php` (neu)
- **Abhängigkeiten:** T01
- **DB-kritisch:** NEIN.
- **Beschreibung:**
  1. `create`/`update`/`delete` analog zu T02.
  2. `restore()`/`forceDelete()` (zweites `SoftDeletes`-Model,
     zusammen mit `Dog` aus T02).
  3. **Sicherheitsrelevanter Testfall:** Eine Rollenänderung
     (`role: 'customer' → 'trainer'`, über Factory-States nach
     `TESTING.md` 3.1, z. B. `$user->update(['role' =>
     \App\Models\User::factory()->trainer()->make()->role])` oder
     direktes, explizites `role`-Update — **kein** Magic-String-Workaround
     nötig, da es hier gerade um den Nachweis der `role`-Spalten-Sichtbarkeit
     geht) erscheint im `changes`-Feld des entstehenden `ActivityLog`-Eintrags
     **unredigiert** mit dem neuen Wert.
  4. **Redaktions-Nachweis:** Ein `password`-Update auf einem
     bestehenden `User` erzeugt einen `ActivityLog`-Eintrag, dessen
     `changes['password']` gleich `'[REDACTED]'` ist — **nicht** der
     gehashte Wert.
- **Akzeptanzkriterien:**
  - [x] `create`/`update`/`delete`/`restore`/`forceDelete` erzeugen je
        genau einen korrekten Eintrag.
  - [x] Rollenänderung ist im `changes`-Feld unredigiert sichtbar.
  - [x] Passwort-Änderung ist im `changes`-Feld redigiert
        (`'[REDACTED]'`).
  - [x] `composer qa` läuft fehlerfrei.

## T06: Redaktions-Nachweis für Customer (`bank_iban`/`bank_bic`)
- **Agent:** dev-php
- **Dateien:** `backend/tests/Feature/Domain/ActivityLog/CustomerActivityLogTest.php`
  (Erweiterung der in T02 angelegten Datei)
- **Abhängigkeiten:** T02, T01
- **DB-kritisch:** NEIN.
- **Beschreibung:** Ein Testfall, der eine `Customer`-Änderung mit
  `bank_iban`/`bank_bic` im Payload auslöst und verifiziert, dass beide
  Schlüssel im gespeicherten `changes`-Feld als `'[REDACTED]'`
  erscheinen, während `bank_account_holder` (bewusst unredigiert,
  siehe `design.md`) im Klartext sichtbar bleibt.
- **Akzeptanzkriterien:**
  - [x] `bank_iban`/`bank_bic` erscheinen redigiert.
  - [x] `bank_account_holder` erscheint unredigiert (Regressionsschutz
        gegen versehentliche Über-Redaktion).
  - [x] `composer qa` läuft fehlerfrei.

## T07: Spec-Delta-Konsistenz + vollständiger QA-Lauf
- **Agent:** dev-php
- **Dateien:** keine Produktivcode-Dateien — Task dient der
  Abschluss-Verifikation vor Review/Test-Übergabe.
- **Abhängigkeiten:** T01-T06
- **DB-kritisch:** NEIN.
- **Beschreibung:** `composer qa` vollständig laufen lassen (lint,
  stan, compat-check, pest) sowie den DB-Portabilitäts-Lauf aus
  CLAUDE.md Abschnitt 7.1 ("Vor User-Gate 2") — auch wenn dieser
  Change keine Migration enthält, laufen die neuen Feature-Tests auf
  beiden DB-Treibern, weil sie Fremdschlüssel/Soft-Deletes auf
  Bestandstabellen anfassen.
- **Akzeptanzkriterien:**
  - [x] `composer qa` grün.
  - [x] Testlauf gegen MySQL **und** Postgres grün (Docker-Matrix) —
        siehe `task-T07.notes.md` zur dokumentierten Einschränkung:
        `docker-compose.mysql.yml` existiert lokal nicht (offene Triage
        `20261215-1000-missing-local-mysql-compose.md`), MySQL-Abdeckung
        läuft stattdessen über die bestehende GitHub-Actions-Matrix.
  - [x] Keine bestehenden Tests (insbesondere `AuthenticationTest.php`,
        `AuthorizationTest.php`, Invoice-/Payment-bezogene Feature-Tests)
        durch die neue Instrumentierung gebrochen.
