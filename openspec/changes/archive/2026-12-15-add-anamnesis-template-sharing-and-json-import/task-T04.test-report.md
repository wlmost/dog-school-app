# Test-Report: T04

**Status:** alle-gruen

## Hinzugefügte / geänderte Tests

- `backend/tests/Unit/Services/AnamnesisTemplateImportParserTest.php`: 7 bestehende Cases geprüft (entsprechen TESTING.md), 6 neue Cases ergänzt:
  - `wirft eine import-exception wenn die datei leer ist`
  - `wirft eine import-exception wenn das top-level-json ein array von vorlagen-objekten statt eines einzelnen objekts ist`
  - `wirft eine import-exception wenn questions mehr als 100 einträge enthält`
  - `akzeptiert questions mit exakt 100 einträgen als grenzwert`
  - `fasst mehrere gleichzeitige validierungsfehler zu einer einzigen verständlichen exception zusammen`
  - `legt die hochgeladene datei niemals dauerhaft im storage ab`

Datei umfasst jetzt 13 Tests insgesamt. Keine Produktivcode-Datei wurde angefasst.

## Konventions-Check (TESTING.md)

- `it(` durchgängig, keine `test('...')`-Definitionen (`grep -n "test('" ...` → 0 Treffer).
- `uses()->group('unit', 'anamnesis')` vorhanden, erste Group (`unit`) passt zum Pfad `tests/Unit/`.
- `uses(TestCase::class)` statt `RefreshDatabase` — bewusst, kein DB-Zugriff im Parser (TESTING.md Abschnitt 6: "NICHT verwenden in reinen Unit-Tests, die keine DB anfassen"); Bindung an `Tests\TestCase` statt Container-losem Pest-Default ist nötig, weil der Parser die `Validator`-Facade nutzt (Kommentar im Datei-Header verweist auf den Präzedenzfall `DunningFeeScheduleTest`).
- Werte-/Exception-Assertions durchgängig über Pest `expect()`/`toThrow()`, kein `assertEquals`/`assertTrue`/`assertCount`.
- Keine `dd()`/`dump()`/auskommentierte Tests/leere `it()`-Stubs.
- Datei bleibt unter ~230 Zeilen, kein Split nötig.

## Akzeptanzkriterien-Abdeckung (T04 aus `tasks.md`)

- [x] Ungültiges JSON (Syntaxfehler) → `AnamnesisTemplateImportException` mit "kein gültiges JSON" — getestet in `AnamnesisTemplateImportParserTest.php::wirft eine import-exception wenn die datei kein gültiges json enthält` (Bestand) + `::wirft eine import-exception wenn die datei leer ist` (neu, Grenzwert "leerer String").
- [x] Valides JSON, falsches Schema (z. B. `name` fehlt) → Exception mit Validierungs-Detail — getestet in `::wirft eine import-exception mit validierungs-detail wenn das schema nicht passt` (Bestand) sowie den neuen Fällen `::wirft eine import-exception wenn das top-level-json ein array von vorlagen-objekten statt eines einzelnen objekts ist`, `::wirft eine import-exception wenn questions mehr als 100 einträge enthält` und `::fasst mehrere gleichzeitige validierungsfehler zu einer einzigen verständlichen exception zusammen`.
- [x] Valides JSON im bekannten Schema → liefert gemapptes Array identisch zur `store()`-Pipeline — getestet in `::liefert die gemappten attribute wenn das json dem bekannten schema entspricht`, `::liefert eine leere questions-liste wenn im json keine fragen enthalten sind` (Bestand) und `::akzeptiert questions mit exakt 100 einträgen als grenzwert` (neu, oberer Grenzwert der `max:100`-Regel aus T03).
- [x] Kein Aufruf von `json_validate()` im Diff — statisch verifiziert: `grep -n "json_validate" app/Services/AnamnesisTemplateImportParser.php app/Exceptions/AnamnesisTemplateImportException.php` findet nur eine Erwähnung in einem Doc-Kommentar (Begründung, warum es *nicht* verwendet wird), kein tatsächlicher Aufruf; zusätzlich bestätigt durch `composer compat-check` (lief sauber, siehe unten).
- [x] Unit-Test deckt beide Fehlerfälle und den Erfolgsfall ab — erfüllt und über die ursprünglichen zwei Fehlerfälle hinaus um Grenzwerte (leere Datei, Array-statt-Objekt, >100/=100 Fragen, mehrere gleichzeitige Validierungsfehler) sowie einen Storage-Regressionstest erweitert.

