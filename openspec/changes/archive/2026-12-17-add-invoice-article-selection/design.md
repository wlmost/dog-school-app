## Kontext

Bestandscode-Referenzen (verifiziert auf `main`, 2026-12-17):

- `backend/app/Models/PricingItem.php:12-58` — Model mit `$fillable =
  ['category', 'title', 'price', 'unit', 'description', 'is_from_price']`,
  `price` gecastet als `decimal:2`.
- `backend/app/Http/Controllers/Api/PricingItemController.php:25-50` —
  `publicIndex()` (gruppiert nach Kategorie, auth-frei) und `index()`
  (flache Liste, admin-only).
- `backend/app/Http/Resources/PricingItemResource.php:23-36` — liefert
  `id`, `category`, `title`, `price`, `unit`, `description`,
  `isFromPrice`, `createdAt`, `updatedAt`.
- `backend/routes/api.php:56-58` — öffentliche Route
  `GET /api/v1/pricing-items` → `publicIndex()`, kein Auth-Middleware.
- `backend/routes/api.php:87-96` — Admin-CRUD unter
  `/api/v1/admin/pricing-items`, hinter `Route::middleware('can:admin')`.
- `backend/routes/api.php:199-204` — bereits existierendes Vorbild für
  genau dieses Muster: `TrainerController::options()` liefert eine
  reduzierte Liste für Select-Boxen, erreichbar für Admin **und** Trainer
  über `Route::middleware('can:trainer')->get('/trainers/options', ...)`.
- `backend/app/Providers/AppServiceProvider.php:54-64` — Gate-Definitionen:
  `Gate::define('admin', fn ($user) => $user->isAdmin())`,
  `Gate::define('trainer', fn ($user) => $user->isTrainer() ||
  $user->isAdmin())`. Der Gate-Name `trainer` ist damit **nicht**
  "nur Trainer", sondern "Trainer oder Admin" — exakt die Rollenmenge, die
  laut `backend/app/Policies/InvoicePolicy.php:54-57`
  (`create(): return $user->isAdminOrTrainer();`) auch Rechnungen anlegen
  darf.
- `frontend/src/components/InvoiceFormModal.vue:86-98,174-182,241-243` —
  Positionen sind reine `{ description, quantity, unit_price }`-Objekte,
  keine Artikel-Referenz.
- `frontend/src/composables/usePricingItems.ts:1-89` und
  `frontend/src/api/pricingItems.ts:1-52` — bestehende Infrastruktur für
  `getPublic()` (öffentliche Route) und `getAll()` (Admin-Route); beide
  bereits vom bestehenden `PricingItemForm.vue`/`SettingsView.vue`-Flow
  genutzt.
- `backend/tests/Feature/Api/PricingItemControllerTest.php` — bestehende
  Tests für `publicIndex()`/`index()`/CRUD; dient T01 als Vorbild für den
  Testaufbau der neuen Route.

Kein `InvoiceFormModal.test.ts` im Bestand gefunden (nur
`InvoiceDetailModal.test.ts`, `InvoicePaymentDialog.test.ts`,
`InvoiceSendDialog.test.ts` existieren unter
`frontend/src/components/`). T02 legt die erste Testdatei für diese
Komponente neu an.

## Entscheidungen

### Entscheidung 1: Neue Route statt Wiederverwendung von `publicIndex()`/`index()`

**Bindend laut User-Entscheidung (Triage, Punkt 4).** Eine dritte
Controller-Methode `options()` wird ergänzt statt `publicIndex()`
(auth-frei, architektonisch unpassend für eine authentifizierte Maske)
oder `index()` (hinter `can:admin`, ein Trainer hätte keinen Zugriff)
mitzubenutzen.

- **Route:** `GET /api/v1/pricing-items/options`, registriert **außerhalb**
  des `admin`-Middleware-Blocks, aber innerhalb der
  `auth:sanctum`-Gruppe (`backend/routes/api.php:78`), mit
  `Route::middleware('can:trainer')` — exakt dasselbe Muster wie
  `GET /api/v1/trainers/options` (`backend/routes/api.php:203-204`).
  Namenskonvention (`.../options`) und Rollen-Gate (`can:trainer`, siehe
  oben: lässt Admin UND Trainer zu) werden bewusst von diesem bestehenden
  Vorbild übernommen, statt eine neue, abweichende Konvention
  einzuführen (DRY/Konsistenz).
- **Reihenfolge in `routes/api.php`:** Die neue Route muss **vor** der
  bestehenden `admin`-Gruppe mit `/pricing-items`-Routen registriert
  werden können, da sie einen anderen Pfad (`/pricing-items/options`
  statt `/admin/pricing-items`) und eine andere Middleware-Gruppe nutzt —
  anders als beim `/trainers/options`-Vorbild besteht hier **kein**
  Kollisionsrisiko mit einer `{pricingItem}`-Wildcard-Route auf
  Top-Level (die bestehenden `/admin/pricing-items/{pricingItem}`-Routen
  liegen unter einem anderen Präfix), eine Platzierung direkt unterhalb
  der bestehenden öffentlichen `/pricing-items`-Route (Zeile 56-58) ist
  trotzdem sinnvoll, weil sie thematisch zusammengehört; der
  dev-php-Agent kann die exakte Zeilenposition beim Implementieren frei
  wählen, solange sie innerhalb der `auth:sanctum`-Gruppe liegt.
- **Response-Shape:** Identisch zu `index()` —
  `PricingItemResource::collection(...)`, sortiert nach `category`, `id`.
  Kein neues Resource-Format nötig, da das Frontend ohnehin dieselbe
  `PricingItem`-TypeScript-Schnittstelle (`frontend/src/api/
  pricingItems.ts:3-13`) wiederverwenden kann wie für `getAll()`.

