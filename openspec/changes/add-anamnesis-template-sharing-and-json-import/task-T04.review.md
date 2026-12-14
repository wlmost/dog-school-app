# Review: T04

**Gesamtempfehlung:** ok

## Muss (blockiert Abnahme)
(keine)

## Sollte (vor Merge erledigen, kann diskutiert werden)

- **[Korrektheit/API-Design]** `backend/app/Services/AnamnesisTemplateImportParser.php:58-61`:
  `$validator->errors()->first()` liefert nur den **ersten** Validierungsfehler.
  Bei einer Import-Datei mit mehreren ungültigen Feldern (z. B. zwei Fragen,
  denen jeweils `questionText` fehlt) sieht der Trainer pro Upload-Versuch
  nur einen Fehler und muss mehrfach nachbessern. Das entspricht wortgleich
  `design.md` Teil A, Entscheidung 5 (dort bereits als vollständiger
  Code-Entwurf mit `->errors()->first()` enthalten) — es ist also **keine
  Abweichung des Entwicklers**, sondern eine Vorgabe des Architekten. Ich
  flagge es trotzdem, weil T05 (`backend/app/Http/Controllers/
  AnamnesisTemplateController.php`, noch nicht implementiert) diese Message
  1:1 als HTTP-422-Body ausliefert — und T05s Akzeptanzkriterium "HTTP 422
  mit verständlicher Fehlermeldung" dadurch bei Mehrfachfehlern schwächer
  ausfällt als das, was `StoreAnamnesisTemplateRequest` normalerweise liefert
  (Laravel-FormRequests geben standardmäßig **alle** fehlgeschlagenen Felder
  unter `errors` zurück, nicht nur das erste). Für T04 selbst ist das
  Akzeptanzkriterium ("Validierungs-Detail", Singular, siehe `tasks.md:119`)
  erfüllt; für T05/den Architekten wäre zu erwägen, ob
  `$validator->errors()->all()` (ggf. mit `implode()`) für den Import-Pfad
  eine bessere UX wäre. Nicht blockierend für T04.

- **[Dokumentation/Genauigkeit]**
  `backend/tests/Unit/Services/AnamnesisTemplateImportParserTest.php:9-12`:
  Der Kommentar verweist auf einen "tests/Pest.php-Kommentar 'ohne
  Container'". Dieser Wortlaut existiert in `backend/tests/Pest.php` nicht
  (verifiziert per `grep -rn "ohne Container" backend/` — null Treffer in
  `Pest.php`; die Datei enthält an der von `beforeEach`/`extend` unabhängigen
  Stelle nur generisches PHPUnit-Boilerplate, keine Aussage zu "Container").
  Die tatsächliche Quelle der Formulierung ist `TESTING.md` Abschnitt 7.1
  ("`unit` … Unit-Tests ohne DB-Zugriff, **ohne Container** … `tests/Unit/`").
  Der Kommentar wurde wortgleich aus dem Präzedenzfall
  `backend/tests/Unit/Support/DunningFeeScheduleTest.php:9-12` übernommen,
  der denselben ungenauen Verweis trägt — also kein neuer Fehler, aber eine
  Gelegenheit, ihn im Rahmen dieser Task zu korrigieren (Boy-Scout-Regel,
  `TESTING.md`-Kopfzeile: "wer eine alte Test-Datei sowieso anfasst, bringt
  sie bei der Gelegenheit auf den neuen Stand" — hier zumindest der neue,
  kopierte Kommentar). Vorschlag: Verweis auf `TESTING.md` Abschnitt 7.1
  ändern statt auf `tests/Pest.php`.

## Könnte (optional, Verbesserung)

- **[Testbarkeit/Konvention]** Die Gruppe `unit` für einen Test, der über die
  `Validator`-Facade den gebooteten Laravel-Container braucht
  (`uses(TestCase::class)`, `AnamnesisTemplateImportParserTest.php:14`),
  steht im Spannungsfeld mit der wörtlichen `TESTING.md`-Definition von
  `unit` ("ohne DB-Zugriff, **ohne Container**", Abschnitt 7.1, Zeile 248).
  Die gelebte Praxis im Projekt weicht hiervon bereits konsistent ab
  (Präzedenzfall `DunningFeeScheduleTest.php`, ebenfalls Facade-Nutzung ohne
  DB), und dieser Test wendet dasselbe, bereits etablierte Muster korrekt
  an — kein Blocker. Für den Architekten könnte es sich lohnen,
  `TESTING.md` Abschnitt 7.1 um diesen begründeten Ausnahmefall
  ("container-gebunden, aber DB-frei bleibt `unit`") zu ergänzen, damit die
  Tabelle der gelebten Praxis nicht mehr widerspricht.

## Lob (kurz, was gut gelöst wurde)

- 7 statt der in den Akzeptanzkriterien geforderten minimalen Testfälle,
  inkl. sauber getrennter Edge Cases (Skalar statt Objekt, numerisch
  indiziertes Array ohne `name`, fehlendes `questions`-Feld im Erfolgsfall).
- Exakte, 1:1-Umsetzung des in `design.md` Teil A, Entscheidung 5
  vorgegebenen Codes — inkl. sauberer, selbst-dokumentierter Begründung in
  `task-T04.notes.md`, warum die Exception-Klasse bewusst schlanker bleibt
  als der Präzedenzfall `InvoiceOverpaymentException` (kein wiederverwendbarer
  struktureller Kontext vorhanden).
- Kein `json_validate()`, kein `Storage::put()`/`move()` im Diff — beide
  Shared-Hosting-/PHP-8.2-Restriktionen aus `CLAUDE.md` Abschnitt 3/4.1/4.3
  korrekt eingehalten und selbst verifiziert (`composer compat-check`, laut
  Notes `[OK] No errors`).
- Durchgängige DRY-Anwendung von `AnamnesisTemplatePayload::rules()`/
  `::mapToAttributes()` aus T03 — keine Logik-Duplikation gegenüber der
  bestehenden `store()`-Pipeline.
- Gute PHPDoc-Dokumentation mit expliziten, nachprüfbaren Verweisen auf
  `CLAUDE.md`-Abschnitte und den Präzedenzfall — erleichtert künftige Wartung.
