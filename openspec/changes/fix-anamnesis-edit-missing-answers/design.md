# Design: fix-anamnesis-edit-missing-answers

## Wie

In `frontend/src/components/anamnesis/AnamnesisFormModal.vue::loadExisting()`
(aktuell Zeile 232-255) wird die bestehende Antwort beim Öffnen im
Bearbeiten-Modus frisch nachgeladen, statt das vom Aufrufer übergebene
`props.anamnesisResponse` (das Listen-Objekt ohne `answers`) direkt zu
verwenden:

```ts
async function loadExisting() {
  if (!props.anamnesisResponse) return

  try {
    const fullResponse = await anamnesisResponsesApi.getById(props.anamnesisResponse.id)

    form.value.dogId = String(fullResponse.dogId)
    form.value.templateId = String(fullResponse.templateId)

    await loadTemplate()

    if (fullResponse.answers) {
      fullResponse.answers.forEach(answer => {
        const question = questions.value.find(q => q.id === answer.questionId)
        if (question?.questionType === 'checkbox') {
          try {
            checkboxAnswers.value[answer.questionId] = JSON.parse(answer.answerValue)
          } catch {
            checkboxAnswers.value[answer.questionId] = []
          }
        } else {
          answers.value[answer.questionId] = answer.answerValue
        }
      })
    }
  } catch (err) {
    error.value = 'Fehler beim Laden der bestehenden Antworten'
    console.error(err)
  }
}
```

Das entspricht exakt dem bereits im selben Feature etablierten Muster aus
`AnamnesisDetailModal.vue::loadDetails()` (Zeile 139-150), das ebenfalls
per `anamnesisResponsesApi.getById(props.anamnesisResponse.id)` frisch
nachlädt, weil die Listen-Response aus `index()` die `answers`-Relation
nicht eager lädt. Der Kommentar in
`AnamnesisView.vue:393-397` dokumentiert dasselbe Nachlade-Muster bereits
für einen anderen Fall (`sharedWithTrainerIds` bei Templates) — die
Begründung "Listen-Response liefert nicht alle Felder, deshalb frisch per
`getById()` laden" ist im Projekt also bereits etabliert und wird hier
konsistent fortgeführt.

**Warum kein Backend-Change:** Verifiziert in
`backend/app/Http/Controllers/AnamnesisResponseController.php:125-137`
(`show()`) — dort wird `['dog.customer', 'template.questions',
'completedBy', 'answers.question']` eager geladen, inklusive der
`answers`-Relation mit der zugehörigen `question`. Die Ressourcen
(`AnamnesisResponseResource.php:38`, `AnamnesisAnswerResource.php:18-30`)
liefern bei geladener Relation bereits `answers: [{ id, responseId,
questionId, questionText, answerValue, question: {...} }]` im
camelCase-Format, das `AnamnesisFormModal.vue` erwartet
(`answer.questionId`, `answer.answerValue`). Auch das
Frontend-API-Client-Interface ist bereits vollständig:
`frontend/src/api/anamnesis.ts:28-50` definiert `AnamnesisResponse` mit
`answers?: AnamnesisAnswer[]`, `anamnesisResponsesApi.getById` (Zeile
188-191) existiert bereits und wird im `AnamnesisDetailModal.vue`
bereits identisch genutzt. Es ist also ausschließlich eine fehlende
Verwendung im Frontend, kein fehlendes Backend- oder API-Vertrags-Feature.

## Betroffene Module

- `frontend/src/components/anamnesis/AnamnesisFormModal.vue` — einzige
  zu ändernde Bestandsdatei (Task T01).
- Neue Testdatei
  `frontend/src/components/anamnesis/AnamnesisFormModal.test.ts` (Task
  T02) — bisher existiert keine Testdatei für diese Komponente
  (verifiziert per Verzeichnislisting).

## DB-/Migrations-Bezug (CLAUDE.md Abschnitt "Projektspezifische Workflow-Regeln")

**Kein DB-bezogener Task.** Keine Migration, keine DB-Änderung, kein raw
SQL, kein Backend-Change überhaupt. Reine Vue/TypeScript-Änderung
innerhalb einer bestehenden Komponente plus neue Vitest-Testdatei. Damit
automatisch MySQL-/Postgres-neutral und ohne Shared-Hosting-Risiko
(Abschnitt 4.3 CLAUDE.md betrifft diesen Change nicht).

## Spec-Delta: neue schlanke Capability statt Erweiterung bestehender Specs

Für das beobachtete Fehlverhalten existiert keine passende
openspec-Capability in `openspec/specs/`. Die naheliegend klingende
`anamnesis-response-display-fields` betrifft ausschließlich
`AnamnesisResponseResource` (denormalisierte Felder für Listenansichten,
siehe `openspec/specs/anamnesis-response-display-fields/spec.md`) — nicht
das Frontend-Formularverhalten beim Bearbeiten. Eine Erweiterung dieser
Capability wäre inhaltlich falsch verortet.

Stattdessen wird eine neue, schlanke Capability
`anamnesis-response-edit-prefill` angelegt, die exakt das abbildet, was
dieser Fix sicherstellt: dass das Bearbeiten-Formular einer bestehenden
Anamnese-Antwort deren bisherige Antworten korrekt vorausfüllt. Siehe
`specs/anamnesis-response-edit-prefill/spec.md`.

Dieses Vorgehen folgt demselben Muster wie der bereits archivierte Change
`fix-duplicate-event-listener-registration`
(`openspec/changes/archive/2026-08-13-fix-duplicate-event-listener-registration/design.md`),
der ebenfalls eine schlanke, rein technische Capability statt einer
Nachdokumentation größerer fachlicher Capabilities anlegte.
