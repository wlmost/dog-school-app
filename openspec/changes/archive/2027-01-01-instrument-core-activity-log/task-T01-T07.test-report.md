# Test-Report: T01–T07 (instrument-core-activity-log)

**Status:** alle-gruen

## Hinzugefügte / geänderte Tests

Alle 11 neuen Feature-Test-Dateien unter `backend/tests/Feature/Domain/ActivityLog/`
(aus T02–T06) sowie die drei angepassten Bestandsdateien
(`ActivityLogObserverTest.php`, `AuthActivityLogTest.php`,
`AuthorizationActivityLogTest.php`) wurden gelesen und kritisch geprüft — nicht
blind als "implementiert, also korrekt" übernommen. Ergebnis: inhaltlich
solide, TESTING.md-konform (`it()`, Factory-States, Groups, Assertion-Stil
korrekt nach Domäne getrennt). Eine echte Lücke gefunden und geschlossen:

- `backend/tests/Feature/Domain/ActivityLog/BookingActivityLogTest.php`: 1
  neuer Case — `update()` mit zwei gleichzeitig geänderten Spalten
  (`status` + `cancellation_reason`), verifiziert, dass **beide** im
  `changes`-Feld erscheinen und eine dritte, unberührte Spalte (`notes`)
  abwesend bleibt.
- `backend/tests/Feature/Domain/ActivityLog/InvoiceDunningActivityLogTest.php`:
  1 neuer Case — analog, `level` + `fee_amount` gleichzeitig geändert,
  `fee_invoice_id` bleibt unberührt und abwesend.

**Begründung der Lücke:** Alle 11 bestehenden `update`-Testfälle (T02–T06)
ändern jeweils nur **ein** Feld pro `update()`-Aufruf und prüfen, dass genau
dieses eine Feld im `changes`-Array auftaucht und ein zweites, unverändertes
Feld fehlt. Das beweist, dass `ActivityLogRecorder`/`getChanges()`-Semantik
*keine* unveränderten Spalten mitschleppt — es beweist aber **nicht**, dass
bei einer Änderung **mehrerer** Spalten in einem einzigen `update()`-Aufruf
auch tatsächlich **alle** geänderten Spalten im Diff landen (z. B. ein Bug,
der nur das zuletzt gesetzte Attribut erfasst, wäre mit der bisherigen
Testsuite unentdeckt geblieben). Die beiden neuen Tests schließen genau diese
Lücke; das Verhalten ist in beiden Fällen korrekt (siehe Ausführungs-Ergebnis).
Da der Mechanismus (`Model::getChanges()` → `ActivityLogRecorder::redact()`)
modellübergreifend identisch ist, reichen zwei Belegfälle in unterschiedlichen
Domänen (Booking, InvoiceDunning) als Regressionsschutz aus; eine
Vervielfachung auf alle 11 Models wäre redundant.

Keine bestehende Testdatei wurde entfernt, deaktiviert oder als `skip`/`xit`
markiert. Kein Produktivcode wurde verändert.

## Kritische Prüfung der angepassten Bestandstests

