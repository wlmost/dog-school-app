# Test-Report: T01-T03 (Gesamtstand `add-dog-customer-overview-page`)

**Status:** alle-gruen

Dieser Bericht deckt den Gesamt-Teststand nach allen drei Tasks ab
(T01 Backend-Endpoint, T02 `DogOverviewView.vue`, T03 Entfernung von
`CustomerDetailModal.vue` + Navigation). Alle Zahlen wurden **unabhängig
erneut** in der Docker-Umgebung ausgeführt, nicht aus den Notes übernommen.

## Hinzugefügte / geänderte Tests

Keine eigenen Tests ergänzt — die vorhandene Testabdeckung der drei
Entwickler-Agenten deckt alle Akzeptanzkriterien aus `tasks.md` ab (siehe
Abdeckungs-Tabelle unten). Es wurden keine Lücken gefunden, die eine
Ergänzung erfordert hätten.

- `backend/tests/Feature/Api/DogApiTest.php`: Block `Dog API - Overview`
  (10 Tests, bereits vorhanden, Zeile 884-1062) — geprüft, nicht verändert.
- `frontend/src/views/dogs/DogOverviewView.test.ts` (14 Tests, bereits
  vorhanden) — geprüft, nicht verändert.
- `frontend/src/views/customers/CustomersView.test.ts` (4 Tests, bereits
  vorhanden) — geprüft, nicht verändert.
- `frontend/src/views/dogs/DogsView.test.ts` (3 Tests, bereits vorhanden)
  — geprüft, nicht verändert.

## Akzeptanzkriterien-Abdeckung

### T01 — Backend-Endpoint `GET /api/v1/dogs/{dog}/overview`

- [x] Admin erhält 200 mit `dog`(inkl. `customer`, `anamnesisResponses`,
      `trainingLogs`, `bookings`) und `courses` — `DogApiTest.php::admin
      receives the aggregated team overview for a dog` (Zeile 885-920).
- [x] Trainer erhält 200, auch für nicht zugeordneten Hund / Kunde ohne
      Trainer — `::trainer receives the overview even for a dog not
      assigned to them` (922-933) und `::trainer receives the overview
      for a dog whose customer has no assigned trainer` (935-945).
- [x] Customer erhält 403, auch für den eigenen Hund —
      `::customer is forbidden from viewing the overview of their own
      dog` (947-956).
- [x] Unauthentifiziert → 401 — `::unauthenticated request is rejected`
      (958-964).
- [x] Sortierung `trainingLogs` absteigend `created_at` —
      `::training logs are sorted by created_at descending` (966-981).
- [x] Sortierung `bookings` absteigend `booking_date` —
      `::bookings are sorted by booking_date descending` (983-1005).
- [x] Sortierung `anamnesisResponses` absteigend `completed_at` —
      `::anamnesis responses are sorted by completed_at descending`
      (1007-1024).
- [x] Kurs-Dedup über mehrere Buchungen desselben Kurses —
      `::courses are deduplicated across multiple bookings for the same
      course` (1026-1047) — drei Buchungen über drei Sessions desselben
      Kurses, Ergebnis genau 1 Kurs.
- [x] Leer-Zustand ohne Buchungen/Anamnesen/Trainingslogs → 200 mit
      leeren Arrays (inkl. `courses`) — `::dog without anamnesis,
      bookings or training logs returns empty lists` (1049-1061).
- [x] Bestehende Tests (Index/Show/Store/Update/Delete/Related
      Resources/Upload Image) bleiben grün — verifiziert: 60/60 Tests im
      `--filter="Dog API"`-Lauf grün (203 Assertions), keine Regression.
- [x] `composer qa` läuft fehlerfrei — eigenständig erneut ausgeführt,
      siehe Ausführungs-Ergebnis unten.

### T02 — `DogOverviewView.vue`

- [x] Route `/app/dogs/:id` zeigt alle sechs Abschnitte plus
      Medien-Platzhalter — `DogOverviewView.test.ts::zeigt alle sechs
      inhaltlichen Abschnitte plus den Medien-Platzhalter` (98-114),
      prüft exakt die sieben `<h2>`-Überschriften in Reihenfolge.
- [x] Leer-Zustand pro Abschnitt (Anamnesen/geplante Trainings/
      durchgeführte Trainings/Kurse) statt Fehler/leere Fläche —
      `::zeigt Leer-Zustände für Anamnesen, Trainings,
      Trainingsdokumentation und Kurse ohne Daten` (245-255).
- [x] Ungültige/nicht existierende `:id` zeigt verständliche
      Fehlermeldung statt Absturz — `::zeigt eine verständliche Meldung
      wenn der Hund nicht gefunden wird (404)` (273-281) sowie 403- und
      generischer Fehlerfall (283-301).
