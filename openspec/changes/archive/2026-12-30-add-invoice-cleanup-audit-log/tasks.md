# Tasks für add-invoice-cleanup-audit-log

> **Hinweis (Stand 2026-12-30, aktualisiert):** Diese Tasks setzen die in
> `design.md` dokumentierten **finalen User-Entscheidungen** um
> (Entscheidungen 1–5): Referenz + Kernmetadaten statt vollständigem
> Snapshot (Entscheidung 2), kein Config-Flag — Funktion überall aktiv,
> nur Admin-Rolle + Pflicht-Begründungsfeld (Entscheidung 4). Vor
> Beauftragung von `dev-php`/`dev-typescript` MÜSSEN `@skeptic` und
> **User-Gate 1** trotzdem noch durchlaufen werden (CLAUDE.md Abschnitt
> 7) — die Rückfragen sind beantwortet, der Skeptiker prüft aber den
> gesamten Change noch auf Realismus gegen den Bestandscode.

## T01: Migration, Model und Factory für `InvoiceDeletionLog`
- **Agent:** dev-php
- **Dateien:** `backend/database/migrations/<timestamp>_create_invoice_deletion_logs_table.php`
  (neu), `backend/app/Models/InvoiceDeletionLog.php` (neu),
  `backend/database/factories/InvoiceDeletionLogFactory.php` (neu)
- **Abhängigkeiten:** keine
- **DB-kritisch:** JA — neue Migration. MUSS MySQL- **und**
  Postgres-kompatibel sein (CLAUDE.md Abschnitt 4.2). Exaktes Schema in
  `design.md` Entscheidung 2.
- **Beschreibung:**
  1. Migration `invoice_deletion_logs` exakt nach dem Schema aus
     `design.md` Entscheidung 2 anlegen: `id`, `invoice_id`
     (`unsignedBigInteger`, **kein** `constrained()` — bewusste
     Entscheidung, siehe `design.md`), `invoice_number` (`string`),
     `document_type` (`string`), `status` (`string`), `total_amount`
     (`decimal(10,2)`), `customer_name` (`string`), `customer_email`
     (`string`, nullable), `issue_date` (`date`, nullable),
     `payments_count` (`unsignedInteger`, default 0), `payments_total`
     (`decimal(10,2)`, default 0), `dunnings_count` (`unsignedInteger`,
     default 0), `linked_cancellation_invoice_id`
     (`unsignedBigInteger`, nullable), `linked_dunning_fee_invoice_ids`
     (`json`, nullable), `deleted_by_user_id`
     (`foreignId()->nullable()->constrained('users')->nullOnDelete()`),
     `reason` (`text`), `deleted_at` (`dateTime`), `timestamps()`,
     Indizes auf `invoice_id`, `invoice_number`, `deleted_at`.
  2. Model `App\Models\InvoiceDeletionLog`: `declare(strict_types=1);`,
     `$fillable` (alle Spalten außer `id`/Timestamps), `casts()`
     (`linked_dunning_fee_invoice_ids` → `array`, `total_amount`/
     `payments_total` → `decimal:2`, `issue_date` → `date`, `deleted_at`/
     `created_at`/`updated_at` → `datetime`), `belongsTo(User::class,
     'deleted_by_user_id')` als Relation `deletedBy()`.
  3. Factory `InvoiceDeletionLogFactory`: erzeugt plausible
     Kernmetadaten-Werte für alle Spalten (keine verschachtelte
     Snapshot-Struktur nötig, siehe `design.md`-Schema).
- **Akzeptanzkriterien:**
  - [x] `php artisan migrate` (lokal, Postgres) und die CI-Matrix
        (MySQL **und** Postgres) laufen die neue Migration ohne Fehler
        durch.
  - [x] `InvoiceDeletionLog::create([...])` persistiert und liest
        `linked_dunning_fee_invoice_ids` korrekt als Array (Cast
        funktioniert).
  - [x] `composer qa` (lint, stan, compat-check, pest) läuft fehlerfrei.

## T02: Admin-Cleanup-Endpunkte (`index`, `destroy`) inkl. Kernmetadaten-Protokollierung
- **Agent:** dev-php
- **Dateien:** `backend/app/Http/Controllers/Api/InvoiceCleanupController.php`
  (neu), `backend/app/Http/Requests/DestroyInvoiceCleanupRequest.php`
  (neu), `backend/app/Http/Resources/InvoiceCleanupCandidateResource.php`
  (neu), `backend/routes/api.php`,
  `backend/tests/Feature/Api/InvoiceCleanupApiTest.php` (neu)
- **Abhängigkeiten:** T01 (benötigt `InvoiceDeletionLog`-Model)
- **DB-kritisch:** NEIN — reine Eloquent-/Controller-Arbeit, keine
  weitere Migration.
