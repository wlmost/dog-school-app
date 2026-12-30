# Abnahme: add-invoice-cleanup-audit-log

**Status:** bereit-für-user-review

## Geprüft

1. **Strukturelle Validität:** `openspec validate add-invoice-cleanup-audit-log --strict`
   → `Change 'add-invoice-cleanup-audit-log' is valid`.
2. **Vollständigkeit:** Alle vier Tasks (T01–T04) in `tasks.md` sind
   vollständig abgehakt, inkl. aller Akzeptanzkriterien.
3. **Diff vs. Spec/Design:** `git diff main...feature/add-invoice-cleanup-audit-log`
   (25 Dateien, 2920 Zeilen, rein additiv, keine Löschungen) geprüft
   gegen `proposal.md`/`design.md`/`tasks.md`:
   - `backend/database/migrations/2026_12_30_150000_create_invoice_deletion_logs_table.php`
     entspricht Zeile für Zeile dem Schema aus `design.md` Entscheidung 2
     (inkl. bewusst fehlender FK auf `invoice_id`, `nullOnDelete()` auf
     `deleted_by_user_id`). Ausschließlich portable Laravel-Schema-Builder-Methoden.
   - `backend/app/Http/Controllers/Api/InvoiceCleanupController.php`
     (selbst gelesen, Zeilen 1–108): `destroy()` lehnt `draft` mit 422 ab,
     baut den `InvoiceDeletionLog`-Eintrag und `$invoice->delete()`
     innerhalb eines gemeinsamen `DB::transaction()`-Blocks, verwendet
     exakt die in `design.md`/`tasks.md` vorgegebenen Kernmetadaten-Felder.
     Keine Blockade bei vorhandenen Zahlungen/Mahnungen/Storno-Verknüpfungen
     (design.md Entscheidung 5, Punkt 3).
   - `backend/routes/api.php:258–262` (selbst gelesen): neue Routen liegen
     in einer eigenen `Route::middleware('can:admin')->group(...)`-Gruppe,
     exakt analog zur bestehenden Announcement-Gruppe. `InvoicePolicy.php`
     ist laut Diff **nicht** verändert — keine Vermischung mit der
     bestehenden Lösch-Policy.
   - Spec-Delta (`specs/invoice-cleanup-audit-log/spec.md`) spiegelt die
     Requirements korrekt wider; der vom Reviewer bemängelte
     Wortlaut-Unschärfe ("Mahnungs-Summe" vs. nur `dunnings_count`) ist
     bereits korrigiert (Spec-Text spricht jetzt präzise von "aggregierte
     Zahlungsanzahl und -summe sowie die Mahnungsanzahl").
4. **Review-Befunde (`task-T02.review.md`):** Gesamtempfehlung "ok",
   keine Muss-Befunde. Der einzige Sollte-Befund (Spec-Wortlaut) ist laut
   Commit `f2a2eac` sowie eigener Lektüre des aktuellen `spec.md` behoben.
   Ein Könnte-Befund (ungenutzter `use`-Import, nur für `@see`-Docblock)
   bleibt offen — unkritisch, dokumentiert, kein Blocker.
5. **Testergebnisse:** `task-T02.test-report.md` meldet "alle-gruen".
   Zwei vom Tester selbst gefundene und geschlossene Lücken
   (Atomaritäts-Rollback-Test, Ende-zu-Ende-Test für gleichzeitig
   verwaiste Storno- **und** Mahngebühren-Verknüpfungen) sind durch neue
   Tests abgedeckt. Backend: 1030 passed, 3 vorbestehende (unabhängige)
   Skips, inkl. echtem Postgres-Lauf für die Migration. Frontend:
   470/470 Vitest-Tests grün, `npm run build` ohne Warnings (eigener
   Chunk `InvoiceCleanupView-*.js`), `npm run lint` 0 Fehler (nur
   projektweite Bestands-Warnungen).
6. **Abgrenzung zu `fix-invoice-draft-delete-role-mismatch` (PR #105):**
   `git diff main...feature/add-invoice-cleanup-audit-log` enthält
   **keine** Änderung an `backend/app/Policies/InvoicePolicy.php` (Diff
   für diese Datei ist leer) und keine Änderung an bestehenden Routen in
   `backend/routes/api.php` — nur 9 neue Zeilen (neue Routengruppe).
   PR #105 ändert ausschließlich `InvoicePolicy.php` und
   `InvoiceApiTest.php`. Kein Datei-Overlap im Anwendungscode zwischen
   beiden Changes bestätigt (per `gh pr view 105 --json files`
   gegengeprüft).

## Erfüllt

- Migration/Model/Factory für `InvoiceDeletionLog` (T01) exakt nach Schema.
- Admin-only Backend-Endpunkte (`index`, `destroy`) mit Pflicht-Begründung,
  Transaktions-Atomarität und Kernmetadaten-Protokollierung (T02).
- Frontend-API-Modul `invoiceCleanup.ts` (T03) mit 1:1 passendem
  Response-Vertrag zur Backend-Resource (vom Tester Feld-für-Feld
  verifiziert).
- Admin-Bereinigungsseite `InvoiceCleanupView.vue` (T04) mit Warnhinweisen,
  Pflicht-Begründungsfeld (client- und serverseitig gespiegelt) und
  lokalem Entfernen der Zeile ohne Reload.
- Saubere Trennung von der bestehenden `InvoicePolicy`/`InvoicesView.vue`
  (kein neuer Button dort) sowie von `fix-invoice-draft-delete-role-mismatch`.
- DB-Portabilität (CLAUDE.md 4.2) eingehalten, mit echtem Postgres-Test
  verifiziert.
- Shared-Hosting-Tauglichkeit (CLAUDE.md 4.3): synchrone Transaktion
  innerhalb eines HTTP-Requests, kein Worker/Daemon, kein Config-Flag
  (User-Entscheidung 4) nötig.

## Offen / Nacharbeit

- Keine blockierenden Punkte.
- Optional (nicht blockierend): Könnte-Befund aus `task-T02.review.md`
  (ungenutzter `InvoicePolicy`-Import, nur Docblock-Referenz) kann bei
  Gelegenheit bereinigt werden — kein Muss.

## Compliance-relevante User-Entscheidungen vom 2026-12-30 — zur erneuten Bestätigung im User-Gate 2

Dieser Change ist eine bewusste, protokollierte Ausnahme vom sonst
strikten "Storno statt Löschen"-Prinzip (`add-invoice-status-lifecycle`).
Die folgenden vier Punkte wurden vom User bereits entschieden (siehe
`proposal.md`, Abschnitt "Rückfragen an den User"), sollen hier aber vor
der Archivierung/PR-Erstellung noch einmal klar vor Augen geführt werden:

1. **Audit-Log-Umfang: Referenz + Kernmetadaten statt vollständigem
   Snapshot.** Das Log hält nur aggregierte Kernmetadaten (Rechnungsnummer,
   Status, Betrag, Kundenname/-E-Mail, Ausstellungsdatum, aggregierte
   Zahlungs-/Mahnungs-Kennzahlen) fest — **keine** Einzeldaten zu
   Positionen, Zahlungen oder Mahnungen. Nach dem Löschen sind diese
   Detaildaten bewusst nicht mehr rekonstruierbar.
2. **Kein Config-Flag.** Die Funktion ist auf allen Umgebungen (Demo und
   Produktion) gleichermaßen aktiv — ausschließlich abgesichert durch
   die Admin-Rolle (`can:admin`) und das Pflicht-Begründungsfeld, kein
   zusätzlicher Umgebungs-Schalter.
3. **Verwaiste Storno-/Mahngebühren-Dokumente: Warnhinweis statt
   Blockade.** Verknüpfte Dokumente werden beim Löschen der
   Ursprungsrechnung nicht automatisch mitgelöscht, sondern verlieren nur
   ihre Rückverknüpfung. Das Frontend zeigt vor der Bestätigung einen
   expliziten Warnhinweis mit den betroffenen Zahlen/Verknüpfungen an.
4. **Begründungsfeld als alleinige Absicherung gegen die gesetzliche
   Aufbewahrungspflicht (§ 147 AO / § 257 HGB).** Finalisierte/versendete
   Rechnungen unterliegen in Deutschland grundsätzlich einer
   Aufbewahrungspflicht von i. d. R. 10 Jahren; ein Hard-Delete einer
   **echten** (nicht zu Testzwecken angelegten) finalisierten Rechnung
   wäre davon unabhängig rechtlich problematisch. Das Werkzeug kann
   technisch nicht zwischen "echter" und "Test"-Rechnung unterscheiden.
   Der User hat entschieden, dass das Pflicht-Begründungsfeld
   (`min:10` Zeichen) als alleinige Absicherung ausreicht — **keine**
   zweite Admin-Bestätigung, **keine** Mindestalter-Sperre. Die fachliche
   Verantwortung für die korrekte Nutzung (nur echte Testdaten) bleibt
   vollständig beim ausführenden Admin.

## Empfehlung an den User

Der Change ist vollständig, spec-konform, reviewed und getestet (keine
offenen Muss-Befunde, keine offenen Testlücken) und überschneidet sich
nicht mit dem parallelen `fix-invoice-draft-delete-role-mismatch`
(PR #105). Da dies eine bewusste Ausnahme vom Storno-Prinzip mit
rechtlicher Tragweite ist, bitte die vier oben aufgeführten
Compliance-Entscheidungen noch einmal explizit bestätigen, bevor
Archivierung und PR-Erstellung freigegeben werden.
