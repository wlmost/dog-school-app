# Abnahme: fix-invoice-pdf-single-item-pagebreak

**Status:** bereit-für-user-review

## Zusammenfassung des Fixes

Das Rechnungs-PDF (`backend/resources/views/pdf/invoice.blade.php`,
gerendert über `InvoicePdfRenderer::render()` mit
`Pdf::loadView('pdf.invoice', ...)->setPaper('a4', 'portrait')`)
erzeugte bei einer Rechnung mit genau einer Position einen unnötigen
zweiten Seitenumbruch, auf dem nur die Fußzeile stand. Ursache war die
Summe fester, inhaltsunabhängiger `margin`/`padding`-Werte im Kopf-,
Zwischen- und Fußbereich plus die Logo-Maximalgröße, nicht die
Items-Tabelle selbst.

T01 hat diese Werte gemäß der Ist/Soll-Tabelle in `design.md` reduziert
(`body`-Padding, `h2`-Margin, Kopf-Tabellen-Margin, Logo-Maße,
`.company-info`, `.customer-box`, `.invoice-details`, `.totals-table`,
`.payment-box`, `.notes-box`, `.footer`) und zusätzlich zwei vom
Skeptiker in `verification.md` identifizierte, nicht in der ursprünglichen
Tabelle erfasste additive Fixabstände (`h3`-Margin, generische
`table`-Margin) im gleichen Verhältnis mitreduziert
(`task-T01.notes.md:11-39`, bestätigt im Diff von
`backend/resources/views/pdf/invoice.blade.php`). Keine neuen
CSS-Selektoren, keine Strukturänderung am Markup, keine Änderung an
`InvoicePdfRenderer.php` oder den Partials `pdf.partials.company-info`
/ `pdf.partials.company-footer-lines`.

## Status aller Tasks

- **T01** (einzige Task): abgehakt in `tasks.md` (alle 5
  Akzeptanzkriterien mit `[x]` markiert). Querverweis-Verifikation:
  - Seitenzahl-Verhalten: durch echtes DomPDF-Rendering bestätigt
    (`task-T01.notes.md`, `getCanvas()->get_page_count()` nach
    `output()`), zusätzlich automatisiert abgesichert durch die zwei
    neuen Tests in `backend/tests/Feature/Pdf/InvoicePdfPageCountTest.php`
    (laut `task-T01.test-report.md`: 1 Position → 1 Seite, 40 Positionen
    → mehrseitig, beide grün).
  - Keine neuen Selektoren / keine Strukturänderung: durch Reviewer
    bestätigt (`task-T01.review.md`, Abschnitt "Lob").
  - `composer qa`: laut `task-T01.notes.md` und `task-T01.test-report.md`
    jeweils grün (Pint, PHPStan, compat-check, Pest — 974 passed, 3
    skipped, die 3 Skips sind bekannte, projektweite
    SQLite-MVCC-Limitationen unabhängig von diesem Change).
- **openspec validate fix-invoice-pdf-single-item-pagebreak --strict**:
  `Change 'fix-invoice-pdf-single-item-pagebreak' is valid` (lokal erneut
  ausgeführt, Exit-Code 0).
- **Review:** `task-T01.review.md` — Gesamtempfehlung "ok (mit Auflagen
  vor dem Commit)", **keine** "Muss"-Befunde. Alle "Sollte"-Befunde sind
  entweder unten als bekannte Grenze dokumentiert oder durch den
  Commit-Zuschnitt in Schritt 4 abgedeckt (siehe nächster Abschnitt).

## Bekannte, akzeptierte Grenzen (nicht Teil dieses Scopes)

