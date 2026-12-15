# Test-Report: T08

**Status:** alle-gruen

## Hinzugefügte / geänderte Tests

- `backend/tests/Feature/AnamnesisTemplateSharingTest.php`: 4 neue Testfälle
  ergänzt (die 6 vom Entwickler bereits für T08 geschriebenen Tests waren
  bereits vorhanden und wurden geprüft, aber nicht verändert — insgesamt
  enthält die Datei jetzt 20 Tests: 10 aus T07, 10 aus/für T08).

Neue Tests (angehängt an den bestehenden `// T08: ...`-Abschnitt unter dem
Kommentar `// T08: Ergänzungen (Tester-Agent) — zusätzliche Edge-Cases`):

1. `zeigt eine an mehrere trainer freigegebene vorlage fuer jeden
   freigegebenen trainer genau einmal an` — prüft, dass eine an Trainer B
   **und** C freigegebene Vorlage in der jeweiligen Liste jedes Trainers
   genau einmal auftaucht (kein Duplikat durch den `orWhereHas()`-Zweig,
   der als `WHERE EXISTS`-Subquery kompiliert, nicht als `JOIN`).
2. `liefert sharedwithtrainerids als flaches array von integer-ids ohne
   verschachtelte user-objekte` — prüft `toBeArray()`,
   `toEqualCanonicalizing([...])` gegen die erwarteten IDs und zusätzlich
   pro Element `toBeInt()`, um auszuschließen, dass dort verschachtelte
   User-Objekte statt reiner IDs zurückkommen.
3. `zeigt einem trainer default-vorlagen, eigene vorlagen und freigegebene
   vorlagen gemeinsam in der liste an` — kombinierter Fall mit vier
   Vorlagen gleichzeitig (Default, eigene, freigegebene, fremde
   unbeteiligte); prüft `toContain(...)` für die ersten drei und
   `not->toContain(...)` für die fremde.
4. `laesst die sichtbarkeit fuer customer unveraendert sie sehen weiterhin
   nur default-vorlagen` — Regressionstest: Default-Vorlage sichtbar,
   eine an einen Trainer freigegebene (nicht-Default) Vorlage bleibt für
   den Customer unsichtbar, obwohl `sharedWithTrainers` jetzt existiert.

## Akzeptanzkriterien-Abdeckung (T08 aus `tasks.md`)

- [x] Trainer B sieht eine ihm freigegebene Vorlage von Trainer A in
      `GET /anamnesis-templates` (Liste) — getestet in
      `zeigt trainer b eine ihm freigegebene vorlage von trainer a in der
      liste an` (bereits vorhanden) sowie im kombinierten Fall und im
      Mehrfach-Freigabe-Test (neu).
- [x] Trainer C (ohne Freigabe) sieht dieselbe Vorlage **nicht** in der
      Liste — getestet in `zeigt trainer c die vorlage nicht an wenn sie
      ihm nicht freigegeben wurde` (bereits vorhanden).
- [x] `GET /anamnesis-templates/{id}` für den Eigentümer-Trainer enthält
      `sharedWithTrainerIds` mit den aktuell freigegebenen Trainer-IDs —
      getestet in `enthaelt sharedwithtrainerids fuer den
      eigentuemer-trainer beim abruf einer einzelnen vorlage` (bereits
      vorhanden) und präzisiert in `liefert sharedwithtrainerids als
      flaches array von integer-ids ohne verschachtelte user-objekte`
      (neu, prüft Typ und Struktur explizit).
- [x] `GET /anamnesis-templates/{id}` für einen Nicht-Eigentümer (auch
      wenn ihm freigegeben) enthält **kein** `sharedWithTrainerIds`-Feld —
      getestet in `enthaelt kein sharedwithtrainerids feld fuer einen
      freigegebenen, aber nicht-eigentuemer trainer` (bereits vorhanden,
      nutzt korrekt `assertJsonMissingPath`).
- [x] `GET /anamnesis-templates` (Liste) führt durch die Änderung zu
      **keiner** zusätzlichen Query pro Zeile — getestet in `fuehrt beim
      auflisten zu keiner zusaetzlichen query pro freigegebener vorlage`
      (bereits vorhanden, Query-Log-Vergleich 1 vs. 5 freigegebene
      Vorlagen).

Zusätzlich (vom Auftrag verlangte Edge-Cases, nicht Teil der 5
Akzeptanzkriterien selbst, aber Robustheits-Ergänzung):

- [x] Keine Duplikate bei Freigabe an mehrere Trainer — neu.
- [x] `sharedWithTrainerIds`-Struktur exakt geprüft (flaches Int-Array) — neu.
- [x] Kombinierter Fall (Default + eigene + freigegebene gemeinsam) — neu.
- [x] Customer-Rolle bleibt von T08 unberührt — neu.

Alle 5 Akzeptanzkriterien sind testbar und abgedeckt; keine Lücken.

