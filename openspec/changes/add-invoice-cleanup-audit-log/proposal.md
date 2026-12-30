## Why

Per Triage (`openspec/triage/20261230-0930-invoice-delete-button.md`,
Abschnitt "Change B") und User-Entscheidung vom 2026-12-30 (siehe Memory
`project_invoice_delete_cleanup_decisions`): Das Storno-Prinzip
(lückenlose Rechnungsnummern) bleibt für den Normalfall bestehen —
`InvoicePolicy::delete()` erlaubt Hard-Delete weiterhin **nur** für
`draft`-Rechnungen (`backend/app/Policies/InvoicePolicy.php:81-84`,
unverändert durch diesen Change; die Trainer-Erweiterung dieser Regel ist
Gegenstand des separaten, kleinen Change `fix-invoice-draft-delete-role-mismatch`
und **nicht** Teil dieses Changes).

Für bereits finalisierte/versendete/stornierte Rechnungen, die
nachweislich nur zu Testzwecken angelegt wurden, besteht aber ein
legitimer Bedarf, sie dennoch endgültig zu entfernen (z. B. nach einem
Testlauf in der Demo-Umgebung oder nach einem versehentlichen
Freigeben/Versenden einer Testrechnung in der Produktion). Der User hat
entschieden, dafür **keinen** generellen Löschen-Button in der normalen
Rechnungsübersicht einzuführen, sondern eine **separate,
Admin-only-Bereinigungsseite** mit **Audit-Log** (wer, wann, welche
Rechnung, ggf. Begründung) zu schaffen — eine bewusste, protokollierte
Ausnahme von der sonst strikten "Storno statt Löschen"-Architektur aus
`add-invoice-status-lifecycle` (siehe `openspec/specs/invoice-status-lifecycle/spec.md`,
Requirement "Rechnung ist ab Status 'Offen' inhaltlich unveränderlich").

Dieser Change berührt damit bewusst eine bestehende Compliance-relevante
Architekturentscheidung (lückenlose Rechnungsnummern/Unveränderlichkeit
ab Freigabe) und erfordert deshalb laut CLAUDE.md Abschnitt 7
zwingend `@skeptic` und **User-Gate 1**, bevor irgendein `dev-*`-Agent
beauftragt wird.

## Rückfragen an den User — mit User-Entscheidung vom 2026-12-30

Die folgenden fünf Punkte waren bewusst **nicht** vom Architekten
entschieden, sondern als Vorschlag mit Begründung markiert
("Empfehlung:") — sie betreffen Compliance-/Datenmodell-Entscheidungen.
Der User hat die vier echten Entscheidungspunkte (Fragen 2, 4 und die
daran anknüpfenden Teilfragen) inzwischen entschieden; Fragen 1 und 3
waren unstrittig und folgen der Architekten-Empfehlung. Siehe auch
Memory `project_invoice_delete_cleanup_decisions`.

### Frage 1: Neues Audit-Log-Datenmodell oder bestehender Mechanismus?

Bestandscode-Check (2026-12-30): `grep -i "audit\|activitylog"` über
`backend/app/` liefert **keinen Treffer**. `backend/composer.lock`
enthält **keine** Audit-/ActivityLog-Bibliothek (einziger
`spatie/*`-Treffer ist `spatie/once`, eine reine
Utility-Bibliothek ohne Bezug zu Audit-Logging). Es existiert im Projekt
also **kein** generischer Audit-Mechanismus, der wiederverwendet werden
könnte.

**Empfehlung:** Neues, dediziertes Model `App\Models\InvoiceDeletionLog`
mit eigener Migration `invoice_deletion_logs` (siehe `design.md`,
Entscheidung 1). Kein Fremdpaket (kein `spatie/laravel-activitylog` o.ä.)
— das wäre für einen einzigen, eng umrissenen Anwendungsfall (Hard-Delete
von Rechnungen) eine überdimensionierte neue Abhängigkeit (YAGNI), die
zudem shared-hosting-tauglich bleiben muss (keine Laufzeit-Annahmen, die
CLAUDE.md Abschnitt 3/4.3 widersprechen).

