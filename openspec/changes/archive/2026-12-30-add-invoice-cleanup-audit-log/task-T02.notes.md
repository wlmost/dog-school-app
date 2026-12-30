# T02: Admin-Cleanup-Endpunkte (`index`, `destroy`) inkl. Kernmetadaten-Protokollierung

## Umgesetzte Dateien

- `backend/app/Http/Controllers/Api/InvoiceCleanupController.php` (neu)
- `backend/app/Http/Requests/DestroyInvoiceCleanupRequest.php` (neu)
- `backend/app/Http/Resources/InvoiceCleanupCandidateResource.php` (neu)
- `backend/routes/api.php` (geändert: Import + neue `can:admin`-Routengruppe)
- `backend/tests/Feature/Api/InvoiceCleanupApiTest.php` (neu)

## Umsetzung

### Routen

Neue Gruppe direkt nach der bestehenden Announcement-Verwaltung
(`backend/routes/api.php`, innerhalb der bestehenden
`Route::prefix('v1')->middleware('auth:sanctum')`-Gruppe), geprüft gegen
den tatsächlichen Code (nicht blind gegen die in `design.md`/`verification.md`
teils leicht abweichenden Zeilenangaben verlassen):

```php
Route::middleware('can:admin')->group(function () {
    Route::get('/admin/invoices/cleanup-candidates', [InvoiceCleanupController::class, 'index']);
    Route::delete('/admin/invoices/{invoice}/cleanup', [InvoiceCleanupController::class, 'destroy']);
});
```

Kein Config-Flag-Check (User-Entscheidung 4) — ausschließlich
`can:admin`-Middleware + Pflicht-`reason`-Feld als Schutz.

### `InvoiceCleanupController::index()`

`Invoice::query()->where('status', '!=', 'draft')`, eager geladen mit
`customer.user`, `items`, `payments`, `dunnings`, `cancellationInvoice`,
`dunningFeeInvoices` (exakt wie in `tasks.md` T02.1 vorgegeben), sortiert
nach `issue_date desc`, **nicht paginiert** (`->get()` statt
`->paginate()`) — die Bereinigungsseite ist eine Admin-Werkzeugseite ohne
im Change spezifizierte Paginierungsanforderung; YAGNI gegenüber der
regulären, paginierten `/invoices`-Liste.

### `InvoiceCleanupCandidateResource`

Enthält Basis-Rechnungsfelder (`id`, `customerId`, `invoiceNumber`,
`status`, `documentType`, `totalAmount`, `issueDate`, `dueDate`, `notes`,
`createdAt`, `customer`) plus die in `design.md` Entscheidung 5 Punkt 1
geforderten Warnhinweis-Felder: `paymentsCount`, `paymentsTotal`,
`dunningsCount`, `hasCancellationInvoice`, `dunningFeeInvoiceIds`. Alle
fünf über `whenLoaded(...)`, analog zum bestehenden `InvoiceResource`-Muster.

**Exakte Response-Form (relevant für den nachfolgenden
`dev-typescript`-Agenten/T03):**

```jsonc
{
  "data": [
    {
      "id": 42,
      "customerId": 7,
      "invoiceNumber": "INV-000123",
      "status": "sent",
      "documentType": null,        // oder "cancellation" / "dunning_fee"
      "totalAmount": 150.0,
      "issueDate": "2026-12-01",   // "YYYY-MM-DD"
      "dueDate": "2026-12-15",
      "notes": null,
      "createdAt": "2026-12-01T10:00:00.000000Z",
      "customer": { /* CustomerResource, inkl. verschachteltem "user" */ },
      "paymentsCount": 2,
      "paymentsTotal": 100.0,
      "dunningsCount": 0,
      "hasCancellationInvoice": false,
      "dunningFeeInvoiceIds": []
    }
  ]
}
```

`dunningFeeInvoiceIds` ist immer ein (ggf. leeres) Array, nie `null`
(`pluck('id')->all()` auf einer leeren Collection liefert `[]`).

### `DestroyInvoiceCleanupRequest`

`authorize(): bool` → `true` (Autorisierung läuft ausschließlich über die
`can:admin`-Route-Middleware — etabliertes Projektmuster, siehe
`StoreCourseRunRequest` als Vorbild). `rules()`: `reason` →
`['required', 'string', 'min:10']`.

### `InvoiceCleanupController::destroy()`

- Lehnt `status === 'draft'` mit HTTP 422 und der Nachricht "Entwürfe
  werden über die reguläre Rechnungsübersicht gelöscht." ab.
- Lädt `$invoice` mit `customer.user`, `payments`, `dunnings`,
  `cancellationInvoice`, `dunningFeeInvoices`.
- Baut innerhalb eines einzigen `DB::transaction()`-Blocks zuerst den
  `InvoiceDeletionLog`-Eintrag (inkl. `deleted_by_user_id`,
  `reason`, `deleted_at = now()`), dann `$invoice->delete()` — Log und
  Löschung können nie auseinanderfallen.
- `customer_name` über `$invoice->customer->user->full_name ?? ...->email`
  (vorhandener `User::getFullNameAttribute()`-Accessor, liefert `null` nur
  wenn beide Namensfelder fehlen — Fallback auf die ohnehin
  pflichtgemäße E-Mail-Adresse).
