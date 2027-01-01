# Test-Report: T01–T03 (add-admin-activity-log-page)

**Status:** alle-gruen

## Hinzugefügte / geänderte Tests

Der vollständige Diff `main...feature/add-admin-activity-log-page` wurde
gelesen (`proposal.md`, `design.md`, `tasks.md`, `task-T01.notes.md` sowie
alle Produktiv- und Testdateien aus T01–T03), nicht nur die
`tasks.md`-Häkchen vertraut. Ergebnis: Backend- und Frontend-Tests waren
bereits solide und TESTING.md-konform (`it()`, Factory-States, Gruppen
`api`+`activity-log`, Assertion-Stil korrekt getrennt). Bei der gezielten
Prüfung der sechs im Auftrag benannten Risikobereiche wurden **sechs echte
Lücken im Backend-Testfall `ActivityLogAdminApiTest.php`** gefunden und
geschlossen; am Frontend wurde keine Lücke gefunden.

### Ergänzte Backend-Tests (`backend/tests/Feature/Api/ActivityLogAdminApiTest.php`)

1. `it('liefert eine leere liste statt eines fehlers wenn keine einträge
   zur filter-kombination passen', ...)` — Negativfall zu Punkt 1 des
   Auftrags: eine Filter-Kombination (`action=logout&outcome=failure`),
   die auf keinen vorhandenen Eintrag passt, muss `200` mit `data: []`
   und `meta.total: 0` liefern, nicht etwa einen Fehler oder versehentlich
   ungefilterte Daten.
2. `it('berücksichtigt nur dateFrom wenn dateTo fehlt', ...)` und
   `it('berücksichtigt nur dateTo wenn dateFrom fehlt', ...)` — der
   bestehende Zeitraum-Test (`filtert die liste nach zeitraum`) prüfte nur
   die Kombination aus beiden Parametern; die beiden Einzelfälle aus
   `design.md` Entscheidung 3 (`dateFrom`/`dateTo` sind *je einzeln*
   optional über `$request->has(...)`) waren nicht verifiziert.
3. `it('liefert 200 statt eines fehlers bei einem ungültigen
   datumsformat', ...)` — Grenzfall-Robustheitstest: `dateFrom=not-a-date`
   darf nicht zu einem `500` führen. Lief grün (kein Crash); das
   tatsächliche Filterverhalten bei ungültigem Format ist absichtlich
   nicht strikt assertiert, da `whereDate()` sich zwischen SQLite (hier
   verwendete Test-DB, `phpunit.xml:DB_CONNECTION=sqlite`) und den
   Zielplattformen MySQL/PostgreSQL potenziell unterschiedlich verhalten
   kann — siehe "Befunde ohne Code-Änderung" unten.
4. `it('liefert leere listen und leere filter-optionen ohne fehler wenn
   das protokoll vollständig leer ist', ...)` — der im Auftrag benannte
   Edge Case: `beforeEach` legt über `User::factory()` drei Nutzer an, die
   der global wirkende `ActivityLogObserver` (`config('activitylog.
   observed_models')` enthält `User::class`) selbst in `activity_logs`
   protokolliert — ein naiver "leere Tabelle"-Test wäre also in
   Wirklichkeit nie leer. Der neue Test leert die Tabelle explizit
   (`ActivityLog::query()->delete()`, verifiziert per
   `assertDatabaseCount('activity_logs', 0)`) und prüft dann `index` UND
   `filterOptions` auf korrektes leeres Verhalten. `ActivityLog` selbst
   steht nicht in `observed_models` (verifiziert in
   `backend/config/activitylog.php:49-75`), das Leeren erzeugt also keine
   neuen Einträge.
5. `it('paginiert korrekt über die standard-seitengröße hinaus', ...)` —
   bisher war Pagination nur implizit über `meta`-Struktur getestet, nie
   mit tatsächlich mehr als `perPage=15` Einträgen. Neuer Test leert die
   Tabelle (gleiche Begründung wie oben) und legt 16 Einträge an: Seite 1
   liefert 15 Einträge, `meta.total=16`, `meta.last_page=2`; Seite 2
   (`?page=2`) liefert den verbleibenden 1 Eintrag.

Der bereits vorhandene Test `kombiniert mehrere filter gleichzeitig` deckt
Punkt 6 des Auftrags (Multi-Filter-Kombination, dort: `userId` + `action` +
`outcome`) bereits korrekt ab — keine Ergänzung nötig.

### Punkt 2 des Auftrags (`filter-options`-Scoping)

Bereits durch den bestehenden Test `liefert bei den filter-optionen nur
tatsächlich vorkommende nutzer und subjekt-typen` abgedeckt: er verifiziert
explizit, dass Trainer/Kunde (angelegt in `beforeEach`, ohne selbst
Activity-Log-Einträge mit `user_id` zu erzeugen) NICHT in `users`
auftauchen und `Booking::class` (kein im Test erzeugter Eintrag) NICHT in
`subjectTypes` auftaucht. Keine Ergänzung nötig.