### Frage 2: Snapshot der gelöschten Rechnung oder nur Referenz/Kernmetadaten?

**User-Entscheidung: Referenz + Kernmetadaten**, nicht der vom
Architekten empfohlene vollständige JSON-Snapshot. Das Audit-Log hält
Rechnungsnummer, Status, Dokumenttyp, Betrag, Kundenname/-E-Mail,
Ausstellungsdatum sowie aggregierte Zahlungs-/Mahnungs-Kennzahlen
(Anzahl, Summe) fest — **keine** Einzeldaten zu Items, Zahlungen oder
Mahnungen. Nach dem Löschen sind diese Detaildaten bewusst nicht mehr
rekonstruierbar. Siehe `design.md` Entscheidung 2 für das finale Schema.

**Wichtiger Hinweis (Compliance, zur Kenntnisnahme, unverändert
gültig):** Finalisierte/versendete Rechnungen unterliegen in
Deutschland grundsätzlich einer gesetzlichen Aufbewahrungspflicht
(§ 147 AO / § 257 HGB, i. d. R. 10 Jahre) — ein Hard-Delete einer
**echten** (nicht zu Testzwecken angelegten) finalisierten Rechnung wäre
unabhängig vom Audit-Log rechtlich problematisch. Diese Funktion ist
laut User-Entscheidung ausdrücklich nur für **nachweislich zu
Testzwecken angelegte** Rechnungen gedacht; das Werkzeug selbst kann
technisch nicht zwischen "echter" und "Test"-Rechnung unterscheiden.
Der User hat entschieden, dass das Pflichtfeld "Begründung" als
alleinige Absicherung ausreicht (siehe Frage 4b unten) — keine
zusätzliche technische Schutzmaßnahme.

### Frage 3: Zugriff ausschließlich Admin, eigene Policy/Route?

**Empfehlung:** Ja — eigene Autorisierung getrennt von der bestehenden
`InvoicePolicy`, analog zum bereits im Projekt etablierten Muster für
andere Admin-only-Bereiche (`Route::middleware('can:admin')->group(...)`,
z. B. `backend/routes/api.php:228-231` Trainer-Verwaltung, `:242-245`
Settings, `:247-253` Announcement-Verwaltung — alle nutzen das bestehende
`Gate::define('admin', ...)` aus
`backend/app/Providers/AppServiceProvider.php:54-56`). Siehe `design.md`
Entscheidung 3. Die bestehende `InvoicePolicy::delete()` bleibt
unverändert (nur `draft`-Rechnungen, siehe "Why" oben) — die neue
Bereinigungsfunktion ist bewusst ein **separater** Code-Pfad, nicht eine
Erweiterung dieser Policy.

### Frage 4: Umgebungs-Einschränkung (z. B. nicht in Produktion) oder überall mit Admin-Rolle + Audit-Log abgesichert?

**User-Entscheidung: Überall aktiv, kein Config-Flag.** Die Funktion
ist auf allen Umgebungen (Demo und Produktion) gleichermaßen aktiv,
ausschließlich abgesichert durch die Admin-Rolle und das
Pflicht-Begründungsfeld. **Kein** zusätzlicher
`config('invoicing.cleanup_enabled')`-Schalter, abweichend von der
ursprünglichen Architekten-Empfehlung. Siehe `design.md` Entscheidung 4.

**Frage 4b (zusätzliche Rückfrage zur Absicherung gegen die
Aufbewahrungspflicht aus Frage 2): User-Entscheidung: Das
Pflicht-Begründungsfeld reicht als Absicherung aus** — keine zweite
Admin-Bestätigung, keine Mindestalter-Sperre für Rechnungen. Die
fachliche Verantwortung für die korrekte Nutzung bleibt vollständig
beim ausführenden Admin.

### Frage 5: Umgang mit bereits vorhandenen Zahlungen/Mahnungen beim Hard-Delete

**User-Entscheidung: Warnhinweis vor Bestätigung** (entspricht der
Architekten-Empfehlung unverändert, siehe unten und `design.md`
Entscheidung 5).

