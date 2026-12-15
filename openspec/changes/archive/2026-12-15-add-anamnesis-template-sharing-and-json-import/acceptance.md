# Abnahme: add-anamnesis-template-sharing-and-json-import

**Status:** bereit-für-user-review

## Geprüftes

- `openspec validate add-anamnesis-template-sharing-and-json-import --strict` → **"Change ... is valid"**, keine strukturellen Fehler.
- `tasks.md`: Alle 13 Tasks (T01–T13) abgehakt, alle 65 einzelnen Akzeptanzkriterien-Checkboxen `[x]`, keine offene `[ ]`.
- `proposal.md`/`design.md`/`specs/*/spec.md` stimmen mit dem implementierten Code überein (stichprobenartig verifiziert, u. a. Policy-Korrektur in `backend/app/Policies/AnamnesisTemplatePolicy.php`, Sharing-Endpunkt `PUT /anamnesis-templates/{id}/shares`, Import-Endpunkt `POST /anamnesis-templates/import`, Sichtbarkeitserweiterung in `index()`/`AnamnesisTemplateResource`).
- Alle 12 `task-T*.review.md` (T01–T12) gelesen und auf "Muss"-Befunde geprüft: 11 von 12 hatten von Anfang an keinen Muss-Befund. **T06 hatte einen Muss-Befund** (Checkbox für den geforderten `sync()`/`attach()`/`detach()`-Test war abgehakt, bevor der Test existierte, und der Verweis auf T13 als Ersatz war zum Review-Zeitpunkt falsch, da T13s eigene Taskbeschreibung T06 nicht auflistet). **Verifiziert, dass dieser Befund inzwischen behoben ist:** `backend/tests/Feature/Domain/AnamnesisTemplateShareTest.php` enthält jetzt die vier fehlenden Tests (`liefert die ueber sharedwithtrainers freigegebenen user-instanzen`, `fuegt einen trainer per attach ...`, `entfernt einen trainer per detach ...`, `ersetzt die komplette freigabe-menge per sync`), committed in `f993f92` ("T06 review findings + relation tests"), Arbeitsverzeichnis für diese Datei ist sauber (`git status` zeigt keine Änderung). Der Muss-Befund ist damit aufgelöst.
- Finale QA-Suite in der Docker-Umgebung (`CLAUDE.md` Abschnitt 7.1) erneut ausgeführt:
  - `docker compose exec php composer qa` (Pint, PHPStan/Larastan, PHPCompatibility gegen PHP 8.2, Pest): **0 Fehler/Findings**, Pest **972 passed, 3 skipped** (die 3 Skips sind vorbestehende Concurrency-Tests, die eine echte MVCC-DB brauchen — laut `task-T06.notes.md`/`task-T13.notes.md` bereits dokumentiert und in T13 real gegen MySQL grün verifiziert).
  - `docker compose exec node npm run lint`: **0 Fehler**, nur die projektweiten, vorbestehenden Stil-Warnungen (3279, davon keine neu durch diesen Change eingeführt laut T09/T10/T11-Reviews).
  - `docker compose exec node npm run test -- --run`: **391/391 Tests grün** (32 Dateien), inkl. aller neuen Anamnesis-Sharing-/Import-Tests.
  - `docker compose exec node npm run build`: **erfolgreich**, kein TypeScript-Fehler (`vue-tsc -b`), keine Build-Warnings.
- DB-Portabilität (T01, DB-kritisch): laut `task-T01.notes.md`/`task-T13.notes.md` real gegen einen Ad-hoc-MySQL-8.0-Container verifiziert (da `docker-compose.mysql.yml` im Repo fehlt), inkl. Fund und Fix eines MySQL-spezifischen 64-Zeichen-Index-Namen-Problems. `design.md` wurde dazu korrekt nachgezogen (expliziter Index-Name `anamnesis_template_shares_template_trainer_unique` ist im aktuellen `design.md`, Teil B, Entscheidung 1, enthalten — der in `task-T01.review.md` dokumentierte "Sollte"-Befund zur veralteten `design.md` ist damit ebenfalls bereits erledigt).

## Offen / nicht-blockierende Sollte-Befunde aus den Reviews

