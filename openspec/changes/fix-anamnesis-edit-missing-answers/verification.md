# Verification: fix-anamnesis-edit-missing-answers

**Gesamtstatus:** ok

## Schritt 0: openspec validate

```
$ openspec validate fix-anamnesis-edit-missing-answers --strict
Change 'fix-anamnesis-edit-missing-answers' is valid
```

Strukturell valide. Weiter mit Realitätsabgleich.

## Bestätigt

- `proposal.md` Z.10-12: `editResponse(response)` übergibt das Listen-Objekt
  direkt als `selectedResponse` → bestätigt in
  `frontend/src/views/anamnesis/AnamnesisView.vue:320-323`
  (`function editResponse(response: AnamnesisResponse) { selectedResponse.value = response; showFormModal.value = true }`).
- `proposal.md` Z.13-15 / `design.md`: `index()` lädt nur
  `['dog.customer', 'template', 'completedBy']` eager, `answers` fehlt →
  bestätigt in `backend/app/Http/Controllers/AnamnesisResponseController.php:32-33`.
- `proposal.md` Z.18-20: `AnamnesisResponseResource.php:38` liefert
  `'answers' => AnamnesisAnswerResource::collection($this->whenLoaded('answers'))`
  → Zeile bestätigt. Funktionale Konsequenz für den Fix identisch zur
  Behauptung (siehe aber "Widerlegt" unten zur genauen Semantik).
- `proposal.md` Z.21-24 / `design.md` Z.5-9: `AnamnesisFormModal.vue::loadExisting()`
  iteriert über `props.anamnesisResponse.answers` und befüllt
  `answers.value`/`checkboxAnswers.value` nur wenn dieses Feld truthy ist →
  bestätigt exakt in `frontend/src/components/anamnesis/AnamnesisFormModal.vue:232-255`
  (Funktionsgrenzen exakt wie in `design.md`/`tasks.md` zitiert).
- `proposal.md` Z.27-28 / `design.md` Z.44-46: `AnamnesisDetailModal.vue::loadDetails()`
  lädt per `anamnesisResponsesApi.getById(props.anamnesisResponse.id)` frisch
  nach → bestätigt exakt in `frontend/src/components/anamnesis/AnamnesisDetailModal.vue:139-150`.
- `proposal.md` Z.29-31 / `design.md` Z.55-59: `show()` lädt
  `['dog.customer', 'template.questions', 'completedBy', 'answers.question']`
  eager → bestätigt in
  `backend/app/Http/Controllers/AnamnesisResponseController.php:125-137`
  (exakter Zeilenbereich wie zitiert, inkl. Docblock).
- `design.md` Z.60-64: `AnamnesisAnswerResource.php` liefert camelCase-Felder
  `id, responseId, questionId, questionText, answerValue, question` →
  bestätigt in `backend/app/Http/Resources/AnamnesisAnswerResource.php:18-30`.
- `proposal.md`/`design.md`: `anamnesisResponsesApi.getById` existiert,
  Signatur `getById(id: number)`, liefert `response.data.data` vom Typ
  `AnamnesisResponse` → bestätigt in `frontend/src/api/anamnesis.ts:188-191`
  (exakt wie in `design.md` zitiert, Zeile 188-191 korrekt — Datei enthält
  **zwei** `getById`-Methoden, die zweite bei Zeile 188 gehört nachweislich
  zu `export const anamnesisResponsesApi = { ... }` ab Zeile 175, nicht zur
  `anamnesisTemplatesApi.getById` bei Zeile 81).
- `design.md`/`proposal.md`: Interface `AnamnesisResponse` kennt
  `answers?: AnamnesisAnswer[]` → bestätigt in
  `frontend/src/api/anamnesis.ts:28-41` (Interface-Körper endet bei Zeile 41,
  schließende Klammer Zeile 42 — siehe "Widerlegt" zur genauen Zeilenangabe
  `28-50`).
- `design.md` Z.105-109: Referenz auf archivierten Change
  `fix-duplicate-event-listener-registration` mit demselben
  Capability-Muster → Verzeichnis existiert:
  `openspec/changes/archive/2026-08-13-fix-duplicate-event-listener-registration/`
  (per `ls` bestätigt, Datei `design.md` darin vorhanden).
