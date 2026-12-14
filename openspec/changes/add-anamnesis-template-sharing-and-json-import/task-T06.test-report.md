# Test-Report: T06

**Status:** alle-gruen

## Entscheidung: bestehende Datei erweitert statt neue Datei

Geprüft, ob `backend/tests/Feature/Domain/AnamnesisTemplateShareTest.php`
(aus T01) für die T06-Akzeptanzkriterien passt. Die Datei testet bislang
ausschließlich die DB-Struktur über `DB::table(...)` (Schema-Spalten,
Unique-Constraint, Cascade-Deletes) — kein Model-/Relation-Test.

Entschieden, dieselbe Datei um Model-Level-Tests für
`AnamnesisTemplate::sharedWithTrainers()` zu erweitern, statt eine neue
Datei anzulegen:

- Gleicher Domain-Aspekt (Freigabe-Pivot `anamnesis_template_shares`),
  `TESTING.md` Abschnitt 8 verlangt "Eine Klasse/Domain-Aspekt = eine
  Test-Datei".
- Gleiche Groups passend (`domain`, `anamnesis`) — die Relation greift auf
  echte DB-Zeilen zu (`RefreshDatabase`), also `domain` statt `unit`
  gemäß `TESTING.md` Abschnitt 7.1 ("Reine Geschäftslogik mit
  DB-Zugriff" → `domain`; `unit` ist nur für Tests **ohne** DB-Zugriff).
  Das Akzeptanzkriterium in `tasks.md` nennt zwar "(Unit-Test)" im
  Klammerzusatz, das steht aber im Widerspruch zur verbindlichen
  Konvention in `TESTING.md` — die Relation lässt sich nicht ohne
  Datenbank sinnvoll testen (Pivot-Join). Diese Annahme ist hiermit
  dokumentiert.
- Gleiches `beforeEach`-Fixture (`$this->template`, `$this->trainer`)
  bereits vorhanden und direkt wiederverwendbar.
- Datei liegt mit jetzt 11 Tests deutlich unter der 300-Zeilen-Grenze aus
  `TESTING.md` Abschnitt 8 (aktuell 170 Zeilen).

## Hinzugefügte / geänderte Tests
- `backend/tests/Feature/Domain/AnamnesisTemplateShareTest.php`: 5 neue
  Cases ergänzt (bestehende 6 Tests unverändert gelassen):
  - `it liefert die ueber sharedwithtrainers freigegebenen user-instanzen`
  - `it fuegt einen trainer per attach zur freigabe hinzu`
  - `it entfernt einen trainer per detach aus der freigabe`
  - `it ersetzt die komplette freigabe-menge per sync`
  - `it setzt created_at und updated_at auf dem pivot-eintrag durch withtimestamps`

## Akzeptanzkriterien-Abdeckung
- [x] `$template->sharedWithTrainers` liefert die freigegebenen
      `User`-Instanzen (Rolle `trainer`) — getestet in
      `AnamnesisTemplateShareTest.php::it liefert die ueber
      sharedwithtrainers freigegebenen user-instanzen` (prüft
      `toBeInstanceOf(User::class)` und die korrekte ID; das Fixture
      `$this->trainer` wird via `User::factory()->trainer()->create()`
      erzeugt, Rolle also garantiert `trainer`).
- [x] `$template->sharedWithTrainers()->sync([...])`/`attach()`/
      `detach()` funktionieren wie erwartet — getestet in:
      - `it fuegt einen trainer per attach zur freigabe hinzu`
      - `it entfernt einen trainer per detach aus der freigabe`
      - `it ersetzt die komplette freigabe-menge per sync` (prüft, dass
        `sync()` den alten Eintrag entfernt und beide neuen Einträge
        anlegt — also tatsächlich ersetzt, nicht nur ergänzt)
      - zusätzlich (nicht explizit gefordert, aber Teil der Relation-
        Definition `->withTimestamps()`):
        `it setzt created_at und updated_at auf dem pivot-eintrag durch
        withtimestamps` als Regressionsschutz gegen versehentliches
        Entfernen von `->withTimestamps()`.

## Ausführungs-Ergebnis

Fokussierter Lauf (`docker compose exec php vendor/bin/pest tests/Feature/Domain/AnamnesisTemplateShareTest.php`):

```
PASS  Tests\Feature\Domain\AnamnesisTemplateShareTest
  ✓ it legt die tabelle anamnesis_template_shares mit den erwarteten sp… 0.28s
  ✓ it speichert eine freigabe fuer eine vorlage und einen trainer       0.02s
  ✓ it weist eine doppelte freigabe fuer dieselbe vorlage und denselben… 0.02s
  ✓ it erlaubt dieselbe vorlage fuer unterschiedliche trainer freizugeb… 0.02s
  ✓ it loescht die freigabe kaskadierend wenn die zugehoerige vorlage g… 0.02s
  ✓ it loescht die freigabe kaskadierend wenn der freigegebene trainer…  0.02s
  ✓ it liefert die ueber sharedwithtrainers freigegebenen user-instanze… 0.02s
  ✓ it fuegt einen trainer per attach zur freigabe hinzu                 0.02s
  ✓ it entfernt einen trainer per detach aus der freigabe                0.02s
  ✓ it ersetzt die komplette freigabe-menge per sync                     0.02s
  ✓ it setzt created_at und updated_at auf dem pivot-eintrag durch with… 0.02s

  Tests:    11 passed (24 assertions)
  Duration: 0.54s
```

Volle QA-Suite (`docker compose exec php composer qa`), gegen die
lokale Postgres-Docker-Umgebung (`CLAUDE.md` Abschnitt 7.1):

```
Pint:          336 files, keine Verstöße
PHPStan:       215/215 Dateien, [OK] No errors
compat-check:  keine Treffer (testVersion 8.2)
Pest:          3 skipped, 912 passed (2879 assertions)
```

Die 3 Skips (`InvoiceDunningRecorderConcurrencyTest`,
`InvoicePaymentRecorderConcurrencyTest` x2) sind vorbestehend und
unabhängig von T06 — sie benötigen laut Skip-Nachricht eine echte
MVCC-Datenbank (Postgres/MySQL) für Zeilensperren und sind in
`task-T02.notes.md` eines früheren Changes dokumentiert. Pest-Gesamtzahl
vor dieser Task laut `task-T06.notes.md`: 907 passed; nach den 5 neuen
Tests: 912 passed — Differenz von genau +5 bestätigt, dass ausschließlich
die neuen Tests hinzugekommen sind und keine Bestandstests gebrochen
wurden.

Kein zusätzlicher MySQL-Portabilitätslauf für diese Task durchgeführt:
T06 ändert ausschließlich Eloquent-Relationscode (kein raw SQL, keine
Migration); die zugrundeliegende Tabelle wurde bereits in T01 gegen
MySQL und Postgres verifiziert (siehe `task-T01.notes.md`). Die neuen
Tests nutzen ausschließlich Eloquents `belongsToMany()`-API
(`attach`/`detach`/`sync`), die treiberunabhängig ist.

## Fehler

Keine.
