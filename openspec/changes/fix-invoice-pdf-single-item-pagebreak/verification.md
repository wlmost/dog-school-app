# Verification: fix-invoice-pdf-single-item-pagebreak

**Gesamtstatus:** ok

`openspec validate fix-invoice-pdf-single-item-pagebreak` → `Change 'fix-invoice-pdf-single-item-pagebreak' is valid`. Strukturell einwandfrei, daher voller Realitätsabgleich durchgeführt.

## Bestätigt

Alle Zeilenangaben wurden gegen den aktuellen Stand von
`backend/resources/views/pdf/invoice.blade.php` (277 Zeilen, vollständig
gelesen) geprüft:

- `proposal.md`: "`backend/app/Services/InvoicePdfRenderer.php:33-36` mit
  `Pdf::loadView('pdf.invoice', ...)->setPaper('a4', 'portrait')`" →
  bestätigt in `InvoicePdfRenderer.php:33-34` (Zeile 35-36 sind
  `setOption(...)`-Aufrufe, aber Zeile 33/34 exakt wie zitiert).
- `proposal.md`: "`barryvdh/laravel-dompdf: v3.1.2` laut
  `backend/composer.lock:227-289`" → bestätigt, Paketblock beginnt exakt
  Zeile 227 (`"name": "barryvdh/laravel-dompdf"`), endet Zeile 289
  (`"source": "https://github.com/barryvdh/laravel-dompdf/tree/v3.1.2"`),
  Version `v3.1.2` in Zeile 228.
- `proposal.md`: "`<div class="footer">`,
  `backend/resources/views/pdf/invoice.blade.php:272-274`" → bestätigt,
  Zeilen 272/273/274 exakt `<div class="footer">` / `@include(...)` /
  `</div>`.
- `design.md`-Tabelle, **alle 11 Zeilen** exakt gegengeprüft — jede
  Ist-Angabe (Selektor, Zeile, Wert) stimmt zeichengenau mit der Datei
  überein:
  - `body` padding Z.12: `padding: 20px;` — bestätigt.
  - Kopf-Tabelle `margin-bottom` Z.134: `margin-bottom: 20px` (inline) —
    bestätigt.
  - Logo `max-width`/`max-height` Z.138: `max-width: 180px;
    max-height: 100px;` — bestätigt.
  - `.company-info` `margin-bottom` Z.60 — bestätigt.
  - `h2` `margin` Z.24: `margin: 20px 0 10px 0;` — bestätigt (zugehöriges
    `<h2>RECHNUNG</h2>` korrekt bei Z.147 referenziert).
  - `.customer-box` `margin` Z.64 — bestätigt.
  - `.invoice-details` `margin` Z.71 — bestätigt.
  - `.totals-table` `margin-top` Z.79 — bestätigt.
  - `.payment-box` `margin-top`/`padding` Z.94-96 (Z.94
    `margin-top: 30px;`, Z.95 `padding: 15px;`, Z.96 ist
    `background-color`) — Werte korrekt zitiert, Zeilenbereich leicht
    unscharf (die reinen margin/padding-Werte liegen in Z.94/95, nicht
    über den vollen Bereich 94-96), inhaltlich aber bestätigt.
  - `.notes-box` `margin-top` Z.102 — bestätigt.
  - `.footer` `margin-top`/`padding-top` Z.109-110 — bestätigt.
- `design.md`/`proposal.md`: "`pdf.partials.company-info` ... h1 + 2
  Zeilen Text" → bestätigt in
  `backend/resources/views/pdf/partials/company-info.blade.php:9-11`
  (`<h1>`, zwei `<p>`-Zeilen).
- `design.md`/`proposal.md`: "`pdf.partials.company-footer-lines` ... 2
  Zeilen Text" → bestätigt in
  `backend/resources/views/pdf/partials/company-footer-lines.blade.php:8-9`
  (zwei `<p>`-Zeilen, kein h1).
