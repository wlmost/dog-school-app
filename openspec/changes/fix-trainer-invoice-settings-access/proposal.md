## Why

Trainer können Rechnungen erstellen und einsehen (`backend/app/Http/Requests/StoreInvoiceRequest.php:18`,
`frontend/src/views/invoices/InvoicesView.vue:16`), aber `GET /api/v1/settings`
ist ausschließlich Admins vorbehalten
(`backend/routes/api.php:212-214`: `Route::middleware('can:admin')->group(...)`,
bedient durch `backend/app/Http/Controllers/SettingsController.php:23-25`:
`$this->authorize('admin')`). Das Rechnungs-Formular
(`frontend/src/components/InvoiceFormModal.vue:216-239`, `loadSettings()`)
und die Rechnungs-Detailansicht
(`frontend/src/components/InvoiceDetailModal.vue:295-316`, identischer Code)
laden diese Route trotzdem beim Öffnen, bekommen für Trainer einen HTTP-403,
schlucken den Fehler (nur `console.error`) und fallen still auf
`isSmallBusiness = false` zurück. Ergebnis: Ein Trainer sieht im Formular/in
der Detailansicht immer "MwSt (19%)", unabhängig vom tatsächlichen Wert der
Einstellung `company_small_business` (§19 UStG, Kleinunternehmerregelung).

Die serverseitig berechnete und gespeicherte Rechnung sowie das PDF sind
**nicht** betroffen: `backend/app/Http/Requests/StoreInvoiceRequest.php:67-68`,
`backend/app/Http/Controllers/Api/InvoiceController.php:150-151` und
`backend/resources/views/pdf/invoice.blade.php:121-126` lesen
`Setting::get(...)` direkt über das Eloquent-Model
(`backend/app/Models/Setting.php:62-73`), ohne Policy-/Route-Check. Vom User
am 2026-12-16 bestätigt: PDF zeigt korrekt keine MwSt bei aktivierter
Kleinunternehmerregelung, nur Formular/Detailansicht zeigen sie fälschlich an.
Es handelt sich also um einen reinen Anzeige-Bug für die Trainer-Rolle, nicht
um einen Datenintegritäts-Bug.

## What Changes

- Neuer, schlanker Read-Endpoint `GET /api/v1/settings/invoice-relevant`,
  erreichbar für Admin **und** Trainer (Gate `can:trainer`, die laut
  `backend/app/Providers/AppServiceProvider.php:58-60` bereits Admin
  einschließt — exaktes Vorbild: `backend/routes/api.php:199-204`,
  `GET /api/v1/trainers/options`). Der Endpoint liefert ausschließlich die
  sechs rechnungsrelevanten `company_*`-Settings, die serverseitig bereits
  für Rechnungsberechnung/-PDF genutzt werden
  (`company_small_business`, `company_bank_account_holder`,
  `company_bank_name`, `company_bank_iban`, `company_bank_bic`,
  `company_payment_term_weeks`) in einem flachen Response-Objekt. Der
  bestehende admin-only Endpoint `GET/PUT /api/v1/settings`
  (inkl. E-Mail-Vorlagen, Logo-Upload etc.) bleibt unverändert admin-only.
- `InvoiceFormModal.vue` und `InvoiceDetailModal.vue` rufen künftig den neuen
  Endpoint statt `GET /api/v1/settings` auf und zeigen bei einem
  fehlgeschlagenen Laden der Einstellungen eine sichtbare Fehlermeldung
  (Toast) statt eines stillen Fallbacks auf `isSmallBusiness = false`.
- Keine Änderung an `GET/PUT /api/v1/settings`, `SettingPolicy`,
  Rechnungsberechnung oder PDF-Generierung.

**Nicht-Ziel / bewusst nicht Teil dieses Changes:** `backend/app/Policies/SettingPolicy.php`
und `backend/app/Http/Controllers/Api/SettingsController.php` sind, soweit
geprüft (kein Treffer in `backend/routes/*.php` für
`Api\SettingsController`, kein Treffer für `SettingPolicy` außerhalb der
eigenen Klassendefinition), aktuell **nicht verdrahtete, tote Code-Pfade** —
die tatsächlich geroutete Klasse ist `App\Http\Controllers\SettingsController`
(`backend/routes/api.php:27,213-214`), deren Autorisierung über
`Gate::define('admin', ...)` läuft
(`backend/app/Providers/AppServiceProvider.php:54-56`), nicht über die
Policy. Dieser Change ändert an diesem toten Code nichts (kein Scope-Creep);
die Bereinigung ist als separater Befund dokumentiert (siehe `design.md`,
Abschnitt "Beobachtung: toter Code").

## Capabilities

### New Capabilities
- `invoice-relevant-settings-access`: Schlanker, rollenneutraler
  (Admin + Trainer) Lesezugriff auf genau die sechs für
  Rechnungserstellung/-anzeige relevanten Firmen-Settings, ohne vollen
  Settings-Zugriff zu gewähren.

### Modified Capabilities
_Keine._ `invoice-bank-details` (bestehende Capability für die
Admin-Pflege der Bankdaten über `PUT /api/v1/settings`) ändert sich nicht —
dieser Change fügt nur einen zusätzlichen *Lese*-Pfad für Trainer hinzu.

## Impact

**Backend:**
- `backend/routes/api.php` — neue Route `GET /api/v1/settings/invoice-relevant`
  unter `can:trainer`-Middleware, registriert vor/neben dem bestehenden
  `can:admin`-Block für `/settings` (Zeile 211-215).
- `backend/app/Http/Controllers/SettingsController.php` — neue Methode
  `invoiceRelevant()`, nutzt die bereits vorhandene, aktuell ungenutzte
  `Setting::getByGroup('company')` (`backend/app/Models/Setting.php:103-115`).
- Neuer Feature-Test unter `backend/tests/Feature/Api/` — prüft 200 für
  Admin/Trainer, 403 für Customer, 401 unauthentifiziert, exakte
  Feld-Whitelist in der Response.

**Frontend:**
- `frontend/src/components/InvoiceFormModal.vue` (Zeilen 216-239) und
  `frontend/src/components/InvoiceDetailModal.vue` (Zeilen 295-316) —
  `loadSettings()` auf neuen Endpoint umstellen, sichtbarer Fehler-Toast
  statt stillem Catch.
- Neuer/erweiterter Vitest-Test für beide Komponenten.

**Nicht betroffen (geprüft, kein Änderungsbedarf):**
- `backend/app/Http/Controllers/Api/SettingsController.php`,
  `backend/app/Policies/SettingPolicy.php` — toter Code, siehe oben.
- `GET/PUT /api/v1/settings`, `SettingsView.vue`,
  `backend/resources/views/pdf/invoice.blade.php`,
  `backend/app/Http/Controllers/Api/InvoiceController.php`,
  `backend/app/Http/Requests/StoreInvoiceRequest.php` — unverändert, lesen
  Settings bereits korrekt direkt über `Setting::get()`.
- Keine Migration, keine DB-Schema-Änderung, kein raw SQL.
