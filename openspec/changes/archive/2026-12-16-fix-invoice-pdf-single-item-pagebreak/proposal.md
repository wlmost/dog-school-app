## Why

Das Rechnungs-PDF (`backend/resources/views/pdf/invoice.blade.php`,
gerendert über `backend/app/Services/InvoicePdfRenderer.php:33-36` mit
`Pdf::loadView('pdf.invoice', ...)->setPaper('a4', 'portrait')`,
`barryvdh/laravel-dompdf: v3.1.2` laut `backend/composer.lock:227-289`)
erzeugt einen unnötigen zweiten Seitenumbruch, wenn die Rechnung nur eine
Position enthält. Auf der zweiten Seite steht dann ausschließlich die
Fußzeile (`<div class="footer">`, `backend/resources/views/pdf/invoice.blade.php:272-274`).

Ursache ist nicht die Items-Tabelle selbst (die ist bei einer Position
minimal hoch), sondern die Summe fester vertikaler Abstände
(`margin`/`padding`) im Kopf-, Zwischen- und Fußbereich des Templates, die
sich bei wenig Inhalt zu mehr als einer A4-Seite aufaddieren:

- `body { padding: 20px; }` — `backend/resources/views/pdf/invoice.blade.php:12`
- Kopf-Tabelle `margin-bottom: 20px` — Zeile 134, Logo `max-height: 100px` — Zeile 138
- `.company-info { margin-bottom: 20px; }` — Zeile 60
- `h2 { margin: 20px 0 10px 0; }` — Zeile 24 (für `<h2>RECHNUNG</h2>`, Zeile 147)
- `.customer-box { margin: 20px 0; padding: 10px; }` — Zeile 64-65
- `.invoice-details { margin: 20px 0; }` — Zeile 71
- `.totals-table { margin-top: 20px; }` — Zeile 79
- `.payment-box { margin-top: 30px; padding: 15px; }` — Zeile 94-96
- `.footer { margin-top: 40px; padding-top: 15px; }` — Zeile 109-110

Der User hat die Lösungsrichtung selbst vorgeschlagen: den Kopfbereich (und
analog die übrigen festen Abstände) kompakter gestalten, damit der Inhalt
bei wenigen Positionen auf einer Seite bleibt.

## What Changes

- Reduzierung der oben genannten festen `margin`/`padding`-Werte sowie der
  maximalen Logo-Höhe in `backend/resources/views/pdf/invoice.blade.php`
  (konkrete Zielwerte siehe `design.md`), sodass eine Rechnung mit einer
  Position vollständig auf einer A4-Seite inkl. Fußzeile passt.
- Keine Änderung an Inhalten, Datenfeldern, Partials
  (`pdf.partials.company-info`, `pdf.partials.company-footer-lines`
  bleiben inhaltlich unverändert — siehe Capability `pdf-company-branding`,
  die weiterhin erfüllt bleibt) oder am PHP-Rendering-Code
  (`InvoicePdfRenderer.php` bleibt unverändert).
- Mehrseitige Rechnungen (viele Positionen) müssen weiterhin korrekt über
  mehrere Seiten umbrechen — die Änderung betrifft nur feste
  Kopf-/Fuß-Abstände, nicht die Höhe pro Item-Zeile.

## Capabilities

### New Capabilities
- `invoice-pdf-layout`: Formalisiert erstmals als Anforderung, dass das
  Rechnungs-PDF bei wenigen Positionen auf einer A4-Seite bleibt und bei
  vielen Positionen weiterhin korrekt mehrseitig umbricht. Diese
  Eigenschaft war bisher nicht in `openspec/specs/` spezifiziert (nur die
  Kopf-/Fuß-**Inhalte** sind in `pdf-company-branding` spezifiziert, nicht
  deren Seitenlayout-Verhalten).

### Modified Capabilities
- keine — `pdf-company-branding` (Kopf-/Fuß-Inhalte) ist von dieser
  rein layout-bezogenen Änderung nicht betroffen; die dort geforderten
  Textinhalte bleiben identisch.

## Impact

- **Scope:** Backend/Blade-Template, reines CSS/Layout. Kein PHP-Logik-,
  kein Datenmodell-, keine Migrations-Änderung. **Keine DB-bezogene Task**
  (siehe `design.md`).
- **Betroffene Dateien:** `backend/resources/views/pdf/invoice.blade.php`
  (einzige geänderte Datei).
- **Risiko:** niedrig. Kein automatisierter Pixel-Test möglich (DomPDF);
  Akzeptanz erfolgt über manuelle Sichtprüfung eines Test-PDFs mit 1
  Position und eines mit mehreren Positionen.