### Punkt 3+4 des Auftrags (Frontend)

`frontend/src/api/activityLogs.test.ts` deckt den 403-Fehlerfall für
beide Funktionen (`listActivityLogs`, `getActivityLogFilterOptions`)
bereits ab. `frontend/src/views/admin/ActivityLogsView.test.ts` deckt
bereits: 403-Darstellung ohne Retry-Button, generischer 500-Fehler mit
Retry-Button, `changes`-Detail-Anzeige sowohl mit Inhalt als auch bei
`null` (kein Details-Button), sowie Pagination-Reset bei Filteränderung
nach vorherigem Blättern. Keine Ergänzung nötig.

### Punkt 5 des Auftrags (`DefaultLayout.test.ts`)

Die im T03-Bericht erwähnte Anpassung des bestehenden Ordnungstests wurde
geprüft (`git diff main...feature/add-admin-activity-log-page --
frontend/src/layouts/DefaultLayout.test.ts`): Der alte Test "steht direkt
nach 'Rechnungen' und vor 'Einstellungen'" wurde zu "steht direkt nach
'Rechnungen'" abgeschwächt (die `Einstellungen`-Prüfung entfernt) — **aber**
direkt im Anschluss wurde ein neuer, eigener Test "steht direkt nach
'Rechnungs-Bereinigung' und vor 'Einstellungen'" ergänzt, der exakt die
entfernte Prüfung (inkl. Abstand zu `Einstellungen`) unter Einbezug des
neuen Eintrags reproduziert. In Summe keine Abschwächung der
Aussagekraft, nur eine notwendige Verschiebung wegen des neu dazwischen
eingefügten Navigationspunkts. Keine Ergänzung nötig.

Keine bestehende Testdatei wurde entfernt, deaktiviert oder als
`skip`/`xit` markiert. Kein Produktivcode wurde verändert.

## Befunde ohne Code-Änderung (dokumentiert, nicht behoben — außerhalb Mandat)

