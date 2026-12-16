# Review: T01

**Gesamtempfehlung:** ok (mit Auflagen vor dem Commit)

Hinweis zu TESTING.md: Der Diff enthält keine Test-Dateien, daher war das
Lesen von `TESTING.md` für dieses Review nicht erforderlich (CLAUDE.md
Abschnitt 0 der Review-Vorgaben greift nur bei Test-Diffs).

## Muss (blockiert Abnahme)
Keine.

## Sollte (vor Merge erledigen, kann diskutiert werden)

- **[Scope/Commit-Hygiene]** `.gitignore:85` (`git diff HEAD -- .gitignore`
  zeigt `+beispiel_export.json`): Diese Änderung gehört nicht zu T01 (Task
  betrifft laut `tasks.md:5` ausschließlich
  `backend/resources/views/pdf/invoice.blade.php`) und ist in keinem der
  Planungsartefakte (`proposal.md`, `design.md`, `task-T01.notes.md`)
  erwähnt. Vermutlich Abfallprodukt eines lokalen Experiments. Vorschlag:
  vor dem Commit aus dem Working Tree entfernen bzw. in einem separaten,
  unabhängig begründeten Commit führen — nicht zusammen mit dem T01-Fix
  committen.
- **[Scope/Commit-Hygiene]** `.claude/settings.json` (neu, untracked,
  Inhalt `{"model": "claude-sonnet-5"}`): ebenfalls nicht Teil von T01 und
  in keinem Artefakt dokumentiert. Vorschlag: prüfen, ob diese Datei
  überhaupt versioniert werden soll (lokale Tool-Konfiguration), und falls
  ja, getrennt von T01 committen.
- **[Testbarkeit/Dokumentation]** `task-T01.notes.md:94-109` (Nebenbefund
  Faker/lange Artikelbeschreibung): Der Entwickler stuft das Risiko als
  reines "Faker-Testdaten-Rauschen" ein. Tatsächlich ist die Beschreibung
  pro Rechnungsposition in Produktion über
  `backend/app/Http/Requests/StoreInvoiceRequest.php:34`
  (`'items.*.description' => ['required', 'string', 'max:500']`) bis zu
  500 Zeichen lang zulässig — eine ungewöhnlich lange, aber valide
  Nutzereingabe bei nur einer Position kann denselben Seitenumbruch-Effekt
  real auslösen, nicht nur bei zufälligen Testdaten. Das ist weiterhin kein
  Fehler dieser Task (design.md grenzt den Fix explizit auf
  inhaltsunabhängige Fixabstände ab, nicht auf Zeilenhöhe der
  Items-Tabelle), aber die Einordnung als rein testdatenbezogenes Risiko
  greift zu kurz. Vorschlag: dieses Restrisiko mit Bezug auf die reale
  500-Zeichen-Grenze (statt nur auf Faker) in `acceptance.md` dokumentieren,
  damit es nicht als geschlossen missverstanden wird. Keine zusätzliche
  CSS-Maßnahme in T01 nötig — ein mehrzeiliger Text braucht legitim mehr
  vertikalen Platz, das lässt sich ohne Inhaltsbegrenzung nicht lösen.
- **[Konsistenz]** `backend/resources/views/pdf/anamnesis.blade.php:11,24,30,93-94`:
  Dieses zweite PDF-Template verwendet exakt dieselben (noch nicht
  reduzierten) Alt-Werte (`padding: 20px`, `h2 margin: 20px 0 10px 0`,
  `h3 margin: 15px 0 8px 0`, `.footer margin-top: 40px`/`padding-top: 15px`)
  und ist daher potenziell vom selben Seitenumbruch-Bug betroffen, sobald
  wenig Inhalt vorhanden ist. Das ist explizit außerhalb des Scopes von
  `proposal.md:36-39` und wurde vom Skeptiker in `verification.md:86-90`
  bewusst nicht geprüft — kein Blocker für T01, aber ein Hinweis wert für
  einen eigenen Triage-Eintrag, damit die Inkonsistenz zwischen beiden
  Templates nicht vergessen wird.

## Könnte (optional, Verbesserung)

- **[Stil]** `backend/resources/views/pdf/invoice.blade.php` (z. B. Zeilen
  26, 32, 55, 62, 69, 93, 100, 107 im Diff): Der Diff entfernt nebenbei
  trailing whitespace auf mehreren leeren Zeilen zwischen CSS-Regeln
  (vermutlich Editor-Autoformat). Fachlich unschädlich, aber unnötiges
  Diff-Rauschen, das mit dem eigentlichen Fix nichts zu tun hat. Keine
  Handlungsnotwendigkeit, nur zur Kenntnis.

## Lob (kurz, was gut gelöst wurde)

- Exakte 1:1-Umsetzung der Ist/Soll-Tabelle aus `design.md` — alle 11
  tabellierten Werte plus die zwei vom Skeptiker nachträglich
  identifizierten Fixabstände (`h3`, generische `table`-Margin,
  `backend/resources/views/pdf/invoice.blade.php:30,36`) wurden
  konsistent im gleichen Verhältnis reduziert, ohne neue Selektoren oder
  Strukturänderungen einzuführen — exakt wie in `tasks.md:55-57` gefordert.
- Die Verifikationsmethode in `task-T01.notes.md:41-92` (echtes
  DomPDF-Rendering über `getCanvas()->get_page_count()` nach `output()`,
  mit deterministischen statt Faker-Testdaten, 3x reproduzierbar) ist
  deutlich aussagekräftiger als eine rein visuelle Stichprobe und zeigt
  sauber sowohl den 1-Positions- als auch den 40-Positionen-Fall.
- Keinerlei PHP-Code im Diff berührt (nur CSS/Inline-Style in
  `invoice.blade.php`) — damit entfällt die PHP-8.3/8.4-Kompatibilitätsprüfung
  aus CLAUDE.md Abschnitt 4.1 vollständig und korrekt begründet.
