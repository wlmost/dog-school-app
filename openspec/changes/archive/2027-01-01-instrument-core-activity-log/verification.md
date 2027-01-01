# Verification: instrument-core-activity-log

**Gesamtstatus:** ok (eine kleine Datenbasis-Ungenauigkeit in `design.md`, kein Blocker)

`openspec validate instrument-core-activity-log` → **valid** (strukturell ok).

## Bestätigt

- `proposal.md` Z.7-8 / `design.md` Z.6-9: `observed_models` ist aktuell leer →
  bestätigt in `backend/config/activitylog.php:20-22` (Array leer, Kommentar
  "Absichtlich leer in add-activity-log-infrastructure.").
- `design.md` Z.10-13: `AppServiceProvider::boot()` registriert den Observer
  generisch per `foreach (config('activitylog.observed_models', []) as
  $modelClass) { $modelClass::observe(ActivityLogObserver::class); }` →
  bestätigt wortgleich in `backend/app/Providers/AppServiceProvider.php:67-74`.
- `design.md` Z.14-18: `ActivityLogObserver` implementiert alle fünf
  Lifecycle-Methoden (`created`/`updated`/`deleted`/`restored`/`forceDeleted`)
  und delegiert an `ActivityLogRecorder::recordModelChange()` → bestätigt in
  `backend/app/Observers/ActivityLogObserver.php` (komplette Datei gelesen).
- `design.md` Z.25-28: Nur `Dog.php` und `User.php` nutzen `SoftDeletes` →
  bestätigt per `grep -rl "use SoftDeletes" backend/app/Models/` → exakt
  `app/Models/Dog.php`, `app/Models/User.php`, keine weiteren Treffer.
- `design.md` Z.32-44 (`Customer`): `$fillable` enthält
  `bank_account_holder`, `bank_iban`, `bank_bic` → bestätigt in
  `backend/app/Models/Customer.php:50-64` (Zeilenbereich exakt wie
  angegeben; `bank_iban`/`bank_bic` auf Zeile 62-63).
- `design.md` Z.45-48 (`Dog`): `$fillable` enthält `veterinarian`,
  `special_needs`, `notes`, keine Zugangsdaten → bestätigt in
  `backend/app/Models/Dog.php:57-75`.
- `design.md` Z.49-52 (`Course`, `CourseRun`, `Booking`): reine
  Termin-/Buchungsdaten → bestätigt in `backend/app/Models/Course.php:48-62`,
  `backend/app/Models/CourseRun.php:40-45`, `backend/app/Models/Booking.php:43-53`
  (alle Zeilenbereiche exakt).
- `design.md` Z.53-55 (`Invoice`): keine Zahlungsdaten direkt auf dem Model →
  bestätigt in `backend/app/Models/Invoice.php:57-68`.
- `design.md` Z.56-61 (`InvoiceItem`): reine Positionsdaten
  (`description`, `quantity`, `unit_price`, `tax_rate`, `amount`) →
  bestätigt in `backend/app/Models/InvoiceItem.php:37-44`.
- `design.md` Z.62-70 (`Payment`): `$fillable` = `invoice_id`,
  `payment_date`, `amount`, `payment_method`, `transaction_id`, `status`,
  `notes` → bestätigt exakt in `backend/app/Models/Payment.php:38-46`.
  Migration `backend/database/migrations/2025_12_22_185135_create_payments_table.php`
  existiert und enthält keine Kartendaten-/CVV-Spalte, `transaction_id` ist
  `nullable string` → bestätigt. `payment_method` ist ein Enum
  (`cash`, `bank_transfer`, `paypal`, `stripe`, `credit_card`), `status`
  ein Enum (`pending`, `completed`, `failed`, `refunded`) — keine
  Geheimnis-Spalten. Die Behauptung "keine zusätzliche Redaktion nötig"
  ist damit plausibel belegt.
- `design.md` Z.71-73 (`InvoiceDunning`): reine Mahnwesen-Daten → bestätigt
  in `backend/app/Models/InvoiceDunning.php:39-45`.
- `design.md` Z.74-88 (`User`): `$fillable` Z.49+, `$hidden`
  (`password`, `remember_token`) Z.70-73, `casts()` mit
  `'password' => 'hashed'` Z.84 → alle drei Zeilenangaben bestätigt exakt
  in `backend/app/Models/User.php`. `role` ist nicht in `$hidden` und nicht
  in `redacted_attributes` → bestätigt (siehe `config/activitylog.php:37`,
  aktuell nur `['password', 'remember_token']`).
