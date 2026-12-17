# Verification: add-invoice-article-selection

**Gesamtstatus:** ok

## Schritt 0 — `openspec validate`

```
$ openspec validate add-invoice-article-selection
Change 'add-invoice-article-selection' is valid
```

Strukturell einwandfrei. Weiter mit Realitätsabgleich.

## Bestätigt

### Routing / Gates / Policies (Kernbehauptungen 1-5)
- `design.md` Z.58-62 / `proposal.md` Z.33-43: Neue Route `GET /api/v1/pricing-items/options` soll innerhalb der `auth:sanctum`-Gruppe (`backend/routes/api.php:78`) liegen, mit `Route::middleware('can:trainer')` — **bestätigt**: `backend/routes/api.php:78` ist exakt `Route::prefix('v1')->middleware('auth:sanctum')->group(function () {`.
- `design.md` Z.18-21 / `proposal.md` Z.92-93: Vorbild `GET /api/v1/trainers/options` bei `backend/routes/api.php:199-204` bzw. `:203-204` — **bestätigt** exakt: Zeile 203 `Route::middleware('can:trainer')->get('/trainers/options', [TrainerController::class, 'options'])`, Zeile 204 `->name('trainers.options');`.
- `design.md` Z.22-29: Gate `trainer` in `backend/app/Providers/AppServiceProvider.php:58-60` definiert als `isTrainer() || isAdmin()` — **bestätigt** exakt: Zeile 58 `Gate::define('trainer', function ($user) {`, Zeile 59 `return $user->isTrainer() || $user->isAdmin();`, Zeile 60 `});`.
- `design.md` Z.26-29: `InvoicePolicy::create()` erlaubt dieselbe Rollenmenge wie das `trainer`-Gate — **bestätigt**: `backend/app/Policies/InvoicePolicy.php:54-57` (Zeile 54 Methodensignatur `create(User $user): bool`, Zeile 57 `return $user->isAdminOrTrainer();`). `isAdminOrTrainer()` existiert tatsächlich in `backend/app/Models/User.php:116`.
- `proposal.md` Z.19-24: Bestehender Lesezugriff ist entweder komplett öffentlich (`GET /api/v1/pricing-items`, `backend/routes/api.php:57`, `publicIndex()`) oder admin-only (`GET /api/v1/admin/pricing-items`, `backend/routes/api.php:91`, hinter `can:admin`) — **bestätigt**: Zeile 57 `Route::get('/pricing-items', [PricingItemController::class, 'publicIndex']);`, Zeile 91 `Route::get('/pricing-items', [PricingItemController::class, 'index']);` innerhalb des `can:admin`-Blocks `backend/routes/api.php:88-96`.
- `proposal.md` Z.40-43 / `tasks.md` T01 Z.20-25: Artikel-Pflege (CRUD) bleibt unverändert hinter `can:admin` (`backend/routes/api.php:88-96`, konkret Zeilen 91-94 für `index/store/update/destroy`) — **bestätigt** exakt.

