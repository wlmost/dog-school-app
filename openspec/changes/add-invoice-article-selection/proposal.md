## Why

Beim Erstellen einer Rechnung (`frontend/src/components/InvoiceFormModal.vue:86-98`)
muss jede Position komplett freihändig erfasst werden: `description` ist ein
freies Textfeld, `unit_price` ein freies Zahlenfeld
(`frontend/src/components/InvoiceFormModal.vue:174-182,241-243`). Es gibt
bereits ein passendes Artikel-/Preislisten-Konzept —
`backend/app/Models/PricingItem.php:12-58` (`category`, `title`, `price`,
`unit`, `description`) — das in den Admin-Einstellungen gepflegt wird
(`frontend/src/views/SettingsView.vue:477-584`,
`frontend/src/components/PricingItemForm.vue`), aber bei der
Rechnungserstellung aktuell nicht genutzt wird. Admins und Trainer, die
Rechnungen erstellen dürfen (`backend/app/Policies/InvoicePolicy.php:51-55`,
`isAdminOrTrainer()`), müssen Bezeichnung und Preis für wiederkehrende
Leistungen (z. B. "Gruppenstunde", "Einzelstunde") jedes Mal erneut
eintippen, obwohl die Werte bereits in der Preisliste gepflegt sind. Das
kostet Zeit und ist fehleranfällig (Tippfehler bei Preisen).

Der bestehende Lese-Zugriffsweg auf `PricingItem` ist entweder komplett
öffentlich und auth-frei (`GET /api/v1/pricing-items`,
`backend/routes/api.php:57`, `PricingItemController::publicIndex()`) oder
admin-only (`GET /api/v1/admin/pricing-items`,
`backend/routes/api.php:91`, hinter `can:admin`,
`PricingItemController::index()`). Für eine authentifizierte
Trainer-Maske wäre die Mitbenutzung der öffentlichen Route technisch
möglich, aber architektonisch unsauber (eine geschützte Maske würde einen
bewusst auth-freien Endpunkt verwenden). Der User hat entschieden
(siehe Triage, Abschnitt "User-Entscheidungen"), stattdessen eine neue,
auth-geschützte Nur-Lese-Route für Admin+Trainer einzuführen.

## What Changes

- **Neue auth-geschützte Nur-Lese-Route für Pricing-Items**
  (`GET /api/v1/pricing-items/options`), zugänglich für Admin und Trainer
  (dieselbe Rollenprüfung wie bei der Rechnungserstellung selbst,
  `isAdminOrTrainer()`-äquivalent via Laravel-Gate `trainer`, siehe
  `design.md`). Neue Controller-Methode
  `PricingItemController::options()`, liefert eine flache, nach
  `category`+`id` sortierte Liste aller Pricing-Items (analoges
  Antwortformat zu `index()`, siehe `design.md`). Artikel-**Pflege**
  bleibt unverändert admin-only (`can:admin`,
  `backend/routes/api.php:88-96`) — es wird keine bestehende
  Berechtigung verändert, nur eine zusätzliche Leseroute ergänzt.
- **Frontend: Artikel-Auswahl in `InvoiceFormModal.vue`** — pro
  Rechnungsposition ein zusätzliches Auswahlfeld (Select), das die neue
  Route über eine Erweiterung der bestehenden `usePricingItems`/
  `pricingItemsApi`-Infrastruktur lädt. Bei Auswahl eines Artikels werden
  `description` und `unit_price` der Position **einmalig vorbefüllt**
  (Erstbefüllung); beide Felder bleiben danach wie bisher frei editierbar
  (z. B. für Rabatte oder Korrekturen). Eine Position ohne Artikel-Auswahl
  bleibt weiterhin als reiner Freitext möglich — die Auswahl ist eine
  optionale Komfortfunktion, kein Pflichtfeld.
- **Keine dauerhafte Verknüpfung:** Es wird **nicht** gespeichert, welcher
  Artikel einer Rechnungsposition zugrunde lag. Entsprechend: **keine**
  neue Migration, **keine** Spalte/FK an `invoice_items`, **keine**
  Änderung an `StoreInvoiceRequest`, `InvoiceItem`-Model oder
  `InvoiceItemResource`. Die Auswahl wirkt ausschließlich clientseitig als
  einmalige Ausfüllhilfe vor dem Absenden des Formulars.

**Kein Breaking Change:** Es wird nur eine zusätzliche Route ergänzt,
keine bestehende Route/Antwortstruktur verändert.

## Capabilities

### New Capabilities
- `invoice-article-selection`: Komfort-Funktion bei der Rechnungserstellung,
  die es Admin und Trainer erlaubt, eine Rechnungsposition durch Auswahl
  eines bestehenden `PricingItem`-Artikels einmalig mit Bezeichnung und
  Preis vorzubefüllen, inklusive der dafür nötigen auth-geschützten
  Leseroute.

### Modified Capabilities
- keine (die bestehende Rechnungserstellung wird nur um ein optionales
  UI-Element erweitert, ihre Validierungs-/Persistenz-Logik ändert sich
  nicht)

## Impact

- **Scope:** Backend (PHP/Laravel, nur Routing + eine neue
  Controller-Methode, kein neues Model, keine Migration) + Frontend
  (Vue/TypeScript).
- **Betroffene Backend-Dateien (neu/geändert):**
  `backend/routes/api.php` (neue Route),
  `backend/app/Http/Controllers/Api/PricingItemController.php` (neue
  Methode `options()`).
- **Betroffene Frontend-Dateien (neu/geändert):**
  `frontend/src/components/InvoiceFormModal.vue`,
  `frontend/src/api/pricingItems.ts` (neue API-Funktion),
  `frontend/src/composables/usePricingItems.ts` (neue Lade-Funktion).
- **Sicherheitsrelevant:** gering — es wird eine zusätzliche Leseroute
  ergänzt, die dieselbe Rollenprüfung verwendet wie die bereits
  bestehende, analoge Route `GET /api/v1/trainers/options`
  (`backend/routes/api.php:203`, `can:trainer`-Gate, das laut
  `backend/app/Providers/AppServiceProvider.php:58-60` sowohl
  `isTrainer()` als auch `isAdmin()` zulässt). Keine Schreibrechte
  betroffen, keine Änderung an der Artikel-Pflege.
- **DB-Portabilität:** nicht betroffen — keine Migration, kein neues
  Model, keine raw SQL (siehe `design.md`, Abschnitt
  "DB-Portabilität").