- **Testlauf nur gegen SQLite, nicht gegen MySQL/PostgreSQL:**
  `backend/phpunit.xml` erzwingt `DB_CONNECTION=sqlite`/`:memory:` für
  jeden Testlauf, unabhängig vom `.env`. Die fünf Filter dieses Changes
  sind reines Eloquent (`where`, `whereDate`, `whereNotNull`, `distinct`,
  `paginate`) ohne `DB::raw()`/`whereRaw()` — laut `design.md`
  "DB-Portabilität" als unkritisch eingestuft, und dem stimme ich zu. Der
  neue Grenzfalltest zu ungültigem Datumsformat (Punkt 3 oben) verifiziert
  bewusst nur "kein 500", nicht das exakte Filterergebnis, weil
  `whereDate()` mit einem nicht parsbaren String zwischen SQLite und
  MySQL/PostgreSQL unterschiedlich reagieren könnte (nicht verifizierbar
  ohne echten MySQL/Postgres-Lauf). Der in `CLAUDE.md` Abschnitt 7.1
  geforderte `docker-compose.mysql.yml`-Lauf ist weiterhin **nicht**
  ausführbar — die Datei existiert nicht im Repo (bereits als offene
  Triage dokumentiert, siehe Projekt-Memory "Missing local MySQL compose
  triage"; kein neuer Befund, kein Fehler dieses Changes). Da dieser
  Change **keine neue Migration** enthält (reine Lese-Queries auf
  bestehendem Schema), ist das Restrisiko strukturell gering.
- Keine weiteren Abweichungen von TESTING.md oder Produktivcode-Befunde
  gefunden.

## Akzeptanzkriterien-Abdeckung

### T01 — Backend-Endpunkte

- [x] `GET /api/v1/admin/activity-logs` liefert für Admin 200 + paginierte,
  absteigend sortierte Liste; für Trainer/Kunde 403.
- [x] Alle fünf Filter schränken die Liste korrekt ein, einzeln und
  kombiniert — **jetzt zusätzlich verifiziert:** `dateFrom`/`dateTo` auch
  einzeln (ohne das jeweils andere Feld), und eine Filter-Kombination ohne
  Treffer liefert eine echte leere Liste statt eines Fehlers.
- [x] `GET /api/v1/admin/activity-logs/filter-options` liefert für Admin
  200 mit ausschließlich tatsächlich vorkommenden Nutzern/Subjekt-Typen;
  für Trainer/Kunde 403 — **zusätzlich verifiziert:** bei vollständig
  leerer Tabelle leere Arrays statt Fehler.
- [x] `changes` in der Antwort ist identisch zum bereits redaktierten
  DB-Wert.
- [x] **Neu verifiziert:** Pagination über die Standard-Seitengröße (15)
  hinaus mit 16 Einträgen (2 Seiten).
- [x] `composer qa` läuft fehlerfrei.

### T02 — Frontend-API-Modul

- [x] `npm run lint`, `npm run test` laufen fehlerfrei.
- [x] `npm run build` läuft ohne Warnings durch.
- Geprüft, keine Ergänzung nötig (siehe oben).

### T03 — Admin-Seite, Route, Navigation

- [x] Seite nur für Admins erreichbar (Router-Guard, Muster identisch zu
  `InvoiceCleanup`).
- [x] Alle fünf Filter funktionieren einzeln und kombiniert, lösen
  korrekt parametrisierte API-Aufrufe aus und setzen die Pagination
  zurück.
- [x] Sidebar zeigt den neuen Eintrag ausschließlich für Admins, an der
  korrekten Position (nach "Rechnungs-Bereinigung", vor "Einstellungen") —
  geprüft, dass die Abschwächung des bestehenden Ordnungstests durch einen
  neuen, gleichwertigen Test kompensiert wird.
- [x] `npm run lint`, `npm run test` laufen fehlerfrei.
- [x] `npm run build` läuft ohne Warnings durch.

## Ausführungsergebnis

### Gezielter Lauf — nur `ActivityLogAdminApiTest.php` (17 Tests, 6 neu)

```
PASS  Tests\Feature\Api\ActivityLogAdminApiTest
 ✓ liefert für admins eine paginierte, nach erstellungsdatum absteigend sortierte liste
 ✓ weist den zugriff auf die liste für trainer und kunde zurück
 ✓ weist den zugriff auf die filter-optionen für trainer und kunde zurück
 ✓ filtert die liste nach nutzer
 ✓ filtert die liste nach aktion
 ✓ filtert die liste nach erfolg/fehlschlag
 ✓ filtert die liste nach subjekt-typ
 ✓ filtert die liste nach zeitraum
 ✓ kombiniert mehrere filter gleichzeitig
 ✓ liefert bei den filter-optionen nur tatsächlich vorkommende nutzer und subjekt-typen
 ✓ gibt die bereits redaktierten changes unverändert zurück ohne erneute redaktion
 ✓ liefert eine leere liste statt eines fehlers wenn keine einträge zur filter-kombination passen   (neu)
 ✓ berücksichtigt nur dateFrom wenn dateTo fehlt                                                    (neu)
 ✓ berücksichtigt nur dateTo wenn dateFrom fehlt                                                    (neu)
 ✓ liefert 200 statt eines fehlers bei einem ungültigen datumsformat                                (neu)
 ✓ liefert leere listen und leere filter-optionen ohne fehler wenn das protokoll vollständig leer ist (neu)
 ✓ paginiert korrekt über die standard-seitengröße hinaus                                           (neu)

Tests: 17 passed (77 assertions)
```

### Vollständiger `composer qa`-Lauf (Backend, in Docker)

```
Pint (lint):        [OK] No errors (409 files)
PHPStan (stan):     243 files, [OK] No errors
compat-check:       [OK] No errors (exit code 0, kein Output bei leerem Befund)
Pest (test):        3 skipped, 1175 passed (3702 assertions)
Duration: 48.49s
```

Die 3 "skipped" sind dieselben vorbestehenden, nicht mit diesem Change
zusammenhängenden Concurrency-`WARN`-Skips
(`InvoiceDunningRecorderConcurrencyTest`, `InvoicePaymentRecorderConcurrencyTest`)
wie in allen Vorgänger-Changes — dokumentiertes SQLite-Limit (siehe
Projekt-Memory "SQLite masks Postgres transaction bugs"), kein Fehler
dieses Changes.

Vorher (vor den 6 Ergänzungen, Stand T01-Abschluss): 1169 passed.
Differenz: +6 (genau die sechs neuen Testfälle), keine anderen
Verschiebungen.

### Frontend (in Docker, Node-Container)

```
npm run lint:   0 errors, 3484 warnings (alle vorbestehend, nicht durch diesen
                Change eingeführt — exit code 0)
npm run test:   43 test files, 498 tests passed
npm run build:  ✓ built in 2.56s, exit code 0, keine Build-Warnings
                (nur ein vorbestehender, unabhängiger Hinweis zu
                caniuse-lite/browserslist-Datenalter)
```

## Fehler

Keine. Alle Tests (bestehend + 6 ergänzt) grün, `composer qa` und die
Frontend-QA-Kette vollständig grün. Zwei dokumentierte, nicht behobene
Befunde (SQLite-only-Testlauf, fehlende `docker-compose.mysql.yml`) sind
bereits bekannte, strukturelle Projekt-Limitationen außerhalb des
Tester-Mandats für diesen Change.
