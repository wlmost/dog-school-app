# Triage: Fragetyp `multiselect` in Anamnese-Templates ist Enum-Leiche ohne Implementierung

**Pfad:** standard
**Geschätzter Umfang:** Backend (PHP: 2-3 Dateien je nach gewählter
Lösungsrichtung, ggf. + 1 neue Migration) und Frontend (TypeScript/Vue:
2 Komponenten). Zwei Sprach-Stacks betroffen.
**Risiko:** mittel — berührt eine DB-Enum-Spalte, die laut Migrationsdatum
(`2025_12_22`) bereits vor längerer Zeit erstellt wurde und daher
vermutlich schon in Demo/Produktion deployed ist (Shared Hosting, MySQL).
Jede Änderung am Enum-Wertebereich erfordert eine **neue** Migration
(bestehende Migrationsdateien werden nicht editiert) und ist laut
`CLAUDE.md` Abschnitt 4.2/7 als DB-kritische Task zu kennzeichnen.
Zusätzliches Restrisiko: unklar, ob in Demo/Produktion bereits reale
`multiselect`-Antwortdaten existieren (sehr unwahrscheinlich, da UI den
Typ nie erzeugen konnte — aber nicht per Code verifizierbar, siehe unten).
**Klarheit:** mehrdeutig — der technische Befund ist eindeutig, aber die
richtige Lösungsrichtung (vollständig implementieren vs. Enum-Wert
entfernen) ist eine Produktentscheidung, die der Architekt/User treffen
sollte, bevor ein Change aufgesetzt wird.

## Anforderung (Zusammenfassung)

Der Fragetyp `multiselect` ist in der DB-Enum und in beiden Server-seitigen
Validierungen als gültiger `questionType` für Anamnese-Templates gelistet,
wird aber nirgends in der Anwendung tatsächlich unterstützt: weder im
Backend-Model noch im Frontend-Template-Editor noch im
Frontend-Ausfüll-Formular. Eine `multiselect`-Frage lässt sich im Editor
nicht mit Optionen anlegen und wird beim Ausfüllen gar nicht gerendert.
Gefunden wurde der Bug beim manuellen Testen eines importierten Templates
mit einer `multiselect`-Frage ("Bevorzugte Lernform") im Rahmen des
(bereits archivierten) Changes `add-anamnesis-template-sharing-and-json-import`.

## Bestandsaufnahme im Repo (geprüfte Referenzen)

Alle unten genannten Fundstellen wurden selbst gelesen und gegengeprüft
(nicht blind aus dem Auftrag übernommen). Eine Korrektur gegenüber der
Aufgabenstellung: Punkt 3 unten.

1. `backend/database/migrations/2025_12_22_184952_create_anamnesis_questions_table.php:18`
   — bestätigt: `$table->enum('question_type', ['text', 'textarea',
   'select', 'multiselect', 'checkbox', 'radio', 'file'])`.
2. `backend/app/Support/AnamnesisTemplatePayload.php:37` — bestätigt:
   `'questions.*.questionType' => ['required', 'string',
   'in:text,textarea,select,multiselect,checkbox,radio,file']`. Dieselbe
   Regel wird von `StoreAnamnesisTemplateRequest` (nutzt
   `AnamnesisTemplatePayload::rules()`) und von
   `UpdateAnamnesisTemplateRequest.php:46` übernommen bzw. dupliziert
   (identische `in:`-Liste, bestätigt).
