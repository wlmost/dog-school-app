# invoice-pdf-layout

## Purpose

Legt fest, wie das Rechnungs-PDF (gerendert über `InvoicePdfRenderer::render()`
mit `setPaper('a4', 'portrait')` in `pdf/invoice.blade.php`) seinen Inhalt auf
A4-Seiten verteilt — unabhängig von der Anzahl der Rechnungspositionen.

## Requirements

### Requirement: Rechnungs-PDF mit wenigen Positionen bleibt auf einer A4-Seite

Das Rechnungs-PDF SHALL bei einer Rechnung mit genau einer Position vollständig auf einer A4-Seite dargestellt werden, einschließlich Kopfbereich, Kundendaten, Rechnungsdetails, Items-Tabelle, Summenblock, Zahlungs-/Bestätigungsbox und Fußzeile. Gerendert wird über `InvoicePdfRenderer::render()` mit `setPaper('a4', 'portrait')` in `pdf/invoice.blade.php`.

#### Scenario: Rechnung mit einer Position erzeugt kein zweites, fast leeres Blatt
- **GIVEN** eine Rechnung mit genau einer Rechnungsposition
- **WHEN** das PDF der Rechnung generiert wird
- **THEN** das PDF besteht aus genau einer Seite
- **AND** die Fußzeile erscheint am Ende dieser einen Seite, nicht auf
  einer zusätzlichen zweiten Seite

### Requirement: Rechnungs-PDF mit vielen Positionen bricht weiterhin korrekt mehrseitig um

Das Rechnungs-PDF SHALL bei einer Rechnung mit so vielen Positionen, dass
der Inhalt die Höhe einer A4-Seite überschreitet, weiterhin über mehrere
Seiten umbrechen, ohne abgeschnittenen oder überlappenden Inhalt.

#### Scenario: Rechnung mit vielen Positionen bleibt korrekt mehrseitig
- **GIVEN** eine Rechnung mit so vielen Positionen, dass der
  Gesamtinhalt eine A4-Seite überschreitet
- **WHEN** das PDF der Rechnung generiert wird
- **THEN** das PDF besteht aus mehreren Seiten
- **AND** jede Position der Items-Tabelle erscheint vollständig und
  genau einmal, ohne durch den Seitenumbruch abgeschnitten oder
  dupliziert zu werden
