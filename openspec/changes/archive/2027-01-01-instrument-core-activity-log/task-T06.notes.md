# T06 — Redaktions-Nachweis für Customer (`bank_iban`/`bank_bic`)

## Umsetzung

Erweitert: `backend/tests/Feature/Domain/ActivityLog/CustomerActivityLogTest.php`
(neu angelegt in T02, hier um einen Testfall ergänzt — keine neue Datei,
kein neuer Produktivcode).

Neuer Testfall `it('redigiert bank_iban und bank_bic im changes-feld
während bank_account_holder unredigiert bleibt', ...)`:

1. `Customer::factory()->create(...)` legt einen Customer mit
   `bank_account_holder`/`bank_iban`/`bank_bic` = `null` an (Factory-
   Definition (`database/factories/CustomerFactory.php`) setzt diese
   drei Felder standardmäßig nicht, daher explizit `null` übergeben,
   um einen klar definierten Ausgangszustand für die nachfolgende
   `update()`-Änderung zu haben).
2. `$customer->update([...])` setzt alle drei Felder auf konkrete
   Werte (IBAN/BIC sind öffentlich bekannte Test-Beispielwerte, keine
   echten Kontodaten).
3. Es wird geprüft, dass genau ein `ActivityLog`-Eintrag mit
   `action = updated` für diesen Customer entsteht und dass im
   `changes`-Feld:
   - `bank_iban` === `'[REDACTED]'`
   - `bank_bic` === `'[REDACTED]'`
   - `bank_account_holder` === `'Anna Muster'` (Klartext, unredigiert)

Damit ist sowohl die Redaktion (Entscheidung D1 aus `design.md`) als
auch die bewusste Nicht-Redaktion von `bank_account_holder` durch
einen Test abgesichert (Regressionsschutz gegen versehentliche
Über-Redaktion in beide Richtungen).

## Keine Änderungen an Bestandscode nötig

`config/activitylog.php` (`redacted_attributes` inkl. `bank_iban`/
`bank_bic`) wurde bereits in T01 committed. Der Redaktions-Mechanismus
selbst (`App\Services\ActivityLogRecorder::redact()`) war bereits
vorhanden und funktioniert rein namensbasiert — keine Code-Änderung in
diesem Task.

## QA

`docker compose exec php composer qa` (lint/Pint, stan/Larastan,
compat-check/PHPCS gegen PHP 8.2-Baseline, Pest) lief vollständig grün:

```
Tests:    3 skipped, 1103 passed (3461 assertions)
Duration: 45.44s
```

Die 3 "skipped" sind bereits bekannte, unveränderte Concurrency-Tests,
die eine echte MVCC-Datenbank brauchen (siehe deren eigene
`task-T02.notes.md`-Referenz in den Skip-Meldungen) — nicht durch
diesen Task verursacht.

Der neue Testfall erscheint im Pest-Output als:
```
✓ it redigiert bank_iban und bank_bic im changes-feld während bank_ac… 0.02s
```

## Annahmen

- IBAN/BIC-Testwerte (`DE89370400440532013000` / `COBADEFFXXX`) sind
  öffentlich bekannte, nicht-reale Beispielwerte aus gängigen
  SEPA-Dokumentationen — unkritisch für Testdaten.
- Kein Factory-State für "Customer mit Bankdaten" angelegt, da es sich
  um einen einmaligen, sehr spezifischen Testfall handelt (YAGNI) —
  explizite `create()`/`update()`-Arrays sind hier klarer als ein
  zusätzlicher State, der nur von einem Test genutzt würde.
