# Tasks für fix-trainer-invoice-settings-access

## T01: Schlanker Read-Endpoint für rechnungsrelevante Settings
- **Agent:** dev-php
- **Dateien:**
  - `backend/routes/api.php` (neue Route, Zeile ~211-215 ergänzen)
  - `backend/app/Http/Controllers/SettingsController.php` (neue Methode
    `invoiceRelevant()`)
  - `backend/tests/Feature/Api/SettingsInvoiceRelevantApiTest.php` (neu)
- **Abhängigkeiten:** keine
- **Beschreibung:**
  Neue Route `GET /api/v1/settings/invoice-relevant`, gated mit
  `Route::middleware('can:trainer')` (siehe Vorbild
  `backend/routes/api.php:199-204`, `/trainers/options`). Route **vor** dem
  bestehenden `can:admin`-Block für `/settings` registrieren (Zeile
  211-215), damit die Reihenfolge im Routing eindeutig bleibt — keine
  Wildcard-Kollision wie bei `/trainers/options` zu erwarten, da `/settings`
  keine `{id}`-Route hat, aber zur Konsistenz mit dem bestehenden Muster
  trotzdem vor dem Admin-Block platzieren.

  Neue Methode `SettingsController::invoiceRelevant(): JsonResponse` ruft
  `Setting::getByGroup('company')` auf (`backend/app/Models/Setting.php:103-115`,
  aktuell ungenutzt, gecacht über `Cache::remember`) und filtert/mappt daraus
  ausschließlich folgende sechs Keys (camelCase im Response, siehe `design.md`
  Abschnitt "Response-Shape des neuen Endpoints"):
  - `company_small_business` → `companySmallBusiness` (bool, Default `false`)
  - `company_bank_account_holder` → `companyBankAccountHolder` (string|null)
  - `company_bank_name` → `companyBankName` (string|null)
  - `company_bank_iban` → `companyBankIban` (string|null)
  - `company_bank_bic` → `companyBankBic` (string|null)
  - `company_payment_term_weeks` → `companyPaymentTermWeeks` (int, Default `2`,
    siehe bestehender Default in `InvoicePdfRenderer`-Aufrufkontext
    `backend/resources/views/pdf/invoice.blade.php:126`)

  Response-Form: `{"data": {"companySmallBusiness": true, ...}}`.
  Kein `$this->authorize(...)`-Aufruf nötig zusätzlich zur Middleware (Analog
  zu `TrainerController::options()`, die sich ebenfalls allein auf die
  Route-Middleware verlässt).

  **Kein PUT/Schreibzugriff**, keine Änderung an `SettingsController::update()`,
  `GET/PUT /api/v1/settings`, `SettingPolicy` oder
  `App\Http\Controllers\Api\SettingsController` (toter Code, siehe
  `design.md`).
- **Akzeptanzkriterien:**
  - [x] `GET /api/v1/settings/invoice-relevant` liefert HTTP 200 für Admin
        und Trainer.
  - [x] `GET /api/v1/settings/invoice-relevant` liefert HTTP 403 für Customer.
  - [x] `GET /api/v1/settings/invoice-relevant` liefert HTTP 401 für
        unauthentifizierte Requests.
  - [x] Response enthält ausschließlich die sechs oben genannten Keys
        (camelCase) — kein `email_*`-, `company_name`-, `company_logo`- o. ä.
        Feld.
  - [x] `company_small_business = true` in der DB → Response liefert
        `companySmallBusiness: true` als Boolean (nicht String `"1"`).
  - [x] Fehlt ein Setting in der DB (z. B. frisches Seeding ohne
        `company_payment_term_weeks`), liefert die Response trotzdem HTTP 200
        mit sinnvollem Default statt eines Fehlers.
  - [x] `GET/PUT /api/v1/settings` (bestehender Endpoint) unverändert
        funktionsfähig und weiterhin admin-only (Regressionstest läuft grün).
  - [x] `composer qa` läuft ohne neue Fehler durch (inkl. `compat-check`
        gegen PHP 8.2 — keine 8.3/8.4-Syntax verwenden, siehe CLAUDE.md
        Abschnitt 4.1).

## T02: Rechnungs-Formular und -Detailansicht nutzen den neuen Endpoint mit sichtbarer Fehlerbehandlung
- **Agent:** dev-typescript
- **Dateien:**
  - `frontend/src/components/InvoiceFormModal.vue` (`loadSettings()`,
    Zeile 216-239)
  - `frontend/src/components/InvoiceDetailModal.vue` (`loadSettings()`,
    Zeile 295-316 — identisches Bug-Pattern, selbe Ursache)
  - `frontend/src/components/InvoiceFormModal.test.ts` (neu, falls noch
    nicht vorhanden — Datei vor Arbeitsbeginn prüfen)
  - `frontend/src/components/InvoiceDetailModal.test.ts` (neu/erweitern,
    falls noch nicht vorhanden — Datei vor Arbeitsbeginn prüfen)
- **Abhängigkeiten:** T01 (neuer Endpoint muss existieren)
- **Beschreibung:**
  `loadSettings()` in beiden Komponenten auf
  `GET /api/v1/settings/invoice-relevant` umstellen (statt
  `GET /api/v1/settings`) und direkt `response.data.data.companySmallBusiness`
  lesen — kein `find()` über ein künstlich zusammengespreadetes Array mehr
  nötig, da der neue Endpoint bereits ein flaches Objekt liefert (siehe
  `design.md`).

  Im `catch`-Block beider Komponenten: sichtbare Fehlermeldung statt nur
  `console.error`. Beide Dateien importieren bereits
  `handleApiError`/`showSuccess` aus `frontend/src/utils/errorHandler.ts`
  für andere Fehlerfälle (`InvoiceFormModal.vue:158`) — dasselbe Muster für
  `loadSettings()`-Fehler verwenden. `isSmallBusiness.value` weiterhin auf
  `false` setzen als Fallback-Wert (konservativ: im Zweifel MwSt ausweisen
  statt fälschlich §19 UStG zu unterstellen), aber zusätzlich sichtbar
  informieren, dass die Einstellung nicht geladen werden konnte.
- **Akzeptanzkriterien:**
  - [ ] Nach erfolgreichem Laden zeigt ein Trainer im Formular/in der
        Detailansicht korrekt "Gesamt (netto)" + §19-Hinweis, wenn
        `company_small_business` aktiviert ist (kein 403 mehr, da neuer
        Endpoint für Trainer erreichbar ist).
  - [ ] Schlägt das Laden fehl (z. B. 500, Netzwerkfehler), erscheint eine
        sichtbare Fehlermeldung (Toast/Error-Handler), nicht nur ein
        Konsolen-Log.
  - [ ] Bestehende Admin-Nutzung bleibt funktional unverändert (Regressionstest).
  - [ ] Vitest-Tests für beide Komponenten decken ab: Erfolgsfall
        (`companySmallBusiness: true` → kein MwSt-Ausweis), Erfolgsfall
        (`companySmallBusiness: false` → MwSt-Ausweis), Fehlerfall
        (sichtbare Fehlermeldung wird angezeigt/aufgerufen).
  - [ ] `npm run lint`, `npm run test` und `npm run build` laufen ohne
        Warnings/Fehler durch (Build-Lauffähigkeit ist laut CLAUDE.md
        Akzeptanzkriterium für Frontend-Tasks).
