# Triage: Anamnese-Bearbeiten zeigt bestehende Antworten nicht an

**Pfad:** klein
**Geschätzter Umfang:** 1 Datei (Frontend/TypeScript, Vue-SFC), evtl. 1 Test-Datei zusätzlich
**Risiko:** niedrig — reiner Frontend-Datenlade-Bugfix, kein Schnittstellenbruch, keine Migration, kein Backend-Change nötig.
**Klarheit:** klar — Ursache eindeutig im Code nachvollziehbar, Fix-Muster bereits an anderer Stelle im selben Feature vorhanden.

## Anforderung (Zusammenfassung)
Trainer öffnen eine Anamnese im Status "Ausstehend" über "Bearbeiten", um Antworten zu ergänzen. Die bisher eingegebenen Antworten werden dabei nicht angezeigt — das Formular erscheint leer, obwohl Antworten bereits gespeichert sind.

## Ursachenanalyse (mit Beleg)

1. `frontend/src/views/anamnesis/AnamnesisView.vue:320-323` — `editResponse(response)` übergibt das Objekt aus der Listen-Response direkt als `selectedResponse` an das Formular-Modal, ohne es neu nachzuladen.
2. Diese Liste stammt aus `loadResponses()` → `anamnesisResponsesApi.getAll()` → Backend `index()` in `backend/app/Http/Controllers/AnamnesisResponseController.php:32-33`. Dort wird explizit `['dog.customer', 'template', 'completedBy']` eager-geladen — **`answers` ist nicht dabei**.
3. `backend/app/Http/Resources/AnamnesisResponseResource.php:38` — `'answers' => AnamnesisAnswerResource::collection($this->whenLoaded('answers'))` liefert dadurch für Listen-Items immer eine leere Collection.
4. `frontend/src/components/anamnesis/AnamnesisFormModal.vue:241-254` (`loadExisting()`) iteriert über `props.anamnesisResponse.answers` — die ist leer, also werden `answers.value` / `checkboxAnswers.value` nie befüllt.

**Fix-Muster bereits im Projekt vorhanden:** `AnamnesisDetailModal.vue:144` lädt beim Öffnen explizit per `anamnesisResponsesApi.getById(props.anamnesisResponse.id)` nach (Backend `show()` lädt `answers.question` mit, siehe Controller:129-134). Derselbe Kommentar zu diesem Muster findet sich bereits in `AnamnesisView.vue:395-397` für Templates. `AnamnesisFormModal.vue` müsste in `loadExisting()` analog einen frischen `getById()`-Call machen, statt sich auf das übergebene Listen-Objekt zu verlassen.

Keine ungeprüften Referenzen — alle genannten Dateien/Methoden wurden im Repo verifiziert.

## Rückfragen an den User
Keine — Anforderung und Ursache sind eindeutig.

## Empfohlene nächste Aktion
`@architect` erstellt einen kleinen openspec-Change (z. B. `fix-anamnesis-edit-missing-answers`) mit einer Task für `dev-typescript`: `AnamnesisFormModal.vue` so anpassen, dass `loadExisting()` die vollständige Response per `anamnesisResponsesApi.getById()` nachlädt (analog `AnamnesisDetailModal.vue`), bevor Antworten in `answers`/`checkboxAnswers` übernommen werden. Kein Backend-Change nötig, da `show()` bereits `answers.question` lädt. Anschließend Reviewer + Tester (Vitest-Test für den Lade-Pfad ergänzen), dann direkt zu User-Gate 2 (kleiner Pfad, kein Skeptiker-Zwischenschritt laut Pfad "klein", aber `architect` kann das im Zweifel dennoch kurz gegenprüfen).
