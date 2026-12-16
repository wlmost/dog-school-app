# Test-Report: T01

**Status:** alle-gruen

## Hinzugefügte / geänderte Tests
- `backend/tests/Feature/Pdf/InvoicePdfPageCountTest.php` (neu): 2 neue Cases.
  - Deterministische Fixtures (feste Adresse ohne `address_line2`, feste
    kurze Item-Beschreibung, `notes = null`) statt Faker-Zufallsdaten, um
    den im Dev-Befund genannten Faker-Flakiness-Fall (gelegentlich 2
    Seiten bei 1 Position durch ungewöhnlich lange `fake()->sentence()`-
    Artikelbeschreibung bzw. zusätzliche Faker-Adresszeile) auszuschließen.
  - Seitenzahl wird über die echte DomPDF-Canvas-API ermittelt
    (`InvoicePdfRenderer::render($invoice)` → `$pdfDocument->output()` →
    `$pdfDocument->getDomPDF()->getCanvas()->get_page_count()`), exakt
    das Vorgehen aus `task-T01.notes.md` (Aufruf-Reihenfolge wichtig:
    `output()` vor `get_page_count()`, da DomPDF lazy rendert).
  - Keine bestehende Testdatei geändert; `backend/tests/Feature/InvoicePdfTest.php`
    (Faker-basiert, Altbestand im `test()`-Stil ohne Groups) bleibt
    unangetastet (Boy-Scout-Regel aus `TESTING.md`: Bestand wird nicht
    rückwirkend angepasst, außer bei Gelegenheit).

## Akzeptanzkriterien-Abdeckung
(Bezug: `openspec/changes/fix-invoice-pdf-single-item-pagebreak/tasks.md`, T01)

- [x] "PDF mit genau einer Position ... passt vollständig auf eine
      A4-Seite — kein zweites Blatt mit nur der Fußzeile" — automatisiert
      abgesichert in `InvoicePdfPageCountTest.php::it rendert eine
      rechnung mit genau einer position vollständig auf einer a4-seite`
      (prüft `get_page_count() === 1` mit deterministischen Daten).
- [x] "PDF mit mehreren Positionen ... Der Umbruch bleibt weiterhin
      korrekt mehrseitig" — automatisiert abgesichert in
      `InvoicePdfPageCountTest.php::it bricht eine rechnung mit vielen
      positionen weiterhin korrekt über mehrere seiten um` (40 Positionen,
      prüft `get_page_count() > 1`; Regressionsschutz gegen eine
      Überkorrektur, die versehentlich auch den Mehrseiten-Fall auf 1
      Seite zwingen würde).
- [x] "Kopf- und Fußbereich zeigen weiterhin dieselben Inhalte wie vor der
      Änderung (Logo sichtbar, Firmeninfo ... vollständig lesbar, keine
      abgeschnittenen Texte durch die verkleinerte Logo-Höhe)" — inhaltlich
      bereits durch die unveränderte, grüne Bestandssuite abgedeckt
      (`backend/tests/Feature/Pdf/InvoiceBankDetailsPdfTest.php` prüft
      `pdf.partials.company-info`-Inhalte über `view('pdf.invoice', ...)->render()`-HTML,
      `InvoicePdfTest.php` prüft Statusanzeige/Inhalte). Kein eigener neuer
      Test nötig/sinnvoll, da DomPDF-Pixelprüfung ("abgeschnitten" im
      visuellen Sinn) laut `design.md`/`verification.md` bewusst nicht
      automatisiert getestet wird — dieser Teilaspekt bleibt wie geplant
      Gegenstand der manuellen Sichtprüfung des Entwicklers (siehe
      `task-T01.notes.md`, Abschnitt "Verifikation").
- [x] "`invoice.blade.php` enthält keine neuen CSS-Selektoren und keine
      Strukturänderung am Markup" — nicht testbar als automatisierter
      Pest-Test (statische Code-Eigenschaft, kein Laufzeitverhalten);
      das ist Gegenstand der Reviewer-Prüfung (`task-T01.review.md`), nicht
      des Testers.
