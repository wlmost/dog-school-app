# Triage: Anamnesis-PDF vermutlich vom selben Seitenumbruch-Bug betroffen

**Datum:** 2026-12-16
**Pfad-Vorschlag:** klein

## Quelle

Nebenbefund des Reviewers im Change
`openspec/changes/fix-invoice-pdf-single-item-pagebreak/`
(`task-T01.review.md`, Abschnitt "Sollte", Punkt "[Konsistenz]"), beim
Fix des Rechnungs-PDF-Seitenumbruchs bei wenigen Positionen.

## Befund

`backend/resources/views/pdf/anamnesis.blade.php` verwendet an mehreren
Stellen (laut Reviewer-Zitat Zeilen 11, 24, 30, 93-94) exakt dieselben,
noch **nicht** reduzierten Alt-Werte, die im Rechnungs-PDF
(`invoice.blade.php`) den unnötigen zweiten Seitenumbruch bei wenig
Inhalt verursacht haben:

- `padding: 20px` (body)
- `h2 { margin: 20px 0 10px 0; }`
- `h3 { margin: 15px 0 8px 0; }`
- `.footer { margin-top: 40px; padding-top: 15px; }`

Da dieselbe CSS-Struktur und dieselbe PDF-Bibliothek
(`barryvdh/laravel-dompdf`) verwendet wird, ist es plausibel, dass das
Anamnesis-PDF beim selben Muster (wenig Inhalt, z. B. eine Anamnese mit
wenigen beantworteten Fragen) ebenfalls einen überflüssigen zweiten
Seitenumbruch mit nur der Fußzeile erzeugt. **Nicht verifiziert** — dies
ist eine Übertragung der im anderen Template bestätigten Ursache, kein
eigener Rendering-Test für `anamnesis.blade.php` wurde durchgeführt
(siehe auch `verification.md` des Rechnungs-Change, Abschnitt "Nicht
auffindbar / nicht verifizierbar": der Skeptiker hat diese Datei
bewusst nicht geprüft, da außerhalb des damaligen Scopes).

## Einschätzung

- **Scope:** vermutlich identisch klein wie
  `fix-invoice-pdf-single-item-pagebreak` — reine CSS-`margin`/`padding`-
  Reduktion in einem einzigen Blade-Template, kein PHP-Logik-, kein
  Datenmodell-Code betroffen.
- **Risiko:** niedrig, rein visuell.
- **Nächster Schritt:** Architekt kann bei Aufnahme dieses Vorhabens auf
  `openspec/changes/fix-invoice-pdf-single-item-pagebreak/design.md` als
  Vorlage verweisen (gleiche Methodik: Ist/Soll-Tabelle fester Abstände,
  Verifikation über `getCanvas()->get_page_count()` statt rein visueller
  Prüfung — letzteres hat sich im Referenz-Change als deutlich
  belastbarer erwiesen als geplant und sollte hier direkt übernommen
  werden statt erst manuell zu prüfen).

## Offene Fragen für die nächste Triage-Runde

- Werden Anamnesen mit wenigen beantworteten Fragen in der Praxis
  überhaupt per PDF exportiert (Häufigkeit/Priorität)?
- Exakte aktuelle Zeilennummern in `anamnesis.blade.php` sind vom
  Reviewer zitiert, aber vom Architekten/Triage noch nicht selbst
  gegengelesen — vor einer Spec-Erstellung gegenprüfen.