- `ActivityLogObserverTest.php`: Negativfall-Test ("nicht beobachtetes Model
  erzeugt keinen Eintrag") wurde korrekt von `Course` (jetzt beobachtet) auf
  `Announcement` (weiterhin unbeobachtet) umgestellt — der Test bleibt damit
  aussagekräftig statt stillschweigend auf ein jetzt-beobachtetes Model zu
  zeigen, was ihn hätte rot werden lassen oder (schlimmer) fälschlich hätte
  grün bleiben lassen, wenn `Course` zufällig trotzdem keinen Eintrag erzeugt
  hätte. Der `observed_models`-Inhaltstest wurde von "ist leer" auf "enthält
  genau die 11 Klassennamen in dieser Reihenfolge" verschärft — keine
  Abschwächung.
- `AuthActivityLogTest.php` / `AuthorizationActivityLogTest.php`: Die
  ursprünglichen `assertDatabaseCount('activity_logs', 1)`-Assertions wurden
  durch `->where('action', ...)->count()`-Filter ersetzt, **nicht** durch
  schwächere Toleranz-Checks (z. B. `>=1`). Grund: `User::factory()->create()`
  (in Setup-Code dieser Tests) erzeugt seit diesem Change selbst einen
  `created`-Eintrag, weil `User` jetzt beobachtet wird — die absolute
  Account-Zahl in `activity_logs` ändert sich also legitim. Die Filterung auf
  den konkreten `action`-Wert ist exakt so scharf wie vorher (weiterhin "genau
  1"), nur robust gegenüber der neuen, gewollten Nebenwirkung. Keine
  Verwässerung der Sicherheits-Aussage (Passwort-Redaktion bei Login-Events
  bleibt unverändert scharf geprüft, siehe bestehende Tests in derselben
  Datei, nicht Teil dieses Diffs).

Fazit: keine der drei angepassten Bestandsdateien wurde durch diesen Change
stillschweigend laxer gemacht.

## Akzeptanzkriterien-Abdeckung

### T01 — Config-Erweiterung

- [x] `config('activitylog.observed_models')` enthält genau die 11 genannten
  Klassennamen — `ActivityLogObserverTest.php::it listet in observed_models
  genau die 11 models aus instrument-core-activity-log` + Quelle
  `backend/config/activitylog.php:32-43` (verifiziert: exakt 11 Einträge,
  alphabetisch, keine weiteren).
- [x] `redacted_attributes` enthält `password`, `remember_token`,
  `bank_iban`, `bank_bic` — `backend/config/activitylog.php:59`, nachgewiesen
  über `CustomerActivityLogTest.php::it redigiert bank_iban und bank_bic …`
  und `UserActivityLogTest.php::it redigiert eine passwort-änderung …`.
- [x] `composer qa` läuft fehlerfrei — siehe Ausführungs-Ergebnis.

### T02 — Customer, Dog, Course, CourseRun, Booking

- [x] Für alle 5 Models: `create`/`update`/`delete` erzeugen je genau einen
  korrekten Eintrag — `CustomerActivityLogTest.php`, `DogActivityLogTest.php`,
  `CourseActivityLogTest.php`, `CourseRunActivityLogTest.php`,
  `BookingActivityLogTest.php` (je 3 Basis-Cases).
- [x] `Dog`: `restore`/`forceDelete` zusätzlich abgedeckt —
  `DogActivityLogTest.php::it erzeugt genau einen … restored …` /
  `::it erzeugt genau einen … force_deleted …`.
- [x] Kein Test nutzt Magic-String-Rollen — `grep -rn "role.*=>.*'trainer'\|'customer'\|'admin'" backend/tests/Feature/Domain/ActivityLog/` findet keinen Treffer
  außer über `User::factory()->trainer()`/`->customer()`-States.
- [x] **Ergänzt:** gleichzeitige Mehrfach-Feldänderung vollständig erfasst —
  `BookingActivityLogTest.php::it erfasst im changes-feld alle gleichzeitig
  geänderten spalten …`.
- [x] `composer qa` läuft fehlerfrei.

### T03 — Invoice, InvoiceItem

- [x] `Invoice`: `create`/`update`/`delete` — `InvoiceActivityLogTest.php`.
- [x] `InvoiceItem`: `create`/`update`/`delete` sowie isolierte
  `unit_price`-Änderung ohne `Invoice`-Header-Eintrag —
  `InvoiceItemActivityLogTest.php::it erzeugt einen eigenen activity-log-eintrag für das invoice-item wenn dessen unit_price isoliert vom invoice-header geändert wird`
  (verifiziert explizit `toHaveCount(0)` für den `Invoice`-Eintrag + dass
  `invoice->updated_at` unverändert bleibt — starker Beleg gegen D2-Risiko).
- [x] `composer qa` läuft fehlerfrei.

### T04 — Payment, InvoiceDunning, Vaccination

- [x] Für alle 3 Models: `create`/`update`/`delete` —
  `PaymentActivityLogTest.php`, `InvoiceDunningActivityLogTest.php`,
  `VaccinationActivityLogTest.php`.
- [x] `Payment.transaction_id` erscheint unredigiert im Klartext —
  `PaymentActivityLogTest.php::it protokolliert die transaction_id eines
  payments unredigiert im klartext`.
- [x] **Ergänzt:** gleichzeitige Mehrfach-Feldänderung vollständig erfasst —
  `InvoiceDunningActivityLogTest.php::it erfasst im changes-feld alle
  gleichzeitig geänderten spalten …`.
- [x] `composer qa` läuft fehlerfrei.

### T05 — User

- [x] `create`/`update`/`delete`/`restore`/`forceDelete` —
  `UserActivityLogTest.php` (5 Cases).
- [x] Rollenänderung `customer` → `trainer` unredigiert sichtbar —
  `UserActivityLogTest.php::it protokolliert eine rollenänderung von customer
  zu trainer unredigiert im changes-feld` (Factory-State-basiert, kein
  Magic-String).
- [x] Passwort-Änderung redigiert (`'[REDACTED]'`) —
  `UserActivityLogTest.php::it redigiert eine passwort-änderung im
  changes-feld statt den gehashten wert zu speichern`.
- [x] `composer qa` läuft fehlerfrei.

### T06 — Customer-Redaktion

- [x] `bank_iban`/`bank_bic` redigiert, `bank_account_holder` unredigiert —
  `CustomerActivityLogTest.php::it redigiert bank_iban und bank_bic im
  changes-feld während bank_account_holder unredigiert bleibt`.
- [x] `composer qa` läuft fehlerfrei.

### T07 — Abschluss-QA

- [x] `composer qa` grün — siehe Ausführungs-Ergebnis (inkl. der beiden
  Ergänzungen dieses Reports).
- [x] DB-Portabilität: wie in `task-T07.notes.md` dokumentiert, lokal nur
  gegen SQLite (Pest-Default) verifizierbar, `docker-compose.mysql.yml` fehlt
  weiterhin im Repo (bekannte offene Triage
  `20261215-1000-missing-local-mysql-compose.md`). Keine neue Migration in
  diesem Change — Risiko dadurch strukturell gering.
- [x] Keine bestehenden Tests gebrochen — `AuthenticationTest.php`,
  `AuthorizationTest.php` sowie alle Invoice-/Payment-Feature-Tests liefen im
  vollständigen `composer qa`-Lauf mit, alle grün (siehe unten).

## Zusätzliche Prüfungen (über `tasks.md` hinaus, vom Tester-Agent selbst initiiert)

1. **Negativfall weiterhin abgedeckt:** `ActivityLogObserverTest.php::it
   erzeugt keinen activity-log-eintrag wenn ein nicht beobachtetes model
   angelegt wird` nutzt jetzt `Announcement` statt `Course` (korrekt an die
   jetzt 11 statt 0 beobachteten Models angepasst) — verifiziert, dass
   `Announcement` tatsächlich nicht in `config('activitylog.observed_models')`
   steht (`backend/config/activitylog.php:32-43` enthält keinen
   `Announcement`-Eintrag).
2. **Mehrfach-Feld-Diff-Vollständigkeit:** siehe oben — war die einzige reale
   Lücke, jetzt geschlossen mit 2 Testfällen in unterschiedlichen Domänen.
3. **Bestandstest-Laxheit:** siehe Abschnitt "Kritische Prüfung der
   angepassten Bestandstests" oben — keine gefunden.

## Ausführungs-Ergebnis

### Gezielter Lauf — nur die beiden neuen Mehrfach-Feld-Tests

```
PASS  Tests\Feature\Domain\ActivityLog\BookingActivityLogTest
 ✓ it erfasst im changes-feld alle gleichzeitig geänderten spalten wen…  0.30s
PASS  Tests\Feature\Domain\ActivityLog\InvoiceDunningActivityLogTest
 ✓ it erfasst im changes-feld alle gleichzeitig geänderten spalten wen…  0.03s

Tests:    2 passed (11 assertions)
```

(Zwischenschritt: der erste Lauf des Booking-Tests schlug mit einer
`NOT NULL constraint failed: bookings.attended`-`QueryException` fehl, weil
`attended` in der Factory-Vorbedingung versehentlich `null` statt `false`
gesetzt war — sofort korrigiert, siehe Diff. Kein Produktivcode-Problem,
reiner Testfall-Fix.)

### Vollständiger `composer qa`-Lauf (final, inkl. der beiden Ergänzungen)

```
Pint (lint):        [OK] No errors
PHPStan (stan):     390 files, PASS
compat-check:       [OK] No errors (exit code 0, kein Output bei leerem Befund)
Pest (test):        3 skipped, 1105 passed (3472 assertions)
Duration: 44.77s
```

Die 3 "skipped" sind dieselben vorbestehenden, nicht mit diesem Change
zusammenhängenden Concurrency-`WARN`-Skips
(`InvoiceDunningRecorderConcurrencyTest`, `InvoicePaymentRecorderConcurrencyTest`)
wie im Vorgänger-Change — dokumentiertes SQLite-Limit, kein Fehler dieses
Changes.

Vorher (vor den beiden Ergänzungen): 1103 passed. Differenz: +2 (genau die
beiden neuen Testfälle), keine anderen Verschiebungen.

Alle 11 `*ActivityLogTest`-Klassen unter `tests/Feature/Domain/ActivityLog/`
sowie `ActivityLogObserverTest`, `AuthActivityLogTest`,
`AuthorizationActivityLogTest`, `AuthenticationTest`, `AuthorizationTest`
erscheinen im Lauf als `PASS`.

## Fehler

Keine. Alle Tests (bestehend + ergänzt) grün, `composer qa` vollständig grün.