- **Beschreibung:**
  1. `InvoiceCleanupController::index(Request $request):
     AnonymousResourceCollection`: liefert alle Rechnungen mit
     `status !== 'draft'` (`Invoice::query()->where('status', '!=',
     'draft')`, analog zum Such-/Filter-Muster in
     `InvoiceController::index()`), eager geladen mit `customer.user`,
     `items`, `payments`, `dunnings`, `cancellationInvoice`,
     `dunningFeeInvoices`. Über `InvoiceCleanupCandidateResource`
     ausgeliefert, die zusätzlich zu den Standard-Rechnungsfeldern
     `paymentsCount`, `paymentsTotal`, `dunningsCount`,
     `hasCancellationInvoice`, `dunningFeeInvoiceIds` berechnet (siehe
     `design.md` Entscheidung 5, Punkt 1).
  2. `DestroyInvoiceCleanupRequest`: `authorize(): bool` → `true`
     (Autorisierung läuft über die `can:admin`-Route-Middleware, nicht
     über die FormRequest — Projektkonvention). `rules()`: `reason` →
     `required|string|min:10`.
  3. `InvoiceCleanupController::destroy(DestroyInvoiceCleanupRequest
     $request, Invoice $invoice): JsonResponse`:
     - Lehnt `status === 'draft'` mit 422 ab ("Entwürfe werden über die
       reguläre Rechnungsübersicht gelöscht.") — Entwürfe gehören nicht
       zu dieser Seite (regulärer Pfad bereits vorhanden, siehe `Why` in
       `proposal.md`).
     - Lädt `$invoice` mit `customer.user`, `payments`, `dunnings`,
       `cancellationInvoice`, `dunningFeeInvoices`.
     - Baut die Kernmetadaten-Werte (`invoice_number`, `document_type`,
       `status`, `total_amount`, `customer_name`, `customer_email`,
       `issue_date`, `payments_count`, `payments_total`,
       `dunnings_count`, `linked_cancellation_invoice_id`,
       `linked_dunning_fee_invoice_ids`) exakt nach dem Schema aus
       `design.md` Entscheidung 2 — **keine** Items/Payments/Dunnings
       im Detail, nur die aggregierten Werte.
     - `DB::transaction()`: erzeugt `InvoiceDeletionLog` (inkl.
       `deleted_by_user_id` = `$request->user()->id`, `reason` =
       `$request->validated('reason')`, `deleted_at` = `now()`), dann
       `$invoice->delete()` (löst die bestehende DB-Cascade für
       `items`/`payments`/`dunnings` aus, siehe `design.md` Kontext).
     - Antwort `response()->json(null, 204)`.
  4. Neue Routen in `backend/routes/api.php`, exakt nach dem Muster der
     bestehenden `/admin/announcements`-Gruppe (`backend/routes/api.php:247-253`):
     ```php
     Route::middleware('can:admin')->group(function () {
         Route::get('/admin/invoices/cleanup-candidates', [InvoiceCleanupController::class, 'index']);
         Route::delete('/admin/invoices/{invoice}/cleanup', [InvoiceCleanupController::class, 'destroy']);
     });
     ```
     Kein Config-Flag-Check nötig (siehe `design.md` Entscheidung 4) —
     `can:admin` ist die einzige Zugriffsschranke.
  5. Neue Pest-Tests in `InvoiceCleanupApiTest.php` (Vorbild:
     `TESTING.md` Factory-States, keine Magic Strings für Rollen).
     Mindestens: `index` liefert nur nicht-draft-Rechnungen, inkl.
     korrekter `paymentsCount`/`hasCancellationInvoice`-Berechnung;
     `destroy` durch Admin für eine `sent`-Rechnung mit Zahlungen (204,
     Zahlungen/Items mitgelöscht, `InvoiceDeletionLog`-Eintrag mit
     korrekten Kernmetadaten inkl. `payments_count`/`payments_total`
     persistiert); `destroy` durch Trainer/Customer (403, via
     `can:admin`-Middleware); `destroy` für `draft`-Rechnung (422);
     `destroy` ohne `reason` bzw. mit `reason` < 10 Zeichen (422);
     `InvoiceDeletionLog` enthält `linked_cancellation_invoice_id`,
     falls die gelöschte Rechnung eine Stornorechnung besitzt, und
     diese bleibt nach dem Löschen mit `original_invoice_id = null`
     bestehen (Nachweis der `nullOnDelete()`-Semantik aus `design.md`
     Entscheidung 5).
- **Akzeptanzkriterien:**
  - [x] `GET /api/v1/admin/invoices/cleanup-candidates` liefert für
        Admin alle nicht-draft-Rechnungen inkl. Warnhinweis-Feldern,
        für Trainer/Customer HTTP 403.
  - [x] `DELETE /api/v1/admin/invoices/{id}/cleanup` löscht für Admin
        eine nicht-draft-Rechnung inkl. aller Items/Payments/Dunnings
        (DB-Cascade) und schreibt einen `InvoiceDeletionLog`-Eintrag
        mit Kernmetadaten, `reason` und `deleted_by_user_id` — alles in
        einer Transaktion.
  - [x] Fehlende/zu kurze `reason` wird mit HTTP 422 abgelehnt.
  - [x] `draft`-Rechnungen werden mit HTTP 422 abgelehnt (gehören zum
        regulären Lösch-Pfad, nicht zu dieser Seite).
  - [x] Eine verknüpfte Stornorechnung/Mahngebühren-Rechnung bleibt nach
        dem Löschen bestehen, nur mit genullter Rückverknüpfung.
  - [x] `composer qa` läuft fehlerfrei.

## T03: Frontend-API-Modul `invoiceCleanup.ts`
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/api/invoiceCleanup.ts` (neu),
  `frontend/src/api/invoiceCleanup.test.ts` (neu)
- **Abhängigkeiten:** T02 (benötigt die reale Response-Form von
  `InvoiceCleanupCandidateResource`)
- **Beschreibung:**
  1. Interface `InvoiceCleanupCandidate` mit den von
     `InvoiceCleanupCandidateResource` gelieferten Feldern (Basis-Rechnungsfelder
     + `paymentsCount`, `paymentsTotal`, `dunningsCount`,
     `hasCancellationInvoice`, `dunningFeeInvoiceIds`).
  2. `listCleanupCandidates(): Promise<InvoiceCleanupCandidate[]>` — GET
     `/api/v1/admin/invoices/cleanup-candidates`.
  3. `deleteInvoicePermanently(invoiceId: number, reason: string):
     Promise<void>` — DELETE `/api/v1/admin/invoices/${invoiceId}/cleanup`
     mit `{ reason }` im Body.
  4. Tests mocken `apiClient` (Vitest, Vorbild: bestehende
     `frontend/src/api/*.test.ts`-Dateien), inkl. Fehlerfall 422
     (fehlende/zu kurze Begründung).
- **Akzeptanzkriterien:**
  - [x] `npm run lint`, `npm run test` laufen fehlerfrei.
  - [x] `npm run build` läuft ohne Warnings durch.

## T04: Admin-Bereinigungsseite `InvoiceCleanupView.vue`
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/views/invoices/InvoiceCleanupView.vue`
  (neu), `frontend/src/views/invoices/InvoiceCleanupView.test.ts`
  (neu), `frontend/src/router/index.ts`
- **Abhängigkeiten:** T03
- **Beschreibung:**
  1. Neue Route unter `/app` (analog zu `SettingsView`/
     `AnnouncementsView`, `frontend/src/router/index.ts:134-143`):
     ```ts
     {
       path: 'invoices/cleanup',
       name: 'InvoiceCleanup',
       component: () => import('@/views/invoices/InvoiceCleanupView.vue'),
       meta: { title: 'Rechnungs-Bereinigung', requiresAdmin: true }
     }
     ```
     **Kein** Link/Button von `InvoicesView.vue` aus verlinkt — erreichbar
     nur über die URL bzw. ein eigenes Navigationselement im
     Admin-Bereich (Detailentscheidung bei T04/dev-typescript, ob ein
     Menüpunkt ergänzt wird; kein zwingendes Akzeptanzkriterium, da
     nicht Teil der User-Entscheidung).
  2. `InvoiceCleanupView.vue`: Liste aller `InvoiceCleanupCandidate`s
     (Tabelle: Rechnungsnummer, Kunde, Status, Betrag, Warnhinweise —
     "2 Zahlungen über 150,00 €", "besitzt Stornorechnung", "besitzt
     Mahnungen", falls zutreffend, siehe `design.md` Entscheidung 5,
     Punkt 2).
  3. Pro Zeile ein "Endgültig löschen"-Button, öffnet einen
     Bestätigungsdialog mit:
     - den o. g. Warnhinweisen in Textform,
     - einem Pflicht-Textfeld "Begründung" (mind. 10 Zeichen,
       clientseitige Validierung vor dem Absenden),
     - einem expliziten Warntext, dass der Vorgang unwiderruflich ist
       und protokolliert wird.
  4. Bei Bestätigung: `deleteInvoicePermanently(id, reason)` aufrufen,
     bei Erfolg die Zeile lokal aus der Liste entfernen (kein
     Full-Reload), Erfolgsmeldung anzeigen (Toast, Projektkonvention).
     Bei 422 (fehlende/zu kurze Begründung serverseitig) die
     Fehlermeldung anzeigen.
  5. Tests: Liste rendert Warnhinweise korrekt, Bestätigungsdialog
     verweigert Absenden bei zu kurzer Begründung, erfolgreicher Löschvorgang
     entfernt die Zeile, Fehlerfall zeigt Meldung ohne Absturz.
- **Akzeptanzkriterien:**
  - [x] Seite ist nur für Admins erreichbar (`requiresAdmin: true`,
        Router-Guard greift identisch zu `SettingsView`).
  - [x] Liste zeigt alle nicht-draft-Rechnungen mit den
        Warnhinweis-Feldern aus T02.
  - [x] Löschen ohne Begründung (bzw. < 10 Zeichen) wird clientseitig
        verhindert.
  - [x] Erfolgreiches Löschen entfernt die Zeile ohne vollständigen
        Seiten-Reload.
  - [x] `npm run lint`, `npm run test` laufen fehlerfrei.
  - [x] `npm run build` läuft ohne Warnings durch.
