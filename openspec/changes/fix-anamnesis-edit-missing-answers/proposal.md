## Why

Trainer öffnen eine Anamnese im Status "Ausstehend" über "Bearbeiten", um
Antworten zu ergänzen. Das Formular erscheint dabei leer, obwohl bereits
Antworten gespeichert sind — eine nachträgliche Ergänzung ist dadurch
faktisch nicht möglich, ohne vorher alle Antworten erneut einzugeben.

Ursache (verifiziert im Code):

- `frontend/src/views/anamnesis/AnamnesisView.vue:320-323`
  (`editResponse(response)`) übergibt das Listen-Objekt direkt als
  `selectedResponse` an `AnamnesisFormModal`, ohne es neu zu laden.
- Dieses Listen-Objekt stammt aus `loadResponses()` →
  `anamnesisResponsesApi.getAll()` → Backend `index()` in
  `backend/app/Http/Controllers/AnamnesisResponseController.php:32-33`.
  Dort wird explizit nur `['dog.customer', 'template', 'completedBy']`
  eager geladen — **`answers` fehlt**.
- `backend/app/Http/Resources/AnamnesisResponseResource.php:38` liefert
  dadurch für Listen-Items immer eine leere `answers`-Collection
  (`$this->whenLoaded('answers')` ohne geladene Relation → `[]`).
- `frontend/src/components/anamnesis/AnamnesisFormModal.vue:232-255`
  (`loadExisting()`) iteriert über `props.anamnesisResponse.answers` —
  die ist leer, wodurch `answers.value`/`checkboxAnswers.value` nie
  befüllt werden und das Formular leer erscheint.

Das Fix-Muster existiert bereits im selben Feature:
`AnamnesisDetailModal.vue:144` (`loadDetails()`) lädt beim Öffnen
explizit per `anamnesisResponsesApi.getById(props.anamnesisResponse.id)`
nach. Der zugehörige Backend-Endpoint `show()`
(`backend/app/Http/Controllers/AnamnesisResponseController.php:125-137`)
lädt bereits `answers.question` eager — verifiziert, kein Backend-Change
nötig. Der Frontend-API-Client
(`frontend/src/api/anamnesis.ts:28-50`, `anamnesisResponsesApi.getById`,
Zeile 188-191) liefert ein vollständiges `AnamnesisResponse`-Objekt
inklusive typisiertem `answers?: AnamnesisAnswer[]` — das API-Interface
kennt `answers` also bereits korrekt, es wird im Formular nur nicht
genutzt.

## What Changes

- `AnamnesisFormModal.vue::loadExisting()` lädt die vollständige
  Anamnese-Antwort beim Öffnen im Bearbeiten-Modus per
  `anamnesisResponsesApi.getById(id)` frisch nach (analog
  `AnamnesisDetailModal.vue`), statt sich auf das übergebene
  Listen-Objekt zu verlassen. `answers`/`checkboxAnswers` werden aus
  dieser frisch geladenen Antwort befüllt.
- Fehlerfall beim Nachladen wird sichtbar behandelt (`error.value`
  gesetzt), analog zum bestehenden Fehler-Handling in `loadTemplate()`
  in derselben Datei.
- Ein Vitest-Test für `AnamnesisFormModal.vue` wird neu angelegt
  (aktuell existiert keine Testdatei für diese Komponente — verifiziert:
  `frontend/src/components/anamnesis/` enthält keine
  `AnamnesisFormModal.test.ts`), der den Lade-Pfad im Bearbeiten-Modus
  abdeckt.
- **Kein Backend-Change.** `show()` lädt bereits `answers.question`,
  das API-Client-Interface kennt `answers` bereits — beides verifiziert.

## Capabilities

### New Capabilities
- `anamnesis-response-edit-prefill`: Schlanke, rein technische
  Capability, die sicherstellt, dass das Bearbeiten-Formular einer
  bestehenden Anamnese-Antwort deren bisherige Antworten vorausfüllt.
  Bewusst als eigene, minimale Capability angelegt statt einer
  Erweiterung der bestehenden `anamnesis-response-display-fields`-
  Capability (die ausschließlich die `AnamnesisResponseResource`
  betrifft, nicht das Frontend-Formularverhalten) — siehe `design.md`.

### Modified Capabilities
_Keine._

## Impact

**Frontend:**
- `frontend/src/components/anamnesis/AnamnesisFormModal.vue` — einzige
  zu ändernde Bestandsdatei.
- Neue Testdatei
  `frontend/src/components/anamnesis/AnamnesisFormModal.test.ts`.

**Nicht betroffen (geprüft, kein Änderungsbedarf):**
- `backend/app/Http/Controllers/AnamnesisResponseController.php` —
  `show()` lädt bereits `answers.question` (Zeile 129-134).
- `backend/app/Http/Resources/AnamnesisResponseResource.php` und
  `AnamnesisAnswerResource.php` — liefern bereits korrekt `answers` mit
  `questionId`/`answerValue`, sobald die Relation geladen ist.
- `frontend/src/api/anamnesis.ts` — `AnamnesisResponse`-Interface kennt
  bereits `answers?: AnamnesisAnswer[]`, `anamnesisResponsesApi.getById`
  existiert bereits und wird lediglich zusätzlich aus
  `AnamnesisFormModal.vue` aufgerufen.
- Keine Migration, keine DB-Änderung, kein raw SQL.
