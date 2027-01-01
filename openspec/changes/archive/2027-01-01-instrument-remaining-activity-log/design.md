## Context

Bestandscode-Referenzen (verifiziert auf `main`, 2027-01-01):

- `backend/app/Models/` enthält 28 Dateien (`ls backend/app/Models | wc -l`).
  Nach Abzug von `ActivityLog.php` (nicht sich selbst beobachten),
  `InvoiceDeletionLog.php` (eigenes Audit-Log, siehe `rollout-plan.md`)
  und `Setting.php` (bewusst ausgeschlossen, siehe unten) — macht 25
  beobachtete Models (11 aus `instrument-core-activity-log` + 14 aus
  diesem Change) + 3 bewusst ausgeschlossene = 28. ✓ Rechnung geht auf.
- **Keines der 14 Models nutzt `SoftDeletes`**
  (`grep -rl "use SoftDeletes" backend/app/Models/` liefert weiterhin
  nur `Dog.php`, `User.php`, beide bereits im Schwester-Change
  abgedeckt) — keines der Tests dieses Changes braucht
  `restore`/`forceDelete`-Fälle.
- **Fehlende Factory entdeckt:** `backend/app/Models/DogDeletionRequest.php:7,34`
  bindet `HasFactory` ein, aber
  `backend/database/factories/DogDeletionRequestFactory.php` existiert
  nicht (`ls backend/database/factories/ | grep -i DogDeletion` → kein
  Treffer). Ohne diese Factory würde `DogDeletionRequest::factory()`
  mit einem `Class "Database\Factories\DogDeletionRequestFactory" not
  found`-Fehler abbrechen. Muss in diesem Change nachgezogen werden
  (siehe `tasks.md` T01), bevor ein Testfall für dieses Model
  geschrieben werden kann.

### Verifikation der 14 Models gegen den tatsächlichen Code

Alle `$fillable`-Listen wurden gelesen (`backend/app/Models/*.php`,
siehe Zeilenangaben je Model) — keines enthält ein Attribut, das
Zugangsdaten, Tokens oder Zahlungsgeheimnisse im Sinne der bestehenden
`redacted_attributes`-Philosophie wäre:

- **`Announcement`** (`backend/app/Models/Announcement.php:32-37`):
  `title`, `body`, `image_path`, `display_days` — reine
  Marketing-/Ankündigungsinhalte.
- **`PricingItem`** (`backend/app/Models/PricingItem.php:35-42`):
  `category`, `title`, `price`, `unit`, `description`,
  `is_from_price` — öffentliche Preislisten-Daten.
- **`CreditPackage`** (`backend/app/Models/CreditPackage.php:37-43`):
  `name`, `total_credits`, `price`, `validity_days`, `description`.
- **`CustomerCredit`** (`backend/app/Models/CustomerCredit.php:38-46`):
  `customer_id`, `credit_package_id`, `total_credits`,
  `remaining_credits`, `purchase_date`, `expiration_date`, `status`.
- **`TrainingSession`** (`backend/app/Models/TrainingSession.php:47-58`):
  Termin-/Trainer-Zuordnung, kein sensibles Feld.
- **`TrainingLog`** (`backend/app/Models/TrainingLog.php:43-50`):
  `progress_notes`, `behavior_notes`, `homework` — fachliche
  Trainingsnotizen, keine Zugangsdaten.
- **`DogAttachment`** (`backend/app/Models/DogAttachment.php:39-45`)
  und **`TrainingAttachment`**
  (`backend/app/Models/TrainingAttachment.php:36-42`): beide nur
  Datei-Metadaten (`file_type`, `file_path`, `file_name`,
  `uploaded_at`) — kein Dateiinhalt im `ActivityLog`, nur der Pfad.
  Unkritisch.

  **Abweichung vom Rollout-Plan:** `rollout-plan.md` (Tier 3) nennt nur
  `DogAttachment`, nicht `TrainingAttachment`. `TrainingAttachment`
  wird hier zusätzlich aufgenommen, analog zur `InvoiceItem`-Abweichung
  im Schwester-Change — sonst bliebe ein strukturell identisches
  Attachment-Model unbeobachtet, ohne fachlichen Grund für die
  Ungleichbehandlung.