- [x] Medien-Platzhalter ohne Upload-Formular/Datei-Input/API-Aufruf —
      `::zeigt nur einen Hinweistext ohne Upload-Formular, Datei-Input
      oder zusätzlichen API-Aufruf` (259-269), prüft explizit
      `input[type="file"]`, `form` und `apiClient.get`-Aufrufzahl (genau
      1).
- [x] `npm run lint`, `npm run test` fehlerfrei — eigenständig erneut
      ausgeführt (siehe unten).
- [x] `npm run build` ohne Warnings — eigenständig erneut ausgeführt,
      eigener lazy-Chunk `DogOverviewView-BSzEe6Q4.js` (10.55 kB) erzeugt,
      keine TS-Fehler, keine Build-Warnings (nur die vorbestehende,
      unabhängige `browserslist`-Datenbank-Meldung).

Zusätzlich verifiziert (nicht explizit als eigenes Akzeptanzkriterium
formuliert, aber Teil der T02-Beschreibung): Anzeigename der Anamnese
korrekt über `completedByUser.fullName` statt der rohen FK `completedBy`
(Zeile 141-163), Status-Badge „Stornierung angefragt“ für
`cancellation_requested` (165-186), Trainingsdokumentation inkl. Anhänge
ohne Löschen-Button (188-226).

### T03 — `CustomerDetailModal.vue` entfernen, Navigation verdrahten

- [x] `CustomerDetailModal.vue` existiert nicht mehr, keine Datei
      importiert sie noch — verifiziert per `ls`
      (`No such file or directory`) und `grep -rn CustomerDetailModal
      frontend/src`: einzige zwei Treffer sind ein Kommentar in
      `CustomersView.test.ts:8` und ein historischer Dokumentations-
      Kommentar in `DogOverviewView.vue:373` — kein Import, kein
      Code-Treffer.
- [x] Kunde mit genau einem Hund → Navigation zu
      `/app/dogs/{dieserHund}` — `CustomersView.test.ts::navigiert direkt
      zur Team-Übersicht wenn der Kunde genau einen Hund hat` (56-67).
- [x] Kunde mit mehreren Hunden → Navigation zu
      `/app/dogs?customerId={kunde}`, Liste vorgefiltert —
      `::navigiert zur gefilterten Hundeliste wenn der Kunde mehrere
      Hunde hat` (69-85) kombiniert mit `DogsView.test.ts::ergänzt den
      customerId-Parameter wenn er in der Route gesetzt ist` (72-82),
      das den tatsächlichen API-Aufruf mit `customerId: '7'` verifiziert.
- [x] Kunde ohne Hund → Hinweis-Toast statt Navigation/Fehler —
      `CustomersView.test.ts::zeigt einen Hinweis-Toast statt zu
      navigieren wenn der Kunde keinen Hund hat` (87-98).
- [x] Klick auf Hunde-Karte in `DogsView.vue` → Navigation zu
      `/app/dogs/{dieserHund}` — `DogsView.test.ts::navigiert zur
      Team-Übersicht beim Klick auf eine Hunde-Karte` (59-68).
- [x] „Bearbeiten“-Button öffnet weiterhin `CustomerFormModal`, keine
      Regression — `CustomersView.test.ts::öffnet das CustomerFormModal
      beim Klick auf "Bearbeiten" ohne Regression` (102-116), prüft
      zusätzlich explizit `mockPush` wurde NICHT aufgerufen.
- [x] `npm run lint`, `npm run test` fehlerfrei — eigenständig erneut
      ausgeführt (siehe unten).
- [x] `npm run build` ohne Warnings — eigenständig erneut ausgeführt
      (siehe unten).

## Ausführungs-Ergebnis

### Backend — `docker compose exec php composer qa`

```
lint (Pint):           PASS — 348 files
stan (Larastan):       [OK] No errors (220/220)
compat-check (PHP 8.2): keine Verstöße (im qa-Lauf enthalten)
test (Pest):           Tests: 3 skipped, 1003 passed (3153 assertions)
                        Duration: 37.46s
```

Die 3 `skipped`-Tests sind vorbestehende, SQLite-bedingte
Concurrency-Tests (`InvoiceDunningRecorderConcurrencyTest`,
`InvoicePaymentRecorderConcurrencyTest`) aus einem anderen Change — keine
Regression durch `add-dog-customer-overview-page`.

Gezielter Lauf nur der Dog-API-Tests zur Verifikation (`vendor/bin/pest
--filter="Dog API"`):

```
Tests:    60 passed (203 assertions)
Duration: 2.80s
```

Davon 10 im neuen Block `Dog API - Overview`, alle grün, keine Regression
in `Index`/`Show`/`Store`/`Update`/`Delete`/`Related Resources`/`Upload
Image`.

### Frontend — `docker compose exec node ...`