- `proposal.md` Z.51-53 / `design.md` Z.76-79: Keine Testdatei
  `AnamnesisFormModal.test.ts` vorhanden → bestätigt per Verzeichnislisting
  `frontend/src/components/anamnesis/` (enthält nur
  `AnamnesisDetailModal.vue`, `AnamnesisFormModal.vue`,
  `AnamnesisTemplateFormModal.{vue,test.ts}`,
  `AnamnesisTemplateImportButton.{vue,test.ts}`,
  `AnamnesisTemplateSharingModal.{vue,test.ts}` — keine
  `AnamnesisFormModal.test.ts`).
- `tasks.md` T02: Testkonventionen "analog zu `AnamnesisTemplateFormModal.test.ts`
  (Vue Test Utils `mount` + `flushPromises`, `vi.mock('@/api/anamnesis', ...)`)"
  → bestätigt in `frontend/src/components/anamnesis/AnamnesisTemplateFormModal.test.ts:1-35`
  (nutzt exakt `mount`, `flushPromises`, `vi.mock('@/api/anamnesis', ...)`).
- `design.md` Z.74-79 "einzige zu ändernde Bestandsdatei": Grep über
  `frontend/src` bestätigt, dass `AnamnesisFormModal` nur von
  `AnamnesisView.vue` importiert/verwendet wird (Zeilen 190, 225, 320) —
  es gibt keinen zweiten Aufrufer von `editResponse()` bzw. des Modals im
  Bearbeiten-Modus, der von T01 unbemerkt mitbetroffen wäre.
- `design.md` Z.55-59 "Kein Backend-Change nötig": Resource-Felder
  `questionId`/`answerValue` entsprechen exakt dem, was `loadExisting()`
  erwartet (`answer.questionId`, `answer.answerValue`) → bestätigt per
  Abgleich `AnamnesisAnswerResource.php:18-30` gegen
  `AnamnesisFormModal.vue:242-252`.
- Fehlerdarstellung: `design.md`/`tasks.md` setzen voraus, dass `error.value`
  im Template bereits sichtbar gemacht wird → bestätigt in
  `AnamnesisFormModal.vue:25-26` (`v-if="error"` rendert `{{ error }}`),
  d. h. der vorgeschlagene Fehlerpfad in `loadExisting()` benötigt keine
  zusätzliche Template-Änderung.

## Widerlegt

- `proposal.md` Z.19-20: "`AnamnesisResponseResource.php:38` liefert dadurch
  für Listen-Items immer eine leere `answers`-Collection
  (`$this->whenLoaded('answers')` ohne geladene Relation → `[]`)" — **so
  nicht korrekt.** Laut Laravel-Quellcode
  (`backend/vendor/laravel/framework/src/Illuminate/Http/Resources/ConditionallyLoadsAttributes.php:73-93`,
  `JsonResource.php:80-86`, `DelegatesToResource.php:149` `__call`) wird bei
  nicht geladener Relation `whenLoaded()` zu einer `MissingValue`-Instanz;
  `removeMissingValues()` entfernt daraufhin den gesamten Schlüssel
  `'answers'` aus dem resultierenden Array — das JSON-Objekt hat dann
  **gar kein** `answers`-Feld (nicht vorhanden/`undefined` im Frontend),
  statt eines leeren Arrays `[]`. Funktional bleibt die Fix-Begründung
  intakt: `if (props.anamnesisResponse.answers)` in
  `AnamnesisFormModal.vue:241` ist für `undefined` genauso falsy wie für
  `[]`, der Bug-Mechanismus und der vorgeschlagene Fix sind davon nicht
  betroffen. Es handelt sich um eine technisch ungenaue Nebenbehauptung,
  keine Fehlannahme, die den Fix selbst falsch macht.
- `design.md` Z.49-50: Zitat-Kommentar in `AnamnesisView.vue` wird auf
  "Zeile 393-397" verortet. Tatsächlich beginnt die Funktion
  `openSharingModal` bei Zeile 393, `try {` bei 394, der eigentliche
  Kommentar "Die Listen-Antwort (index()) enthält kein
  sharedWithTrainerIds ..." liegt bei Zeile 395-397 (bestätigt per
  `sed -n '392,398p'`). Geringfügige Off-by-zwei-Ungenauigkeit in der
  Zeilenangabe, Kommentarinhalt selbst korrekt wiedergegeben.
