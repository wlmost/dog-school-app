# Notes: T11/T12 Follow-up (Sollte-Befunde vor Merge)

Zwei nicht-blockierende "Sollte"-Befunde aus den Reviews vor dem finalen
Merge behoben (User-Entscheidung).

## Fix 1 — `AnamnesisTemplateSharingModal.vue` (aus `task-T11.review.md:11-20`)

**Problem:** Bei fehlgeschlagenem `loadTrainers()` wurden gleichzeitig die
Fehlermeldung (`v-if="error"`) UND der "Keine weiteren Trainer
verfügbar."-Platzhalter (`v-else-if="selectableTrainers.length === 0"`)
angezeigt, weil beide Bedingungen unabhängig voneinander ausgewertet wurden.

**Fix:** `frontend/src/components/anamnesis/AnamnesisTemplateSharingModal.vue:35`
— Bedingung um `!error` ergänzt:
`v-else-if="!error && selectableTrainers.length === 0"`. Bei einem
Ladefehler bleibt `selectableTrainers` leer, aber da `error` gesetzt ist,
greift jetzt der `v-else`-Zweig (leere Checkbox-Liste, kein sichtbarer
Platzhaltertext) statt des irreführenden "keine Trainer"-Hinweises — die
Fehlermeldung oben im Modal bleibt die einzige sichtbare Information.

**Test:** Neuer Testfall in
`frontend/src/components/anamnesis/AnamnesisTemplateSharingModal.test.ts`
(`describe('Fehler beim Laden der Trainerliste')`): mockt
`apiClient.get` mit einem rejecteten Axios-Fehler und prüft, dass die
Fehlermeldung "Die Trainerliste konnte nicht geladen werden." angezeigt
wird und "Keine weiteren Trainer verfügbar." **nicht** im Text vorkommt.

## Fix 2 — `anamnesis.ts` (aus `task-T12.review.md:9`)

**Problem:** `anamnesisTemplatesApi.duplicate()` sendete weiterhin
`isDefault: false` im inline erzeugten `newTemplate`-Payload an
`apiClient.post()`. Das Backend ignoriert `isDefault` beim Anlegen seit T03
(`backend/app/Support/AnamnesisTemplatePayload.php`,
`StoreAnamnesisTemplateRequest.php`) — totes, potenziell irreführendes Feld.

**Fix:** `frontend/src/api/anamnesis.ts:157-167` — Zeile `isDefault: false,`
aus dem `newTemplate`-Objekt entfernt, analog zur bereits in T12
durchgeführten Bereinigung von `createTemplate()`.

**Test:** Keine Vitest-Tests für `duplicate()` in `anamnesis.test.ts`
vorhanden (unverändert, wie bereits in T12 für `createTemplate()`
festgestellt — Review T12 bestätigt das als "nachvollziehbar"). Die
Verhaltensneutralität ist durch die Backend-Payload-Klasse belegt, keine
neuen Tests erforderlich.

## QA-Ergebnisse (Docker-Service `node`)

- `npm run lint`: 0 Fehler, nur vorbestehende Warnings (unverändert durch
  diesen Diff; Warnings in `AnamnesisTemplateSharingModal.vue` betreffen
  ausschließlich unveränderte Zeilen wie Attribut-Reihenfolge/Zeilenumbrüche).
- `npm run test` (volle Suite): **32 Testdateien, 392 Tests, alle grün**
  (inkl. neuem Testfall in `AnamnesisTemplateSharingModal.test.ts`, jetzt
  10 Tests statt 9).
- `npm run build` (`vue-tsc -b && vite build`): erfolgreich, keine
  TypeScript-Fehler, keine Build-Warnings über die üblichen Chunk-Size-Hinweise
  hinaus (identisch zu vorherigen Builds, keine neuen Warnungen durch diesen
  Diff).

## Geänderte Dateien

- `frontend/src/components/anamnesis/AnamnesisTemplateSharingModal.vue`
- `frontend/src/components/anamnesis/AnamnesisTemplateSharingModal.test.ts`
- `frontend/src/api/anamnesis.ts`
