# Verification: fix-invoice-cleanup-nav-link

**Gesamtstatus:** ok

## Schritt 0: `openspec validate`

```
$ openspec validate fix-invoice-cleanup-nav-link
Change 'fix-invoice-cleanup-nav-link' is valid
```

Strukturell valide. Vollständiger Realitätsabgleich durchgeführt.

## Bestätigt

- `proposal.md` Z.9-10, `design.md`, Triage: Regulärer Löschen-Button zeigt
  nur Entwürfe → bestätigt in `frontend/src/views/invoices/InvoicesView.vue:289-290`:
  `function canDelete(invoice: any): boolean { return !authStore.isCustomer && invoice.status === 'draft' }`.
- `proposal.md` Z.12-13: Route `InvoiceCleanup` existiert in
  `frontend/src/router/index.ts:132-137` → bestätigt exakt, Zeile für
  Zeile (`132: {`, `133: path: 'invoices/cleanup'`, `134: name: 'InvoiceCleanup'`,
  `135: component: () => import('@/views/invoices/InvoiceCleanupView.vue')`,
  `136: meta: { title: 'Rechnungs-Bereinigung', requiresAdmin: true }`, `137: },`).
- `proposal.md`/`design.md`: `InvoiceCleanupView.vue` existiert →
  bestätigt, Datei vorhanden unter `frontend/src/views/invoices/InvoiceCleanupView.vue`.
- `design.md` Z.70-71: Router-Guard prüft `requiresAdmin` →
  bestätigt in `frontend/src/router/index.ts:200`:
  `if (to.meta.requiresAdmin && !authStore.isAdmin) { ... }`. Property-Name
  (`requiresAdmin`) und Groß-/Kleinschreibung stimmen exakt mit dem Meta-Feld
  der Route überein.
- `design.md` Z.5-9: `navigation`-Array in `DefaultLayout.vue` computed
  Property, Zeile 184-258 (Array-Inhalt), "Trainer"-Eintrag Z.216-221,
  "Einstellungen"-Eintrag Z.234-239 → bestätigt exakt in
  `frontend/src/layouts/DefaultLayout.vue:184-261` (computed startet
  184, Array schließt 258, Filter 260, computed schließt 261 — die
  Zeilenangabe "184-258" bezieht sich korrekt auf den Array-Inhalt).
- `design.md` Z.20-23 / `tasks.md` T01: "Rechnungen"-Eintrag bei Z.228-233 →
  bestätigt exakt in `DefaultLayout.vue:228-233`
  (`{ name: 'Rechnungen', to: { name: 'Invoices' }, icon: DocumentTextIcon, roles: [...] },`).
- `design.md` Z.25-34: `@heroicons/vue` ist bereits Dependency,
  `frontend/package.json:28` → bestätigt exakt:
  `28:    "@heroicons/vue": "^2.2.0",` (Anmerkung: liegt unter
  `devDependencies`, nicht `dependencies` — design.md spezifiziert das
  nicht, ist aber für den Build unerheblich, da `npm run build` in der
  CI mit vollem `npm ci` läuft, siehe CLAUDE.md 4.4).
- `design.md` Z.27-29: `TrashIcon.js`/`TrashIcon.d.ts` existieren unter
  `frontend/node_modules/@heroicons/vue/24/outline/` → bestätigt per
  `ls`, beide Dateien vorhanden.
- `design.md` Z.30-34: Aktuelle Icon-Importliste (Z.111-126) enthält
  `HomeIcon, UsersIcon, ClipboardDocumentListIcon, AcademicCapIcon,
  UserIcon, CalendarIcon, DocumentTextIcon, Cog6ToothIcon, MegaphoneIcon,
  ArrowRightOnRectangleIcon, SunIcon, MoonIcon, EnvelopeIcon,
  IdentificationIcon, Bars3Icon, XMarkIcon` → bestätigt exakt in
  `DefaultLayout.vue:111-126`, Reihenfolge und Inhalt stimmen überein.
  `TrashIcon` ist tatsächlich noch nicht in dieser Liste enthalten.
- `design.md` Z.40-43: Rollen-Filterung erfolgt generisch über
  `items.filter(item => !user.value || item.roles.includes(user.value.role))` →
  bestätigt wortgleich in `DefaultLayout.vue:260`. Der Mechanismus
  funktioniert wie beschrieben: ein neuer Array-Eintrag mit
  `roles: ['admin']` wird automatisch korrekt gefiltert, ohne Änderung an
  der Filterlogik selbst.
- `design.md` Z.85-87 / `tasks.md` T02: `DefaultLayout.test.ts` hat
  aktuell 105 Zeilen → bestätigt per `wc -l`
  (`105 frontend/src/layouts/DefaultLayout.test.ts`).
- `design.md` Z.86-87 / `tasks.md` T02: Testdatei deckt bislang nur
  `backgroundStyle` ab, keine Tests für `navigation` → bestätigt per
  Volltext-Lesung: einziger `describe`-Block ist "Seitenhintergrund
  reagiert auf den Theme-Zustand" (Z.70-104), kein Vorkommen von
  `navigation` im gesamten Testfile.
