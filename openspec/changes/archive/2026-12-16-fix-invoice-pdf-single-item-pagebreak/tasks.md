# Tasks für fix-invoice-pdf-single-item-pagebreak

## T01: Feste Abstände im Rechnungs-PDF-Template reduzieren
- **Agent:** dev-php
- **Dateien:** `backend/resources/views/pdf/invoice.blade.php`
- **Abhängigkeiten:** keine
- **DB-kritisch:** NEIN — reines CSS/Layout im Blade-Template, keine
  Migration, kein raw SQL, kein Eloquent-Zugriff betroffen (siehe
  `design.md`, Abschnitt "Kontext").
- **Beschreibung:** Die in `design.md` (Abschnitt "Entscheidung: Welche
  Werte werden wie reduziert") tabellierten `margin`/`padding`-Werte sowie
  die Logo-`max-width`/`max-height` von Ist auf Soll anpassen:
  - `body` padding (Zeile 12): `20px` → `15px`
  - Kopf-Tabelle `margin-bottom` (Zeile 134): `20px` → `10px`
  - Logo (Zeile 138): `max-width: 180px; max-height: 100px;` → `max-width: 150px; max-height: 70px;`
  - `.company-info` `margin-bottom` (Zeile 60): `20px` → `10px`
  - `h2` `margin` (Zeile 24): `20px 0 10px 0` → `10px 0 8px 0`
  - `.customer-box` `margin` (Zeile 64): `20px 0` → `10px 0`
  - `.invoice-details` `margin` (Zeile 71): `20px 0` → `10px 0`
  - `.totals-table` `margin-top` (Zeile 79): `20px` → `15px`
  - `.payment-box` `margin-top`/`padding` (Zeile 94-96): `margin-top: 30px; padding: 15px;` → `margin-top: 15px; padding: 12px;`
  - `.notes-box` `margin-top` (Zeile 102): `20px` → `15px`
  - `.footer` `margin-top`/`padding-top` (Zeile 109-110): `margin-top: 40px; padding-top: 15px;` → `margin-top: 20px; padding-top: 10px;`

  Keine neuen CSS-Selektoren, keine Strukturänderung am HTML/Blade-Markup,
  keine Änderung an `pdf.partials.company-info` oder
  `pdf.partials.company-footer-lines`.

  **Test-PDF erzeugen zur Prüfung:** Lokal (Docker-Umgebung) über den
  bestehenden Download-Endpunkt (`InvoiceController::downloadPdf()`, nutzt
  `InvoicePdfRenderer::render()`) je ein PDF für
  - eine Rechnung mit genau **einer** Position,
  - eine Rechnung mit **mehreren** Positionen (z. B. 10+, sodass ein
    mehrseitiger Umbruch vor dieser Änderung bereits korrekt war)

  erzeugen (z. B. via vorhandener Testdaten/Factory + `artisan tinker`
  oder bestehendem Feature-Test, der die Route aufruft und die PDF-Bytes
  in eine lokale Datei schreibt) und das jeweilige PDF visuell öffnen.

- **Akzeptanzkriterien:**
  - [x] PDF mit genau einer Position: Inhalt (Kopf, Kundendaten,
        Rechnungsdetails, Items-Tabelle, Summen, Zahlungsbox, Fußzeile)
        passt vollständig auf eine A4-Seite — kein zweites Blatt mit nur
        der Fußzeile.
  - [x] PDF mit mehreren Positionen (so viele, dass vor dieser Änderung
        bereits ein mehrseitiger Umbruch korrekt war): Der Umbruch bleibt
        weiterhin korrekt mehrseitig — Items-Tabelle, Summen und Fußzeile
        erscheinen nach wie vor dort, wo sie DomPDFs normaler
        Tabellen-/Fluss-Umbruch platziert; kein abgeschnittener oder
        überlappender Inhalt.
  - [x] Kopf- und Fußbereich zeigen weiterhin dieselben Inhalte wie vor
        der Änderung (Logo sichtbar, Firmeninfo aus
        `pdf.partials.company-info` vollständig lesbar, keine
        abgeschnittenen Texte durch die verkleinerte Logo-Höhe).
  - [x] `backend/resources/views/pdf/invoice.blade.php` enthält keine
        neuen CSS-Selektoren und keine Strukturänderung am Markup
        (ausschließlich die oben gelisteten Wertänderungen).
  - [x] `composer qa` (lint + stan + compat-check + pest) läuft fehlerfrei
        durch (Blade-Template-Änderung, kein PHP-Code betroffen, aber
        Pre-Flight-Pflicht laut `CLAUDE.md` Abschnitt 7.1 bleibt bestehen).