### Vorbild-Methode `index()` / Resource / Model (Kernbehauptung 6, 9)
- `tasks.md` Z.16 / `design.md` Z.8-10: `PricingItemController::index()` bei Zeile 45-50 — **bestätigt** exakt: Zeilen 45-50 sind Methodensignatur bis schließende Klammer, identisch zum zitierten Code (`PricingItemResource::collection(PricingItem::query()->orderBy('category')->orderBy('id')->get())`).
- `design.md` Z.11-13: `PricingItemResource` liefert `id, category, title, price, unit, description, isFromPrice, createdAt, updatedAt` bei Zeile 23-36 — **bestätigt** exakt.
- `design.md` Z.5-7: `PricingItem.php:12-58` mit `$fillable = ['category', 'title', 'price', 'unit', 'description', 'is_from_price']` — **bestätigt** (Model hat 58 Zeilen, `$fillable` exakt bei Zeile 35-42, enthält genau diese sechs Felder, keine Mandanten-/Standort-Spalte).
- `design.md` Z.114-124 (Entscheidung 5, Mandantenfähigkeit): Weder `PricingItem.php:35-42` noch die Migration `2026_05_14_000001_create_pricing_items_table.php` enthalten ein Mandanten-/Standort-Feld — **bestätigt**, Migration gelesen (`backend/database/migrations/2026_05_14_000001_create_pricing_items_table.php`), ausschließlich `category, title, price, unit, description, is_from_price, timestamps`.
- `design.md` Z.144-148 / `proposal.md` Z.97-99: Keine Migration nötig, `StoreInvoiceRequest`, `InvoiceItem`-Model, `InvoiceItemResource` bleiben unverändert — **bestätigt**: alle drei Dateien existieren unverändert referenzierbar (`backend/app/Models/InvoiceItem.php`, `backend/app/Http/Resources/InvoiceItemResource.php`, `backend/app/Http/Requests/StoreInvoiceRequest.php`), keine Pricing-Item-Verknüpfung im Spec-Vorschlag vorgesehen.

### Frontend-Infrastruktur (Kernbehauptung 7, 8)
- `design.md` Z.33-37: `frontend/src/composables/usePricingItems.ts:1-89` und `frontend/src/api/pricingItems.ts:1-52` — **bestätigt**: beide Dateien haben exakt diese Zeilenanzahl.
- `design.md` Z.79-83 / `tasks.md` T02 Z.52-58: `pricingItemsApi.getAll()` bei `pricingItems.ts:26-29`, `PricingItem`-Interface bei `:3-13` — **bestätigt** exakt (beide Zeilenbereiche decken sich exakt mit dem zitierten Code).
- `design.md` Z.126-130 / `tasks.md` T02 Z.59-63: `loadAll()` bei `usePricingItems.ts:22-32` als Vorbild für `loadOptions()` — **bestätigt** exakt (Methode beginnt/endet genau dort).
- `proposal.md` Z.3-6 / `design.md` Z.30-32: `InvoiceFormModal.vue:86-98` (Positionen als reine `{description, quantity, unit_price}`-Felder), `:174-182` (Default-Items im `form`-State), `:241-243` (`addItem()`) — **bestätigt**, alle drei Bereiche exakt wie zitiert; `item.description`-Eingabe liegt auf Zeile 88, `item.unit_price`-Eingabe auf Zeile 94 (beide innerhalb des zitierten Bereichs 86-98).
- `design.md` Entscheidung 3 Z.100: `unit_price`-Inputfeld bei `InvoiceFormModal.vue:94` — **bestätigt** exakt: Zeile 94 ist `<input v-model.number="item.unit_price" type="number" step="0.01" min="0" placeholder="Preis" required class="input" />`.
- `design.md` Entscheidung 2 Z.92: `handleSubmit()`-Payload bei `InvoiceFormModal.vue:286-296` — **bestätigt** exakt (Payload-Objekt mit `description/quantity/unitPrice` beginnt/endet genau dort).
- `tasks.md` T02 Z.73: `onMounted`-Ladepunkt analog zu `loadCustomers()/loadSettings()` bei Zeile 184-187 — **bestätigt** exakt.
- `tasks.md` T02 Z.83: `handleSubmit()` gesamt bei Zeile 282-313 — **bestätigt** exakt (Funktion beginnt Zeile 282, endet mit schließender Klammer Zeile 313).
- `design.md` Z.42-46 / `tasks.md` T02 Z.47-48: Keine Testdatei `InvoiceFormModal.test.ts` im Bestand, nur `InvoiceDetailModal.test.ts`, `InvoicePaymentDialog.test.ts`, `InvoiceSendDialog.test.ts` existieren — **bestätigt** (`find frontend/src/components -iname "Invoice*test*"` liefert genau diese drei Dateien, keine für `InvoiceFormModal`).
- Zusätzlich verifiziert (nicht explizit als Kernbehauptung gelistet, aber relevant für das "Risiko versehentlicher Nutzung der öffentlichen Route"): `grep -rn "pricingItemsApi\|usePricingItems" frontend/src` zeigt, dass `InvoiceFormModal.vue` aktuell **gar keine** Pricing-Item-Infrastruktur nutzt (weder `getPublic()` noch `getAll()`) — die neue Funktionalität ist eine komplette Neu-Integration, kein Umbau einer bestehenden (ggf. fehleranfälligen) Verbindung.

