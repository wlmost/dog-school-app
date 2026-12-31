## Why

Der User meldete zunächst, nach dem Produktions-Deploy ließen sich
Rechnungen nicht löschen und es fehle ein Löschen-Button bzw. eine
Admin-Löschseite auf der Rechnungsübersicht. Die Triage
(`openspec/triage/20261231-1417-invoice-cleanup-sidebar-link.md`) hat den
tatsächlichen Root Cause verifiziert: Backend und Routing funktionieren
bereits korrekt — der reguläre Löschen-Button zeigt bewusst nur
Entwurfsrechnungen (`InvoicesView.vue:289-290`, `canDelete()`:
`!authStore.isCustomer && invoice.status === 'draft'`, kein Bug), und die
in PR #106 ausgelieferte Admin-Bereinigungsseite
(`InvoiceCleanupView.vue`, Route `InvoiceCleanup` in
`frontend/src/router/index.ts:132-137`, serverseitig per
`requiresAdmin`-Guard und `can:admin`-Middleware abgesichert) ist voll
funktionsfähig und per URL erreichbar.

Der einzige tatsächliche Bug: Es gibt **keinen UI-Einstiegspunkt**. Im
`navigation`-Array der Sidebar in
`frontend/src/layouts/DefaultLayout.vue:184-258` fehlt ein Eintrag für
`InvoiceCleanup` — Admins müssen die URL manuell eingeben, um die Seite
zu finden. Das deckt sich mit dem expliziten User-Auftrag: "Bugfix –
ergänze in der Sidebar-Navigation der Eintrag für die
Admin-Bereinigungsseite".

## What Changes

- Neuer Eintrag im `navigation`-Array in `DefaultLayout.vue`: "Rechnungs-
  Bereinigung", `to: { name: 'InvoiceCleanup' }`, `roles: ['admin']`,
  Icon `TrashIcon` aus `@heroicons/vue/24/outline` (im Projekt bereits
  als Dependency vorhanden, Icon-Datei verifiziert vorhanden unter
  `frontend/node_modules/@heroicons/vue/24/outline/TrashIcon.js`, aktuell
  aber noch nicht in `DefaultLayout.vue` importiert).
- Neuer Vitest-Test, der sicherstellt, dass der Eintrag nur für die Rolle
  `admin` erscheint (analog zu den bestehenden rollenspezifischen
  Einträgen wie "Trainer", "Einstellungen", "Ankündigungen").
- **Keine** Änderung an `InvoicesView.vue` — siehe `design.md` für die
  explizite Begründung, warum kein zusätzlicher Hinweis-Link dort ergänzt
  wird.
- **Kein** Backend-Change, keine Migration, keine Route-Änderung. Diese
  Teile sind laut Triage bereits korrekt und funktionsfähig.

## Capabilities

### Modified Capabilities
- `invoice-cleanup-audit-log`: ergänzt um eine neue Anforderung zur
  Erreichbarkeit der Bereinigungsseite über die Sidebar-Navigation
  (ADDED Requirement innerhalb des bestehenden Capability-Deltas — siehe
  `specs/invoice-cleanup-audit-log/spec.md`). Die bestehenden
  Anforderungen dieser Capability (Admin-only Zugriff, Audit-Log,
  Storno-/Mahngebühren-Erhalt) bleiben unverändert.

### New Capabilities
_Keine._

## Impact

**Frontend:**
- `frontend/src/layouts/DefaultLayout.vue` — einzige zu ändernde
  Bestandsdatei.
- `frontend/src/layouts/DefaultLayout.test.ts` — bestehende Testdatei
  wird um Fälle für den neuen Navigationseintrag erweitert.

**Nicht betroffen (geprüft, kein Änderungsbedarf):**
- `frontend/src/router/index.ts` — Route `InvoiceCleanup` und
  `requiresAdmin`-Guard existieren bereits (Zeile 132-137, 200).
- `backend/app/Http/Controllers/Api/InvoiceCleanupController.php` sowie
  die zugehörigen Routen — funktionieren bereits wie spezifiziert
  (siehe archivierter Change `add-invoice-cleanup-audit-log`).
- `frontend/src/views/invoices/InvoicesView.vue` — bewusst unverändert,
  siehe `design.md`.

**Risiko:** niedrig. Rein additive UI-Änderung (ein Sidebar-Eintrag),
kein Schnittstellenbruch. Die Admin-Autorisierung wird bereits
serverseitig (Router-Guard + `can:admin`-Policy) durchgesetzt — die
Sidebar-Sichtbarkeit ist UX, kein Sicherheitsmechanismus.