- `design.md` Z.89-91 (`Vaccination`): `$fillable` =
  `vaccination_type`, `vaccination_date`, `next_due_date`, `veterinarian`,
  `document_path` → bestätigt exakt in `backend/app/Models/Vaccination.php:37-44`.
- `design.md` Z.95-105 (`InvoiceItem` nicht im Rollout-Plan genannt): bestätigt
  — `openspec/changes/archive/2026-12-31-add-activity-log-infrastructure/rollout-plan.md`
  nennt unter "Vorschlag Domänen-Reihenfolge" exakt `Customer`, `Dog`,
  `Course`, `CourseRun`, `Booking`, `Invoice`, `Payment`, `InvoiceDunning`,
  `User`, `Vaccination` (10 Models) — `InvoiceItem` fehlt dort tatsächlich.
- `design.md` Z.137-148 (D1, Redaktions-Mechanismus rein namensbasiert,
  `array_key_exists($redactedKey, $attributes)`): bestätigt wortgleich in
  `backend/app/Services/ActivityLogRecorder.php`, private Methode `redact()`.
  "Kein anderes der 25 Kandidaten-Models verwendet diese Spaltennamen" →
  bestätigt per `grep -rn "bank_iban\|bank_bic" backend/app/Models/` → einzige
  Treffer in `Customer.php` (Zeilen 31-32 Docblock, 62-63 `$fillable`).
- `tasks.md` T01-T07: alle als `dev-php` markiert, keine Frontend-Dateien
  referenziert → bestätigt per `grep -n "frontend\|\.vue\|\.ts\b"
  tasks.md` → keine Treffer.
- `composer qa` existiert als Script → bestätigt in `backend/composer.json:70`
  (Zeile `"qa": [...]`, referenziert `lint`, `stan`, `compat-check`, `test`,
  alle ebenfalls vorhanden).
- Alle 11 Model-Klassen liegen im Namespace `App\Models` → bestätigt per
  Stichprobe `grep -m1 "^namespace" app/Models/<Model>.php` für alle 11
  Models dieses Changes.

## Widerlegt

(keine harte Widerlegung; siehe "Nicht auffindbar" für eine Ungenauigkeit)

## Nicht auffindbar

- `design.md` Z.19 ("`backend/app/Models/` enthält 27 Dateien"): tatsächlich
  **28** Dateien (`ls backend/app/Models | wc -l` → 28). Die 11 Models dieses
  Changes sowie die Ausschlüsse `ActivityLog.php`/`InvoiceDeletionLog.php`
  existieren wie behauptet, aber die im Change `instrument-remaining-activity-log`
  dokumentierte Gegenrechnung ("25 + 2 = 27") geht nicht auf — korrekt wäre
  25 instrumentierte Models (11 + 14) + 3 ausgeschlossene Models
  (`ActivityLog`, `InvoiceDeletionLog`, `Setting`) = 28. Betrifft die
  Modellzahl-Buchhaltung in beiden `design.md`-Dateien, nicht die
  Korrektheit der konkreten 11/14-Modell-Listen selbst (die wurden einzeln
  verifiziert und sind korrekt).

## Neue Elemente (Plausibilität)

- `tasks.md` T02-T06: legen 9 neue Testdateien unter
  `backend/tests/Feature/Domain/ActivityLog/` an → Verzeichnis existiert
  aktuell nicht, aber das Muster `tests/Feature/Domain/<Capability>/` ist im
  Projekt bereits etabliert (`backend/tests/Feature/Domain/Invoice/`,
  `backend/tests/Feature/Domain/Payment/` existieren). Kein Namenskonflikt
  mit bestehenden Tests (`tests/Unit/Models/ActivityLogTest.php`,
  `tests/Feature/Api/AuthActivityLogTest.php`,
  `tests/Feature/Api/AuthorizationActivityLogTest.php` liegen an anderer
  Stelle und haben andere Namen). Plausibel.

## Empfehlung

Die Spec ist inhaltlich verlässlich — alle konkreten Code-Behauptungen
(Model-Felder, Zeilenangaben, Mechanismus-Verhalten, fehlende
Redaktionslücken) wurden gegen den tatsächlichen Code verifiziert und
treffen zu. Einzige Ungenauigkeit ist die Modellanzahl "27" in `design.md`
(tatsächlich 28 Dateien in `backend/app/Models/`), die sich aber nicht auf
die konkrete 11er-Liste dieses Changes auswirkt. Empfehlung: vor User-Gate 1
entweder den Architekten die Zahl "27" auf "28" korrigieren lassen (rein
kosmetisch) oder den User explizit darauf hinweisen, dass die Modellzahl in
der Doku ungenau, die eigentliche Model-Liste aber korrekt ist. Kein
Blocker für die Freigabe.
