# Triage: Rechnungs-Bereinigung fehlt in Sidebar-Navigation

**Pfad:** klein
**Geschätzter Umfang:** 1 Datei sicher betroffen (`frontend/src/layouts/DefaultLayout.vue`), optional 1 weitere (`frontend/src/views/invoices/InvoicesView.vue`) — reines TypeScript/Vue, kein Backend-Anteil
**Risiko:** niedrig — rein additive UI-Änderung (ein Navigations-Eintrag), keine Schnittstellen-, Auth- oder Datenmodell-Änderung; die Admin-Berechtigung wird bereits serverseitig per `requiresAdmin`-Routen-Meta und Policy durchgesetzt
**Klarheit:** klar — Root Cause ist eindeutig verifiziert, Lösung ist exakt spezifiziert

## Anforderung (Zusammenfassung)

Der User meldete zunächst, nach dem Produktions-Deploy ließen sich Rechnungen nicht löschen, und es fehle ein Löschen-Button bzw. eine Admin-Löschseite auf der Rechnungsübersicht. Die Recherche hat ergeben: Backend und Routing funktionieren korrekt, nur der UI-Einstiegspunkt fehlt. Es gibt keinen Bug im regulären Löschen (Entwurfsrechnungen lassen sich per Policy-Fix aus PR #105 löschen) und die neue Admin-Cleanup-Seite aus PR #106 ist erreichbar — aber nur per manueller URL-Eingabe, weil kein Sidebar-Link existiert.

## Verifizierte Fakten (Datei:Zeile)

- `frontend/src/router/index.ts:134-136` — Route `InvoiceCleanup` ist registriert, lädt `InvoiceCleanupView.vue`, `meta: { title: 'Rechnungs-Bereinigung', requiresAdmin: true }`.
- `frontend/src/router/index.ts:200` — Router-Guard `if (to.meta.requiresAdmin && !authStore.isAdmin)` erzwingt Admin-Zugriff serverseitig im Frontend-Guard.
- `frontend/src/layouts/DefaultLayout.vue:184-256` — `navigation`-Array der Sidebar enthält Einträge für Dashboard, Kunden, Hunde, Anamnese, Kurse, Trainer, Buchungen, Rechnungen (Zeile 229-232, `roles: ['admin', 'trainer', 'customer']`), Einstellungen, Ankündigungen, Kontakt, Mein Profil — **kein Eintrag für `InvoiceCleanup`**.
- `frontend/src/views/invoices/InvoicesView.vue:102` — Löschen-Button im Template: `v-if="canDelete(invoice)"`.
- `frontend/src/views/invoices/InvoicesView.vue:289-290` — `canDelete()`: `return !authStore.isCustomer && invoice.status === 'draft'` — das ist beabsichtigtes Verhalten (nur Entwürfe löschbar), **kein Bug**.
- Kein Vorkommen von `InvoiceCleanup` in `InvoicesView.vue` — kein Link/Hinweis auf die Cleanup-Seite dort.

**Fazit Root Cause:** Einziger tatsächlicher Bug ist der fehlende Sidebar-Eintrag für die Admin-Cleanup-Seite in `DefaultLayout.vue`. Alles andere (Backend, Routing, Policy, regulärer Löschen-Button) funktioniert bereits wie spezifiziert.

## Nicht Teil dieses Scopes

- Der frühere Hinweis auf "Nothing to migrate." im Deploy-Log wurde nicht weiter verifiziert und ist nach aktuellem Erkenntnisstand nicht ursächlich für das gemeldete Symptom. Falls beim Deploy künftig doch Migrations-Auffälligkeiten auftreten, separat triagieren (ggf. verwandt mit dem offenen Eintrag zu `openspec/triage/20261215-1000-missing-local-mysql-compose.md`).

## Empfohlene nächste Aktion

`@architect` (Modus A) erstellt einen kleinen openspec-Change (Vorschlag für change-id: `fix-invoice-cleanup-nav-link`) mit einer Task für `dev-typescript`:

1. Neuer Eintrag im `navigation`-Array in `frontend/src/layouts/DefaultLayout.vue` analog zu den bestehenden Einträgen, z. B. `name: 'Rechnungs-Bereinigung', to: { name: 'InvoiceCleanup' }, roles: ['admin']` (plus passendes Icon konsistent zum bestehenden Icon-Set).
2. Architekt soll zusätzlich prüfen/entscheiden, ob ergänzend ein Hinweis-Link auf der regulären `InvoicesView.vue` (z. B. "Admin: Rechnungs-Bereinigung" für Admin-Rolle) sinnvoll ist, oder ob der Sidebar-Link allein ausreicht — das ist eine UX-Entscheidung, keine reine Bugfix-Notwendigkeit.

Da Umfang klein und Risiko niedrig ist, reicht der verkürzte Workflow: Architekt → Entwickler (`dev-typescript`) → Reviewer+Tester → Abnahme. Kein Skeptiker-Realitätsabgleich im vollen Umfang nötig, da Fakten bereits datei- und zeilengenau verifiziert sind — der Architekt kann das direkt übernehmen.
