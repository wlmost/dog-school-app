# Task T03 — Instrumentierungs-Tests: Announcement, PricingItem, CreditPackage, CustomerCredit

## Umgesetzt

Vier neue Feature-Test-Dateien unter `backend/tests/Feature/Domain/ActivityLog/`:

- `AnnouncementActivityLogTest.php`
- `PricingItemActivityLogTest.php`
- `CreditPackageActivityLogTest.php`
- `CustomerCreditActivityLogTest.php`

Jede Datei folgt exakt dem in `instrument-core-activity-log` etablierten
Muster aus `backend/tests/Feature/Domain/ActivityLog/CustomerActivityLogTest.php`:

- `uses(RefreshDatabase::class)` + `uses()->group('domain', '<feature>')`
  (zweite Group je Model in Kebab-Case-Singular: `announcement`,
  `pricing-item`, `credit-package`, `customer-credit`).
- Je drei Tests pro Model (`create`/`update`/`delete`), kein
  `restore`/`forceDelete`-Fall, da keines der vier Models `SoftDeletes`
  nutzt (siehe `design.md`, Context).
- Assertions filtern konsequent nach `subject_type` + `subject_id`
  (zusätzlich `action` beim Update-/Delete-Fall) statt einem pauschalen
  Gesamt-Count über `activity_logs`, weil die Factories (insbesondere
  `CustomerCreditFactory`, die implizit `Customer::factory()` und
  `CreditPackage::factory()` aufruft) transitiv weitere beobachtete
  Models anlegen und damit zusätzliche, fachlich korrekte Log-Einträge
  für andere Subjects erzeugen — ein globaler Count wäre brüchig.
- Update-Test prüft je Model zusätzlich, dass `changes` nur das
  tatsächlich geänderte Feld enthält (`not->toHaveKey(...)` für ein
  unverändertes Feld), analog zum Vorbild.
- Kein Redaktionstest nötig — keines der vier Models hat laut
  `design.md` ein Attribut, das unter `redacted_attributes`
  (`password`, `remember_token`, `bank_iban`, `bank_bic`) fällt.

## Entscheidungen / Annahmen

- **`CustomerCredit::factory()->active()`** explizit statt nur
  `create()` verwendet: Der Factory-Default erzeugt zwar bereits
  `status => 'active'`, aber `TESTING.md` 3.1 verlangt Factory-States
  statt impliziten Default-Annahmen über Magic-String-Werte — der
  vorhandene `active()`-State macht die Testabsicht explizit.
- **Geänderte Test-Felder bewusst neutral gewählt**, um keine
  Kollision mit der Modell-Logik auszulösen: `Announcement.title`
  (statt `display_days`, das über den `booted()`-Hook `expires_at`
  neu berechnet und damit einen zweiten, unerwarteten Diff im
  `changes`-Feld erzeugt hätte), `PricingItem.price`,
  `CreditPackage.name`, `CustomerCredit.remaining_credits`.
- Keine neuen Factory-States ergänzt — alle benötigten States
  (`CustomerCredit::active()`) existierten bereits.

## Abweichungen vom Vorbild

Keine. Struktur, Benennung und Assertion-Stil sind 1:1 analog zu
`CustomerActivityLogTest.php` übernommen (Laravel-Style für
HTTP-/DB-Zustand, Pest-`expect()` für Collections/Werte gemäß
`TESTING.md` Abschnitt 5).

## QA-Lauf

`docker compose exec -T php composer qa` (lint/Pint, stan/PHPStan,
compat-check/PHPCS, Pest) — vollständig grün:

- Pint: `PASS` (395 files)
- PHPStan: `[OK] No errors` (241 Dateien)
- PHPCS compat-check: keine Ausgabe = keine Verstöße
- Pest: `3 skipped, 1117 passed (3504 assertions)` — die 3 `skipped`
  sind die bereits bekannten, von dieser Task unabhängigen
  MVCC-Concurrency-Tests (`WARN`, siehe deren eigene Notes), die unter
  SQLite bewusst übersprungen werden. Keine bestehenden Tests
  gebrochen.

## Akzeptanzkriterien

- [x] Für jedes der 4 Models: `create`/`update`/`delete` abgedeckt.
- [x] `composer qa` läuft fehlerfrei.
