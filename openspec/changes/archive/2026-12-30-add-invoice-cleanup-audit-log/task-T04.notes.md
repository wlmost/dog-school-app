# T04: Admin-Bereinigungsseite `InvoiceCleanupView.vue`

## Umgesetzte Dateien

- `frontend/src/views/invoices/InvoiceCleanupView.vue` (neu)
- `frontend/src/views/invoices/InvoiceCleanupView.test.ts` (neu)
- `frontend/src/router/index.ts` (geändert: neue Route `invoices/cleanup`)

## Umsetzung

### Route

Neue Route direkt nach `invoices` unter `/app`, exakt nach dem in
`tasks.md` T04 vorgegebenen Muster (`requiresAdmin: true`, analog zu
`SettingsView`/`AnnouncementsView`). Kein Link/Button in `InvoicesView.vue`
— bewusst nicht verlinkt, wie in `tasks.md`/`design.md` vorgegeben (nur
über die URL erreichbar). Auf einen zusätzlichen Navigationseintrag im
Admin-Menü wurde verzichtet (laut `tasks.md` T04.1 ausdrücklich kein
zwingendes Akzeptanzkriterium) — das Menü (`DefaultLayout.vue`) wird in
diesem Change nicht angefasst, um den Scope auf die beiden zugewiesenen
Dateien (View + Router) zu begrenzen.

### `InvoiceCleanupView.vue`

- Lädt die Kandidatenliste beim Mounten über `listCleanupCandidates()`
  (T03). Lade-/Fehlerzustand nach dem etablierten Muster aus
  `InvoicesView.vue`/`SettingsView.vue` (Spinner, Fehlerbox mit
  "Erneut laden", 403 → eigener Berechtigungshinweis).
- Tabelle mit Rechnungsnummer, Kunde (`customer.user.fullName`), Status
  (Badge, gleiches Farbschema wie `InvoicesView.vue`, nur ohne `draft` —
  Kandidaten sind per Definition nie `draft`), Betrag, Warnhinweis-Spalte
  und einem "Endgültig löschen"-Button pro Zeile.
- `warningsFor(candidate)`: baut die Warnhinweis-Texte aus
  `paymentsCount`/`paymentsTotal`, `dunningsCount`,
  `hasCancellationInvoice`, `dunningFeeInvoiceIds` (design.md Entscheidung
  5, Punkt 1/2) — sowohl in der Tabellenspalte als auch im
  Bestätigungsdialog verwendet (eine Quelle, keine Duplikation).
- Bestätigungsdialog (inline Overlay-Div, Vorbild: `AnnouncementsView.vue`
  "Create/Edit Form Modal" — es gibt keine wiederverwendbare generische
  Modal-Komponente im Projekt, dieses Muster ist der etablierte Standard):
  - fester Warntext "unwiderruflich und wird protokolliert" plus Hinweis,
    dass Positionen/Zahlungen/Mahnungen mitgelöscht werden,
  - die kandidaten-spezifischen Warnhinweise aus `warningsFor()`,
  - Pflicht-Textarea "Begründung" mit clientseitiger
    Mindestlängenprüfung (`MIN_REASON_LENGTH = 10`, gespiegelt gegen
    `DestroyInvoiceCleanupRequest::rules()`),
  - Abbrechen-/Löschen-Buttons, während `isDeleting` deaktiviert (keine
    Doppel-Submits, kein Schließen des Dialogs während des Requests).
- `confirmDelete()`: validiert die getrimmte Begründung clientseitig,
  ruft bei Erfolg `deleteInvoicePermanently(id, reason)` (T03) auf,
  entfernt die Zeile lokal aus `candidates` (kein Reload/erneuter GET),
  zeigt `showSuccess(...)` und schließt den Dialog. Bei Fehler
  (z. B. serverseitiges 422 durch eine Race Condition) bleibt der Dialog
  bewusst offen, `handleApiError(...)` zeigt die Fehlermeldung als Toast
  (Projektkonvention, siehe `errorHandler.ts`).

## Tests (`InvoiceCleanupView.test.ts`)

9 Tests, `@/api/invoiceCleanup` und `@/utils/errorHandler` gemockt
(Vorbild: `InvoicesView.test.ts`, dort wird `apiClient` direkt gemockt —
hier wird stattdessen das API-Modul aus T03 gemockt, da die View nicht
direkt mit `apiClient` spricht):

1. lädt die Kandidatenliste beim Mounten und rendert sie.
2. zeigt den Leerzustand bei leerer Liste.
3. zeigt den generischen Fehlerhinweis bei einem 500er.
4. zeigt den Berechtigungshinweis bei 403.
5. listet alle vier Warnhinweis-Typen korrekt auf (Zahlungen, Mahnungen,
   Stornorechnung, Mahngebühren-Rechnung).
6. verweigert das Absenden bei einer zu kurzen Begründung (`deleteInvoicePermanently`
   wird nicht aufgerufen, Fehlermeldung erscheint).
7. löscht bei gültiger Begründung, entfernt die Zeile lokal (kein Reload
   — `listCleanupCandidates` wird nach dem Löschen nicht erneut
   aufgerufen) und zeigt den Erfolgs-Toast.
8. zeigt bei einem fehlschlagenden Löschversuch (422) die Fehlermeldung
   über `handleApiError`, ohne dass die Komponente abstürzt, und lässt
   den Dialog für eine Korrektur offen.
9. schließt den Dialog beim Abbrechen, ohne zu löschen.

## Verifikation

- `npx vitest run src/views/invoices/InvoiceCleanupView.test.ts`: 9/9
  grün.
- `npm run test` (volle Suite, 41 Dateien, inkl. T03/T04-Tests): 470/470
  grün.
- `npm run lint`: 0 Fehler. Die neue Datei erzeugt ausschließlich
  Stil-Warnungen (`vue/max-attributes-per-line`,
  `vue/singleline-html-element-content-newline`,
  `vue/html-self-closing`) — identisch zum Muster in `InvoicesView.vue`/
  `AnnouncementsView.vue` (Bestands-Stil des Projekts für mehrzeilige
  Templates mit vielen Attributen); diese Regeln sind projektweit nicht
  auf `error` gesetzt, `npm run lint` terminiert mit Exit-Code 0.
- `npm run build`: `vue-tsc -b && vite build` erfolgreich, eigener Chunk
  `InvoiceCleanupView-*.js` (9.63 kB) wird erzeugt, kein TypeScript-Fehler,
  kein Vite-Warning.
- `node_modules` existierte im Worktree zunächst nicht (eigenständiger
  `git worktree`, kein geteilter `node_modules`) — vor den Checks per
  `npm ci` installiert.

## Abweichungen vom Soll

1. **Kein Admin-Menüeintrag ergänzt** (siehe oben, T04.1 — laut `tasks.md`
   explizit kein zwingendes Akzeptanzkriterium; Scope auf View + Router
   begrenzt).
2. **Keine Paginierung/Filterung in der Liste**: Folgt direkt aus T02
   (`index()` liefert `{ data: [...] }` ohne `meta`), keine eigenständige
   Abweichung dieser Task.
3. Ansonsten keine Abweichungen vom in `tasks.md`/`design.md`
   beschriebenen Soll.
