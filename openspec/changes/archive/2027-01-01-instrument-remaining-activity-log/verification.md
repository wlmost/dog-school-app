# Verification: instrument-remaining-activity-log

**Gesamtstatus:** ok (zwei faktische Ungenauigkeiten in `design.md`/`proposal.md`, kein Blocker)

`openspec validate instrument-remaining-activity-log` → **valid** (strukturell ok).

## Bestätigt

- `design.md` Z.11-15: Keines der 14 Models dieses Changes nutzt
  `SoftDeletes` → bestätigt per `grep -rl "use SoftDeletes"
  backend/app/Models/` → weiterhin nur `Dog.php`, `User.php` (beide im
  Schwester-Change), keiner der 14 Models dieses Changes ist dabei.
- `design.md` Z.16-24 (fehlende `DogDeletionRequestFactory`):
  `backend/app/Models/DogDeletionRequest.php` bindet `HasFactory` ein
  (bestätigt, Zeile 7 Import, Zeile 34 `use HasFactory;`), aber
  `backend/database/factories/DogDeletionRequestFactory.php` existiert
  nicht → bestätigt, Datei fehlt tatsächlich (nicht nur "nicht gefunden").
  Stichprobe über alle 25 instrumentierten Models: **ausschließlich**
  `DogDeletionRequestFactory` fehlt, alle anderen 24 Factories
  (`BookingFactory.php` … `AnamnesisTemplateFactory.php`, inkl.
  `TrainingAttachmentFactory.php`) existieren.
- `design.md` Z.33-71 (`$fillable`-Verifikation der 14 Models): alle
  angegebenen Zeilenbereiche exakt bestätigt:
  `Announcement.php:32-37`, `PricingItem.php:35-42`,
  `CreditPackage.php:37-43`, `CustomerCredit.php:38-46`,
  `TrainingSession.php:47-58`, `TrainingLog.php:43-50`,
  `DogAttachment.php:39-45`, `TrainingAttachment.php:36-42`,
  `DogRegistrationRequest.php:47-62`, `DogDeletionRequest.php:36-43`,
  `AnamnesisAnswer.php:35-39`, `AnamnesisQuestion.php:40-47`,
  `AnamnesisResponse.php:40-45`, `AnamnesisTemplate.php:41-46`. Inhaltlich
  ebenfalls bestätigt: keines der Felder ist ein Zugangsgeheimnis/Token
  (`DogAttachment`/`TrainingAttachment` nur `file_type`/`file_path`/
  `file_name`/`uploaded_at`; `AnamnesisAnswer` nur `response_id`/
  `question_id`/`answer_value`; `DogDeletionRequest`/`DogRegistrationRequest`
  nur Workflow-/Stammdaten).
- `design.md` Z.61 (`AnamnesisQuestion.options` Cast `array`): bestätigt in
  `backend/app/Models/AnamnesisQuestion.php` (`'options' => 'array'`).
- `design.md` Z.73-79 (`Setting`, EAV-artig, `key`/`value`-Schema):
  bestätigt in `backend/app/Models/Setting.php:17-24`
  (`@property string $key`, `@property string|null $value`).
  `SettingsSeeder.php:44` enthält tatsächlich eine Zeile mit
  `key => 'smtp_password'` → bestätigt per Zeilennummer.
- `design.md`/`proposal.md` (`Setting`-Ausschluss): bestätigt, dass
  `Setting` in keiner der beiden Changes in die `observed_models`-Liste
  aufgenommen wird — weder in `tasks.md` T01 (core) noch `tasks.md` T02
  (remaining) taucht `App\Models\Setting` in den Klassenlisten auf; beide
  Changes dokumentieren den Ausschluss explizit und übereinstimmend
  (`proposal.md` Z.40-43, `tasks.md` T02/T08/T09).
- `tasks.md` T01-T09: alle als `dev-php` markiert, keine Frontend-Dateien
  referenziert → bestätigt per `grep -n "frontend\|\.vue\|\.ts\b"
  tasks.md` → keine Treffer.
- `tasks.md` T01 (Migration-Referenz): Migration
  `backend/database/migrations/2026_04_26_100000_create_dog_deletion_requests_table.php`
  existiert und definiert `status` als Enum `['pending', 'approved',
  'rejected']` → bestätigt, exakt die in `tasks.md` als "vermutlich"
  angenommenen Werte. Das Schwester-Muster
  `backend/database/factories/DogRegistrationRequestFactory.php` existiert
  und hat `approved()`/`rejected()`-States — plausible Vorlage für die
  neue Factory.
- Alle 14 Model-Klassen liegen im Namespace `App\Models` (Stichprobe wie
  im Schwester-Change) → bestätigt.

## Widerlegt