### Test-Vorbild Backend (ergänzend zu T01)
- `design.md` Z.38-40: `backend/tests/Feature/Api/PricingItemControllerTest.php` existiert als Vorbild für `publicIndex()/index()/CRUD`-Tests — **bestätigt**: Datei existiert (230 Zeilen, Pest-Stil `it(...)`), enthält u. a. Tests für `publicIndex` (Z.20-92), `index` (Z.94-127), `store/update/destroy` (Z.129-229).

### Spec-Capability (Kernbehauptung 10)
- `proposal.md` Z.65-70: Es existiert noch keine passende Spec-Capability (`pricing-*` oder `invoice-creation`) unter `openspec/specs/` — **bestätigt**: `ls openspec/specs` enthält 31 Capabilities, keine beginnt mit `pricing-`, keine heißt `invoice-creation` (die acht vorhandenen `invoice-*`-Capabilities sind `invoice-bank-details`, `invoice-cancellation`, `invoice-dunning-trigger`, `invoice-overdue-dashboard`, `invoice-payment-entry`, `invoice-pdf-status-display`, `invoice-send-flow`, `invoice-status-lifecycle`). Neue Capability `invoice-article-selection` kollidiert mit keiner bestehenden.

## Widerlegt

Keine inhaltlichen Widersprüche zwischen Spec und Code gefunden. Eine kleine Unschärfe (kein Fehler, aber Präzisionsverlust) wurde identifiziert:

- `proposal.md` Z.13-14 zitiert `InvoicePolicy.php:51-55` für `isAdminOrTrainer()`. Diese Zeilenspanne (51-55) umfasst tatsächlich nur Docblock, Methodensignatur `create(User $user): bool` und die öffnende `{` — die zitierte `isAdminOrTrainer()`-Rückgabe steht erst auf Zeile 57. `design.md` Z.26-29 zitiert dieselbe Methode korrekt präziser mit `:54-57`, was die Rückgabezeile tatsächlich einschließt. Keine inhaltliche Falschbehauptung (die Methode existiert und tut, was behauptet wird), aber `proposal.md`s Zeilenangabe ist um die entscheidende Zeile knapp daneben.

## Nicht auffindbar

Keine. Alle in `proposal.md`, `design.md` und `tasks.md` referenzierten Dateien und Zeilenbereiche wurden im Repo gefunden und gelesen.

## Neue Elemente (Plausibilität)

- `PricingItemController::options()` (T01) — neue Methode in bestehender Datei `backend/app/Http/Controllers/Api/PricingItemController.php`, kein Namenskonflikt mit den vorhandenen Methoden `publicIndex()`, `index()`, `store()`, `update()`, `destroy()`.
- Neue Route `GET /api/v1/pricing-items/options` (T01) — kein Konflikt mit bestehenden `/pricing-items`-Routen: die öffentliche Route (Zeile 57, kein Auth) und die Admin-Route liegen unter `/admin/pricing-items` (Zeile 91-94, anderes Präfix); `/pricing-items/options` ist ein neuer, eindeutiger Pfad ohne Wildcard-Kollisionsrisiko (es gibt keine `{pricingItem}`-Wildcard-Route auf Top-Level-`/pricing-items`, nur unter `/admin/pricing-items/{pricingItem}`), Architekten-Einschätzung dazu (design.md Z.67-74) ist korrekt.
- `pricingItemsApi.getOptions()` (T02, `frontend/src/api/pricingItems.ts`) und `usePricingItems().loadOptions()` (T02, `frontend/src/composables/usePricingItems.ts`) — neue Funktionen in bestehenden Dateien, keine Namenskollision mit `getPublic()/getAll()/create()/update()/delete()` bzw. `loadPublic()/loadAll()/createItem()/updateItem()/deleteItem()`.
- `frontend/src/components/InvoiceFormModal.test.ts` (T02, neu) — Verzeichnis `frontend/src/components/` existiert bereits mit gleichartigen Testdateien (`InvoiceDetailModal.test.ts` u. a.), Namensschema konsistent, keine Kollision.