Bestandscode-Check der FK-Constraints (2026-12-30):
- `invoice_items.invoice_id` → `onDelete('cascade')`
  (`backend/database/migrations/2025_12_22_185120_create_invoice_items_table.php:16`)
- `payments.invoice_id` → `onDelete('cascade')`
  (`backend/database/migrations/2025_12_22_185135_create_payments_table.php:16`)
- `invoice_dunnings.invoice_id` → `onDelete('cascade')`
  (`backend/database/migrations/2026_08_12_130002_create_invoice_dunnings_table.php:16`)
- `invoices.original_invoice_id` (Selbstreferenz: Stornorechnung →
  Original) → `nullOnDelete()`
  (`backend/database/migrations/2026_08_12_130004_add_original_invoice_id_to_invoices_table.php:23`)
- `invoice_dunnings.fee_invoice_id` (Mahngebühren-Dokument) →
  `nullOnDelete()`
  (`backend/database/migrations/2026_08_14_140002_add_fee_invoice_id_to_invoice_dunnings_table.php:29`)

Das heißt: Ein Hard-Delete einer Rechnung löscht **automatisch** auf
DB-Ebene alle zugehörigen `InvoiceItems`, `Payments` und `InvoiceDunnings`
mit (Cascade) — unabhängig davon, was der neue Endpunkt zusätzlich tut.
Falls die zu löschende Rechnung aber selbst eine **Stornorechnung** zu
einer anderen Rechnung besitzt (`cancellationInvoice`) oder ein
**Mahngebühren-Dokument** referenziert wird (`fee_invoice_id` zeigt auf
sie), wird dieses verknüpfte Dokument **nicht** mitgelöscht, sondern nur
seine Verknüpfung auf `null` gesetzt (`nullOnDelete()`) — es entsteht ein
verwaistes, aber weiterhin existierendes Dokument ohne Rückverweis.

**Empfehlung:** Keine automatische Vollkaskadierung ohne Rückfrage.
Stattdessen:
1. Der Endpunkt prüft vor dem Löschen explizit, ob Zahlungen
   (`payments()->exists()`), Mahnungen (`dunnings()->exists()`), eine
   Stornorechnung (`cancellationInvoice()->exists()`) oder
   Mahngebühren-Referenzen (`dunningFeeInvoices()->exists()`) vorhanden
   sind.
