# Review: T05

**Gesamtempfehlung:** ok (mit einem dokumentations-/Risiko-Hinweis, siehe "Sollte")

## Muss (blockiert Abnahme)

Keine.

## Sollte (vor Merge erledigen, kann diskutiert werden)

- **[Testbarkeit/Prozess]** `backend/app/Http/Controllers/AnamnesisTemplateController.php` (neue `import()`/`createTemplateWithQuestions()`), kein zugehöriger permanenter Test: Der zentrale, sicherheitskritische Endpunkt des gesamten Changes (Privilege-Escalation-Fix + neuer Upload-Pfad) ist aktuell ausschließlich über einen gelöschten, nicht reproduzierbaren Smoke-Test verifiziert (`task-T05.notes.md`, Abschnitt "Bewusste Scope-Entscheidungen"). Das ist **vertretbar, kein Muss-Befund**, weil:
  - `tasks.md` weist T05s Testabdeckung explizit und schon bei Architekt-Planung (vor Gate 1) `T13` zu (`tasks.md:340-348`: "Abhängigkeiten: T02, T05, T07, T08" und AC "Jedes Akzeptanzkriterium aus T02, T05, T07, T08 hat mindestens einen zugehörigen automatisierten Testfall") — anders als im genannten T06-Fall ist die Abdeckung hier nicht implizit/zufällig, sondern 1:1 benannt.
  - T05s eigener "Dateien"-Abschnitt (`tasks.md:129-131`) listet bewusst keine Testdatei — der Entwickler hat sich an die vorgegebene Aufgabenteilung gehalten, nicht eigenmächtig Tests weggelassen.
  - Der gesamte Task-Rest (T06–T08) wird laut Workflow (`WORKFLOW.md` Schritt 8–10) noch vor Gate 2 im selben Feature-Branch abgearbeitet; T13 landet also vor jedem Merge/Release, nicht erst danach — das Zeitfenster ohne Testschutz bleibt auf die laufende Entwicklung dieses einen Branches begrenzt.

  **Trotzdem**: Bis T13 existiert für Commits, die zwischen jetzt und T13 denselben Controller/dieselbe Policy anfassen (T06 ändert `AnamnesisTemplate.php`, T07/T08 ändern denselben `AnamnesisTemplateController.php`), **keine** automatisierte Regression gegen die Privilege-Escalation-Fixes aus T03/T05 (z. B. `trainer_id`/`is_default` ausschließlich rollenbasiert). Ein Merge-Konflikt oder eine unbedachte Änderung in T06–T08 am selben Controller könnte diesen Fix unbemerkt zurückdrehen, bis T13 es auffängt. Empfehlung: In `task-T13.notes.md`/bei Task-Start explizit sicherstellen, dass **alle 8** T05-Akzeptanzkriterien einzeln (nicht nur stichprobenartig) in `AnamnesisTemplateImportTest.php` abgebildet werden, inklusive der beiden rollenbasierten Herkunfts-Fälle (Admin/Trainer) und des Storage-Leer-Regressionstests. Kein Grund, T05 deswegen zurückzuweisen — aber T13 darf nicht stillschweigend ausgedünnt werden.

## Könnte (optional, Verbesserung)

- **[Robustheit]** `backend/app/Http/Controllers/AnamnesisTemplateController.php:106` (`import()`): `$request->file('file')` wird ungeprüft an `AnamnesisTemplateImportParser::parse(UploadedFile $file)` übergeben. Da `ImportAnamnesisTemplateRequest::rules()` `file` als `required`+`file` validiert, ist das praktisch immer eine `UploadedFile`-Instanz — dennoch wäre ein expliziter Null-Check (oder `$request->file('file')` mit `??` Fallback auf eine aussagekräftige Exception) eine zusätzliche Verteidigungslinie gegen einen 500er statt 422er, falls sich das FormRequest-Verhalten in einer künftigen Laravel-Version ändert. Nicht blockierend, da aktuelles Verhalten korrekt ist.

## Lob (kurz, was gut gelöst wurde)

- **[Sicherheit]** `createTemplateWithQuestions()` (`AnamnesisTemplateController.php:120-137`) leitet `trainer_id`/`is_default` nachweislich ausschließlich aus `$user->isAdmin()` ab — verifiziert, dass kein verbleibender Codepfad (`AnamnesisTemplatePayload`, `StoreAnamnesisTemplateRequest`, `UpdateAnamnesisTemplateRequest`) `isDefault`/`is_default` noch aus Client-Input liest, trotz der Tatsache, dass `StoreAnamnesisTemplateRequest::validatedSnakeCase()` weiterhin ein `trainer_id`-Feld vorbefüllt (das wird unconditional überschrieben). Der Privilege-Escalation-Fix ist wasserdicht.
- **[Korrektheit]** `import()` ruft `$this->authorize('create', AnamnesisTemplate::class)` konsequent **vor** dem Parser-Aufruf (`AnamnesisTemplateController.php:104-107`) — ein Customer erreicht den Parser nie, Policy-Verweigerung liefert 403 ohne jede Dateiverarbeitung.
- **[Lesbarkeit/Begründung]** `ImportAnamnesisTemplateRequest` dokumentiert die bewusste Nicht-Verwendung von `mimes:json` direkt im Docblock mit nachvollziehbarer Begründung (inkonsistente Client-MIME-Types für `.json`); die tatsächliche Validierung erfolgt sinnvollerweise über den echten `json_decode()`-Versuch im Parser (T04) statt über eine fehleranfällige MIME-Heuristik.
- **[Exception-Handling]** `AnamnesisTemplateImportException` wird im Controller sauber auf HTTP 422 mit einer sprechenden, aus der Validierung abgeleiteten Nachricht gemappt (`AnamnesisTemplateController.php:108-110`), ohne interne Details (Stacktrace, Dateipfade) zu leaken.
- **[Routing]** Die Platzierung von `POST /anamnesis-templates/import` nach dem `apiResource`-Eintrag (`backend/routes/api.php:152-153`) ist tatsächlich unkritisch: `apiResource` registriert für `POST` ausschließlich den Pfad `/anamnesis-templates` (ohne `{anamnesisTemplate}`-Parameter) für `store()` — anders als beim bekannten `GET {id}`-Fallstrick gibt es hier keine Wildcard-Route, die `/anamnesis-templates/import` fälschlich abfangen könnte. Die Begründung in `task-T05.notes.md` ist korrekt, unabhängig von der Deklarationsreihenfolge.
- **[Regression]** `store()` bleibt für Trainer funktional unverändert (weiterhin `trainer_id = eigene ID`, `is_default = false`) und funktioniert jetzt zusätzlich korrekt für Admin — der einzige angepasste Bestandstest (`AnamnesisTemplateApiTest.php`) wurde nachvollziehbar umbenannt und korrigiert, mit klarer Kommentar-Begründung, warum sich das erwartete Verhalten ändert (T05-Scope statt T03-Scope).