- `design.md` Z.77-79 ("der Schlüssel `smtp_password` existiert und
  speichert ein **echtes Geheimnis**"): **widerlegt** im Detail —
  `backend/database/seeders/SettingsSeeder.php:44` lautet
  `['key' => 'smtp_password', 'value' => '', 'type' => 'string', ...]`,
  der Seed-Wert ist ein **leerer String**, kein tatsächliches Geheimnis.
  Die strukturelle Begründung für den `Setting`-Ausschluss (Redaktion
  ist namensbasiert, `value`-Spalte ist bei jedem `Setting`-Eintrag
  gleich benannt, unabhängig vom Inhalt des `key`-Feldes) bleibt davon
  unberührt und korrekt — aber der konkrete Beleg "enthält ein echtes
  Geheimnis" trifft auf den aktuellen Seeder-Stand nicht zu (in
  Produktion dürfte der Wert über das Admin-Panel befüllt sein, das ist
  aber nicht durch den zitierten Code belegt).

## Nicht auffindbar

- `design.md` Z.5-10 ("`backend/app/Models/` enthält 27 Dateien ... macht
  25 + 2 = 27"): tatsächlich **28** Dateien
  (`ls backend/app/Models | wc -l` → 28). Die eigene Rechnung im Dokument
  ist zudem intern inkonsistent: Es werden 3 Models explizit als nicht
  instrumentiert aufgeführt (`ActivityLog`, `InvoiceDeletionLog`,
  `Setting`), aber nur "+2" gerechnet. Korrekt: 25 instrumentierte Models
  (11 aus `instrument-core-activity-log` + 14 aus diesem Change) + 3
  ausgeschlossene Models = 28 — deckt sich mit der tatsächlichen Dateizahl.
  Dieselbe Ungenauigkeit ("27 Dateien") findet sich auch im
  Schwester-Change `instrument-core-activity-log/design.md`. Betrifft
  nicht die Korrektheit der konkreten 14-Modell-Liste dieses Changes,
  die einzeln verifiziert wurde.
- `proposal.md` Z.3-13 / Abweichung von `rollout-plan.md`: Die
  14-Modell-Liste dieses Changes enthält `TrainingAttachment`, das im
  Abschnitt "Vorschlag Domänen-Reihenfolge" von
  `openspec/changes/archive/2026-12-31-add-activity-log-infrastructure/rollout-plan.md`
  **nicht** genannt wird (dort steht unter Tier 3 nur `DogAttachment`,
  kein `TrainingAttachment` — bestätigt per
  `grep -n "TrainingAttachment" rollout-plan.md` → keine Treffer). Im
  Gegensatz zum Schwester-Change, der eine vergleichbare Abweichung
  (`InvoiceItem`) explizit als "Abweichung vom Rollout-Plan" mit eigener
  Entscheidung (D2) dokumentiert, enthält `design.md`/`proposal.md`
  dieses Changes **keinen** entsprechenden Abweichungs-Vermerk für
  `TrainingAttachment`. Das Model selbst existiert und ist
  unproblematisch zu instrumentieren (siehe "Bestätigt"), aber die
  Spec behauptet implizit Deckungsgleichheit mit dem Rollout-Plan-Tier-3
  ("laut `rollout-plan.md`, Tier 3"), was für dieses eine Model nicht
  zutrifft — eine dokumentierte Begründung fehlt.

## Neue Elemente (Plausibilität)

- `tasks.md` T01: legt `backend/database/factories/DogDeletionRequestFactory.php`
  an → Datei existiert nicht, Pfad/Namenskonvention konsistent mit
  `backend/database/factories/DogRegistrationRequestFactory.php`. Plausibel.
- `tasks.md` T03-T08: legen 10 neue Testdateien unter
  `backend/tests/Feature/Domain/ActivityLog/` an (dieselbe Zielstruktur
  wie im Schwester-Change) → kein Namenskonflikt mit bestehenden Tests,
  Verzeichnismuster bereits etabliert (`tests/Feature/Domain/Invoice/`,
  `tests/Feature/Domain/Payment/`). Plausibel.

## Empfehlung

Die Spec ist inhaltlich weitgehend verlässlich — Model-Felder,
Zeilenangaben, Factory-Lücke und Mechanismus-Verhalten wurden gegen den
Code verifiziert und treffen zu. Zwei Punkte sollte der Architekt vor
User-Gate 1 nachschärfen: (1) die falsche Modellanzahl "27" (tatsächlich
28, plus die inkonsistente "25+2"-Rechnung) in beiden `design.md`-Dateien
korrigieren, und (2) entweder `TrainingAttachment` als dokumentierte
Abweichung vom Rollout-Plan kennzeichnen (analog zu `InvoiceItem`/D2 im
Schwester-Change) oder klarstellen, dass die 14er-Liste nicht 1:1 aus dem
Rollout-Plan übernommen ist. Die "echtes Geheimnis"-Formulierung zu
`SettingsSeeder.php:44` sollte präzisiert werden (Seed-Wert ist leer,
das strukturelle Redaktionsproblem bleibt aber unabhängig davon gültig).
Keiner der drei Punkte ist ein inhaltlicher Blocker für die Freigabe.
