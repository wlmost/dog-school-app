# Notes T01: Bestehende Antworten beim Bearbeiten nachladen

## Änderung

`frontend/src/components/anamnesis/AnamnesisFormModal.vue:232-264`
(`loadExisting()`) umgebaut: statt `props.anamnesisResponse` (das
unvollständige Listen-Objekt aus `index()`, dem die eager-geladene
`answers`-Relation fehlt) direkt zu verwenden, wird jetzt zuerst per
`anamnesisResponsesApi.getById(props.anamnesisResponse.id)` die
vollständige Antwort nachgeladen. `form.value.dogId`/`form.value.templateId`
sowie die Befüllung von `answers.value`/`checkboxAnswers.value` erfolgen
ausschließlich aus dieser frisch geladenen `fullResponse`, nicht mehr aus
den Props. Die gesamte Funktion ist jetzt in einen `try`/`catch`
eingebettet; im Fehlerfall wird `error.value = 'Fehler beim Laden der
bestehenden Antworten'` gesetzt und per `console.error(err)` geloggt —
identisch zum bestehenden Muster in `loadTemplate()` derselben Datei
(Zeile 275-283 nach dem Umbau).

Die Implementierung folgt exakt der Code-Skizze aus `design.md` (Zeilen
12-42) und ist strukturell identisch zu
`AnamnesisDetailModal.vue::loadDetails()` (Zeile 139-150), das bereits
dasselbe Nachlade-Muster für denselben Listen-vs-Detail-Datenunterschied
verwendet.

## Verifizierte Annahmen aus Spec/Design

- `anamnesisResponsesApi.getById(id)` liefert ein `AnamnesisResponse` mit
  typisiertem `answers?: AnamnesisAnswer[]`
  (`frontend/src/api/anamnesis.ts:28-50`, `188-191`) — keine Typanpassung
  nötig.
- Fehleranzeige im Template existiert bereits (`v-if="error"`,
  `AnamnesisFormModal.vue:25-26`) — keine Template-Änderung nötig.
- `editResponse()` in `AnamnesisView.vue:320-323` ist der einzige Aufrufer
  des Bearbeiten-Modus (siehe `verification.md`) — kein weiterer Code
  betroffen.
- Erstellen-Modus unverändert: `loadExisting()` wird weiterhin nur
  aufgerufen, wenn `props.anamnesisResponse` truthy ist
  (`watch`-Handler, Zeile 212-219, unverändert).

## Bewusst nicht behoben (out of scope laut Aufgabenstellung)

Der von `skeptic` in `verification.md` ("Lücken") dokumentierte
fire-and-forget-`watch`-Handler ohne Guard gegen ein zwischenzeitlich
geändertes `props.anamnesisResponse` (Race Condition bei schnellem
Modal-Wechsel) wurde **nicht** verändert — das ist ein vorbestehendes
Pattern (auch in `loadTemplate()` und `AnamnesisDetailModal.vue` vorhanden)
und explizit nicht Teil von T01. Ein trivialer Fix ohne Scope-Erweiterung
war nicht ersichtlich (würde einen Request-Token/AbortController oder
einen Vergleich der zuletzt angeforderten ID nach `await` erfordern —
das wäre ein eigener, non-trivialer Change).

## QA-Ergebnisse (`frontend/`)

- `npm run lint`: 0 Errors, 3285 Warnings (alles vorbestehende
  Formatierungs-/`any`-Warnings in anderen Dateien bzw. Template-Zeilen
  dieser Datei, die nicht Teil der Änderung sind — explizit gegen die
  betroffenen Zeilen 232-264 geprüft: keine neuen Warnings durch den
  Fix selbst). Keine Baseline-Datei vorhanden, daher Abgleich manuell
  per Diff der Lint-Ausgabe für diese Datei.
- `npx vitest run` (volle Suite): 33 Test-Dateien, 415 Tests, alle grün.
  Keine Testdatei für `AnamnesisFormModal.vue` vorhanden (T02 folgt
  separat).
- `npm run build` (`vue-tsc -b && vite build`): erfolgreich, keine
  TypeScript-Fehler, kein zusätzlicher Build-Warning-Output bezogen auf
  diese Datei. `dist/` ist gitignored, kein Cleanup nötig.

## Offene Punkte für Folge-Tasks

- T02 (neue Testdatei `AnamnesisFormModal.test.ts`) steht noch aus —
  nicht Teil dieser Task.
- Die oben genannte Race-Condition-Lücke bleibt bestehen (vorbestehend,
  nicht in Scope).