- `tasks.md`: "bestehender Download-Endpunkt
  (`InvoiceController::downloadPdf()`)" → bestätigt in
  `backend/app/Http/Controllers/Api/InvoiceController.php:390`, Route
  `GET /invoices/{invoice}/pdf` in `backend/routes/api.php:185`.
- `tasks.md`: "bestehendem Feature-Test, der die Route aufruft" →
  bestätigt, `backend/tests/Feature/InvoicePdfTest.php` existiert und
  kann als Vorlage für den manuellen PDF-Export dienen.
- `proposal.md`: "Keine Änderung an ... `InvoicePdfRenderer.php`" ist als
  Nicht-Ziel plausibel, da die Methode `render()` (Z.31-37) keinerlei
  Bezug zu CSS/Layout hat, sondern nur `loadView`/`setPaper`/`setOption`
  konfiguriert.

## Widerlegt

Keine der konkreten Ist-Wert-/Zeilen-Behauptungen in `design.md` oder
`proposal.md` ist falsch. Keine Widerlegungen gefunden.

## Nicht auffindbar / nicht verifizierbar

- `design.md`/`proposal.md`: Die quantitative Schätzung "grobe Summe der
  Einsparungen ca. 130-150px je nach Logo-Seitenverhältnis" sowie die
  Kernannahme, dass genau diese CSS-Reduktionen ausreichen, um den
  Seitenumbruch bei einer Position zu vermeiden, **ohne** das
  Mehrseiten-Verhalten bei vielen Positionen zu beschädigen, kann ohne
  tatsächliches DomPDF-Rendering nicht verifiziert werden. Dies ist keine
  falsifizierbare Code-Tatsache, sondern eine Rendering-Vorhersage. Der
  Architekt selbst markiert dies bereits als Unsicherheit (Abschnitt
  "Warum nicht noch aggressiver kürzen" + Akzeptanzkriterium in
  `tasks.md`, das auf manuelle Sichtprüfung verweist statt auf einen
  automatisierten Test) — das ist methodisch korrekt und wird hier nur
  bestätigt als "offen gelassen", nicht als falsch markiert.
- Ob `backend/resources/views/pdf/anamnesis.blade.php` (laut
  `pdf-company-branding`-Spec existent) von dieser Änderung mittelbar
  betroffen sein könnte, wurde nicht geprüft — die Spec adressiert
  ausschließlich `invoice.blade.php`, daher außerhalb des zu
  verifizierenden Behauptungsumfangs.

## Mögliche Lücken in der Ist/Soll-Tabelle (nicht als Fehler, sondern als
   Vollständigkeits-Hinweis für den Architekten/Reviewer)

Bei der Suche nach weiteren, vom Architekten nicht gelisteten Stellen,
die zur Seitenhöhe beitragen:

- Kein `@media print` im Template gefunden: `grep -n "@media"
  backend/resources/views/pdf/invoice.blade.php` → 0 Treffer. Keine
  übersehene media-Query-Logik.
- Kein explizites `line-height` im Template gefunden: `grep -rn
  "line-height" backend/resources/views/pdf/invoice.blade.php` → 0
  Treffer. Kein übersehener Line-Height-Faktor.