## Generelle Prüfpunkte

- **Datei:Zeile-Referenzen korrekt?** Mit der einen oben dokumentierten Ausnahme (`proposal.md` Z.13-14, `InvoicePolicy.php:51-55` statt präziser `:54-57`) sind alle geprüften Referenzen exakt oder umfassen den zitierten Code vollständig und korrekt.
- **T01/T02-Konsistenz mit Code:** `tasks.md` T01 benennt `backend/tests/Feature/Api/PricingItemControllerTest.php` korrekt als **bestehende** Datei (nicht neu anzulegen) — bestätigt, Datei existiert bereits mit 15 Tests für `publicIndex/index/CRUD`. `tasks.md` T02 benennt `InvoiceFormModal.test.ts` korrekt als **neu anzulegen** — bestätigt, Datei existiert nicht.
- **DB-Portabilität vs. CLAUDE.md Abschnitt 4.2:** Passt. Die Einschätzung "keine Migration, kein neues Model, kein raw SQL, daher unkritisch" (`design.md` Z.142-148) ist zutreffend — die neue `options()`-Methode verwendet laut Spezifikation ausschließlich Eloquent (`PricingItem::query()->orderBy(...)->get()`), identisch zum bereits bestehenden, plattformneutralen `index()`. Kein Postgres-/MySQL-spezifisches Konstrukt vorgesehen.
- **Risiko versehentliche Nutzung der öffentlichen `publicIndex()`-Route:** Abgesichert. `tasks.md` T01 verbietet explizit die Registrierung im `can:admin`-Block und schreibt eine eigene, neue Route vor; `tasks.md` T02 Akzeptanzkriterium Z.94-96 verlangt explizit "kein Zugriff mehr auf die öffentliche oder admin-only Route für diesen Zweck" und Schritt 1 der Beschreibung bindet `InvoiceFormModal.vue` ausschließlich an die neue `getOptions()`-Funktion. Da `InvoiceFormModal.vue` aktuell (bestätigt per Grep) überhaupt keine Pricing-Item-API nutzt, besteht kein Migrations-/Umbaupfad, bei dem ein dev-Agent versehentlich bei der bestehenden `getPublic()`/`getAll()`-Funktion andocken könnte — er muss ohnehin neue Funktionen in `pricingItems.ts`/`usePricingItems.ts` schreiben. Einzige kleine Formulierungs-Unschärfe: Das Akzeptanzkriterium "kein Zugriff **mehr**" suggeriert eine Regression/Rückbau, obwohl es sich um eine Neu-Einführung handelt — rein redaktionell, kein funktionales Risiko.

## Empfehlung

Die Spec ist durchgehend sorgfältig und präzise gegen die Codebasis belegt; von zehn geprüften Kernbehauptungen sind alle zehn bestätigt, keine widerlegt, keine nicht auffindbar. Einzige gefundene Abweichung ist eine minimale Zeilenbereichs-Unschärfe in `proposal.md` (Z.13-14, `InvoicePolicy.php:51-55` statt `:54-57`), die keine inhaltliche Korrektur erfordert, da die entsprechende präzisere Referenz in `design.md` bereits korrekt ist. Bereit für User-Gate 1, keine Nacharbeit am Design nötig.
