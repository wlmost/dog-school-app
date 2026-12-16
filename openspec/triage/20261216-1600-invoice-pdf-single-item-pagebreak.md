# Triage: Rechnungs-PDF Seitenumbruch bei einer Position

**Pfad:** klein
**Geschätzter Umfang:** 1 Datei (ggf. 2), PHP/Blade (kein Frontend-/TS-Anteil)
**Risiko:** niedrig — reines Layout/CSS im PDF-Template, keine Schnittstellen-, Auth- oder Datenmodell-Änderung, keine Migration
**Klarheit:** klar — Bug ist konkret reproduzierbar beschrieben, Lösungsrichtung (Kopfbereich komprimieren) vom User selbst vorgeschlagen

## Anforderung (Zusammenfassung)
Beim Rechnungs-PDF entsteht ein unnötiger Seitenumbruch, wenn die Rechnung
nur eine Position enthält: Seite 2 enthält dann nur die Fußzeile. Vermutung
des Users: der Kopfbereich (Logo + Firmeninfo) braucht zu viel vertikalen
Platz und sollte kompakter gestaltet werden, damit der Inhalt auf einer
A4-Seite bleibt.

## Befund im Repo (mit Datei:Zeile belegt)

- PDF-Erzeugung: `backend/app/Services/InvoicePdfRenderer.php:33` —
  `Pdf::loadView('pdf.invoice', ['invoice' => $invoice])->setPaper('a4', 'portrait')`
  (barryvdh/laravel-dompdf, siehe `backend/composer.json`, Paket
  `barryvdh/laravel-dompdf: ^3.1`).
- Haupt-Template: `backend/resources/views/pdf/invoice.blade.php`
  - `body { padding: 20px; }` (Zeile 12) plus Kopf-Tabelle mit Logo
    `max-height: 100px` (Zeile 138) und `company-info`-Partial
    (Zeile 142, `@include('pdf.partials.company-info')`).
  - Nach der Items-Tabelle (Zeile 171–196) folgen `totals-table`
    (Zeile 199–240), `payment-box` mit `margin-top: 30px` + `padding: 15px`
    (Zeile 94–99 / 243–261), optional `notes-box` (Zeile 264–269) und
    `footer` mit `margin-top: 40px` (Zeile 108–115 / 272–274).
  - Bei nur einer Position ist die `items`-Tabelle minimal hoch, aber die
    festen Abstände/Innenabstände von Kopfbereich, `payment-box` und
    `footer` (`margin-top: 30px`/`40px`, `padding: 15px`) summieren sich
    offenbar so, dass der Gesamtinhalt knapp über eine A4-Seite hinausragt
    — der Footer rutscht dann allein auf Seite 2.
  - Partials: `backend/resources/views/pdf/partials/company-info.blade.php`
    (h1 + 2 Zeilen Text) und
    `backend/resources/views/pdf/partials/company-footer-lines.blade.php`
    (2 Zeilen Text) sind selbst schlank; der Platzverbrauch kommt eher aus
    den CSS-Abständen (margins/paddings) im Haupttemplate als aus dem
    Partial-Inhalt.

Keine ungeprüften Referenzen — alle genannten Dateien/Zeilen wurden gelesen
und existieren wie beschrieben.

## Rückfragen an den User
Keine — Anforderung ist eindeutig, Bug ist im Code nachvollziehbar.

## Empfohlene nächste Aktion
`@architect` erstellt einen kleinen openspec-Change (z. B.
`fix-invoice-pdf-single-item-pagebreak`) mit einer Task für `dev-php`:
Kopfbereich (Logo-Höhe, `body`-Padding) und/oder die festen `margin-top`-
Werte von `payment-box`/`footer` in
`backend/resources/views/pdf/invoice.blade.php` so reduzieren, dass eine
Rechnung mit einer Position auf einer A4-Seite bleibt. Danach manuelle
Sichtprüfung des PDFs mit 1 Position UND mit mehreren Positionen (damit der
mehrseitige Fall nicht kaputtgeht) als Akzeptanzkriterium — da DomPDF-
Rendering nicht automatisiert pixelgenau testbar ist. Anschließend
`reviewer` + `tester` gemäß Standard-Workflow (klein-Pfad, kein Skeptiker/
User-Spec-Gate zwingend nötig, aber optional möglich).