- `tasks.md` T02: `mockAuth()` ist aktuell fest auf `role: 'admin'`
  codiert, Zeile 36-47 → bestätigt exakt in
  `DefaultLayout.test.ts:36-47` (`function mockAuth(): void { ... role: 'admin', ... }`,
  kein Parameter).
- `tasks.md` T02: Zugriff auf computed Properties via
  `(wrapper.vm as any).backgroundStyle`, Zeile 75 → bestätigt exakt in
  `DefaultLayout.test.ts:75`.
- `tasks.md` T02: Bestehende Tests "Zeile 70-104, Seitenhintergrund" →
  bestätigt, der `describe`-Block beginnt exakt Zeile 70 und endet
  exakt Zeile 104.
- `design.md` Z.101-110: Archivierte Capability
  `invoice-cleanup-audit-log` existiert unter
  `openspec/specs/invoice-cleanup-audit-log/spec.md` → bestätigt,
  Datei vorhanden. Erste Requirement enthält wortgleich die zitierte
  Formulierung "die zugehörige Admin-Seite" in: "Ausschließlich Nutzer
  mit der Rolle Admin SHALL Zugriff auf die Bereinigungs-Endpunkte und
  die zugehörige Admin-Seite haben." → bestätigt exakt.
- `proposal.md` Z.11, Git-Historie: Admin-Bereinigungsseite wurde in
  PR #106 ausgeliefert → bestätigt per `git log`:
  `2233f0f Merge pull request #106 from wlmost/feature/add-invoice-cleanup-audit-log`.
- `proposal.md` Z.9, Triage: Löschen-Button im Template ist an
  `canDelete()` gebunden → bestätigt in `InvoicesView.vue:102`:
  `<button v-if="canDelete(invoice)" ...>Löschen</button>`.

## Widerlegt

_Keine Widersprüche gefunden._ Alle überprüfbaren konkreten Behauptungen
in `proposal.md`, `design.md` und `tasks.md` stimmen mit dem tatsächlichen
Code überein — ungewöhnlich präzise, da Datei:Zeile-Angaben durchgängig
exakt (nicht nur ungefähr) zutreffen.

## Nicht auffindbar

_Keine._ Alle konkreten Code-Behauptungen konnten verifiziert werden.

## Neue Elemente (Plausibilität)

- `tasks.md` T01: Neuer Navigationseintrag `{ name: 'Rechnungs-Bereinigung',
  to: { name: 'InvoiceCleanup' }, icon: TrashIcon, roles: ['admin'] }`
  direkt nach dem "Rechnungen"-Eintrag (Z.228-233) und vor
  "Einstellungen" (Z.234-239) im `navigation`-Array. Plausibel: Platzierung
  ist konsistent mit der bestehenden Reihenfolge (thematisch verwandte
  Einträge nebeneinander), keine Namenskollision mit bestehenden
  `name`-Werten im Array (`Dashboard, Kunden, Hunde, Anamnese, Kurse,
  Trainer, Buchungen, Rechnungen, Einstellungen, Ankündigungen, Kontakt,
  Mein Profil` — geprüft per Volltext-Lesung, "Rechnungs-Bereinigung"
  kommt nicht vor).
- `tasks.md` T02: Neuer `describe`-Block in
  `DefaultLayout.test.ts` plus Parametrisierung von `mockAuth(role)`.
  Plausibel: Rückwärtskompatibler Default-Parameter (`role: 'admin' | 'trainer' | 'customer' = 'admin'`)
  bricht keinen der 3 bestehenden `mockAuth()`-Aufrufe ohne Argument
  (verifiziert: alle 3 Aufrufe in `beforeEach` sind parameterlos).
- `specs/invoice-cleanup-audit-log/spec.md`: Neues `ADDED Requirement`
  innerhalb der bestehenden Capability `invoice-cleanup-audit-log`
  statt neuer eigener Capability. Plausibel und konfliktfrei: Die
  bestehenden drei Requirements im archivierten Spec (Admin-only
  Hard-Delete, Begründung+Protokoll, Storno-/Mahngebühren-Erhalt)
  werden nicht berührt oder umbenannt; das neue Requirement behandelt
  einen klar getrennten Aspekt (UI-Auffindbarkeit statt serverseitiger
  Zugriffskontrolle). Keine Namens- oder Scope-Überschneidung mit den
  bestehenden Requirement-Titeln gefunden.

## Empfehlung

Die Spec ist ungewöhnlich präzise und vollständig gegen die Codebasis
verifiziert — jede überprüfbare Datei:Zeile-Angabe in `proposal.md`,
`design.md` und `tasks.md` trifft exakt zu, keine einzige Widerlegung.
Die bewusste Scope-Entscheidung gegen einen Zusatzlink in
`InvoicesView.vue` ist nachvollziehbar begründet und deckt sich mit dem
expliziten User-Auftrag ("Sidebar-Navigation"). Der Change ist bereit
für User-Gate 1; keine Korrekturen am Spec-Paket nötig.
