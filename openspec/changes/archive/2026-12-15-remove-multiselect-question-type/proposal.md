## Why

Der Fragetyp `multiselect` ist in der `anamnesis_questions.question_type`-Enum
(`backend/database/migrations/2025_12_22_184952_create_anamnesis_questions_table.php:18`)
und in zwei Server-seitigen `in:`-Validierungsregeln
(`backend/app/Support/AnamnesisTemplatePayload.php:37`,
`backend/app/Http/Requests/UpdateAnamnesisTemplateRequest.php:46`) als
gültiger `questionType` gelistet, wird aber nirgends tatsächlich
unterstützt:

- `AnamnesisQuestion::isMultipleChoice()`
  (`backend/app/Models/AnamnesisQuestion.php:84-87`) listet `multiselect`
  nicht in `['radio', 'checkbox', 'select']` — das Model behandelt eine
  `multiselect`-Frage serverseitig so, als hätte sie keine Optionen.
- Der Template-Editor
  (`frontend/src/components/anamnesis/AnamnesisTemplateFormModal.vue:143-148,164,273-285`)
  kennt `multiselect` weder im Typ-Dropdown noch im Options-Editor noch in
  der `isValid`-Pflichtprüfung; das TypeScript-Interface `Question`
  (Zeile 237) listet den Wert nicht einmal als Union-Mitglied.
- Das Ausfüll-Formular
  (`frontend/src/components/anamnesis/AnamnesisFormModal.vue:73-131`) hat
  keinen Render-Zweig für `multiselect` — eine solche Frage wird beim
  Ausfüllen kommentarlos übersprungen, ohne Eingabemöglichkeit oder
  Fehlermeldung.

Gefunden wurde der Bug beim manuellen Testen eines importierten Templates
mit einer `multiselect`-Frage im Rahmen des bereits archivierten Changes
`add-anamnesis-template-sharing-and-json-import` (siehe Triage
`openspec/triage/20261215-1413-anamnesis-multiselect-unsupported.md`).