- **`DogRegistrationRequest`** (`backend/app/Models/DogRegistrationRequest.php:47-62`)
  und **`DogDeletionRequest`** (`backend/app/Models/DogDeletionRequest.php:36-43`):
  Workflow-/Review-Daten (`status`, `reviewed_by`, `reviewed_at`),
  keine Geheimnisse.
- **Anamnesis-Models** (`AnamnesisAnswer.php:35-39`,
  `AnamnesisQuestion.php:40-47`, `AnamnesisResponse.php:40-45`,
  `AnamnesisTemplate.php:41-46`): `AnamnesisAnswer.answer_value` enthält
  gesundheits-/verhaltensbezogene Freitext- oder strukturierte Antworten
  zum Hund. Das ist **fachliche** Information, vergleichbar mit
  `TrainingLog.progress_notes` oder `Dog.special_needs` (bereits ohne
  Redaktion beobachtbare Felder bei anderen Models) — kein
  Zugangsgeheimnis im Sinne der bestehenden Redaktions-Philosophie.
  **Keine zusätzliche Redaktion** vorgesehen; eine vollständige
  DSGVO-Einordnung von Gesundheitsdaten im Audit-Log ist laut
  `add-activity-log-infrastructure/design.md` ("Risiken/Trade-offs")
  bereits als offener, nicht-blockierender Punkt für den User vermerkt
  — hier nicht erneut blockierend gemacht, aber referenziert.

### Bewusst ausgeschlossen: `Setting`

`backend/app/Models/Setting.php` speichert Konfigurationswerte nach
dem generischen Muster `key`/`value` (Zeilen 17-24). Verifiziert über
`backend/database/seeders/SettingsSeeder.php:44`: der Schlüssel
`smtp_password` existiert als eigener Eintrag (Seed-Wert aktuell ein
leerer String, kein echtes Geheimnis im Seed selbst) — im Betrieb ist
aber genau dieser Schlüssel dafür vorgesehen, das tatsächliche
SMTP-Passwort im generischen `value`-Feld zu halten. Die folgende
Argumentation hängt nicht am konkreten Seed-Wert, sondern an der
**Struktur** (ein beliebiger `key` kann zur Laufzeit ein Geheimnis im
`value`-Feld tragen).

Der bestehende Redaktions-Mechanismus
(`ActivityLogRecorder::redact()`) matcht ausschließlich über
**Spalten-/Attributnamen** (`array_key_exists($redactedKey,
$attributes)`, siehe `design.md` des Schwester-Changes, Entscheidung
D1). Bei `Setting` ist der Spaltenname für **jeden** Eintrag derselbe
(`value`) — der eigentliche Unterscheidungs-Schlüssel, ob ein
bestimmter Wert sensibel ist, steckt im **Inhalt** der `key`-Spalte
(z. B. `key = 'smtp_password'` vs. `key = 'company_name'`), nicht im
Spaltennamen. Zwei Optionen wurden geprüft:

1. **`value` pauschal zu `redacted_attributes` hinzufügen:** abgelehnt
   — würde **jede** Setting-Änderung unkenntlich machen (auch
   harmlose wie `company_name`, `email_from_address`), der Audit-Log
   für Einstellungsänderungen wäre dann komplett wertlos (widerspricht
   dem Zweck des gesamten Rollouts).
2. **`Setting` unbeobachtet lassen, bis ein Wert-basierter statt rein
   Namens-basierter Redaktionsmechanismus existiert:** gewählt. Das
   ist ein echter Mechanismus-Ausbau (keine reine Config-Änderung) und
   gehört damit nicht in einen Change, der laut `rollout-plan.md`
   bewusst als "nur Config, keine neuen Hook-Mechanismen" zugeschnitten
   ist (siehe dortige Tabelle, Zeile "instrument-domain-activity-log").

