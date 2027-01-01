## Why

`add-activity-log-infrastructure` (archiviert unter
`openspec/changes/archive/2026-12-31-add-activity-log-infrastructure/`)
liefert den generischen Mechanismus (config-gesteuerter Observer,
`ActivityLogRecorder`, Auth-/403-Hooks, Retention), aber
`config('activitylog.observed_models')` ist absichtlich leer
(`backend/config/activitylog.php:21-23`). Für "Kunde anlegen", "Hund
anlegen", "Rechnung geändert" usw. entsteht dadurch bis heute **kein**
Protokoll-Eintrag — der fachliche Nutzen des Gesamt-Rollouts
(`openspec/changes/archive/2026-12-31-add-activity-log-infrastructure/rollout-plan.md`)
fehlt noch vollständig.

Dieser Change ist Teil 1 von 2 der Domänen-Instrumentierung (Change 2
im Rollout-Plan). Er deckt genau die Models ab, die der User in der
ursprünglichen Anforderung explizit nannte (Customer, Dog, Course,
CourseRun, Booking, Invoice) sowie die direkt angrenzenden Models mit
hohem Missbrauchspotenzial (Payment, InvoiceDunning, User,
Vaccination) plus `InvoiceItem`, das im Rollout-Plan übersehen wurde
(siehe `design.md`, Abschnitt "Abweichung vom Rollout-Plan"). Der
restliche, niedriger priorisierte Model-Bestand ist Gegenstand des
Schwester-Changes `instrument-remaining-activity-log`.

## What Changes

- `backend/config/activitylog.php`: `observed_models` wird um 11
  Klassennamen ergänzt (`Customer`, `Dog`, `Course`, `CourseRun`,
  `Booking`, `Invoice`, `InvoiceItem`, `Payment`, `InvoiceDunning`,
  `User`, `Vaccination`). `redacted_attributes` wird um `bank_iban` und
  `bank_bic` ergänzt (siehe `design.md`, Entscheidung D1 — Fund:
  `Customer::$fillable` enthält SEPA-Bankdaten, die über den
  bestehenden, rein namensbasierten Redaktions-Mechanismus abgedeckt
  werden können, ohne den Mechanismus selbst zu ändern).
- Kein neuer Code in `app/Observers/`, `app/Services/` oder
  `app/Providers/` — der Registrierungs-Mechanismus aus Change 1
  (`AppServiceProvider::boot()`, `backend/app/Providers/AppServiceProvider.php:67-74`)
  braucht keine Anpassung; er iteriert bereits generisch über die
  Config-Liste.
- Je Model ein neuer Testfall (Feature-Test), der nachweist, dass
  `create`/`update`/`delete` (und für `Dog`/`User` zusätzlich
  `restore`/`forceDelete`, da einzige `SoftDeletes`-Models laut
  `grep -rl "use SoftDeletes" backend/app/Models/`) je einen
  `ActivityLog`-Eintrag mit korrektem `action`/`subject_type`/
  `subject_id` erzeugen.
- Ein dedizierter Testfall für `User`: eine Rollenänderung
  (`role: customer → trainer`) erscheint im `changes`-Feld des
  `ActivityLog`-Eintrags unredigiert (sicherheitsrelevant nachvollziehbar),
  während `password`/`remember_token` weiterhin redigiert bleiben.
- Ein dedizierter Testfall für `Customer`: eine Änderung von
  `bank_iban`/`bank_bic` erscheint im `changes`-Feld als
  `'[REDACTED]'`, nicht als tatsächlicher Wert.

## Capabilities

### New Capabilities
(keine)

### Modified Capabilities
- `activity-log-infrastructure`: Die Requirements "Beobachtete
  Model-Schreibaktionen werden protokolliert" und "Sensible Attribute
  werden vor dem Speichern redigiert" werden um konkrete Szenarien für
  die jetzt tatsächlich beobachteten Models erweitert; das bisherige
  Szenario "`observed_models` ist in diesem Change leer" entfällt (die
  Liste ist ab diesem Change nicht mehr leer, aber auch noch nicht
  vollständig — siehe `instrument-remaining-activity-log` für den Rest).

## Impact

- **Geänderte Dateien:** `backend/config/activitylog.php`.
- **Neue Dateien:** 11 neue Feature-Test-Dateien unter
  `backend/tests/Feature/Domain/ActivityLog/` (siehe `tasks.md`).
- **Keine neue Migration, keine DB-Schema-Änderung** — rein
  konfigurativ, siehe `design.md` für die Verifikation, dass keine
  der betroffenen Model-Klassen Besonderheiten braucht, die über reine
  Config-Ergänzung + die zwei neuen `redacted_attributes`-Einträge
  hinausgehen.
- **Risiko:** gering. Additive Config-Änderung auf einem bereits
  produktiv laufenden, getesteten Mechanismus (Change 1 ist auf
  Produktion deployed). Das größte Einzelrisiko ist Datenvolumen durch
  breite `created`-Events (siehe `design.md`, Abschnitt "Risiken") —
  kein Blocker für diesen Change, aber zu beobachten.
