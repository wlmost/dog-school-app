# Review: T01 + T02 (gemeinsamer Review)

**Gesamtempfehlung:** ok

## Muss (blockiert Abnahme)
- Keine.

## Sollte (vor Merge erledigen, kann diskutiert werden)
- **[Konsistenz/Scope]** `.gitignore:85` (`beispiel_export.json`): Diese Ergänzung
  gehört nicht zum Scope von `fix-anamnesis-edit-missing-answers` (weder in
  `tasks.md` noch in `design.md` erwähnt; T01/T02 nennen ausschließlich
  `AnamnesisFormModal.vue` und `AnamnesisFormModal.test.ts` als zu ändernde
  Dateien). Die Datei `beispiel_export.json` liegt zudem als unversionierte
  Datei im Repo-Root (`find` bestätigt `./beispiel_export.json`). Vorschlag:
  entweder aus diesem Diff entfernen (separater, eigener Commit/Change für
  die `.gitignore`-Pflege) oder im Notes-Dokument begründen, warum es hier
  mitgeliefert wird.

## Könnte (optional, Verbesserung)
- **[Korrektheit, bereits dokumentiert]** `frontend/src/components/anamnesis/AnamnesisFormModal.vue:212-219`:
  Der `watch`-Handler ruft `loadExisting()` fire-and-forget ohne Guard gegen
  ein zwischenzeitlich geändertes `props.anamnesisResponse` auf (Race
  Condition bei schnellem Modal-Wechsel). Kein neu eingeführtes Risiko durch
  T01 (vorbestehendes Pattern, auch in `loadTemplate()` und
  `AnamnesisDetailModal.vue::loadDetails()`), bereits in `verification.md`
  und `task-T01.notes.md` als bewusst out-of-scope dokumentiert — nur zur
  Transparenz hier wiederholt, kein Blocker.

## Lob (kurz, was gut gelöst wurde)
- `frontend/src/components/anamnesis/AnamnesisFormModal.vue:232-266`: Der Fix
  entspricht exakt der Code-Skizze aus `design.md` (Zeilen 12-42) und folgt
  konsistent dem bereits etablierten Nachlade-Muster aus
  `AnamnesisDetailModal.vue::loadDetails()`. Fehlerbehandlung ist sauber
  (generische Nutzermeldung in `error.value`, kein Verschlucken, keine
  sensiblen Daten im Log/DOM, da nur Text-Interpolation verwendet wird).
- `frontend/src/components/anamnesis/AnamnesisFormModal.test.ts`: Der Test
  ist kein oberflächlicher Positivtest — er reproduziert den Bug-Mechanismus
  korrekt (Props ohne `answers` vs. `getById()`-Antwort mit `answers`),
  behandelt den `<Teleport>`-Stub korrekt (`global.stubs.teleport: true`,
  sonst liefert `wrapper.find()` nichts) und löst `loadExisting()` korrekt
  über `setProps({ modelValue: true })` aus statt über `immediate`-Mount,
  was dem echten Aufrufverhalten in `AnamnesisView.vue::editResponse()`
  entspricht. Fehlerfall-Test prüft zusätzlich, dass `getQuestions` bei
  fehlgeschlagenem `getById()` *nicht* aufgerufen wird. Laut `task-T02.notes.md`
  wurde der Test zusätzlich durch temporären Revert von T01 verifiziert.
  Eigene Testausführung bestätigt: beide Tests grün
  (`npx vitest run src/components/anamnesis/AnamnesisFormModal.test.ts`),
  `npx eslint` auf beiden geänderten Dateien liefert nur vorbestehende
  Warnings (keine neuen Errors/Warnings durch den Diff).
- Keine Backend-Dateien im Diff, PHP-Kompatibilität daher nicht betroffen
  (Diff beschränkt sich auf `frontend/`, `.gitignore` und openspec-Artefakte).
- `TESTING.md` ist ausschließlich auf Pest/Backend-Tests ausgelegt; für den
  hier vorliegenden Vitest-Test gibt es keine abweichenden, verbindlichen
  Projekt-Konventionen — Stil wurde stattdessen korrekt am bestehenden
  Geschwister-Test `AnamnesisTemplateFormModal.test.ts` ausgerichtet
  (`mount`+`flushPromises`, `vi.mock('@/api/anamnesis', ...)`, verschachtelte
  `describe`/`it`).