**Empfehlung für einen Folge-Change** (nicht Teil dieses Rollouts,
siehe Statusbericht): ein kleiner, eigenständiger Change (Arbeitstitel
`extend-activity-log-key-based-redaction`), der `ActivityLogRecorder`
um eine optionale, Key-basierte Redaktionsregel für EAV-artige Models
erweitert (z. B. `config('activitylog.redacted_keyed_values')` mit
Einträgen wie `['model' => Setting::class, 'key_column' => 'key',
'value_column' => 'value', 'sensitive_keys' => ['smtp_password']]`),
**bevor** `Setting` in die `observed_models`-Liste aufgenommen wird.

## Goals / Non-Goals

**Goals:**
- Die verbleibenden 14 Fachmodelle aus Tier 3 des Rollout-Plans werden
  lückenlos protokolliert, ohne den bestehenden Mechanismus zu ändern.
- Die entdeckte fehlende `DogDeletionRequestFactory` wird nachgezogen,
  damit dieses Model überhaupt testbar instrumentiert werden kann.
- `Setting` wird **nicht** unvollständig/unsicher instrumentiert, nur
  um den Rollout-Plan formal abzuschließen — lieber explizit
  ausgeklammert mit dokumentierter Begründung.

**Non-Goals:**
- Kein neuer Redaktionsmechanismus für Key/Value-Models wird in diesem
  Change gebaut (siehe "Bewusst ausgeschlossen: `Setting`" — das ist
  ein eigener, hier nur empfohlener Folge-Change).
- Keine DSGVO-Vollbewertung der Anamnesis-/Gesundheitsdaten im
  Audit-Log (bereits als offener Punkt in Change 1 dokumentiert).
- Kein neuer Lese-Endpunkt/keine UI (Change 3).

## Decisions

### D1: `observed_models` um genau 14 Klassennamen erweitern, `Setting` auslassen

Reine Fortsetzung des in `add-activity-log-infrastructure/design.md`
Entscheidung D1 etablierten Musters — eine Zeile pro Model, kein neuer
Code. `Setting` wird **nicht** ergänzt (siehe Kontext oben).

### D2: Fehlende `DogDeletionRequestFactory` wird hier nachgezogen, nicht in einem separaten Change

Die Lücke wurde erst bei der Verifikation dieses Changes entdeckt
(keine bestehende Notwendigkeit vorher, da `DogDeletionRequest` bisher
in keinem Test referenziert wird — `find backend/tests -iname
"*DogDeletionRequest*"` liefert keinen Treffer). Sie in einem eigenen
Mini-Change auszulagern wäre Overhead (YAGNI) — sie gehört inhaltlich
zur Testbarkeit genau der Instrumentierung, die dieser Change ohnehin
einführt. Die Factory folgt dem Muster der Schwester-Datei
`DogRegistrationRequestFactory.php` (gleiches Model-Cluster, ähnliche
Felder).

## Risks / Trade-offs

- **`Setting` bleibt vorerst unbeobachtet** — Einstellungsänderungen
  (inkl. Firmendaten, SMTP-Konfiguration außer dem Passwort selbst)
  sind nach diesem Change weiterhin nicht im Audit-Log sichtbar. Das
  ist eine bewusste Lücke, keine versehentliche; siehe Statusbericht
  an den User für die Empfehlung eines Folge-Changes.
- **Anamnesis-Gesundheitsdaten landen unredigiert im Audit-Log** —
  bewusster, bereits in Change 1 dokumentierter Trade-off (keine neue
  Eskalation durch diesen Change, nur fortgeführt).
- **Geringes Datenvolumen-Risiko** bei `AnamnesisQuestion.options`
  (Cast `array`, kann bei vielen Antwortoptionen etwas breiter sein)
  — unkritisch angesichts der insgesamt niedrigen Schreibfrequenz
  dieser Models (Vorlagen werden selten geändert).
