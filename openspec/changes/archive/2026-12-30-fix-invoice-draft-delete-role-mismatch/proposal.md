## Why

Die Rechnungsübersicht zeigt den "Löschen"-Button für Entwurfsrechnungen
bereits Trainern **und** Admins an
(`frontend/src/views/invoices/InvoicesView.vue:289-291`, `canDelete()`
prüft `!authStore.isCustomer && invoice.status === 'draft'`), aber die
Backend-Policy erlaubt das Löschen nur für Admins
(`backend/app/Policies/InvoicePolicy.php:81-84`,
`$user->isAdmin() && $invoice->status === 'draft'`). Ein Trainer sieht
den Button also, bekommt beim Klick aber vom Backend ein HTTP 403
(`InvoiceController::destroy()`, `backend/app/Http/Controllers/Api/InvoiceController.php:204-218`,
ruft `$this->authorize('delete', $invoice)` auf).

Ausgangspunkt war die Meldung "Löschen-Button fehlt in der
Rechnungsübersicht" (Triage:
`openspec/triage/20261230-0930-invoice-delete-button.md`). Die Triage
stellte fest, dass die konkret gemeldete Testrechnung bereits
nummeriert/versendet/storniert war — der Button wird für
nicht-`draft`-Rechnungen bewusst ausgeblendet, das ist kein Bug. Der
Frontend/Backend-Rollen-Widerspruch bei **Entwurfsrechnungen** ist aber
ein echter, unabhängig davon bestehender Bug, den der User am
2026-12-30 explizit zur Behebung freigegeben hat (siehe
"User-Entscheidungen" in der Triage-Datei, Punkt 2): Trainer sollen wie
Admin eigene Entwurfsrechnungen löschen dürfen.

Dieser Change behebt ausschließlich diesen Rollen-Mismatch. Das
Hard-Delete bereits finalisierter/stornierter Testrechnungen samt
Audit-Log ist bewusst ausgeklammert — dafür ist der separate, größere
Change `add-invoice-cleanup-audit-log` vorgesehen (siehe Triage-Datei,
Abschnitt "Aufteilung in zwei Changes").

## What Changes

- `InvoicePolicy::delete()` wird von `$user->isAdmin() && $invoice->status
  === 'draft'` auf `$user->isAdminOrTrainer() && $invoice->status ===
  'draft'` erweitert — identisch zum bereits etablierten Muster in
  `update()` (`backend/app/Policies/InvoicePolicy.php:68-72`), das exakt
  dieselbe Bedingung für das Bearbeiten von Entwurfsrechnungen verwendet.
- **Kein Ownership-Scoping auf einzelne Trainer** (z. B. "nur eigene
  Kunden/Rechnungen"): `Invoice` hat kein `trainer_id`-Feld (verifiziert
  — weder in `backend/app/Models/Invoice.php` noch in den
  Invoice-Migrationen vorhanden; `trainer_id` existiert nur auf
  `customers`, siehe
  `backend/database/migrations/2026_01_03_165018_add_trainer_id_to_customers_table.php`).
  Alle übrigen rollenbasierten Invoice-Policy-Methoden
  (`update()`, `finalize()`, `cancel()`, `send()`, `remind()`) prüfen
  ausschließlich die Rolle (`isAdminOrTrainer()`), nie eine
  Trainer-Zuordnung zu Kunde/Rechnung. `delete()` folgt damit konsistent
  demselben, bereits etablierten Muster — siehe `design.md` für die
  Begründung im Detail.
- Der bestehende Test `'trainer cannot delete invoice'`
  (`backend/tests/Feature/InvoiceApiTest.php:433-439`) widerspricht dem
  neuen Verhalten direkt (er erstellt eine Rechnung mit Default-Status
  `draft` — siehe `backend/database/factories/InvoiceFactory.php:23` —
  und erwartet `403` für einen Trainer) und muss durch einen Test ersetzt
  werden, der das neue Verhalten (Trainer **darf** löschen) abdeckt, plus
  einen Test, dass ein Trainer eine **nicht-draft**-Rechnung weiterhin
  nicht löschen darf.
- Spec-Delta für die bestehende Capability `invoice-status-lifecycle`
  (`openspec/specs/invoice-status-lifecycle/spec.md`): die Requirement
  "Rechnung ist ab Status 'Offen' inhaltlich unveränderlich" erwähnt in
  ihren Szenarien explizit nur "ein Admin" beim Löschen — wird auf "ein
  Admin oder Trainer" erweitert, um das neue Verhalten korrekt
  abzubilden.

## Capabilities

### New Capabilities
_Keine._

### Modified Capabilities
- `invoice-status-lifecycle`: Löschen von Entwurfsrechnungen ist künftig
  auch Trainern erlaubt, nicht nur Admins (Löschen nicht-draft Rechnungen
  bleibt für beide Rollen verboten).

## Impact

**Backend:**
- `backend/app/Policies/InvoicePolicy.php` — `delete()`-Methode ändern
  (einzige Code-Änderung, Task T01).
- `backend/tests/Feature/InvoiceApiTest.php` — bestehenden Test
  `'trainer cannot delete invoice'` ersetzen/ergänzen (Task T02).

**Nicht betroffen (geprüft, kein Änderungsbedarf):**
- `frontend/src/views/invoices/InvoicesView.vue` — `canDelete()` zeigt
  den Button bereits korrekt für Trainer und Admin an
  (`!authStore.isCustomer`), keine Frontend-Änderung nötig.
- `backend/app/Http/Controllers/Api/InvoiceController.php::destroy()` —
  ruft bereits generisch `$this->authorize('delete', $invoice)` auf,
  keine Änderung am Controller nötig.
- Keine Migration, keine DB-Änderung, kein raw SQL — reine
  Eloquent-/Policy-Änderung, automatisch MySQL-/Postgres-neutral.

## Out of Scope

- Hard-Delete bereits finalisierter/versendeter/stornierter
  Testrechnungen samt Audit-Log → separater Change
  `add-invoice-cleanup-audit-log` (Pfad: standard/groß, braucht
  Skeptiker + User-Gate 1, da er die Storno-/Rechnungsnummern-Architektur
  berührt).
- Ownership-Scoping von Trainern auf "eigene" Kunden/Rechnungen generell
  — existiert aktuell für keine Invoice-Policy-Methode und wird hier
  nicht neu eingeführt (siehe "What Changes" und `design.md`).
