# Tasks für add-invoice-article-selection

## T01: Neue auth-geschützte Nur-Lese-Route für Pricing-Items (Admin+Trainer)
- **Agent:** dev-php
- **Dateien:** `backend/routes/api.php`,
  `backend/app/Http/Controllers/Api/PricingItemController.php`,
  `backend/tests/Feature/Api/PricingItemControllerTest.php`
- **Abhängigkeiten:** keine
- **DB-kritisch:** NEIN — keine Migration, kein neues Model, nur Eloquent
  (`PricingItem::query()`), siehe `design.md` Abschnitt
  "DB-Portabilität".
- **Beschreibung:** Neue Controller-Methode
  `PricingItemController::options(): AnonymousResourceCollection`
  ergänzen, die eine flache, nach `category`, `id` sortierte Liste aller
  Pricing-Items liefert (identische Query/Resource-Nutzung wie die
  bestehende `index()`-Methode, `PricingItemController.php:45-50`). Neue
  Route `GET /api/v1/pricing-items/options` in `backend/routes/api.php`
  innerhalb der `auth:sanctum`-Gruppe (Zeile 78) registrieren, mit
  `Route::middleware('can:trainer')` — exakt analog zum bestehenden
  Vorbild `GET /api/v1/trainers/options`
  (`backend/routes/api.php:203-204`). **Nicht** im bestehenden
  `can:admin`-Block (Zeile 88-96) registrieren, da das Trainer
  ausschließen würde. Die Artikel-Pflege-Routen (`index()`, `store()`,
  `update()`, `destroy()`, Zeile 91-94) bleiben unverändert im
  `can:admin`-Block.
- **Akzeptanzkriterien:**
  - [x] `GET /api/v1/pricing-items/options` liefert für einen
        authentifizierten Admin HTTP 200 mit einer Liste aller
        Pricing-Items.
  - [x] `GET /api/v1/pricing-items/options` liefert für einen
        authentifizierten Trainer ebenfalls HTTP 200 mit derselben
        Liste.
  - [x] `GET /api/v1/pricing-items/options` liefert für einen
        authentifizierten Customer HTTP 403.
  - [x] `GET /api/v1/pricing-items/options` liefert ohne Authentifizierung
        HTTP 401.
  - [x] Die bestehenden Tests für `publicIndex()`, `index()` und die
        CRUD-Endpunkte in `PricingItemControllerTest.php` bleiben grün
        (keine Regression an bestehenden Routen).
  - [x] `composer qa` läuft fehlerfrei (lint, stan, compat-check, pest).

## T02: Artikel-Auswahl in `InvoiceFormModal.vue`
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/components/InvoiceFormModal.vue`,
  `frontend/src/api/pricingItems.ts`,
  `frontend/src/composables/usePricingItems.ts`,
  `frontend/src/components/InvoiceFormModal.test.ts` (neu anlegen — im
  Bestand existiert laut Triage keine Testdatei für diese Komponente)
- **Abhängigkeiten:** T01 (benötigt die neue Route
  `GET /api/v1/pricing-items/options` und deren Response-Shape:
  `{ data: PricingItem[] }` mit `PricingItem` gemäß
  `frontend/src/api/pricingItems.ts:3-13`)
- **Beschreibung:**
  1. `frontend/src/api/pricingItems.ts`: neue Methode
     `pricingItemsApi.getOptions(): Promise<PricingItem[]>` ergänzen,
     die `GET /api/v1/pricing-items/options` aufruft (analog zu
     `getAll()`, Zeile 26-29, gleiches Antwortformat
     `{ data: PricingItem[] }`).
  2. `frontend/src/composables/usePricingItems.ts`: neue Funktion
     `loadOptions()` ergänzen (analog zu `loadAll()`, Zeile 22-32,
     gleiches Loading-/Error-Handling-Muster), die
     `pricingItemsApi.getOptions()` aufruft und in `items` schreibt;
     `loadOptions` im Rückgabe-Objekt des Composable ergänzen.
  3. `frontend/src/components/InvoiceFormModal.vue`: pro
     Rechnungsposition (innerhalb der `v-for="(item, index) in
     form.items"`-Schleife, Zeile 86-106) ein zusätzliches `<select>`
     vor oder neben dem Beschreibungsfeld ergänzen, das die per
     `usePricingItems().loadOptions()` geladenen Artikel anzeigt
     (gruppiert oder sortiert nach `category`, Anzeige z. B.
     `"{category} – {title} ({price} €)"`), mit einer Default-Option
     "Artikel wählen..." (keine Auswahl = kein Effekt). Artikel werden
     einmalig beim Öffnen des Modals geladen (`onMounted`, analog zu
     `loadCustomers()`/`loadSettings()`, Zeile 184-187). Bei Auswahl
     eines Artikels (`@change`-Handler) werden `item.description` und
     `item.unit_price` der betroffenen Position mit den Werten des
     gewählten `PricingItem` überschrieben (`title` → `description`,
     `price` → `unit_price`, als Zahl geparst, da `PricingItem.price`
     als `string` typisiert ist, `pricingItems.ts:7`). Danach bleiben
     beide Felder normal editierbar (keine `readonly`/Sperr-Logik). Das
     Select speichert **keinen** `pricingItemId` im Positions-Objekt —
     `form.items` behält exakt die bestehende Struktur
     `{ description, quantity, unit_price }` (Zeile 174-182), der
     Payload in `handleSubmit()` (Zeile 282-313) bleibt unverändert.
     Freie Texteingabe ohne vorherige Artikel-Auswahl bleibt wie bisher
     uneingeschränkt möglich.
  4. Neue Testdatei `InvoiceFormModal.test.ts` anlegen (Vitest, siehe
     `TESTING.md` für Konventionen) mit mindestens: Artikel-Liste wird
     beim Öffnen geladen; Auswahl eines Artikels befüllt
     `description`/`unit_price` der richtigen Position; Preis bleibt
     nach Auswahl änderbar; eine Position ohne Artikel-Auswahl kann
     weiterhin frei mit Text befüllt werden und wird korrekt
     abgesendet.
- **Akzeptanzkriterien:**
  - [x] Beim Öffnen des Modals wird die Artikel-Liste über
        `GET /api/v1/pricing-items/options` geladen (kein Zugriff mehr
        auf die öffentliche oder admin-only Route für diesen Zweck).
  - [x] Auswahl eines Artikels befüllt `description` und `unit_price`
        exakt der Position, in der die Auswahl getroffen wurde (nicht
        aller Positionen).
  - [x] Der befüllte Preis bleibt nach Auswahl frei editierbar und wird
        bei manueller Änderung nicht zurückgesetzt.
  - [x] Eine Position kann weiterhin ohne jede Artikel-Auswahl komplett
        frei (Text + Preis) erfasst und abgesendet werden.
  - [x] Der an `POST`/`PUT /api/v1/invoices` gesendete Payload enthält
        weiterhin ausschließlich `description`, `quantity`, `unitPrice`
        pro Position (kein `pricingItemId` o. ä.).
  - [x] `npm run lint`, `npm run test` (Vitest) laufen fehlerfrei.
  - [x] `npm run build` läuft ohne Warnings durch (Akzeptanzkriterium
        laut `CLAUDE.md` Abschnitt 7 "Frontend-Tasks").
