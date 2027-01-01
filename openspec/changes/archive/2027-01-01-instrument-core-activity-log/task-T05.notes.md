# Notes zu T05 — Instrumentierungs-Tests für User inkl. Rollenänderung + Redaktions-Nachweis

## Umgesetzt

- `backend/tests/Feature/Domain/ActivityLog/UserActivityLogTest.php`
  (neu) — sieben Testfälle für `App\Models\User`:
  1. `create`/`update`/`delete` analog zum in T02-T04 etablierten
     Muster: Filterung über `where('subject_type', User::class)
     ->where('subject_id', $user->id)` statt `assertDatabaseCount`,
     weil `User`-Factories transitiv von vielen anderen Tests/Factories
     erzeugt werden (explizit im Task-Auftrag als Risiko genannt).
  2. `restore()`/`forceDelete()` nach Soft-Delete — `User` ist laut
     `design.md` (zusammen mit `Dog` aus T02) eines von genau zwei
     `SoftDeletes`-Models der 11 in diesem Change instrumentierten
     Models (verifiziert: `backend/app/Models/User.php:11`
     `use Illuminate\Database\Eloquent\SoftDeletes;`).
  3. Sicherheitsrelevanter Testfall: Rollenänderung `customer` →
     `trainer` über `$user->update(['role' =>
     User::factory()->trainer()->make()->role])` (Factory-State-Read
     ohne Persistierung, liefert den String `'trainer'` — kein
     Magic-String-Literal im Testcode, aber auch kein
     `Magic-String-Workaround` wie in T01/T02 ausgeschlossen, da die
     Task-Beschreibung diese Variante explizit als Beispiel nennt).
     Assertion: `changes` enthält `role => 'trainer'` im Klartext.
  4. Redaktions-Nachweis: `$user->update(['password' =>
     'ein-neues-sicheres-passwort'])` — Assertion: `changes['password']
     === '[REDACTED]'`, nicht der gehashte Wert. Bestätigt die in
     `design.md` Zeile 79-88 dokumentierte "Verteidigung in der Tiefe"
     (Rohwert ist durch den `'hashed'`-Cast bereits der Bcrypt-Hash,
     wird aber trotzdem zusätzlich redigiert).

## Verifikation gegen tatsächlichen Code

- `backend/app/Models/User.php:49-63` (`$fillable`): `first_name`,
  `last_name`, `role`, `password` als Test-Felder gewählt.
- `backend/app/Models/User.php:80-87` (`casts()`): `'password' =>
  'hashed'` bestätigt den Verteidigung-in-der-Tiefe-Kontext aus
  `design.md`.
- `backend/database/factories/UserFactory.php:54-79`: Factory-States
  `admin()`, `trainer()`, `customer()` bereits vorhanden — keine neue
  Factory-State-Ergänzung nötig. `customer()` für die Basis-User in
  allen Testfällen verwendet (deterministische Rolle statt des
  `fake()->randomElement(...)`-Defaults in `definition()`), `trainer()`
  für den Rollenänderungs-Testfall.
- `backend/config/activitylog.php:59`: `redacted_attributes` enthält
  `password`, `remember_token`, `bank_iban`, `bank_bic` — `role` ist
  **nicht** gelistet, der Rollenänderungs-Testfall belegt genau das
  (laut `design.md` Zeile 84-88 bewusst so gewollt: "Rollenänderungen!"
  im Rollout-Plan, Tier 2).
- Kein Magic-String-Rollen-Workaround (`User::factory()->create(['role'
  => 'admin'])`) verwendet — `TESTING.md` Abschnitt 3.1 eingehalten.

## Pre-Flight-Checks (Docker, CLAUDE.md Abschnitt 7.1)

```
docker compose exec -T php vendor/bin/pest --group=user --no-coverage
docker compose exec -T php composer qa
```

Gezielter Lauf: 7/7 Tests grün (18 Assertions).

Gesamt-`composer qa`: `pint --test` grün, `phpstan analyse` ohne
Fehler, `compat-check` (PHPCompatibility, testVersion 8.2) grün,
`pest` 1102 passed / 3 skipped (3454 Assertions). Die 3 Skips sind
bestehende, bekannte SQLite-MVCC-Limitierungen aus
`Tests\Concurrency\...` (`InvoiceDunningRecorderConcurrencyTest`,
`InvoicePaymentRecorderConcurrencyTest`), unverändert durch diese Task.

## Anpassungen an Bestandscode

Keine. Reine Test-Ergänzung, kein Produktivcode geändert (T01 hat die
Config bereits vollständig ergänzt).

## Annahmen

- Für den Rollenänderungs-Testfall wurde die im Task-Text explizit
  genannte Variante `User::factory()->trainer()->make()->role`
  verwendet statt eines direkten String-Literals `'trainer'`, um
  näher an der Factory-State-Konvention aus `TESTING.md` 3.1 zu
  bleiben, obwohl der Task-Text ein direktes, explizites Update
  ausdrücklich ebenfalls erlaubt hätte.
