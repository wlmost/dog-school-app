## Kontext

Rendering-Pfad: `InvoiceController::downloadPdf()` und `InvoiceSent::attachments()`
nutzen beide `InvoicePdfRenderer::render()`
(`backend/app/Services/InvoicePdfRenderer.php:31-37`), die unverändert
bleibt — die Fix-Task betrifft ausschließlich
`backend/resources/views/pdf/invoice.blade.php`.

**Keine DB-bezogene Task:** Diese Änderung berührt weder Migrations noch
Eloquent-Queries noch raw SQL. Der MySQL/Postgres-Kompatibilitätscheck aus
`CLAUDE.md` Abschnitt 7 ("Projektspezifische Workflow-Regeln", DB-kritische
Tasks) entfällt für `T01` vollständig — es handelt sich um reines
CSS/Inline-Style im Blade-Template.

## Ziel

Eine Rechnung mit **einer** Position SHALL vollständig auf einer A4-Seite
(inkl. Fußzeile) dargestellt werden. Eine Rechnung mit **vielen** Positionen
SHALL weiterhin korrekt über mehrere Seiten umbrechen (DomPDFs normaler
Tabellenzeilen-Umbruch bei `table.items` bleibt unverändert — die Änderung
betrifft ausschließlich feste, inhaltsunabhängige Abstände, nicht die Höhe
pro Item-Zeile).

## Entscheidung: Welche Werte werden wie reduziert

Alle Änderungen betreffen ausschließlich
`backend/resources/views/pdf/invoice.blade.php`. Aktuelle Werte (Ist) und
Zielwerte (Soll):

| Selektor / Stelle | Zeile(n) | Ist | Soll |
|---|---|---|---|
| `body` padding | 12 | `padding: 20px;` | `padding: 15px;` |
| Kopf-Tabelle `margin-bottom` | 134 | `margin-bottom: 20px` (inline) | `margin-bottom: 10px` |
| Logo `max-height`/`max-width` | 138 | `max-width: 180px; max-height: 100px;` | `max-width: 150px; max-height: 70px;` |
| `.company-info` margin-bottom | 60 | `margin-bottom: 20px;` | `margin-bottom: 10px;` |
| `h2` margin | 24 | `margin: 20px 0 10px 0;` | `margin: 10px 0 8px 0;` |
| `.customer-box` margin | 64 | `margin: 20px 0;` | `margin: 10px 0;` |
| `.invoice-details` margin | 71 | `margin: 20px 0;` | `margin: 10px 0;` |
| `.totals-table` margin-top | 79 | `margin-top: 20px;` | `margin-top: 15px;` |
| `.payment-box` margin-top/padding | 94-96 | `margin-top: 30px; padding: 15px;` | `margin-top: 15px; padding: 12px;` |
| `.notes-box` margin-top | 102 | `margin-top: 20px;` | `margin-top: 15px;` |
| `.footer` margin-top/padding-top | 109-110 | `margin-top: 40px; padding-top: 15px;` | `margin-top: 20px; padding-top: 10px;` |

**Warum das den DomPDF-Seitenumbruch beeinflusst:** DomPDF berechnet den
Seitenumbruch rein aus der tatsächlich belegten Höhe des gerenderten
Inhalts relativ zur A4-Nutzfläche (ca. 297mm abzüglich `body`-Padding).
Bei einer Rechnung mit einer Position ist die `table.items` minimal hoch;
der "Überschuss", der aktuell den Inhalt über eine Seite hinaustreibt,
besteht fast ausschließlich aus den oben gelisteten festen
`margin`/`padding`-Werten plus der Logo-Höhe. Jede Reduzierung dieser
Werte senkt die Gesamthöhe 1:1 um den eingesparten Betrag (grobe Summe
der Einsparungen ca. 130-150px je nach Logo-Seitenverhältnis), was den
Inhalt wieder unter die Ein-Seiten-Grenze bringt, ohne die pro-Zeile-Höhe
der Items-Tabelle (und damit das Umbruchverhalten bei vielen Positionen)
anzutasten.

**Warum nicht noch aggressiver kürzen:** Die Werte wurden grob halbiert
statt auf ein Minimum reduziert, um die Lesbarkeit/optische Gliederung des
PDFs nicht zu beschädigen (reines "etwas komprimieren" laut User-Vorschlag,
kein radikales Redesign). Falls die manuelle Sichtprüfung in T01 zeigt,
dass eine Position immer noch nicht auf eine Seite passt, dürfen die
Soll-Werte in der Tabelle in der Implementierung weiter reduziert werden
(z. B. Logo auf `max-height: 60px`) — das bleibt im Rahmen dieser Task,
solange keine neuen Selektoren/Strukturen eingeführt werden.

## Nicht-Ziele

- Kein Wechsel der PDF-Bibliothek, keine Änderung an
  `InvoicePdfRenderer.php` oder `setPaper()`-Konfiguration.
- Keine Änderung an `pdf.partials.company-info` oder
  `pdf.partials.company-footer-lines` (Inhalte bleiben, wie von
  `pdf-company-branding` gefordert, unverändert).
- Kein automatisierter visueller Regressionstest wird in dieser Task
  eingeführt (DomPDF-Rendering ist nicht sinnvoll pixelgenau automatisiert
  testbar) — Akzeptanz erfolgt über manuelle Sichtprüfung, siehe
  `tasks.md`.

## Risiken / Trade-offs

- Rein visuelle Änderung ohne automatisierten Test → Regressionsrisiko bei
  künftigen Template-Änderungen bleibt bestehen; das ist bekannt und wird
  nicht in dieser kleinen Task gelöst.
- Kompaktere Abstände könnten bei sehr langen Firmennamen/Adressen
  (`company-info`-Partial) enger wirken; da die Partial-Inhalte laut
  Triage "schlank" sind (h1 + 2 Zeilen Text bzw. 2 Zeilen Text), wird das
  Risiko als gering eingeschätzt.