- Generische `table { margin: 15px 0; }`-Regel (Z.33-37) ist in der
  Ist/Soll-Tabelle **nicht** aufgeführt. Sie wirkt zusätzlich additiv:
  `table.items` erhält dadurch `margin-top: 15px` UND
  `margin-bottom: 15px` (nicht durch spezifischere Regeln überschrieben,
  da `table.items` keine eigene margin-Deklaration hat), und
  `.totals-table` erbt daraus weiterhin `margin-bottom: 15px` (nur
  `margin-top` wird durch `.totals-table { margin-top: ... }`
  überschrieben, Z.76-79). Diese ~30-45px sind in der Argumentation
  "Summe der festen Abstände" nicht mitgezählt, obwohl sie laut der
  eigenen Begründungslogik des Architekten ("fester,
  inhaltsunabhängiger Abstand") dieselbe Kategorie wie die gelisteten
  Werte sind. Das widerlegt keine Behauptung, ist aber eine Lücke in der
  Vollständigkeit der Analyse unter "Entscheidung: Welche Werte werden
  wie reduziert".
- `h3 { margin: 15px 0 8px 0; }` (Z.30, verwendet für "Zahlungs­informationen"/"Zahlungsbestätigung"/"Anmerkungen"-Überschriften
  innerhalb von `.payment-box`/`.notes-box`, siehe Z.245/258/266) ist
  ebenfalls nicht in der Tabelle aufgeführt und bleibt unverändert
  (~23px zusätzlich oberhalb/unterhalb dieser Überschriften). Gleiche
  Einordnung wie oben: keine falsche Behauptung, aber eine nicht
  betrachtete Stelle, die zur tatsächlichen Gesamthöhe beiträgt.
- Diese beiden Lücken relativieren tendenziell die Sicherheit der
  Schätzung "130-150px Einsparung reichen" eher nach unten (es gibt mehr
  unverändert bleibende Fixabstände als in der Tabelle erfasst), stützen
  aber gleichzeitig die im `design.md` selbst eingeräumte Eskalationsoption
  ("dürfen die Soll-Werte ... weiter reduziert werden"). Da `tasks.md`
  dev-php ohnehin zur manuellen Sichtprüfung zwingt, ist das Risiko durch
  den bestehenden Prozess abgefangen, nicht aber durch die Tabelle selbst
  vollständig erfasst.

## Neue Elemente (Plausibilität)

- `specs/invoice-pdf-layout/spec.md` als neue Capability: Geprüft gegen
  bestehende `openspec/specs/pdf-company-branding/spec.md` (deckt nur
  Kopf-/Fuß-**Inhalte**, keine Seitenumbruch-/Layout-Eigenschaften ab)
  und `openspec/specs/invoice-pdf-status-display/spec.md` (deckt
  Statusanzeige-Text ab, thematisch unabhängig). Kein inhaltlicher
  Überschneidungs- oder Konfliktbefund; `invoice-pdf-layout` adressiert
  tatsächlich einen bisher nicht spezifizierten Aspekt (Seitenumbruch-
  verhalten). Kapazitätsname kollidiert nicht mit einem bestehenden
  Verzeichnis unter `openspec/specs/` (31 vorhandene Capabilities
  durchsucht, keine `invoice-pdf-layout` darunter).
- `tasks.md` T01: Agent `dev-php` ist laut `CLAUDE.md` Abschnitt 2/7.2
  korrekt für Blade-Templates zuständig. Datei
  `backend/resources/views/pdf/invoice.blade.php` existiert und ist die
  einzige referenzierte Datei — Pfad korrekt, kein neuer Pfad, daher kein
  Konfliktpotenzial mit bestehender Struktur.

## Empfehlung

Die Spec ist ungewöhnlich sorgfältig belegt — alle 11 Zeilen der
Ist/Soll-Tabelle sowie alle weiteren Zeilen-/Pfadzitate in `proposal.md`
und `tasks.md` stimmen exakt mit dem Code überein, keine einzige
Widerlegung. Empfehlung: **fortfahren** (User-Gate 1 freigeben). Einzige
optionale Nacharbeit für den Architekten, kein Blocker: die generische
`table`-Margin (Z.33-37) und `h3`-Margin (Z.30) als zusätzliche,
unveränderte Fixabstände in `design.md` ergänzen oder bewusst als "im
Rahmen der Toleranz belassen" begründen — relevant nur, falls die
manuelle Sichtprüfung in T01 zeigt, dass die aktuell gewählten
Soll-Werte für eine Position allein nicht ausreichen.