```
npm run lint:   0 Fehler, 3339 Warnings (ausschließlich Bestand/bereits
                als "warn" herabgestufte Regeln, Exit-Code 0)
npx vitest run: Test Files 37 passed (37), Tests 441 passed (441)
                Duration 5.15s
npm run build:  vue-tsc -b && vite build — erfolgreich, keine
                TypeScript-Fehler, keine Build-Warnings außer der
                vorbestehenden, unabhängigen browserslist-Meldung;
                eigener Chunk dist/assets/DogOverviewView-BSzEe6Q4.js
                (10.55 kB, gzip 2.93 kB) erzeugt.
```

### MySQL-Kompatibilität (CLAUDE.md Abschnitt 7.1/4.2)

`docker-compose.mysql.yml` existiert **nicht** im Repository (verifiziert
per `find . -iname "docker-compose.mysql.yml"` — kein Treffer). Das ist
eine bereits bekannte, dokumentierte Lücke (siehe Memory-Eintrag
`project_missing_local_mysql_compose_triage` sowie offener Triage-Eintrag)
und wurde in dieser Session **nicht** selbst angelegt — wie in der
Aufgabenstellung vorgegeben. Der Change selbst ist davon unkritisch:
T01 ist laut `tasks.md`/`design.md` explizit als "DB-kritisch: NEIN"
markiert (keine Migration, keine Raw-SQL, nur `$dog->load([...])` mit
Eloquent-Closures und In-Memory-Collection-Operationen für die
Kurs-Deduplizierung — alles DB-portabel gemäß CLAUDE.md Abschnitt 4.2).
Die fehlende lokale MySQL-Matrix ist daher eine **generelle** Projektlücke,
nicht ein spezifisches Risiko dieses Changes. Die GitHub-Actions-CI-Matrix
(falls vorhanden aus `add-db-matrix-ci`) würde das nach dem Push ohnehin
nochmal gegen MySQL prüfen.

## Beobachtungen ohne Testlücke (Hinweise für Reviewer, nicht blockierend)

- **Stil-Abweichung von `TESTING.md`:** Der neue Block `Dog API -
  Overview` in `DogApiTest.php` verwendet `test(...)` statt `it(...)`
  (TESTING.md Abschnitt 9: "`test('...', …)` statt `it('...', …)` für
  neue Tests verwenden" ist verboten). Das ist konsistent mit dem Rest
  der (vorbestehenden) Datei, die durchgängig `test()` nutzt — TESTING.md
  Abschnitt 1 erlaubt das für Bestand ("Bestand verwendet teils `test()`
  — das bleibt unberührt"), aber die neuen T01-Tests sind rein formal
  "neue Tests" im Sinne von Abschnitt 9. Die Datei hat zudem **keine**
  `uses()->group(...)`-Zeile (TESTING.md Abschnitt 7, verbindlich für
  "jede neue Test-Datei" — hier aber eine bestehende Datei ohne
  Gruppen-Historie, Boy-Scout-Regel ist "darf", nicht "muss"). Da die
  Rolle des Testers vorschreibt, bestehende Tests nicht umzuschreiben,
  habe ich das **nicht** selbst angepasst, sondern dokumentiere es hier
  als Review-Hinweis (TESTING.md Abschnitt 10 würde das als
  "Sollte"-Befund werten).
- Kein Backend-Test für eine explizit ungültige/nicht-numerische
  `{dog}`-ID auf der `overview`-Route (z. B. `/api/v1/dogs/abc/overview`
  → Laravel liefert implizit 404 über Route-Model-Binding). Das ist
  **kein** in `tasks.md` T01 gefordertes Akzeptanzkriterium und folgt aus
  Standard-Laravel-Verhalten (auch an anderer Stelle in `DogApiTest.php`
  nirgends explizit getestet); das Frontend deckt den entsprechenden
  Nutzerfluss bereits ab (`DogOverviewView.test.ts` 404-Fall). Keine
  Ergänzung vorgenommen, da keine Lücke gegenüber den definierten
  Akzeptanzkriterien.

## Fehler

Keine. Alle drei Test-Suiten (Backend-Pest, Frontend-Vitest) sind grün,
Lint/Stan/Compat-Check/Build sind fehlerfrei. Keine Regression in
bestehenden Tests festgestellt.

## Fazit für die Architekten-Abnahme

Der Change ist aus Test-Sicht **bereit für die Architekten-Abnahme**
(Schritt 11, Modus B). Alle Akzeptanzkriterien aus `tasks.md` T01-T03 sind
durch konkrete, benannte Tests abgedeckt und wurden in dieser Session
unabhängig erneut grün verifiziert (nicht nur aus den Entwickler-Notes
übernommen). Einzige offene Lücke ist die projektweite, vorbestehende
MySQL-Matrix (`docker-compose.mysql.yml` fehlt) — unkritisch für diesen
Change, da T01 explizit als DB-unkritisch eingestuft ist und keine
Migration/Raw-SQL enthält. Die Stil-Abweichung (`test()` statt `it()`,
fehlende Gruppen-Zeile in `DogApiTest.php`) ist ein reiner
Konventions-Hinweis für den Reviewer, keine funktionale Lücke.
