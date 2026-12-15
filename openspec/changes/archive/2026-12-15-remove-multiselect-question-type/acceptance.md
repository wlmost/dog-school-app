# Abnahme: remove-multiselect-question-type

**Status:** bereit-für-user-review

## Zusammenfassung der Änderung

Der nie implementierte Fragetyp `multiselect` wird aus der
`anamnesis_questions.question_type`-Enum sowie aus beiden server-seitigen
`in:`-Validierungen entfernt. `checkbox` bleibt der einzige
Mehrfachauswahl-Typ. Dies ist eine explizite, dokumentierte User-Entscheidung
(`openspec/triage/20261215-1413-anamnesis-multiselect-unsupported.md`,
Abschnitt "Entscheidung des Users (2026-12-15)": "Enum-Wert `multiselect`
entfernen" — ausdrücklich **keine** Implementierung). Reiner
Backend-Change (eine Task, T01), kein Frontend-Task, da `grep -rn
"multiselect" frontend/src` keine Treffer liefert (selbst erneut
verifiziert).

## Geprüft

### 0. Strukturelle Validität
`openspec validate remove-multiselect-question-type --strict` →
`Change 'remove-multiselect-question-type' is valid`.

### 1. Vollständigkeit
`tasks.md` enthält genau eine Task (T01, Backend, `dev-php`), alle 12
Akzeptanzkriterien sind als `[x]` markiert.

### 2. Spec-Konformität
Das Spec-Delta `specs/anamnesis-template-management/spec.md` (ADDED
Requirement "Question type is restricted to a fixed, supported set of
values", drei Szenarien: POST-Ablehnung, PUT-Ablehnung, weiterhin
akzeptierte Typen) entspricht exakt dem implementierten Code:

- `backend/app/Support/AnamnesisTemplatePayload.php`: neue, bewusst
  untypisierte Konstante `public const QUESTION_TYPES =
  'text,textarea,select,checkbox,radio,file';` (kein `const string` —
  PHP-8.2-konform gemäß CLAUDE.md Abschnitt 4.1), referenziert in
  `rules()` via `'in:'.self::QUESTION_TYPES`.
- `backend/app/Http/Requests/UpdateAnamnesisTemplateRequest.php`:
  referenziert dieselbe Konstante (`'in:'.AnamnesisTemplatePayload::QUESTION_TYPES`)
  statt eines eigenen ausgeschriebenen Strings — Duplikat beseitigt, wie
  in `design.md` Entscheidung 4 vorgesehen.
- Neue Migration
  `backend/database/migrations/2026_12_15_143000_remove_multiselect_from_anamnesis_questions_question_type.php`
  implementiert den in `design.md` Entscheidung 2 entworfenen
  Treiber-Switch (MySQL `MODIFY COLUMN`, Postgres `DROP/ADD CONSTRAINT`,
  SQLite Tabellen-Neuanlage) nahezu 1:1; einzige dokumentierte Abweichung
  ist ein stilistischer Verzicht auf `use RuntimeException;` wegen der
  namespace-losen Migrationsdateien im Projekt — keine semantische
  Änderung. Die bestehende Migration vom 2025-12-22 wurde wie geplant
  **nicht** editiert.
- `abortIfMultiselectRowsExist()` ist erste Anweisung in `up()`, wirft bei
  vorhandenen `multiselect`-Zeilen eine `RuntimeException` statt
  stillschweigend Daten zu verändern — Entscheidung 3 aus `design.md`
  korrekt umgesetzt.
- `backend/docs/api-anamnesis.md:58` aktualisiert, `multiselect` nicht
  mehr in der Beispiel-Payload gelistet.
- Diff gegen `main` (`git diff main...HEAD -- backend/`) selbst gelesen:
  stimmt exakt mit den Angaben in `task-T01.notes.md` überein, keine
  Abweichung zwischen Spec-Delta-Versprechen und tatsächlichem Code
  gefunden.

### 3. Review-Befunde
Ursprünglicher Muss-Befund (Test-Stil `test()`+Englisch statt
`it()`+Deutsch, Verstoß gegen zwei `TESTING.md`-Regeln gleichzeitig) wurde
in Commit `4998e8f` korrigiert (reine Umbenennung der Testdeklarationen,
keine Änderung an Arrange/Act/Assert laut Re-Review und Re-Test-Diff-Prüfung)
und im Re-Review (`task-T01.review.md`, Abschnitt "Re-Review nach
Korrektur") mit Gesamturteil "ok" bestätigt. Der Sollte-Befund
(`RuntimeException` statt eigener Domänen-Exception in der Migration)
wurde dokumentiert und mit nachvollziehbarer Begründung (kein Catch-Standort,
kein Präzedenzfall unter `backend/database/migrations/`, YAGNI) als
akzeptable Abweichung von CLAUDE.md Abschnitt 6 eingestuft — der
Reviewer hat diese Begründung im Re-Review ausdrücklich akzeptiert. Keine
offenen Muss-Befunde.

### 4. Test-Ergebnisse
`task-T01.test-report.md` (inkl. Abschnitt "Re-Test nach
Review-Korrektur"): Status "alle-gruen", volle Suite `composer test`
(SQLite) durchgängig **976 passed / 3 skipped** vor und nach der
Stil-Korrektur identisch — die 3 Skips sind bekannte, unveränderte
Concurrency-Tests (`InvoiceDunningRecorderConcurrencyTest`,
`InvoicePaymentRecorderConcurrencyTest`), die eine echte MVCC-DB brauchen,
kein Zusammenhang mit diesem Change. Die Migration wurde zusätzlich real
gegen PostgreSQL und MySQL (Ad-hoc-Container) sowohl von `dev-php` als
auch unabhängig vom Tester verifiziert (`up()`, `down()`, Annahme-Guard
auf allen drei Treibern). Zwei zusätzliche, automatisierte
`DatabaseStructureTest.php`-Tests sichern `down()`/Guard-Verhalten
dauerhaft ab (vorher nur manuell verifiziert — vom Tester geschlossene
Lücke). Alle Akzeptanzkriterien aus `tasks.md` sind damit tatsächlich
getestet, keines nur behauptet.

## Erfüllt
- `openspec validate --strict` erfolgreich.
- Alle Tasks (nur T01) vollständig abgehakt, Akzeptanzkriterien erfüllt
  und real verifiziert (nicht nur dokumentiert).
- Implementierung entspricht exakt der vom User getroffenen Entscheidung
  "entfernen, nicht implementieren" — keine Abweichung zwischen Spec und
  Code gefunden.
- Spec-Delta deckt sich mit dem tatsächlichen HTTP-Verhalten (422 bei
  `multiselect`, 201 bei den sechs verbleibenden Typen).
- Review-Muss-Befund behoben und re-review-bestätigt; Sollte-Befund
  dokumentiert und akzeptiert.
- Tests durchgängig grün, inkl. Re-Test nach der Korrektur; DB-Portabilität
  (MySQL/Postgres/SQLite) real verifiziert, nicht nur angenommen.
- PHP-8.2-Kompatibilität gewahrt (keine Typed Class Constants, kein
  `\Override`, etc. — vom Reviewer per `compat-check`/`phpstan` bestätigt).

## Offen / Nacharbeit
Keine. Dieser Change ist inhaltlich und formal abnahmereif.

## Restrisiken / Kontext (nicht Teil dieses Changes)
- `docker-compose.mysql.yml` fehlt weiterhin im Repo, obwohl
  `CLAUDE.md` Abschnitt 7.1 darauf verweist (bereits bekannte, separat
  dokumentierte offene Triage, siehe MEMORY "Missing local MySQL compose
  triage"). Entwickler und Tester mussten deshalb erneut einen
  Ad-hoc-MySQL-Container verwenden. Keine Aktion in diesem Change nötig.
- Der angenommene Postgres-CHECK-Constraint-Name
  (`anamnesis_questions_question_type_check`, ohne Tabellenpräfix) wurde
  sowohl vom Entwickler als auch vom Tester unabhängig real gegen eine
  lokale Postgres-Instanz verifiziert — kein Restrisiko mehr, nur zur
  Nachvollziehbarkeit erwähnt.
- Die vom User bestätigte Annahme "keine Bestandsdaten mit
  `question_type = 'multiselect'`" ist weiterhin nicht aus dem Code
  beweisbar, sondern nur zur Laufzeit durch den neuen Guard abgesichert.
  Das ist beabsichtigtes Design (Entscheidung 3), kein offener Punkt —
  ein Fehlschlag der Annahme in Demo/Produktion würde den
  Migrationslauf sichtbar mit einer klaren Fehlermeldung abbrechen statt
  Daten unbemerkt zu verändern.

## Empfehlung an den User
Der Change ist konsistent, vollständig getestet und entspricht exakt der
getroffenen Entscheidung. Freigabe zur Archivierung (Schritt 13) und
anschließendem PR empfohlen.

## PR-Vorschlag

**Titel:**
`fix(anamnesis): remove unsupported multiselect question type`

**Beschreibung:**

```markdown
## Summary
- Removes the never-implemented `multiselect` question type from the
  `anamnesis_questions.question_type` enum and from both server-side
  `questionType` validations (create and update), via a new,
  MySQL-/PostgreSQL-/SQLite-compatible migration with a reversible
  `down()` and a runtime guard that aborts instead of silently
  discarding any pre-existing `multiselect` rows.
- `checkbox` remains the sole multi-select-from-a-list question type;
  this is an explicit, documented user decision (see
  `openspec/triage/20261215-1413-anamnesis-multiselect-unsupported.md`),
  not a new feature — `multiselect` was listed as a valid API value but
  had no corresponding Model, frontend editor, or fill-in-form support
  anywhere in the stack.
- Consolidates the previously duplicated `questionType` value list into
  a single untyped constant (`AnamnesisTemplatePayload::QUESTION_TYPES`,
  PHP 8.2-compatible) referenced by both the store and update request
  classes.
- No frontend changes: the frontend never referenced `multiselect`
  (verified via grep).

## Test plan
- [x] `openspec validate remove-multiselect-question-type --strict`
- [x] `composer qa` (lint/Pint + Larastan + compat-check + Pest) green
- [x] `composer test`: 976 passed / 3 skipped (pre-existing, unrelated
      concurrency tests)
- [x] Migration verified against real PostgreSQL, MySQL (ad-hoc
      container) and SQLite: `up()`, `down()`, and the
      "abort on pre-existing multiselect row" guard all behave as
      expected on all three drivers
- [x] New feature tests: `POST`/`PUT` with `questionType: "multiselect"`
      → HTTP 422 on `questions.0.questionType`
- [x] New `DatabaseStructureTest` tests automate rollback/guard
      verification (previously only manual)
```
