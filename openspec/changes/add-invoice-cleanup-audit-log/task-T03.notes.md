# T03: Frontend-API-Modul `invoiceCleanup.ts`

## Umgesetzte Dateien

- `frontend/src/api/invoiceCleanup.ts` (neu)
- `frontend/src/api/invoiceCleanup.test.ts` (neu)

## Umsetzung

Exportierte Interfaces `InvoiceCleanupCandidate` (plus die
Hilfs-Interfaces `InvoiceCleanupCandidateCustomer`/
`InvoiceCleanupCandidateUser` für die verschachtelte Kunden-/Nutzer-Form)
exakt nach der in `task-T02.notes.md` dokumentierten, verifizierten
Response-Form von `InvoiceCleanupCandidateResource`. Nur die vom Frontend
tatsächlich konsumierten Felder sind typisiert (nicht die volle
`UserResource`/`CustomerResource`-Form) — bewusst schmal gehalten, siehe
Kommentar im Code.

Zwei Top-Level-Funktionen statt eines `xApi`-Objekts, exakt wie in
`tasks.md` T03 benannt:

- `listCleanupCandidates(): Promise<InvoiceCleanupCandidate[]>` — GET
  `/api/v1/admin/invoices/cleanup-candidates`, entpackt die
  `{ data: [...] }`-Envelope (kein `meta`/`links`, siehe
  `task-T02.notes.md` Abweichung 2 — nicht paginiert).
- `deleteInvoicePermanently(invoiceId, reason): Promise<void>` — DELETE
  `/api/v1/admin/invoices/${invoiceId}/cleanup` mit `{ reason }` als
  Axios-`config.data` (DELETE-Request mit Body, analog zu Axios'
  Standard-API für Bodies bei DELETE-Requests).

Beide Funktionen reichen Fehler unverändert durch (kein Try/Catch) —
Fehlerbehandlung (Toast, Fehlertext) ist bewusst Sache der aufrufenden
Seite (T04), analog zum bestehenden Muster in `announcements.ts`/
`pricingItems.ts`, die ebenfalls keine eigene Fehlerbehandlung haben.

## Tests (`invoiceCleanup.test.ts`)

7 Tests, `apiClient` gemockt (Vorbild: `announcements.test.ts`):

- `listCleanupCandidates`: entpackt die `data`-Envelope korrekt, liefert
  `[]` bei leerer Liste, reicht einen Request-Fehler (403) unverändert
  durch.
- `deleteInvoicePermanently`: sendet die korrekte DELETE-URL mit
  `{ data: { reason } }`, reicht einen 422-Validierungsfehler
  (zu kurze Begründung) unverändert durch (geforderter 422-Fehlerfall
  laut `tasks.md` T03).

## Verifikation

- `npx vitest run src/api/invoiceCleanup.test.ts`: 7/7 grün.
- `npm run test` (volle Suite, 41 Dateien): 470/470 grün.
- `npm run lint`: 0 Fehler (nur Bestands-Warnungen in anderen Dateien,
  siehe `task-T04.notes.md` für Details zur Baseline-Herabstufung).
- `npm run build`: `vue-tsc -b && vite build` erfolgreich, kein
  TypeScript-Fehler, kein Build-Warning.

## Abweichungen vom Soll

Keine inhaltliche Abweichung. Einzige Designentscheidung, die `tasks.md`
offen ließ: Die beiden Hilfs-Interfaces (`InvoiceCleanupCandidateUser`/
`InvoiceCleanupCandidateCustomer`) sind nicht explizit in `tasks.md`
benannt, aber nötig, um `InvoiceCleanupCandidate.customer` typsicher
(ohne `any`) abzubilden — ergibt sich direkt aus der in `task-T02.notes.md`
dokumentierten Response-Form.