2. Falls ja: Der Snapshot (Frage 2) hält Anzahl/Summen dieser
   verknüpften Datensätze fest, **und** das Frontend zeigt dem Admin vor
   dem endgültigen Löschen eine explizite Warnung mit diesen Zahlen (z. B.
   "Diese Rechnung hat 2 Zahlungen über insgesamt 150,00 € und wird
   zusammen mit diesen Zahlungen unwiderruflich gelöscht.").
3. Verwaiste Stornorechnungen/Mahngebühren-Dokumente werden **nicht**
   automatisch mitgelöscht (kein Kaskadieren über die DB-Grenze hinaus,
   kein impliziter Zweit-Löschvorgang) — das wäre ein zu großer,
   unerwarteter Nebeneffekt für ein einzelnes Lösch-Kommando. Ein Admin,
   der auch das verknüpfte Dokument entfernen will, tut dies über einen
   zweiten, expliziten Aufruf der Bereinigungsseite.

Siehe `design.md` Entscheidung 5 für die genaue Umsetzung (Warnhinweis,
keine Blockade, nur Information + Pflicht-Bestätigung).

## What Changes (Stand 2026-12-30, finale User-Entscheidungen eingearbeitet)

- **Neues Audit-Log-Datenmodell** `InvoiceDeletionLog` (Migration, Model,
  Factory) mit Kernmetadaten-Spalten statt vollständigem Snapshot —
  siehe Frage 2/`design.md` Entscheidung 2.
- **Neue Admin-only Backend-Endpunkte** unter `/api/v1/admin/invoices/...`
  (analog zum bestehenden `/admin/announcements`-Muster,
  `backend/routes/api.php:247-253`): Liste der für die Bereinigung
  infrage kommenden (nicht-draft) Rechnungen, sowie ein Hard-Delete-Endpunkt
  mit Pflicht-Begründungsfeld, der vor dem Löschen einen
  Kernmetadaten-Eintrag in `invoice_deletion_logs` schreibt.
- **Neue, separate Autorisierung** (`can:admin`-Middleware, keine
  Änderung an `InvoicePolicy`).
- **Neue Frontend-Seite** `InvoiceCleanupView.vue`, erreichbar nur für
  Admins (`requiresAdmin: true`, analog zu `SettingsView`/
  `AnnouncementsView`), mit Liste, Warnhinweisen (Zahlungen/Mahnungen/
  Storno-Verknüpfungen) und Pflicht-Begründungsfeld vor dem endgültigen
  Löschen. **Kein** zusätzlicher Button in der bestehenden
  `InvoicesView.vue`.
- **Kein Config-Flag:** Die Funktion ist überall (Demo und Produktion)
  aktiv, ausschließlich durch `can:admin` + Pflicht-Begründungsfeld
  abgesichert — siehe Frage 4/`design.md` Entscheidung 4.

## Out of Scope

- **Änderung der bestehenden `InvoicePolicy::delete()`-Regel** (nur
  `draft`): bleibt unverändert, siehe "Why". Die Trainer-Rollen-Erweiterung
  für `draft`-Löschung ist Gegenstand des separaten Change
  `fix-invoice-draft-delete-role-mismatch`.
- **Löschen-Button in der normalen Rechnungsübersicht** (`InvoicesView.vue`)
  für nicht-draft-Rechnungen: explizit nicht gewünscht (User-Entscheidung).
- **Automatisches Mit-Löschen verwaister Storno-/Mahngebühren-Dokumente**:
  siehe Frage 5 — bewusst nicht automatisiert.
- **Generischer, wiederverwendbarer Audit-Log-Mechanismus für andere
  Entitäten** (z. B. Kunden, Hunde): YAGNI, dieser Change liefert nur ein
  eng auf Rechnungen zugeschnittenes Log.

## Capabilities

### New Capabilities
- `invoice-cleanup-audit-log`: Admin-only Hard-Delete finalisierter
  Rechnungen mit verpflichtender Protokollierung (wer, wann, welche
  Rechnung inkl. Snapshot, Begründung).

### Modified Capabilities
- Keine. `invoice-status-lifecycle` wird inhaltlich **nicht** geändert
  — die bestehende Unveränderlichkeits-/Lösch-Regel für nicht-draft-Rechnungen
  bleibt exakt wie spezifiziert; die neue Bereinigungsfunktion ist ein
  bewusst separater, zusätzlicher Pfad außerhalb dieser Capability (siehe
  `design.md` für die explizite Abgrenzung).

## Impact

- **Scope:** Backend (PHP/Laravel: neue Migration, neues Model, neuer
  Controller, neue FormRequest, neue Resource, neue Routen — **keine**
  neue Konfiguration, siehe Entscheidung 4) + Frontend (Vue/TypeScript:
  neue View, neues API-Modul, neue Router-Route).
- **DB-bezogen (kritisch):** JA — neue Migration
  `invoice_deletion_logs`. MUSS MySQL- **und** Postgres-kompatibel sein
  (CLAUDE.md Abschnitt 4.2/7).
- **Compliance-Risiko:** HOCH — berührt die bestehende
  Storno-/Rechnungsnummern-Architektur aus `add-invoice-status-lifecycle`
  (wenn auch nicht durch deren Änderung, sondern durch einen bewussten,
  protokollierten Zusatzpfad). Zwingend `@skeptic` + **User-Gate 1** vor
  Implementierungsbeginn (CLAUDE.md Abschnitt 7).
- **Breaking Change:** nein (rein additiv).
- **Rückfragen beantwortet:** Alle fünf Rückfragen oben sind vom User
  entschieden (Stand 2026-12-30), `tasks.md` ist entsprechend final
  angepasst. Noch ausstehend: `@skeptic`-Prüfung gegen den Bestandscode,
  danach **User-Gate 1**.