1. **500-Zeichen-Artikelbeschreibung kann real weiterhin einen zweiten
   Seitenumbruch auslösen.** Der Reviewer hat festgestellt
   (`task-T01.review.md`, Abschnitt "Sollte"), dass
   `backend/app/Http/Requests/StoreInvoiceRequest.php:34`
   (`'items.*.description' => ['required', 'string', 'max:500']`) eine
   bis zu 500 Zeichen lange, valide Nutzereingabe pro Position zulässt.
   Eine ungewöhnlich lange Artikelbeschreibung bei nur einer Position
   kann denselben Seitenumbruch-Effekt real auslösen — nicht nur bei
   Faker-Testdaten, wie der Entwickler es ursprünglich eingeordnet hatte
   (`task-T01.notes.md:94-109`). Das ist **kein Fehler dieser Task**:
   `design.md` grenzt den Fix explizit auf feste, inhaltsunabhängige
   Abstände ab, nicht auf die Höhe pro Item-Zeile/Content-Länge
   (Nicht-Ziel). Ein mehrzeiliger Text braucht legitim mehr vertikalen
   Platz; das lässt sich ohne Inhaltsbegrenzung oder eine
   komplexere Lösung (z. B. kleinere Schrift bei langen Beschreibungen)
   nicht beheben, ohne den Scope dieses Changes zu sprengen.
   **Akzeptiert als bekannte Grenze**, keine Nacharbeit in diesem Change.

2. **`backend/resources/views/pdf/anamnesis.blade.php` vermutlich vom
   selben Bug-Muster betroffen.** Der Reviewer hat festgestellt
   (`task-T01.review.md`, Abschnitt "Sollte", "[Konsistenz]"), dass
   dieses zweite PDF-Template dieselben, noch nicht reduzierten
   Alt-Werte verwendet (`padding: 20px`, `h2`-Margin, `h3`-Margin,
   `.footer`-Margin/Padding) und daher potenziell denselben
   Seitenumbruch-Bug bei wenig Inhalt aufweist. Explizit außerhalb des
   Scopes von `proposal.md` (betrifft nur `invoice.blade.php`) und vom
   Skeptiker in `verification.md` bewusst nicht geprüft. **Nacharbeit
   ist nicht Teil dieses Changes**, aber damit es nicht verloren geht,
   wurde eine neue Triage-Datei angelegt:
   `openspec/triage/20261216-1700-anamnesis-pdf-same-pagebreak-risk.md`.

## Commit-Hygiene (Reviewer-Befund, abgearbeitet)

Der Reviewer hat zusätzlich festgestellt, dass im Working Tree zwei
fremde, nicht task-bezogene uncommittete Änderungen lagen
(`.gitignore` mit `+beispiel_export.json`, neues, untracked
`.claude/settings.json`). Diese waren bereits vor diesem Change
bestehende, unabhängige lokale Änderungen des Users und wurden beim
Abnahme-Commit **gezielt nicht** mitgenommen (kein `git add -A`/`git
add .`, stattdessen explizites Stagen nur der task-bezogenen Dateien).
Beide Dateien bleiben unverändert im Working Tree des Users erhalten.

## Erfüllt

- Fix funktional korrekt und automatisiert abgesichert (2 neue,
  deterministische Pest-Tests statt nur manueller Sichtprüfung — über
  die Anforderung aus `tasks.md` hinausgehend).
- Keine Regression bei mehrseitigen Rechnungen (40-Positionen-Test grün).
- Keine PHP-Code-Änderung, daher kein PHP-8.3/8.4-Kompatibilitätsrisiko.
- `openspec validate --strict` grün, keine "Muss"-Review-Befunde offen,
  `composer qa` komplett grün.
- Scope sauber eingehalten: nur `invoice.blade.php` plus neuer Test
  geändert, keine Partials/Renderer-Änderung.

## Offen / Nacharbeit

- Keine Nacharbeit an diesem Change nötig. Die zwei oben dokumentierten
  Punkte sind bewusst akzeptierte Grenzen bzw. als Folge-Vorhaben in
  einer neuen Triage-Datei erfasst, kein Blocker für dieses Gate.

## Empfehlung an den User

Der Change ist vollständig, spec-konform und sauber getestet (automatisiert
statt nur manuell wie ursprünglich geplant) — bereit für User-Gate 2
(Freigabe zur Archivierung). Für das vermutete Folgeproblem im
Anamnesis-PDF-Template wurde eine eigene Triage-Datei angelegt, die bei
Gelegenheit separat aufgegriffen werden sollte.