- `document_type` über `$invoice->document_type ?? 'invoice'`, da die
  Spalte auf `invoices` nullable ist (Bedeutung "regulate Rechnung" laut
  Migrations-Kommentar in
  `2026_08_14_140001_add_document_type_to_invoices_table.php`), die
  Spalte auf `invoice_deletion_logs` aber `NOT NULL` ist.
- Antwort `response()->json(null, 204)`.

## Tests (`InvoiceCleanupApiTest.php`)

8 Tests, Gruppe `api, invoice` (RefreshDatabase):

1. `index` liefert nur nicht-draft-Rechnungen inkl. korrekter
   `paymentsCount`/`paymentsTotal`/`hasCancellationInvoice`.
2. `index` verbietet Trainer/Customer (403).
3. `destroy` durch Admin für `sent`-Rechnung mit Zahlungen/Items: 204,
   DB-Cascade entfernt Payments/Items, `InvoiceDeletionLog`-Eintrag mit
   korrekten Kernmetadaten (`payments_count`, `payments_total`,
   `deleted_by_user_id`, `reason`, `customer_email`).
4. `destroy` verbietet Trainer/Customer (403), Rechnung bleibt bestehen.
5. `destroy` für `draft`-Rechnung: 422 mit der erwarteten Nachricht.
6. `destroy` ohne `reason`: 422, `assertJsonValidationErrors(['reason'])`.
7. `destroy` mit `reason` < 10 Zeichen: 422, `assertJsonValidationErrors(['reason'])`.
8. `destroy` für eine Rechnung mit verknüpfter Stornorechnung:
   `linked_cancellation_invoice_id` korrekt im Log, Stornorechnung bleibt
   bestehen mit `original_invoice_id = null` (Nachweis `nullOnDelete()`).

Den ursprünglich in einer früheren `tasks.md`-Fassung erwähnten
`cleanup_enabled=false`-404-Test gibt es nicht mehr (per Auftrag
gestrichen, da kein Config-Flag existiert).

## Verifikation

- `composer qa` (lint, stan, compat-check, pest) läuft fehlerfrei durch
  (363 Dateien Pint, 231 Dateien PHPStan Level 5 ohne neue
  Baseline-Einträge, phpcs/PHPCompatibility 8.2 ohne Treffer, 1028 Tests
  bestanden, 3 vorbestehende Concurrency-Tests übersprungen).
- `InvoiceCleanupApiTest.php` zusätzlich isoliert sowohl gegen SQLite
  (Standard-Testsuite) als auch gegen eine echte PostgreSQL-Testdatenbank
  (`DB_CONNECTION=pgsql ... php artisan test --filter=InvoiceCleanupApiTest`)
  ausgeführt — beide Male 8/8 grün.

## Abweichungen vom Soll

1. **PHPStan-Workaround in `InvoiceCleanupCandidateResource`:**
   `Invoice::$issue_date` hat im bestehenden `Invoice`-Model keinen
   `@property`-PHPDoc-Eintrag (nur das offenbar veraltete/falsche
   `@property Carbon $invoice_date`), wodurch Larastan den Typ als
   `string` statt `Carbon` ableitet und `$this->issue_date?->toDateString()`
   mit `method.nonObject` ablehnt (dieselbe Situation ist in
   `InvoiceResource.php` bereits über `phpstan-baseline.neon` ausgeblendet).
   Statt die Baseline um einen weiteren Eintrag zu erweitern oder das
   fremde `Invoice`-Model anzufassen (außerhalb des Task-Scopes von T02),
   wird in der neuen Resource-Klasse `Carbon::parse($this->issue_date)`
   verwendet — sauber innerhalb der neuen Datei gelöst, ohne Bestandscode
   zu berühren oder die Baseline zu vergrößern. `dueDate` wird ohne
   Nullsafe-Operator gelesen (`$this->due_date->toDateString()`), da das
   `Invoice`-Model `due_date` bereits korrekt (wenn auch nicht-nullable)
   als `Carbon` dokumentiert.
2. **Keine Paginierung in `index()`:** `tasks.md`/`design.md` schreiben
   keine Paginierung für die Cleanup-Liste vor; `->get()` statt
   `->paginate()` gewählt (einfachere Response-Form für eine
   Admin-Werkzeugseite, YAGNI). Für den `dev-typescript`-Agenten relevant:
   die Response ist `{ "data": [...] }` ohne `meta`/`links`.
3. Ansonsten keine Abweichungen vom in `tasks.md`/`design.md`
   beschriebenen Soll.

## Umgebungshinweis für nachfolgende Agenten in diesem Worktree

Für die lokale QA wurde ein isolierter, nicht committeter Docker-Compose-
Stack verwendet (eigene Container-Namen/Projektname `invoice-cleanup-wt`,
keine Host-Portbindung für `postgres`/`redis`), um Kollisionen mit dem
bereits laufenden Haupt-Checkout-Stack (`dog-school-*`-Container) zu
vermeiden. Der Stack wurde nach Abschluss der Verifikation wieder
abgebaut (`docker compose down`); die zugehörige, temporäre
`docker-compose.worktree-override.yml` wurde **nicht** committet.