Der User hat entschieden (Triage, Abschnitt "Entscheidung des Users
(2026-12-15)"): `multiselect` wird **entfernt**, nicht implementiert.
`checkbox` deckt Mehrfachauswahl aus einer Optionsliste bereits vollständig
ab (Model `isMultipleChoice()`, Validierung, Frontend-Editor inkl.
Options-Editor, Ausfüll-Formular mit `checkboxAnswers`-Array, JSON-Array-
Speicherung der Antwort, PDF-Export — siehe Triage, Abschnitt "Zusätzliche
Analyse"). Eine Parallel-Implementierung von `multiselect` würde dauerhaft
verwirrende Doppelfunktionalität ohne erkennbaren Mehrwert schaffen.

## What Changes

- **Neue Migration** (bestehende Migration vom 2025-12-22 bleibt
  unverändert, da bereits deployed): `question_type`-Enum wird ohne
  `multiselect` neu definiert — MySQL- und Postgres-kompatibel über
  einen Treiber-Switch (`DB::statement()`), SQLite-kompatibel über
  Tabellen-Neuanlage (Projekt-Testsuite läuft per `phpunit.xml` auf
  SQLite in-memory). Enthält eine Vorab-Prüfung, die den Migrationslauf
  mit einem Fehler abbricht, falls entgegen der User-Annahme doch
  `question_type = 'multiselect'`-Zeilen existieren, statt sie
  stillschweigend zu verwerfen oder zu truncaten.
- **Validierung:** `multiselect` wird aus der `in:`-Liste in
  `AnamnesisTemplatePayload::rules()` entfernt. Dieselbe Quelle wird von
  `StoreAnamnesisTemplateRequest` (delegiert vollständig) und
  `AnamnesisTemplateImportParser` (nutzt `AnamnesisTemplatePayload::rules()`
  für den JSON-Import) verwendet — beide sind damit ohne weitere Änderung
  mit abgedeckt.
- **Konsolidierung (im Rahmen des ohnehin geänderten Codes):**
  `UpdateAnamnesisTemplateRequest::rules()` dupliziert aktuell dieselbe
  `in:`-Werteliste als eigenen String (unterscheidet sich nur im
  `required`- vs. `required_with:questions`-Teil der Regel). Die
  Werteliste wird in eine neue, untypisierte Konstante
  `AnamnesisTemplatePayload::QUESTION_TYPES` ausgelagert, die beide
  Request-Klassen referenzieren — damit gibt es nur noch eine Stelle, an
  der gültige Fragetypen aufgezählt werden.
- **Dokumentation:** `backend/docs/api-anamnesis.md:58` (Beispiel-Payload
  nennt `multiselect` in der Typ-Aufzählung) wird aktualisiert.
- **Tests:** Ein neuer Testfall ergänzt den bestehenden
  `'validates question types'`-Test (`backend/tests/Feature/AnamnesisTemplateApiTest.php:742`,
  prüft aktuell nur `'invalid-type'`) um eine explizite Ablehnung von
  `'multiselect'` mit HTTP 422, sowohl für `POST` als auch für `PUT`.
- **Kein Frontend-Task:** Grep (`grep -rn "multiselect" frontend/src`)
  liefert keine Treffer — das Frontend konnte `multiselect` nie erzeugen
  und referenziert den Wert nirgends (weder im `Question`-TypeScript-Typ
  noch in Kommentaren). Es gibt nichts zu entfernen.
- **Keine Daten-Migration für Bestandsdaten:** Der User hat bestätigt,
  dass in Demo-/Produktionsdatenbanken keine Fragen mit
  `question_type = 'multiselect'` existieren (UI konnte den Typ nie
  erzeugen, kein bekannter Import-Fall). Dies ist eine **vom User
  bestätigte Annahme**, kein aus dem Code bewiesener Fakt — siehe
  `design.md`, Abschnitt "Annahme Bestandsdaten", und die Vorab-Prüfung
  in der Migration, die genau diese Annahme zur Laufzeit absichert.

## Capabilities

### New Capabilities
<!-- keine -->

### Modified Capabilities
- `anamnesis-template-management`: Die Menge der gültigen
  `questionType`-Werte für `POST`/`PUT /api/v1/anamnesis-templates` und
  `POST /api/v1/anamnesis-templates/import` wird explizit auf
  `text`, `textarea`, `select`, `checkbox`, `radio`, `file` festgelegt;
  `multiselect` ist nicht mehr gültig und wird mit HTTP 422
  zurückgewiesen.

## Impact

- **Scope:** Ausschließlich Backend (PHP/Laravel). Kein Frontend-Task
  (siehe oben).
- **DB-kritisch (CLAUDE.md Abschnitt 7, "Projektspezifische
  Workflow-Regeln"):** JA — neue Migration ändert den Wertebereich einer
  bestehenden Enum-Spalte. Siehe `design.md` für die vollständige
  MySQL-/Postgres-/SQLite-Kompatibilitätsanalyse.
- **Betroffene Dateien (neu/geändert):**
  - `backend/database/migrations/<ts>_remove_multiselect_from_anamnesis_questions_question_type.php` (neu)
  - `backend/app/Support/AnamnesisTemplatePayload.php`
  - `backend/app/Http/Requests/UpdateAnamnesisTemplateRequest.php`
  - `backend/docs/api-anamnesis.md`
  - `backend/tests/Feature/AnamnesisTemplateApiTest.php`
- **Breaking Change (klein, intern):** Ein Client, der bisher
  `questionType: "multiselect"` sendet, erhält künftig HTTP 422 statt
  einer (ohnehin nicht nutzbaren) Erstellung. Da die UI diesen Wert nie
  gesendet hat, betrifft das realistisch nur direkte API-Aufrufe oder
  JSON-Importe von außerhalb der eigenen Anwendung.