### Entscheidung 2: Keine dauerhafte Verknüpfung (Erstbefüllung only)

**Bindend laut User-Entscheidung (Triage, Punkt 1).** Die Artikel-Auswahl
schreibt bei Auswahl einmalig in die lokalen Formularfelder
`item.description` und `item.unit_price` (Vue-reaktiver State in
`InvoiceFormModal.vue`). Es gibt **keine** zusätzliche Eigenschaft wie
`pricingItemId` im Positions-Objekt, die mitgesendet würde — der Payload
in `handleSubmit()` (`InvoiceFormModal.vue:286-296`) bleibt strukturell
unverändert (`description`, `quantity`, `unitPrice`). Damit sind
`StoreInvoiceRequest`, `InvoiceItem`-Model und `InvoiceItemResource`
nicht betroffen (keine Migration nötig).

### Entscheidung 3: Preis bleibt frei überschreibbar

**Bindend laut User-Entscheidung (Triage, Punkt 2).** Das
`unit_price`-Inputfeld (`InvoiceFormModal.vue:94`) bleibt ein normales,
editierbares `<input>`. Die Artikel-Auswahl setzt lediglich den
Startwert; es gibt keine Sperre/`readonly`-Logik, die den Wert nach
Auswahl fixiert.

### Entscheidung 4: Freie Positionen bleiben möglich

**Bindend laut User-Entscheidung (Triage, Punkt 3).** Das
Artikel-Auswahlfeld ist ein zusätzliches, optionales Element pro Position
(z. B. ein `<select>` mit Default-Option "Kein Artikel / frei
eingeben"). Es wird keine Pflichtvalidierung ergänzt, die eine Auswahl
erzwingt — `item.description` bleibt wie bisher ein frei editierbares
Textfeld, unabhängig davon, ob zuvor ein Artikel gewählt wurde.

### Entscheidung 5: Mandantenfähigkeit (Annahme, nicht erneut erfragt)

Der Bestandscode kennt keine Mandanten-/Standort-Trennung bei
`PricingItem` (`backend/app/Models/PricingItem.php:35-42` hat kein
entsprechendes Feld, `backend/database/migrations/
2026_05_14_000001_create_pricing_items_table.php` ebenfalls nicht, siehe
Triage). Laut User-Entscheidung wurde dieser Punkt nicht explizit
verneint; da keine der vier bindenden Antworten das Thema berührt, gilt
die Annahme: **eine globale Preisliste wie bisher ist ausreichend.**
Dieser Change führt keine Mandantentrennung ein und erfragt das Thema
nicht erneut beim User.

### Entscheidung 6: Kein neuer Composable, Erweiterung des bestehenden

`usePricingItems.ts` erhält eine zusätzliche Funktion `loadOptions()`
(analog zu den bestehenden `loadPublic()`/`loadAll()`, demselben
Loading-/Error-Handling-Muster folgend, `usePricingItems.ts:10-32`), die
intern `pricingItemsApi.getOptions()` aufruft. `pricingItemsApi` in
`frontend/src/api/pricingItems.ts` erhält dafür eine neue Methode
`getOptions()`, die `GET /api/v1/pricing-items/options` aufruft und ein
`PricingItem[]`-Array liefert (dieselbe Interface-Definition wie
`getAll()`, Zeile 3-13). Kein neuer Composable-Name, keine Code-Duplizierung
(DRY) — `InvoiceFormModal.vue` ruft `usePricingItems().loadOptions()` auf
und liest danach `items` aus demselben Composable-Rückgabewert, den auch
`PricingItemForm.vue`/`SettingsView.vue` nutzen (unterschiedliche
Komponenten-Instanzen des Composable, kein gemeinsamer State — Vue
Composables sind pro Aufruf isoliert, kein Singleton-Risiko).

## DB-Portabilität

Keine Migration, kein neues Model, kein raw SQL in diesem Change — die
Frage der MySQL-/Postgres-Kompatibilität (`CLAUDE.md` Abschnitt 4.2)
stellt sich hier nicht. Die neue Controller-Methode `options()` verwendet
ausschließlich Eloquent (`PricingItem::query()->orderBy(...)->get()`,
identisch zum Bestandscode in `index()`).

## Risiken / Trade-offs

- **Zwei sehr ähnliche Controller-Methoden (`index()` und `options()`)
  mit identischem Query-/Resource-Code:** bewusst in Kauf genommen
  (YAGNI/KISS) statt einer vorzeitigen Abstraktion (z. B. gemeinsame
  private Methode) für zwei nahezu identische, aber semantisch getrennte
  Endpunkte (Admin-Verwaltungsliste vs. Trainer-Auswahlliste) mit
  unterschiedlicher Autorisierung. Falls künftig eine dritte Variante
  hinzukommt, ist eine Extraktion in eine private Helper-Methode
  sinnvoll — aktuell würde das die Methoden nur unnötig indirekt machen.
- **Keine Serverseitige Erinnerung an die Artikel-Wahl:** Da laut
  User-Entscheidung keine Verknüpfung gespeichert wird, kann aus
  bestehenden Rechnungen nicht nachträglich ermittelt werden, welcher
  Artikel ursprünglich gewählt wurde (z. B. für Auswertungen "wie oft
  wurde Artikel X abgerechnet"). Das ist eine bewusste
  Scope-Entscheidung des Users (siehe Triage, "Erweiterte Variante")
  und kein Implementierungsversehen — falls später benötigt, ist das ein
  eigener, neuer Change mit Migration.

## Migrationspfad

Nicht zutreffend — additive Erweiterung ohne Breaking Change, kein
Rollout-Risiko für Bestandsdaten (keine Datenänderung, nur eine neue
Route + ein neues UI-Element).
