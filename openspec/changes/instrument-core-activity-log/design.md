## Context

Bestandscode-Referenzen (verifiziert auf `main`, 2027-01-01, nach
Merge/Deploy von `add-activity-log-infrastructure`):

- `backend/config/activitylog.php:21-23`: `observed_models` ist
  aktuell ein leeres Array mit Kommentar "Change 2
  (`instrument-domain-activity-log`) ergänzt hier einen Klassennamen
  pro zu beobachtendem Model — kein zusätzlicher Code nötig."
- `backend/app/Providers/AppServiceProvider.php:67-74`: registriert
  bereits generisch `foreach (config('activitylog.observed_models', [])
  as $modelClass) { $modelClass::observe(ActivityLogObserver::class); }`
  — keine Änderung in diesem Change nötig.
- `backend/app/Observers/ActivityLogObserver.php`: implementiert
  bereits alle fünf Eloquent-Lifecycle-Methoden
  (`created`/`updated`/`deleted`/`restored`/`forceDeleted`), delegiert
  an `App\Services\ActivityLogRecorder::recordModelChange()`. Kein
  Code-Änderungsbedarf für dieses Change.
- `backend/app/Models/` enthält 27 Dateien (`ls backend/app/Models |
  wc -l`). `ActivityLog.php` selbst wird nicht beobachtet (würde ein
  Audit-Log für das Audit-Log erzeugen), `InvoiceDeletionLog.php` ist
  laut `rollout-plan.md` explizit ausgeschlossen (eigenes,
  zweckgebundenes Audit-Log aus `add-invoice-cleanup-audit-log`).
  Verbleiben 25 Kandidaten-Models.
- **Nur zwei Models nutzen `SoftDeletes`**: `Dog.php`, `User.php`
  (`grep -rl "use SoftDeletes" backend/app/Models/` — unverändert seit
  `add-activity-log-infrastructure/design.md`). Nur diese zwei feuern
  `restored()`/`forceDeleted()`.

### Verifikation der 11 Models dieses Changes gegen den tatsächlichen Code

- **`Customer`** (`backend/app/Models/Customer.php:50-64`):
  `$fillable` enthält `bank_account_holder`, `bank_iban`, `bank_bic`
  (SEPA-Lastschrift-Daten, eingeführt mit
  `add-invoice-bank-details`). Der bestehende Redaktions-Mechanismus
  (`ActivityLogRecorder::redact()`, rein namensbasiert über
  `config('activitylog.redacted_attributes')`) deckt das **nicht**
  automatisch ab — nur `password`/`remember_token` sind aktuell
  gelistet. **Entscheidung D1 (unten)**: `bank_iban`/`bank_bic` werden
  der Config-Liste hinzugefügt. `bank_account_holder` bleibt bewusst
  **un**redigiert (ein Name, keine Kontonummer — vergleichbar mit
  anderen bereits sichtbaren Namensfeldern im System, kein
  zusätzliches Schutzbedürfnis gegenüber z. B. `first_name`/`last_name`
  bei `User`).
- **`Dog`** (`backend/app/Models/Dog.php:57-75`): keine sensiblen
  Felder über medizinische/Bestandsdaten hinaus (`veterinarian`,
  `special_needs`, `notes` — fachliche Daten, kein Geheimnis im Sinne
  von Zugangsdaten). Keine zusätzliche Redaktion nötig.
- **`Course`**, **`CourseRun`**, **`Booking`**: reine Termin-/Buchungsdaten
  (`backend/app/Models/Course.php:48-62`,
  `backend/app/Models/CourseRun.php:40-45`,
  `backend/app/Models/Booking.php:43-53`), keine sensiblen Felder.
- **`Invoice`** (`backend/app/Models/Invoice.php:57-68`): keine
  Zahlungsdaten direkt auf dem Model (die liegen bei `Payment`),
  `notes` ist Freitext ohne erkennbares Geheimnis-Muster.
- **`InvoiceItem`** (`backend/app/Models/InvoiceItem.php:37-44`): reine
  Rechnungspositionsdaten (`description`, `quantity`, `unit_price`,
  `tax_rate`, `amount`). **Nicht im Rollout-Plan genannt** (siehe
  Abschnitt "Abweichung vom Rollout-Plan" unten) — aufgenommen, weil es
  inhaltlich zu `Invoice` gehört und Preis-/Mengen-Manipulation an
  einzelnen Positionen sonst ein blinder Fleck bliebe.
