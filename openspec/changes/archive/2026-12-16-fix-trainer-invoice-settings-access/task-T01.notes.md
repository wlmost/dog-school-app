# Notizen T01: Schlanker Read-Endpoint für rechnungsrelevante Settings

## Was gebaut wurde

- **Route** (`backend/routes/api.php`): Neue Route
  `GET /api/v1/settings/invoice-relevant`, gated mit
  `Route::middleware('can:trainer')->get(...)`, registriert direkt vor dem
  bestehenden `can:admin`-Block für `/settings` — exakt nach dem Vorbild
  `GET /api/v1/trainers/options` (Zeile ~199-204). Da `/settings` keine
  `{id}`-Wildcard-Route hat, gab es keine reale Kollisionsgefahr; die
  Platzierung folgt trotzdem der bestehenden Konvention im Routing-File.

- **Controller** (`backend/app/Http/Controllers/SettingsController.php`):
  Neue Methode `invoiceRelevant(): JsonResponse`. Liest
  `Setting::getByGroup('company')` (bereits vorhandene, bis dahin ungenutzte
  Methode in `app/Models/Setting.php`, gecacht über `Cache::remember`) und
  mappt daraus explizit genau sechs Keys auf camelCase, jeweils mit
  Default-Fallback über `??`:
  - `companySmallBusiness` (bool, Cast via `(bool) (... ?? false)`)
  - `companyBankAccountHolder` (string|null)
  - `companyBankName` (string|null)
  - `companyBankIban` (string|null)
  - `companyBankBic` (string|null)
  - `companyPaymentTermWeeks` (int, Default `2`)

  Kein zusätzlicher `$this->authorize(...)`-Aufruf — analog zu
  `TrainerController::options()`, der sich ebenfalls allein auf die
  Route-Middleware verlässt. `index()`/`update()`/`determineTypeAndGroup()`
  unverändert gelassen.

- **Test** (`backend/tests/Feature/Api/SettingsInvoiceRelevantApiTest.php`,
  neu): 9 Pest-Tests, decken alle Akzeptanzkriterien aus `tasks.md` ab:
  200 für Admin/Trainer, 403 für Customer, 401 unauthentifiziert, exakte
  6-Key-Whitelist, Boolean-Cast für `companySmallBusiness` (nicht String),
  sinnvolle Defaults bei leerer `settings`-Tabelle (kein Seeding ausgeführt),
  sowie zwei Regressionstests, dass `GET /api/v1/settings` weiterhin für
  Admin funktioniert und für Trainer weiterhin 403 liefert.

- `App\Http\Controllers\Api\SettingsController` und
  `App\Policies\SettingPolicy` (toter Code, siehe `design.md`) wurden
  **nicht** angefasst — wie in der Task-Beschreibung gefordert.

## Design-Entscheidungen übernommen

- Option B (schlanker, rollenneutraler Read-Endpoint) statt Option A
  (`/settings` für Trainer öffnen) — vermeidet Exposition von
  E-Mail-Vorlagen/Logo-Settings gegenüber der Trainer-Rolle.
- Flaches camelCase-JSON (`{"data": {...}}`) statt Nachbau des
  geschachtelten `Setting[]`-pro-Gruppe-Formats von `index()`.

## Offene Punkte

- Keine. Alle Akzeptanzkriterien erfüllt, siehe QA-Ergebnis unten.
- Hinweis für Folge-Change (bereits in `design.md`/`proposal.md`
  dokumentiert, hier nicht erneut bearbeitet): toter Code
  `Api\SettingsController` / `SettingPolicy` bleibt bestehen.

## QA-Ergebnis

Ausgeführt in Docker (`docker compose exec php composer qa`):

```
composer lint         → PASS (Pint, 346 files, keine Änderungen nötig)
composer stan         → [OK] No errors (Larastan, 220/220)
composer compat-check → keine Verstöße (phpcs gegen PHP 8.2-Baseline, PHP 8.4-
                         Features vermieden: strict_types, typisierte
                         Signaturen, keine Property Hooks/match-Constants etc.)
composer test (Pest)  → 981 passed, 3 skipped (3065 assertions)
```

Die 3 übersprungenen Tests (`InvoiceDunningRecorderConcurrencyTest`,
`InvoicePaymentRecorderConcurrencyTest`) sind vorbestehend und benötigen laut
eigener Meldung eine echte MVCC-Datenbank (Postgres/MySQL) statt SQLite —
nicht durch diese Task verursacht, keine Regression.

Neuer Test `SettingsInvoiceRelevantApiTest` (9 Tests) läuft vollständig grün.
Bestehende Settings-Tests (`SettingsValidationTest`,
`SettingsBankDetailsApiTest`) unverändert grün.

Die DB-Portabilitäts-Vorgabe aus `CLAUDE.md` Abschnitt 4.2 ist eingehalten:
keine Migration, kein raw SQL, ausschließlich Eloquent
(`Setting::getByGroup()`, bereits vorhanden, DB-agnostisch).