- `design.md` Z.65-67: Interface `AnamnesisResponse` wird mit Zeilenbereich
  "28-50" zitiert. Tatsächlich endet der Interface-Körper bei Zeile 41,
  schließende Klammer `}` bei Zeile 42 (bestätigt per Read). Zeilen 43-50
  gehören bereits zum nachfolgenden Interface `AnamnesisAnswer`. Geringfügig
  zu weiter Zeilenbereich, Kerninhalt (`answers?: AnamnesisAnswer[]`
  vorhanden) korrekt.

## Nicht auffindbar

- Keine. Alle konkreten, prüfbaren Code-Behauptungen in `proposal.md`,
  `design.md` und `tasks.md` konnten anhand existierender Dateien
  verifiziert oder widerlegt werden.

## Neue Elemente (Plausibilität)

- `proposal.md`/`tasks.md` T02: legt
  `frontend/src/components/anamnesis/AnamnesisFormModal.test.ts` neu an →
  Pfad konsistent mit bestehenden Geschwister-Testdateien im selben
  Verzeichnis (`AnamnesisTemplateFormModal.test.ts` u. a.), kein
  Namenskonflikt (per Verzeichnislisting bestätigt).
- `design.md`: neue Capability `anamnesis-response-edit-prefill` unter
  `openspec/changes/fix-anamnesis-edit-missing-answers/specs/anamnesis-response-edit-prefill/spec.md`
  → Verzeichnis `openspec/specs/anamnesis-response-edit-prefill/` existiert
  noch nicht (kein Namenskonflikt mit bestehenden Capabilities, insbesondere
  nicht mit `anamnesis-response-display-fields`, das laut `design.md`
  bewusst nicht erweitert wird). Abgrenzung ist nachvollziehbar: die
  bestehende Capability betrifft ausschließlich `AnamnesisResponseResource`-
  Felder, nicht Frontend-Formularverhalten.

## Lücken / Vollständigkeitsprüfung der Tasks

- **Race Condition beim schnellen Reopen nicht adressiert:** Der `watch`
  auf `props.modelValue` in `AnamnesisFormModal.vue:212-219` ruft
  `loadExisting()` ohne `await` auf (fire-and-forget) und ohne Guard gegen
  ein zwischenzeitlich geändertes `props.anamnesisResponse`. Schließt der
  Trainer das Formular während `getById()` noch läuft und öffnet es sofort
  für eine andere Anamnese-Antwort, könnte die spätere Antwort der ersten
  `getById()`-Anfrage das Formular der zweiten überschreiben. Weder
  `design.md` noch `tasks.md` (T01-Akzeptanzkriterien) adressieren diesen
  Fall explizit. Dies ist ein vorbestehendes Pattern (dieselbe Schwäche
  existiert bereits analog in `loadTemplate()` derselben Datei und in
  `AnamnesisDetailModal.vue::loadDetails()`), also keine durch diesen Change
  neu eingeführte Regression, aber auch keine durch T01/T02 geschlossene
  Lücke.
- **`isEditMode`/`resetForm()`-Zusammenspiel nicht in Akzeptanzkriterien
  geprüft:** T01 verlangt, dass im Erstellen-Modus `loadExisting()` nicht
  aufgerufen wird — das ist laut `AnamnesisFormModal.vue:212-219` bereits
  der Fall (`if (props.anamnesisResponse) { loadExisting() }`), unabhängig
  vom Fix. Die Akzeptanzkriterien testen damit teilweise unverändertes
  Bestandsverhalten mit, was für T02 unschädlich, aber redundant zur
  eigentlichen Bugfix-Prüfung ist.
- **Einziger Aufrufer bestätigt:** Die in der Aufgabenstellung angefragte
  Prüfung "Auswirkung auf andere Aufrufer von `editResponse()`" ergibt: es
  gibt nur einen Aufrufer (`AnamnesisView.vue:81/320`), daher keine
  Seiteneffekte auf andere Komponenten zu erwarten.

## Empfehlung

Alle kernrelevanten Code-Behauptungen sind bestätigt; die drei "Widerlegt"-
Punkte sind Ungenauigkeiten in Nebendetails (Zeilenangaben, genaue
JSON-Semantik von `whenLoaded`), die den vorgeschlagenen Fix selbst nicht
in Frage stellen. Die identifizierte Race-Condition-Lücke ist ein
vorbestehendes Pattern im Projekt und kein neu eingeführtes Risiko — sie
sollte dem User für Transparenz genannt werden, ist aber kein
Blocker für User-Gate 1. Spec ist verlässlich genug zum Fortfahren.