## Ausführungs-Ergebnis

### Gezielter Lauf der Testdatei

```
docker compose exec -T php vendor/bin/pest tests/Feature/AnamnesisTemplateSharingTest.php

PASS  Tests\Feature\AnamnesisTemplateSharingTest
✓ it erlaubt dem eigentuemer-trainer das setzen von trainerids und pe… 0.60s
✓ it ersetzt bei einem erneuten aufruf den kompletten freigabe-satz    0.05s
✓ it weist den sync-aufruf eines fremden trainers mit 403 zurueck      0.05s
✓ it lehnt den sync-aufruf auf eine default-vorlage mit 422 ab         0.05s
✓ it lehnt trainerids mit einer customer- oder admin-id mit einem val… 0.06s
✓ it weist den sync-aufruf eines admins auf eine fremde trainer-vorla… 0.05s
✓ it entfernt alle bestehenden freigaben wenn trainerids als leeres a… 0.05s
✓ it lehnt den sync-aufruf ab wenn trainerids im body komplett fehlt   0.05s
✓ it erzeugt keine doppelten pivot-eintraege wenn dieselbe trainerid…  0.05s
✓ it erlaubt dem eigentuemer-trainer aktuell auch die freigabe an sic… 0.06s
✓ it zeigt trainer b eine ihm freigegebene vorlage von trainer a in d… 0.07s
✓ it zeigt trainer c die vorlage nicht an wenn sie ihm nicht freigege… 0.06s
✓ it enthaelt sharedwithtrainerids fuer den eigentuemer-trainer beim…  0.05s
✓ it enthaelt sharedwithtrainerids auch fuer einen admin beim abruf e… 0.05s
✓ it enthaelt kein sharedwithtrainerids feld fuer einen freigegebenen… 0.06s
✓ it fuehrt beim auflisten zu keiner zusaetzlichen query pro freigege… 0.07s
✓ it zeigt eine an mehrere trainer freigegebene vorlage fuer jeden fr… 0.06s
✓ it liefert sharedwithtrainerids als flaches array von integer-ids o… 0.05s
✓ it zeigt einem trainer default-vorlagen, eigene vorlagen und freige… 0.05s
✓ it laesst die sichtbarkeit fuer customer unveraendert sie sehen wei… 0.05s

Tests:    20 passed (64 assertions)
Duration: 1.83s
```

### Volle Suite (`composer qa` in der Docker-Umgebung, PostgreSQL per
`docker-compose.yml`-Default)

```
docker compose exec -T php composer qa
→ @lint (Pint): PASS, 345 files
→ @stan (PHPStan/Larastan): [OK] No errors
→ @compat-check (PHPCompatibility, testVersion 8.2): im Durchlauf enthalten,
  Gesamt-Exit-Code 0 (composer-Script-Kette bricht bei erstem Fehler ab —
  da @test anschließend lief, war @compat-check grün)
→ @test (Pest):
  Tests:    3 skipped, 972 passed (3042 assertions)
  Duration: 38.86s

Exit code des kompletten composer qa-Laufs: 0
```

Die 3 übersprungenen Tests sind vorbestehende Concurrency-Tests
(`InvoiceDunningRecorderConcurrencyTest`, `InvoicePaymentRecorderConcurrencyTest`),
die laut vorherigem Kommentar im Code eine echte MVCC-Datenbank benötigen
und unter SQLite übersprungen werden — unabhängig von T08, nicht durch
diese Änderung verursacht.

## Fehler (falls vorhanden)

Keine. Alle 972 Tests der vollen Suite sowie alle 20 Tests der
sharing-Testdatei sind grün. `composer qa` (Lint, PHPStan, PHP-8.2-
Kompatibilitätscheck, Pest) läuft mit Exit-Code 0 durch.

## Anmerkungen

- Der MySQL-Portabilitätslauf (`docker-compose.mysql.yml`) wurde für T08
  **nicht** separat ausgeführt, da T08 keine Migration und keine neue
  raw-SQL-Query enthält (nur ein zusätzlicher `orWhereHas()`-Zweig über
  Eloquent sowie ein zusätzliches `load()` und ein Resource-Feld). Der
  MySQL-Lauf ist laut `tasks.md`/T12 ("DB-Portabilitäts-Test ... wegen T01")
  der dafür vorgesehenen Gesamt-Test-Task zugeordnet, nicht einzelnen
  Task-Reports. Falls der Reviewer das anders sieht, sollte das in T12
  nachgezogen werden.
- Die bestehenden 6 vom Entwickler geschriebenen T08-Tests wurden inhaltlich
  geprüft und für korrekt/robust befunden (insbesondere der N+1-Test mit
  sauberer Query-Log-Trennung zwischen Fixture-Aufbau und den beiden
  verglichenen Requests). Sie wurden nicht verändert.
- Keine Produktivcode-Datei wurde angefasst.
