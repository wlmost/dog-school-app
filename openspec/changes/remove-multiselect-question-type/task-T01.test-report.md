# Test-Report: T01

**Status:** alle-gruen

## Hinzugefügte / geänderte Tests

- `backend/tests/Feature/AnamnesisTemplateApiTest.php`: keine Änderung durch
  den Tester — die beiden vom Entwickler bereits ergänzten Tests
  (`'rejects multiselect as question type when creating template'`,
  `'rejects multiselect as question type when updating template'`) wurden
  inhaltlich geprüft (siehe unten) und für ausreichend befunden.
- `backend/tests/Feature/DatabaseStructureTest.php` (Bestand, erweitert):
  2 neue Test-Fälle, die die bisher nur manuell verifizierte
  `down()`/Guard-Logik der neuen Migration automatisiert absichern:
  - `'migrate:rollback restores multiselect as a valid question_type on the enum removal migration'`
  - `'re-running the enum removal migration aborts when a multiselect row still exists'`

  Import `use App\Models\AnamnesisTemplate;` ergänzt (für die Factory der
  Fixture-Vorlage in beiden neuen Tests).

Kein Produktivcode angefasst. Kein bestehender Test geändert oder entfernt.

## Akzeptanzkriterien-Abdeckung (aus `tasks.md`, Abschnitt T01)

- [x] `php artisan migrate` läuft fehlerfrei in der lokalen Postgres-Docker-Umgebung —
      selbst verifiziert (nicht nur aus `task-T01.notes.md` übernommen):
      `migrate:fresh --force` lief auf dem Standard-Docker-Treiber (`pgsql`,
      verifiziert via `config('database.default')`) fehlerfrei durch;
      `\d anamnesis_questions` zeigt den CHECK-Constraint
      `anamnesis_questions_question_type_check` exakt mit der Wertemenge
      `text, textarea, select, checkbox, radio, file` (ohne `multiselect`,
      ohne Tabellenpräfix) — Constraint-Name stimmt mit der Migration überein.
- [x] Migration läuft fehlerfrei gegen MySQL — selbst mit einem neuen,
      separaten Ad-hoc-`mysql:8.0`-Container verifiziert (gleiches Vorgehen
      wie `task-T01.notes.md`): `migrate --force` von leerer DB lief über
      alle 51 Migrationen fehlerfrei durch; `SHOW CREATE TABLE` bestätigt
      `enum('text','textarea','select','checkbox','radio','file')`.
- [x] `composer test` (SQLite) läuft fehlerfrei inkl. `migrate:fresh` vor
      dem Testlauf — bestätigt, 976 passed / 3 skipped (siehe unten).
- [x] `down()` funktioniert auf allen drei Treibern — selbst auf allen drei
      Treibern real verifiziert (Postgres: Constraint enthält `multiselect`
      nach `migrate:rollback --step=1`; MySQL: `SHOW CREATE TABLE` bestätigt
      dasselbe; SQLite: `sqlite_master`-Introspektion über eine separate
      Datei-DB bestätigt `CHECK (... in (..., 'multiselect', ...))`).
      Zusätzlich jetzt automatisiert in
      `DatabaseStructureTest.php::'migrate:rollback restores multiselect ...'`
      abgesichert (lief bisher laut Notes nur manuell).
- [x] Guard (`abortIfMultiselectRowsExist()`) bricht `up()` bei
      vorhandenen `multiselect`-Zeilen ab — selbst auf allen drei Treibern
      real reproduziert (identischer `RuntimeException`-Text wie in den
      Notes dokumentiert). Zusätzlich jetzt automatisiert in
      `DatabaseStructureTest.php::'re-running the enum removal migration
      aborts ...'` abgesichert (bisher nur manuell gegen Postgres/MySQL
      verifiziert, kein automatisierter Test vorhanden — **Lücke
      geschlossen**, siehe Abschnitt "Ergänzte Tests" unten).