- **`Payment`** (`backend/app/Models/Payment.php:38-46`,
  Migration `backend/database/migrations/2025_12_22_185135_create_payments_table.php`):
  `$fillable` = `invoice_id`, `payment_date`, `amount`,
  `payment_method`, `transaction_id`, `status`, `notes`.
  `transaction_id` ist eine Gateway-Referenznummer (z. B. von
  Stripe/PayPal), **keine** Kartennummer, kein Geheimnis/Token mit
  Zugriffsrechten — die Migration enthält keine Spalte für
  Kartendaten, CVV o. ä. **Keine zusätzliche Redaktion nötig**, reine
  Instrumentierung.
- **`InvoiceDunning`** (`backend/app/Models/InvoiceDunning.php:39-45`):
  reine Mahnwesen-Daten (`level`, `dunning_date`, `fee_amount`,
  `fee_invoice_id`), keine sensiblen Felder.
- **`User`** (`backend/app/Models/User.php:49-73`): `$fillable`
  enthält `password`, aber `$hidden` (`password`, `remember_token`,
  Zeile 70-73) betrifft nur die API-Serialisierung, **nicht** den
  `ActivityLogObserver` (der liest `getAttributes()`/`getChanges()`
  direkt, umgeht `$hidden`). **Bereits durch die bestehende
  `redacted_attributes`-Liste abgedeckt** (`password`,
  `remember_token` stehen dort seit Change 1). Zusätzlich: `casts()`
  setzt `'password' => 'hashed'` (Zeile 84) — der in `getAttributes()`
  gespeicherte Rohwert ist also ohnehin bereits der Hash, nicht das
  Klartext-Passwort, und wird trotzdem redigiert (Verteidigung in der
  Tiefe). Die sicherheitsrelevante `role`-Spalte ist **nicht** in
  `redacted_attributes` und bleibt damit im `changes`-Feld sichtbar —
  das ist laut Auftrag explizit gewünscht ("Rollenänderungen!" im
  Rollout-Plan, Tier 2). Dedizierter Test verifiziert das
  (`tasks.md` T05).
- **`Vaccination`** (`backend/app/Models/Vaccination.php:37-44`): keine
  sensiblen Felder (`vaccination_type`, `vaccination_date`,
  `next_due_date`, `veterinarian`, `document_path`).

### Abweichung vom Rollout-Plan

`rollout-plan.md` (Abschnitt "Vorschlag Domänen-Reihenfolge") nennt für
Tier 1/2 genau `Customer`, `Dog`, `Course`, `CourseRun`, `Booking`,
`Invoice`, `Payment`, `InvoiceDunning`, `User`, `Vaccination` — 10
Models. `InvoiceItem.php` existiert im Code
(`backend/app/Models/InvoiceItem.php`), wurde aber im Rollout-Plan
nicht erwähnt (vermutlich übersehen, da es kein eigenständiges
Fach-Substantiv in der User-Anforderung war). Es wird in diesem Change
ergänzt, weil es fachlich untrennbar zu `Invoice` gehört und sonst eine
Lücke entstünde (z. B. nachträgliches Ändern eines Rechnungspostens
ohne Änderung des `Invoice`-Headers selbst würde sonst unprotokolliert
bleiben).

## Goals / Non-Goals

**Goals:**
- Die im Auftrag explizit genannten Kernbeispiele (Customer, Dog,
  Course, CourseRun, Booking, Invoice) sowie die direkt angrenzenden,
  sicherheitsrelevanten Models (Payment, InvoiceDunning, User,
  Vaccination) und das fachlich dazugehörige `InvoiceItem` werden ab
  sofort lückenlos protokolliert.
- Keine neue Code-Komplexität im Observer-/Recorder-Mechanismus selbst
  — reine Konfigurationserweiterung (DRY/YAGNI gegenüber Change 1).
- Sensible, bisher nicht abgedeckte Felder (`bank_iban`, `bank_bic`)
  werden identifiziert und der bestehenden Redaktions-Config
  hinzugefügt, **bevor** das jeweilige Model beobachtet wird — nicht
  nachträglich als Sicherheitslücke entdeckt.

**Non-Goals:**
- Dieser Change instrumentiert **nicht** die restlichen 14 Models
  (Announcement, PricingItem, CreditPackage, CustomerCredit,
  TrainingSession, TrainingLog, DogAttachment, TrainingAttachment,
  DogRegistrationRequest, DogDeletionRequest, die vier
  Anamnesis-Models) — das ist `instrument-remaining-activity-log`.