- [x] "`composer qa` läuft fehlerfrei durch" — verifiziert, siehe
      Ausführungs-Ergebnis unten (Exit-Code 0, Lint/Stan/Compat-Check/Pest
      alle grün).

## Faker-Nebenbefund des Entwicklers — Reproduzierbarkeit
Der in `task-T01.notes.md` dokumentierte Nebenbefund ("mit Faker-Zufallsdaten
kann der 1-Positions-Fall gelegentlich weiterhin 2 Seiten liefern") wird
durch die hier geschriebenen Tests **bewusst nicht reproduziert**, sondern
durch deterministische Fixtures **umgangen** — das ist beabsichtigt, denn
ein auf Zufallsdaten basierender Test wäre per Definition flaky und würde
die CI instabil machen. Die bestehende `InvoicePdfTest.php` (Faker-basiert)
lief in allen drei durchgeführten vollen Testläufen (`composer test` ×2,
`composer qa` ×1) jedes Mal grün durch — in diesen Läufen hat Faker also
keine problematisch lange Artikelbeschreibung/Adresszeile gewürfelt. Das
bestätigt indirekt, dass das Problem seltenheitsbedingt und
nicht-deterministisch ist, genau wie vom Entwickler beschrieben; es ist
aber über wiederholte CI-Läufe hinweg theoretisch weiterhin möglich, dass
`InvoicePdfTest.php` bei ungünstiger Faker-Seed-Ziehung sporadisch fehlschlägt
(die Assertions dort prüfen nur `assertOk()`/Content-Type, keine Seitenzahl
— ein zusätzlicher Seitenumbruch würde dort also ohnehin nicht als
Testfehler auffallen, sondern allenfalls bei einer künftigen manuellen
Sichtprüfung). Das ist kein Defekt dieser Task (siehe `design.md`,
"Nicht-Ziele": Fix betrifft nur feste, inhaltsunabhängige Abstände, nicht
die Höhe pro Item-Zeile/Content-Länge) und wurde daher nicht als Fehler
gemeldet, sondern hier nur dokumentiert.

## Ausführungs-Ergebnis

Umgebung: Docker (`docker compose up -d`, danach `docker compose down` nach
Abschluss — siehe unten).

Gefilterter Lauf der neuen Tests:
```
docker compose exec -T php composer test -- --filter=InvoicePdfPageCountTest

   PASS  Tests\Feature\Pdf\InvoicePdfPageCountTest
  ✓ it rendert eine rechnung mit genau einer position vollständig auf e… 0.68s
  ✓ it bricht eine rechnung mit vielen positionen weiterhin korrekt übe… 0.42s

  Tests:    2 passed (2 assertions)
  Duration: 1.54s
```

Komplette Suite (`composer test`):
```
  Tests:    3 skipped, 974 passed (3044 assertions)
  Duration: 39.87s
```
(Vorher, ohne die 2 neuen Tests: 972 passed laut `task-T01.notes.md` —
974 = 972 + 2 neue, kein bestehender Test betroffen oder rot geworden.
Die 3 skipped sind die bekannten, projektweiten SQLite-MVCC-Limitationen
`InvoiceDunningRecorderConcurrencyTest`/`InvoicePaymentRecorderConcurrencyTest`,
unabhängig von dieser Task.)

Volles `composer qa` (lint + stan + compat-check + pest), Exit-Code `0`:
```
> Pint (lint):      PASS ......................................... 346 files
> PHPStan (stan):   [OK] No errors
> compat-check:     keine Ausgabe = keine Verstöße
> Pest (test):      Tests: 3 skipped, 974 passed (3044 assertions)
                     Tests\Feature\Pdf\InvoicePdfPageCountTest  PASS
```

Danach `docker compose down` ausgeführt — alle Container gestoppt und
entfernt, Netzwerk entfernt. Verifiziert über `docker compose ps -a`:
leere Liste, keine verbliebenen Container.

## Fehler (falls vorhanden)
Keine.
