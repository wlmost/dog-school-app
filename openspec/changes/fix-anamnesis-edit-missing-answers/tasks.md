# Tasks für fix-anamnesis-edit-missing-answers

## T01: Bestehende Antworten beim Bearbeiten nachladen
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/components/anamnesis/AnamnesisFormModal.vue`
- **Abhängigkeiten:** keine
- **Beschreibung:** `loadExisting()` (aktuell Zeile 232-255) so anpassen,
  dass die vollständige Anamnese-Antwort beim Öffnen im Bearbeiten-Modus
  per `anamnesisResponsesApi.getById(props.anamnesisResponse.id)` frisch
  nachgeladen wird (analog `AnamnesisDetailModal.vue::loadDetails()`,
  Zeile 139-150), statt `props.anamnesisResponse` direkt zu verwenden.
  `form.value.dogId`/`form.value.templateId` sowie die Befüllung von
  `answers.value`/`checkboxAnswers.value` müssen aus der frisch geladenen
  Antwort erfolgen, nicht aus dem Props-Objekt. Fehlerfall beim Nachladen
  (z. B. Netzwerkfehler, 404 falls die Antwort zwischenzeitlich gelöscht
  wurde) muss `error.value` setzen und `console.error` loggen, analog zum
  bestehenden Muster in `loadTemplate()` in derselben Datei. Details und
  Code-Skizze siehe `design.md`.
- **Akzeptanzkriterien:**
  - [x] Beim Öffnen von `AnamnesisFormModal` im Bearbeiten-Modus wird
        `anamnesisResponsesApi.getById(id)` genau einmal aufgerufen.
  - [x] `answers.value` bzw. `checkboxAnswers.value` werden nach dem
        Öffnen mit den zuvor gespeicherten Antworten befüllt (für
        Text-/Textarea-/Radio-/Select- und Checkbox-Fragen jeweils
        mindestens ein Fall).
  - [x] `form.value.dogId`/`form.value.templateId` entsprechen den
        Werten der frisch geladenen Antwort, nicht denen des
        Listen-Objekts (relevant, falls diese je abweichen könnten).
  - [x] Schlägt `getById()` fehl, wird `error.value` gesetzt und im
        Formular eine Fehlermeldung angezeigt; die Anwendung stürzt nicht
        ab.
  - [x] Der Erstellen-Modus (`props.anamnesisResponse` ist `null`/
        `undefined`) ist unverändert — `loadExisting()` wird dabei
        weiterhin nicht aufgerufen.
  - [x] `npm run lint`, `npm run test`, `npm run build` laufen ohne neue
        Fehler/Warnings durch.

## T02: Vitest-Test für Antworten-Vorbefüllung ergänzen
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/components/anamnesis/AnamnesisFormModal.test.ts` (neu)
- **Abhängigkeiten:** T01
- **Beschreibung:** Neue Testdatei anlegen (aktuell existiert keine
  Testdatei für diese Komponente — verifiziert per Verzeichnislisting
  von `frontend/src/components/anamnesis/`). Konventionen analog zu
  `AnamnesisTemplateFormModal.test.ts` (Vue Test Utils `mount` +
  `flushPromises`, `vi.mock('@/api/anamnesis', ...)`). Der Test muss
  insbesondere den Regressionsfall abdecken, der den ursprünglichen Bug
  reproduziert hätte: `anamnesisResponsesApi.getAll()`/die Props liefern
  eine Antwort **ohne** `answers`, während `anamnesisResponsesApi.getById()`
  dieselbe Antwort **mit** `answers` liefert — der Test muss sicherstellen,
  dass die Formularfelder aus der `getById()`-Antwort befüllt werden, nicht
  aus den (unvollständigen) Props.
- **Akzeptanzkriterien:**
  - [x] Test mountet `AnamnesisFormModal` mit `modelValue: true` und einer
        `anamnesisResponse`-Prop **ohne** `answers`-Feld (simuliert das
        Listen-Objekt aus `index()`).
  - [x] `anamnesisResponsesApi.getById` wird gemockt und liefert dieselbe
        Antwort **mit** befüllten `answers` (mind. ein Text- und ein
        Checkbox-Beispiel) zurück.
  - [x] Test verifiziert, dass nach `flushPromises()` die entsprechenden
        Eingabefelder im DOM die erwarteten Werte zeigen (bzw. die
        internen Formular-Zustände `answers`/`checkboxAnswers` korrekt
        befüllt sind, falls direkter DOM-Zugriff wegen dynamischer
        Fragen-Liste unpraktikabel ist).
  - [x] Test verifiziert, dass `anamnesisResponsesApi.getById` mit der
        korrekten ID aufgerufen wurde.
  - [x] Regressionstest schlägt fehl, wenn T01 zurückgerollt würde (vor
        dem Fix: Formular bliebe leer) — manuell verifiziert durch
        Kurzzeit-Revert von T01 im Zuge der Testentwicklung, danach
        wieder auf den T01-Stand zurück.
  - [x] `npm run test` läuft grün, `npm run lint` und `npm run build`
        ohne neue Fehler/Warnings.