- [x] `AnamnesisTemplatePayload::QUESTION_TYPES` existiert, untypisiert,
      von beiden Request-Klassen referenziert — per `git show cea5425`
      verifiziert (`backend/app/Support/AnamnesisTemplatePayload.php`,
      `backend/app/Http/Requests/UpdateAnamnesisTemplateRequest.php`).
      Kein eigener neuer Test nötig (reine Konsolidierung ohne
      Verhaltensänderung; durch die bestehenden Validierungs-Tests indirekt
      abgedeckt).
- [x] Neuer Test: `POST` mit `questionType: 'multiselect'` → 422,
      `assertJsonValidationErrors(['questions.0.questionType'])` — vorhanden,
      grün, Laravel-Style-Assertions korrekt genutzt.
- [x] Neuer Test: `PUT` mit `questionType: 'multiselect'` → 422,
      analog — vorhanden, grün, inkl. Factory-Nutzung
      `AnamnesisTemplate::factory()->create([...])` für die Vorlage, auf
      der aktualisiert wird.
- [x] Bestehender Test `'validates question types'` (`'invalid-type'`)
      bleibt unverändert grün — bestätigt (`git diff` zeigt keine Änderung
      an diesem Test; Testlauf grün).
- [x] `backend/docs/api-anamnesis.md` nennt `multiselect` nicht mehr —
      per `git show cea5425` verifiziert (Zeile 58 angepasst).
- [x] `composer qa` läuft ohne neue Fehler — selbst ausgeführt (lint/Pint +
      Larastan + compat-check + Pest), grün, Exit ohne Fehler.
- [x] `task-T01.notes.md` dokumentiert Postgres-Constraint-Name und
      MySQL-Testweg — gelesen und inhaltlich geprüft, Angaben stimmen mit
      der eigenen Nachverifikation überein.

**Zusätzlich geprüft (Item 5 des Auftrags):**
`backend/database/factories/AnamnesisQuestionFactory.php` erzeugt
`question_type` ausschließlich aus
`['text', 'textarea', 'select', 'radio', 'checkbox']` — erzeugte nie
`multiselect` und erzeugt es weiterhin nicht; keine Änderung nötig, keine
Inkonsistenz mit der neuen Enum-Wertemenge
(`text, textarea, select, checkbox, radio, file`). Hinweis ohne
Handlungsbedarf: Die Factory erzeugt auch nie `file`, das ist aber
unverändertes Bestandsverhalten außerhalb des Scopes dieses Changes.

## Ergänzte Tests — Begründung

Der Auftrag fragte explizit nach einer Lücke: existiert ein automatisierter
Test für `migrate:rollback` / `down()` bzw. für den Annahme-Guard, oder wurde
das nur manuell verifiziert? Antwort: **nur manuell** (siehe
`task-T01.notes.md`, Abschnitt "Verifikation gegen echte Datenbanken" — alle
drei Treiber-Läufe sind dort als manuelle `php artisan`/`psql`/`mysql`-CLI-
Schritte dokumentiert, kein Pest-Test).

Es existiert bereits ein etabliertes Muster für genau diesen Fall in
`backend/tests/Feature/DatabaseStructureTest.php::'document_type backfill
sets cancellation on pre-existing cancellation invoices'`
(`Artisan::call('migrate:rollback', ['--path' => ...])`, Fixture einfügen,
`Artisan::call('migrate', ['--path' => ...])`, dann assert). Diesem Muster
folgend wurden zwei neue Tests in derselben Datei ergänzt (siehe oben) —
keine neue Teststruktur erfunden, wie vom Auftrag gefordert.