3. **Korrektur:** `backend/app/Models/AnamnesisQuestion.php` hat **keine**
   Methode `hasOptions()`. Die tatsächliche Methode heißt
   `isMultipleChoice()` (Zeile 84-87):
   `return in_array($this->question_type, ['radio', 'checkbox', 'select']);`
   — `multiselect` fehlt dort, der fachliche Befund aus dem Auftrag
   ("Model behandelt multiselect-Fragen serverseitig so, als hätten sie
   keine Optionen") ist korrekt, nur der Methodenname war falsch benannt.
   Per Grep (`grep -rn "hasOptions" backend/app backend/tests`) keine
   Treffer — `hasOptions()` existiert an keiner Stelle im Code.
4. `backend/database/factories/AnamnesisQuestionFactory.php:20,26` —
   bestätigt: `fake()->randomElement(['text', 'textarea', 'select',
   'radio', 'checkbox'])`, nie `multiselect` oder `file`.
   `grep -rn "multiselect" backend/tests` liefert **keine Treffer** —
   es gibt tatsächlich keinerlei Testabdeckung für `multiselect`.
5. `frontend/src/components/anamnesis/AnamnesisTemplateFormModal.vue:143-148`
   — bestätigt: Dropdown-Optionen sind `text`, `textarea`, `radio`,
   `select`, `checkbox` ("Mehrfachauswahl"). Kein `multiselect`-Eintrag.
   Das TypeScript-Interface `Question` (Zeile 237) listet den Typ sogar
   explizit als Union `'text' | 'textarea' | 'radio' | 'select' |
   'checkbox'` — `multiselect` ist nicht Teil des Typs, würde also auch
   bei TS-Compile-Zeit auffallen, falls man ihn clientseitig setzen wollte.
6. `frontend/src/components/anamnesis/AnamnesisTemplateFormModal.vue:164`
   — bestätigt: `v-if="['radio', 'select', 'checkbox'].includes(question.question_type)"`
   — kein Options-Editor für `multiselect`.
7. `frontend/src/components/anamnesis/AnamnesisTemplateFormModal.vue:280`
   (nicht 273-285 wie im Auftrag geschätzt, aber dieselbe `isValid`-Computed-Funktion,
   Block beginnt Zeile 273) — bestätigt: Options-Pflichtprüfung ebenfalls
   nur für `['radio', 'select', 'checkbox']`.
8. `frontend/src/components/anamnesis/AnamnesisFormModal.vue:73-131` —
   bestätigt: `v-if`/`v-else-if`-Kette deckt `text` (75), `textarea` (85),
   `radio` (94), `select` (109), `checkbox` (121) ab — kein Zweig für
   `multiselect`. Eine solche Frage wird beim Ausfüllen kommentarlos
   übersprungen (keine Eingabe möglich, auch kein Hinweis/Fehler).

## Zusätzliche Analyse: Ist `checkbox` bereits "multiselect"?

Wie vom Auftrag gefordert, geprüft: `checkbox` ist im Backend **bereits
als Mehrfachauswahl aus einer Optionsliste** implementiert, nicht als
einzelne Ja/Nein-Checkbox:

- `frontend/src/components/anamnesis/AnamnesisFormModal.vue:202` —
  `const checkboxAnswers = ref<Record<number, string[]>>({})` — pro Frage
  ein **Array** von ausgewählten Optionen.
- `AnamnesisFormModal.vue:121-131` — rendert für `checkbox` eine Liste von
  `<input type="checkbox">` pro Option (`v-for="option in getOptions(question)"`),
  nicht eine einzelne Checkbox.
- `AnamnesisFormModal.vue:278` — beim Speichern:
  `answerValue = JSON.stringify(checkboxAnswers.value[question.id] || [])`
  — die Antwort wird als JSON-Array mehrerer gewählter Werte abgelegt.
- `backend/tests/Feature/AnamnesisResponsePdfTest.php:56-61,101-103` —
  bestätigt im Test-Setup: eine `checkbox`-Frage "Welche Kommandos
  beherrscht Ihr Hund?" mit `options: ['Sitz', 'Platz', 'Bleib', 'Hier',
  'Fuß']` bekommt als Antwort
  `answer_value => json_encode(['Sitz', 'Platz', 'Hier'])` — drei von
  fünf Optionen gleichzeitig ausgewählt.

**Schlussfolgerung:** `checkbox` deckt im gesamten Code-Pfad (Model,
Validierung, Editor, Ausfüll-Formular, Speicherformat als JSON-Array,
PDF-Export) exakt das ab, was man normalerweise unter "multiselect"
(Mehrfachauswahl aus einer Optionsliste) versteht. Es gibt aktuell
**keine** erkennbare funktionale Lücke, die ein zusätzlicher,
eigenständiger `multiselect`-Typ schließen würde — anders als z. B. ein
natives `<select multiple>`-Dropdown (kompakter als eine Checkbox-Liste
bei vielen Optionen), was aber nirgends im Repo (Issue, Spec, Kommentar)
als gewünschtes UX-Ziel dokumentiert ist. Das ist eine **ungeprüfte
Annahme meinerseits** über die ursprüngliche Absicht — im Repo selbst
findet sich keine Dokumentation, warum `multiselect` zusätzlich zu
`checkbox` in die Enum aufgenommen wurde.

## Risikohinweise für den Architekten

- **DB-bezogene Task (CLAUDE.md Abschnitt 7, Projektspezifische
  Workflow-Regeln):** Jede Änderung am Enum-Wertebereich erfordert eine
  neue Migration, die explizit als MySQL- **und** Postgres-kompatibel zu
  kennzeichnen ist (Abschnitt 4.2). `ALTER TABLE ... MODIFY COLUMN` mit
  Enum-Änderung ist auf MySQL und Postgres syntaktisch unterschiedlich
  (Postgres kennt in Laravel-Migrations ohnehin kein natives Enum auf
  DB-Ebene in gleicher Form) — Architekt muss das im `design.md`
  gesondert ausweisen.
- **Falls Enum-Wert entfernt wird:** Prüfen, ob in Demo/Produktion
  bereits Templates mit `question_type = 'multiselect'` existieren
  (nicht aus dem Code heraus verifizierbar, nur per DB-Abfrage beim
  Hoster). Da die UI diesen Typ nie erzeugen konnte, ist das
  unwahrscheinlich, aber nicht auszuschließen (z. B. über den
  JSON-Template-Import, der laut `backend/app/Services/
  AnamnesisTemplateImportParser.php` denselben `AnamnesisTemplatePayload::rules()`
  nutzt und `multiselect` als Importwert akzeptieren würde).
- **Falls `multiselect` vollständig implementiert wird:** Betroffene
  Dateien wären mindestens `AnamnesisQuestion::isMultipleChoice()`,
  `AnamnesisTemplateFormModal.vue` (Dropdown + Options-Editor + `isValid`
  + TS-Union-Type), `AnamnesisFormModal.vue` (neuer Render-Zweig +
  Antwort-Speicherung), `AnamnesisQuestionFactory.php` (Testdaten), plus
  neue/erweiterte Tests (PHPUnit/Pest + Vitest). Offene Designfrage: Soll
  `multiselect` als natives `<select multiple>` gerendert werden (echter
  UX-Mehrwert gegenüber `checkbox`) oder als weitere Checkbox-Liste
  (dann de facto Code-Duplikat von `checkbox`)?

## Rückfragen an den User

- Soll `multiselect` als **eigenständiger** Fragetyp mit eigenem UX
  (z. B. natives Mehrfachauswahl-Dropdown) implementiert werden, oder
  soll der Enum-Wert **entfernt** werden, weil `checkbox` die
  Mehrfachauswahl-Funktion bereits vollständig abdeckt?
- Falls Entfernen gewählt wird: Ist bekannt/auszuschließen, dass in
  Demo- oder Produktionsdatenbanken bereits `multiselect`-Fragen
  existieren (z. B. durch einen früheren manuellen DB-Eintrag oder einen
  Import)? Das wäre vor einer Migration zu prüfen.

## Entscheidung des Users (2026-12-15)

- **Lösungsrichtung:** Enum-Wert `multiselect` entfernen. `checkbox`
  bleibt der einzige Mehrfachauswahl-Typ; keine Parallel-Implementierung.
- **Bestandsdaten-Check:** User schließt aus, dass in Demo- oder
  Produktionsdatenbanken bereits Fragen mit `question_type = 'multiselect'`
  existieren (UI konnte den Typ nie erzeugen, kein bekannter Import-Fall).
  Der Architekt muss daher keine Daten-Migration/-Bereinigung für
  Bestandsdaten einplanen, sollte das aber in `design.md` als Annahme
  dokumentieren statt stillschweigend vorauszusetzen.

## Empfohlene nächste Aktion

**Empfehlung des Triage-Agenten (keine Entscheidung, nur Vorschlag an
Architekt/User):** Die schlankere Alternative — Enum-Wert `multiselect`
entfernen und in allen Validierungen/Doku auf `checkbox` als den
etablierten Mehrfachauswahl-Typ verweisen — erscheint vorzugswürdig,
**weil** `checkbox` nachweislich (siehe Analyse oben) bereits exakt die
Funktion erfüllt, die `multiselect` bieten würde, und eine vollständige
Parallel-Implementierung voraussichtlich zu dauerhaft verwirrender
Doppelfunktionalität ohne erkennbaren Mehrwert führen würde. Die
Entscheidung hängt aber von einer nicht aus dem Code ableitbaren
Produktabsicht ab und sollte daher explizit vom User bestätigt werden,
bevor der Architekt den Change aufsetzt.

Nächster Schritt: **`@architect`**, nachdem der User die beiden
Rückfragen oben beantwortet hat. Der volle Workflow (Architekt → Skeptiker
→ User-Gate 1 → Feature-Branch → `dev-php`/`dev-typescript` → Reviewer +
Tester → User-Gate 2) ist angemessen, da zwei Sprach-Stacks, eine
potenzielle Migration und eine vorab zu klärende Produktentscheidung
beteiligt sind — kein Trivial-Fix.