**Zusätzlich (über die Akzeptanzkriterien hinaus, aus der Teststrategie-Vorgabe):**
- [x] Regressionsschutz "niemals `Storage::disk(...)->put()`" — getestet in `::legt die hochgeladene datei niemals dauerhaft im storage ab` (via `Storage::fake('local')`/`Storage::fake('public')` + `allFiles()`-Prüfung nach `parse()`). Hinweis: Dies ist ein Laufzeit-Regressionstest für den Unit-Test-Scope von T04 (Parser liest nur `UploadedFile::get()`); der vollständige End-to-End-Check über den HTTP-Upload-Pfad (inkl. `ImportAnamnesisTemplateRequest`/Controller) ist Teil von T05 und dort erneut zu verifizieren, sobald der `import()`-Endpunkt existiert.

## Beobachtung zum Verhalten bei mehreren gleichzeitigen Validierungsfehlern

Der Parser nutzt `$validator->errors()->first()` und liefert damit **nur die erste** Fehlermeldung, auch wenn mehrere Felder gleichzeitig ungültig sind. Verifiziert am Beispiel `name` fehlt + ungültiger `questionType`:

```
Ungültige Vorlagendaten: The name field is required.
```

Das entspricht der Akzeptanzkriterien-Formulierung "mit Validierungs-Detail" (Singular) und ist daher kein Fehler, sondern dokumentiertes Verhalten — der neue Test `fasst mehrere gleichzeitige validierungsfehler zu einer einzigen verständlichen exception zusammen` hält das explizit fest, damit ein künftiger Umbau (z. B. Sammlung aller Fehler) bewusst getroffen wird statt versehentlich zu brechen.

## Ausführungs-Ergebnis

### Gezielter Lauf (`AnamnesisTemplateImportParserTest`, Docker)

```
PASS  Tests\Unit\Services\AnamnesisTemplateImportParserTest
✓ it wirft eine import-exception wenn die datei kein gültiges json enthält          0.13s
✓ it wirft eine import-exception wenn das json ein reiner skalarwert statt...       0.01s
✓ it wirft eine import-exception mit validierungs-detail wenn das json ein...       0.02s
✓ it wirft eine import-exception mit validierungs-detail wenn das schema...         0.01s
✓ it wirft eine import-exception wenn eine frage ohne pflichtfeld questionText...   0.02s
✓ it liefert die gemappten attribute wenn das json dem bekannten schema...          0.01s
✓ it liefert eine leere questions-liste wenn im json keine fragen enthalten sind    0.01s
✓ it wirft eine import-exception wenn die datei leer ist                           0.01s
✓ it wirft eine import-exception wenn das top-level-json ein array von...          0.01s
✓ it wirft eine import-exception wenn questions mehr als 100 einträge enthält       0.04s
✓ it akzeptiert questions mit exakt 100 einträgen als grenzwert                     0.04s
✓ it fasst mehrere gleichzeitige validierungsfehler zu einer einzigen...            0.01s
✓ it legt die hochgeladene datei niemals dauerhaft im storage ab                    0.02s

Tests:    13 passed (23 assertions)
Duration: 0.69s
```

### Volle QA-Suite (`docker compose exec php composer qa`)

```
lint   (Pint --test):        PASS  ......................................................... 341 files
stan   (PHPStan):            [OK] No errors
compat-check (PHPCompatibility, .phpcs-baseline.xml gegen app/ database/ config/ routes/): keine Verstöße (kein Output = sauber)
test   (Pest, komplette Suite):
  Tests:    941 passed, 3 skipped (2937 assertions)
  Duration: 33.79s
```

Die 3 geskippten Tests sind **nicht** Teil dieses Changes — vorbestehende Concurrency-Tests
(`InvoiceDunningRecorderConcurrencyTest`, `InvoicePaymentRecorderConcurrencyTest`), die laut
eigenem Skip-Grund eine echte MVCC-Datenbank (Postgres/MySQL statt SQLite) benötigen; dokumentiert
in `task-T02.notes.md` eines anderen Change. Kein Zusammenhang mit T04.

`composer qa` endet mit Exit-Code 0.

## Fehler (falls vorhanden)

Keine. Alle 13 Tests der Datei sowie die volle `composer qa`-Suite sind grün.
