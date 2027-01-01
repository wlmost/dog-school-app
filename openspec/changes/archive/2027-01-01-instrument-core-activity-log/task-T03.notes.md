# Notes zu T03 — Instrumentierungs-Tests für Invoice, InvoiceItem

## Umgesetzt

- `backend/tests/Feature/Domain/ActivityLog/InvoiceActivityLogTest.php` (neu)
  — `create`/`update`/`delete` für `Invoice`, analog zum in T02 etablierten
  Muster (`CustomerActivityLogTest.php`/`BookingActivityLogTest.php`):
  Filterung über `where('subject_type', ...)->where('subject_id', ...)`
  statt `assertDatabaseCount('activity_logs', ...)`, weil
  `Invoice::factory()->create()` transitiv einen `Customer` erzeugt (siehe
  `InvoiceFactory::definition()`, `customer_id => Customer::factory()`),
  der selbst ebenfalls beobachtet wird (`config('activitylog.observed_models')`)
  und einen eigenen `created`-Eintrag erzeugt. Ein pauschaler Gesamt-Count
  auf `activity_logs` wäre also falsch-negativ anfällig.
- `backend/tests/Feature/Domain/ActivityLog/InvoiceItemActivityLogTest.php`
  (neu) — `create`/`update`/`delete` für `InvoiceItem` nach demselben
  Muster, zusätzlich ein vierter Testfall
  ("erzeugt einen eigenen activity-log-eintrag für das invoice-item wenn
  dessen unit_price isoliert vom invoice-header geändert wird"), der
  `design.md` Entscheidung D2 belegt:
  1. `Invoice::factory()->create()` + `InvoiceItem::factory()->create([...])`
     separat (Variante 2 aus `TESTING.md` 3.2, da beide Records als
     Variablen für Folge-Assertions gebraucht werden).
  2. Nur `$invoiceItem->update(['unit_price' => 25.00])` — kein Zugriff
     auf `$invoice` im Update selbst.
  3. Assertion: genau ein `ActivityLog`-Eintrag mit
     `subject_type = InvoiceItem::class`, `changes['unit_price'] == 25.0`.
  4. Negativ-Assertion: kein `updated`-Eintrag mit
     `subject_type = Invoice::class` für diese Invoice-ID, und
     `$invoice->refresh()->updated_at` ist unverändert — Nachweis, dass
     der `Invoice`-Header durch die reine Positionsänderung tatsächlich
     nicht berührt wird (kein impliziter Touch über die `items()`-Relation).

## Keine Restore/ForceDelete-Fälle

`Invoice` und `InvoiceItem` nutzen kein `SoftDeletes` (verifiziert:
`grep -n "use SoftDeletes" backend/app/Models/Invoice.php
backend/app/Models/InvoiceItem.php` → kein Treffer; laut `design.md` des
Changes sind nur `Dog` und `User` die beiden `SoftDeletes`-Models). Daher
wie in der Task-Beschreibung gefordert nur `create`/`update`/`delete`,
kein `restore`/`forceDelete`.

## Verifikation gegen tatsächlichen Code

- `backend/app/Models/Invoice.php:57-68` (`$fillable`): `status`,
  `notes` als Test-Felder gewählt, da unkritisch für andere Tests/Constraints
  und bereits von `InvoiceFactory::definition()` gesetzt.
- `backend/app/Models/InvoiceItem.php:37-44` (`$fillable`): `description`,
  `quantity`, `unit_price` als Test-Felder.
- `backend/database/factories/InvoiceFactory.php`,
  `backend/database/factories/InvoiceItemFactory.php`: keine neuen
  Factory-States nötig, Standard-`definition()` reicht für alle Testfälle.
- Keine Magic-String-Rollen verwendet (keine `User`-Erzeugung in diesen
  Tests nötig).

## Pre-Flight-Checks (Docker, CLAUDE.md Abschnitt 7.1)

```
docker compose exec php composer qa
```

Ergebnis: `pint --test` (386 Dateien) grün, `phpstan analyse` "No errors"
(240/240), `compat-check` (PHPCompatibility, testVersion 8.2) grün,
`pest` 1085 passed / 3 skipped (die 3 Skips sind bestehende, bekannte
SQLite-MVCC-Limitierungen aus `Tests\Concurrency\...`, siehe
`task-T02.notes.md` des Vorgänger-Changes — unverändert durch diese Task).

Zusätzlich gezielt:
```
docker compose exec php vendor/bin/pest --filter=ActivityLog --no-coverage \
  tests/Feature/Domain/ActivityLog/InvoiceActivityLogTest.php \
  tests/Feature/Domain/ActivityLog/InvoiceItemActivityLogTest.php
```
→ 7 passed (21 assertions).

## Anpassungen an Bestandscode

Keine. Reine Test-Ergänzung, kein Produktivcode geändert (T01 hat die
Config bereits vollständig ergänzt).

## Annahmen

- Für die Negativ-Assertion zum Invoice-Header wurde zusätzlich
  `updated_at` auf Unverändertheit geprüft (über das in `TESTING.md` 5.3
  vorgesehene `expect()`), um auszuschließen, dass Eloquent über die
  `items()`-Relation implizit einen `touch()` auf `Invoice` auslöst, der
  zwar keinen `ActivityLog`-Eintrag erzeugen würde (da keine
  `$fillable`-Attribute sich ändern und `ActivityLogObserver` auf
  `getChanges()` basiert), aber als zusätzlicher Beleg für "Header
  unberührt" dient.