Diese sind laut Vorgabe nicht abnahme-blockierend, werden dem User aber zur Kenntnis gegeben:

- **T01:** (bereits behoben, siehe oben — nur zur Vollständigkeit erwähnt)
- **T02:** Drei sicherheitskritische Policy-Szenarien (Freigabe gewährt nur Lesezugriff, Customer-Ablehnung, Freigabe ohne Update/Delete) wurden zum T02-Zeitpunkt nur über eine temporäre, nicht committete Testdatei verifiziert — laut Review zulässig, da T13 diese ACs explizit übernimmt. Bestätigt: T13 deckt sie nachweislich ab (`AnamnesisTemplateAuthorizationTest.php`).
- **T03:** Docblock von `UpdateAnamnesisTemplateRequest::rules()` erklärt nicht, warum `questions` trotz Wegfall von `sometimes` optional bleibt — rein dokumentarisch.
- **T04:** `AnamnesisTemplateImportParser` liefert bei mehreren ungültigen Feldern nur den ersten Validierungsfehler (`->errors()->first()`), nicht alle — UX-Einschränkung, aber 1:1 wie in `design.md` vorgegeben; ebenfalls ein ungenauer Kommentarverweis auf `tests/Pest.php` statt `TESTING.md`.
- **T05:** Kein dedizierter permanenter Test zum Zeitpunkt von T05 selbst (bewusst T13 zugewiesen) — bestätigt in T13 abgedeckt.
- **T06:** Muss-Befund, siehe oben — behoben.
- **T07:** Test-Datei liegt (wie mehrere Geschwister-Dateien) flach unter `tests/Feature/` statt `tests/Feature/Api/`, entgegen `TESTING.md` — vorbestehendes, domänenweites Muster, kein neuer Fehler; außerdem ein theoretisches 422-vor-403-Informationsleck bei gleichzeitig ungültigem Body und fehlender Berechtigung (kein Akzeptanzkriterium betroffen).
- **T08:** `sharedWithTrainerIds` fehlt in den Antworten von `store()`/`import()`/`update()` (nur `show()`/`syncShares()` laden die Relation) — für den aktuellen Frontend-Fluss (T09–T11 nutzen nur `show()`/`syncShares()`) unkritisch, aber als künftige Falle dokumentiert.
- **T10:** Das Zusammenspiel Import-Button ↔ `AnamnesisView.vue` (Liste neu laden, Erfolgsmeldung) ist nicht durch einen Integrationstest abgedeckt, nur die isolierte Komponente — laut Notes bewusste Entscheidung.
- **T11:** Kleiner UX-Bug: Bei fehlgeschlagenem Laden der Trainerliste werden gleichzeitig die Fehlermeldung UND "Keine weiteren Trainer verfügbar" angezeigt, was Nutzer verwirren kann; außerdem leichte Code-Duplikation bei der Vorbefüllungslogik in zwei Watch-Handlern.
- **T12:** `anamnesisTemplatesApi.duplicate()` sendet weiterhin ein totes `isDefault: false` im Payload (Backend ignoriert es, aber inkonsistent zur Bereinigung in `AnamnesisTemplateFormModal.vue`).
- **Projektübergreifend (mehrfach genannt):** `docker-compose.mysql.yml` fehlt im Repo, obwohl `CLAUDE.md` Abschnitt 7.1 darauf verweist — wiederkehrendes Tooling-Risiko für künftige DB-kritische Changes, wird als eigener Folge-Triage-Eintrag empfohlen.
- **Aus `design.md`, Risks:** Die Admin-Sicht auf den rein clientseitigen "Eigene Vorlagen"-Tab in `AnamnesisView.vue` zeigt nach dem Policy-Fix auch fremde Trainer-Vorlagen an (UX, explizit als out-of-scope dokumentiert, Folge-Triage empfohlen).

## Empfehlung an den User

Der Change ist vollständig, konsistent mit Spec und Code, strukturell valide, und sowohl Backend- als auch Frontend-QA laufen grün in der Docker-Umgebung. Der einzige blockierende Befund (T06) ist nachweislich behoben. Freigabe für User-Gate 2 empfohlen; die aufgeführten Sollte-Befunde können nach Ermessen jetzt oder als Folge-Tasks/Triage-Einträge behandelt werden.