**Bewusste Abweichung von `TESTING.md` Abschnitt 2/7 (dokumentiert, nicht
automatisch gefixt):** `DatabaseStructureTest.php` ist eine Bestandsdatei
ohne `uses()->group(...)`-Zeile und im `test()`- statt `it()`-Stil. Nach der
in `TESTING.md` explizit festgehaltenen Boy-Scout-Regel ("Bestand wird nicht
rückwirkend angepasst … wer eine alte Test-Datei sowieso anfasst, bringt sie
bei der Gelegenheit auf den neuen Stand") wäre ein Nachrüsten der Gruppen-
Zeile denkbar gewesen. Bewusst **nicht** vorgenommen: Die Datei deckt
mehrere fachlich unabhängige Domänen ab (Invoices, Dunning, Anamnese, Dog-
Registration) — eine einzige zweite Group-Bezeichnung würde das in
Abschnitt 7 vorgesehene `--group=<feature>`-Filtering (z. B.
`--group=anamnesis`) für die anderen Tests in derselben Datei verfälschen.
Die beiden neuen Tests selbst folgen dem `test()`-Stil des unmittelbar
umgebenden Bestands, nicht dem für **neue Dateien** verbindlichen `it()`-Stil
aus Abschnitt 9 — da es sich nicht um eine neue Datei handelt, sondern um
eine Erweiterung einer bestehenden, stilistisch bereits etablierten Datei.
**Hinweis an Reviewer/Architekt:** Falls gewünscht, kann eine separate neue
Datei (z. B. `tests/Feature/Domain/AnamnesisQuestionTypeMigrationTest.php`
mit `it()` + `uses()->group('domain', 'anamnesis')`) stattdessen angelegt
werden — das widerspräche aber der expliziten Auftragsvorgabe "keine neue
Teststruktur erfinden, nur wenn das ins bestehende Testmuster passt".

**Nicht geprüft/nicht TESTING.md-konform (vom Vorgänger, nicht vom
Tester verursacht):** Die beiden vom Entwickler ergänzten Tests in
`AnamnesisTemplateApiTest.php` verwenden `test(...)` statt des für neue
Tests verbindlichen `it(...)` (siehe `TESTING.md` Abschnitt 9) — identisch
zum unmittelbar umgebenden Bestand in derselben Datei (`test('validates
question types', ...)`). Dies ist laut `TESTING.md` Abschnitt 10
("Was der Reviewer-Agent prüft") explizit Teil der Reviewer-Checkliste,
nicht primär der Tester-Aufgabe "Vollständigkeit prüfen" — wird hier nur
zur Vollständigkeit vermerkt, nicht selbst umbenannt, um nicht parallel zum
laufenden Reviewer-Durchlauf an denselben Zeilen zu arbeiten.

## Ausführungs-Ergebnis

### Gezielter Lauf der neuen multiselect-Rejection-Tests

```
PASS  Tests\Feature\AnamnesisTemplateApiTest
 ✓ rejects multiselect as question type when creating template   0.37s
 ✓ rejects multiselect as question type when updating template   0.02s

Tests:    2 passed (6 assertions)
```

### Gezielter Lauf von `DatabaseStructureTest.php` (inkl. der 2 neuen Tests)

```
PASS  Tests\Feature\DatabaseStructureTest
 ✓ users table has correct structure                                0.31s
 ...
 ✓ migrate:rollback restores multiselect as a valid question_type … 0.04s
 ✓ re-running the enum removal migration aborts when a multiselect… 0.04s

Tests:    25 passed (46 assertions)
```

### Volle Suite (`composer test`, SQLite, Standard-Testtreiber)

```
Tests:    3 skipped, 976 passed (3051 assertions)
Duration: 34.63s
```

974 passed (Entwickler-Bericht) + 2 neue `DatabaseStructureTest`-Tests =
976 passed — stimmt exakt. Die 3 Skips sind die bereits vor T01
dokumentierten Concurrency-Tests (`InvoiceDunningRecorderConcurrencyTest`,
`InvoicePaymentRecorderConcurrencyTest`), benötigen echte MVCC-Zeilensperren,
kein Zusammenhang mit T01.

### `composer qa` (lint/Pint + Larastan + compat-check + Pest)

Grün, keine neuen Fehler. `vendor/bin/pint --test
tests/Feature/DatabaseStructureTest.php` separat geprüft: `PASS`.

### Migrations-Verifikation gegen echte Datenbanken (vom Tester selbst durchgeführt, nicht nur aus den Notes übernommen)

**PostgreSQL (lokaler Docker-Dev-Service `postgres`, Standard-Treiber des
Projekts):**
- `migrate:fresh --force` lief fehlerfrei; `\d anamnesis_questions` zeigt
  `anamnesis_questions_question_type_check CHECK (question_type::text = ANY
  (ARRAY['text', 'textarea', 'select', 'checkbox', 'radio', 'file']))`.
- `migrate:rollback --step=1` stellt den Constraint mit `multiselect` wieder
  her (per `\d` erneut introspektiert).
- Guard-Test: manuell per SQL einen `anamnesis_templates`- und
  `anamnesis_questions`-Datensatz mit `question_type = 'multiselect'`
  eingefügt, danach `migrate --force` → `RuntimeException` mit der
  dokumentierten Nachricht, Migration blieb `Pending`. Testzeilen entfernt,
  Migration erneut sauber angewendet; lokale Dev-DB danach wieder im
  korrekten Endzustand (`migrate:status` zeigt die Migration als `Ran`).

**MySQL (separater, eigener Ad-hoc-`mysql:8.0`-Container, da
`docker-compose.mysql.yml` weiterhin fehlt — bekannte offene Triage):**
- `migrate --force` von leerer DB: alle 51 Migrationen liefen fehlerfrei,
  `SHOW CREATE TABLE anamnesis_questions` bestätigt
  `enum('text','textarea','select','checkbox','radio','file')`.
- `migrate:rollback --step=1` stellt `multiselect` im Enum wieder her
  (`SHOW CREATE TABLE` erneut geprüft).
- Guard-Test: manuell per `mysql`-CLI einen `multiselect`-Datensatz
  eingefügt, `migrate --force` → identischer `RuntimeException`-Abbruch.
- Ad-hoc-Container nach Abschluss entfernt (`docker rm -f
  dog-school-mysql-tester-adhoc`), kein dauerhaftes Artefakt.

**SQLite (zusätzlich zum Standard-Testlauf isoliert geprüft, separate
Datei-DB statt In-Memory, um `down()` und den Guard gezielt zu
introspektieren):**
- `migrate --force` gegen eine frische Datei-DB lief fehlerfrei durch alle
  Migrationen.
- `migrate:rollback --step=1`: `sqlite_master`-Introspektion bestätigt
  `CHECK ("question_type" in ('text', 'textarea', 'select', 'multiselect',
  'checkbox', 'radio', 'file'))`.
- Guard-Test: Datensatz mit `question_type = 'multiselect'` eingefügt,
  `migrate --force` → identischer `RuntimeException`-Abbruch wie auf den
  anderen beiden Treibern.
- Temporäre Datei-DB nach Abschluss gelöscht.

Damit sind `up()`, `down()` und der Annahme-Guard auf **allen drei**
Treibern sowohl manuell als auch (SQLite) über die beiden neuen
Pest-Tests automatisiert verifiziert — nicht nur aus dem
Entwickler-Bericht übernommen, sondern selbst reproduziert.

## Fehler

Keine. Alle Tests sind grün — die bereits vorhandenen 2 neuen
Validierungs-Tests, die 2 vom Tester ergänzten Migrations-Tests, und die
volle Bestandssuite.

## Offene Punkte / Hinweise für Reviewer

1. **Stil-Abweichung `test()` statt `it()`** in beiden vom Entwickler
   ergänzten API-Tests sowie in den beiden vom Tester ergänzten
   Migrations-Tests — konsistent mit dem jeweils unmittelbar umgebenden
   Bestand, aber nicht mit der für neue Tests verbindlichen
   `TESTING.md`-Konvention. Siehe Begründung oben. Reviewer-Checkliste
   (`TESTING.md` Abschnitt 10) wird das vermutlich als "Sollte"-Befund
   aufgreifen.
2. **Fehlende `docker-compose.mysql.yml`** bleibt eine offene, bereits
   dokumentierte Triage (nicht Teil von T01) — jeder MySQL-Testlauf
   (Entwickler wie Tester) musste einen Ad-hoc-Container verwenden.
3. Keine funktionalen Fehler, keine nicht-testbaren Akzeptanzkriterien.