- Dieser Change instrumentiert **nicht** `Setting` — siehe
  `instrument-remaining-activity-log/design.md`, Abschnitt "Bewusst
  ausgeschlossen: `Setting`" für die Begründung (strukturelle
  Redaktions-Lücke bei generischen Key/Value-Models).
- Kein neuer Lese-Endpunkt/keine UI (weiterhin Change 3,
  `add-admin-activity-log-page`).

## Decisions

### D1: `redacted_attributes` um `bank_iban`/`bank_bic` erweitern — reine Config-Erweiterung

Da `ActivityLogRecorder::redact()` (`backend/app/Services/ActivityLogRecorder.php`,
private Methode `redact()`) ausschließlich über Attribut-**Namen**
matcht (`array_key_exists($redactedKey, $attributes)`), unabhängig vom
Model, lässt sich die Lücke bei `Customer::bank_iban`/`bank_bic` ohne
jede Code-Änderung schließen — einfach zwei weitere Strings in
`config('activitylog.redacted_attributes')`. Kein anderes der 25
Kandidaten-Models verwendet diese Spaltennamen (verifiziert per
`grep -rn "bank_iban\|bank_bic" backend/app/Models/` → nur
`Customer.php`), die Erweiterung hat also **keine** Nebenwirkung auf
andere Models.

**Alternative geprüft:** Model-spezifische Redaktionslisten (z. B.
`config('activitylog.redacted_attributes_per_model')`) — abgelehnt als
verfrühte Abstraktion (YAGNI). Die aktuelle flache Liste reicht aus,
solange keine zwei Models denselben Spaltennamen mit unterschiedlicher
Sensibilitäts-Einstufung verwenden. Sollte das in einem späteren
Change (z. B. bei `Setting`, siehe Schwester-Change) nötig werden, ist
das ein bewusster, dort begründeter Mechanismus-Ausbau — hier nicht
vorgezogen.

### D2: `InvoiceItem` wird mitinstrumentiert, obwohl nicht im Rollout-Plan genannt

Siehe Kontext-Abschnitt "Abweichung vom Rollout-Plan" oben. Risiko:
gering — `InvoiceItem` wird typischerweise transaktional zusammen mit
`Invoice` angelegt/geändert, erzeugt also zusätzliche, aber erwartbare
`ActivityLog`-Zeilen (ein Eintrag pro Position statt nur einer pro
Rechnung). Das ist gewünscht, nicht Rauschen: eine nachträgliche
Preis-Manipulation an einer einzelnen Position (ohne Änderung am
`Invoice`-Header) muss sichtbar sein.

### D3: Kein Umbau des Observer-Mechanismus für "welche Felder sollen sichtbar bleiben"

`ActivityLogObserver::created()` protokolliert weiterhin **alle**
Attribute (minus redigierte) — keine Model-spezifische Attribut-Allowlist
wird in diesem Change eingeführt (das wäre, wie in
`add-activity-log-infrastructure/design.md` unter "Risiken/Trade-offs"
vorgezeichnet, ein separater Mechanismus-Ausbau, hier nicht nötig, da
für alle 11 Models dieses Changes außer `Customer` keine zusätzliche
Redaktion erforderlich ist und `Customer` mit der einfachen
Attributnamen-Erweiterung auskommt).

## Risks / Trade-offs

- **Datenvolumen:** `created`-Events auf breiten Models (`Customer`
  hat z. B. 14 `$fillable`-Felder) erzeugen entsprechend breite
  `changes`-JSON-Werte. Bereits in `add-activity-log-infrastructure/design.md`
  als akzeptiertes Risiko für die in Change 2 priorisierten Models
  dokumentiert — kein neuer Befund, hier nur referenziert.
- **`bank_account_holder` bleibt unredigiert** (siehe Kontext zu
  `Customer` oben) — bewusste Entscheidung (Name, kein
  Kontozugriffs-Geheimnis), aber dem User beim Abnahme-Gate explizit
  zu spiegeln, falls er das abweichend einschätzt.
- **`InvoiceItem`-Instrumentierung weicht vom dokumentierten
  Rollout-Plan ab** (Entscheidung D2) — transparent dokumentiert, kein
  stillschweigender Scope-Creep, aber dem User beim Gate 1 explizit
  zu nennen.
