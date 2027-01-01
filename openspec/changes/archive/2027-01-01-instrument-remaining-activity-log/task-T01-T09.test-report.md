# Test-Report: T01–T09 (instrument-remaining-activity-log)

**Status:** alle-gruen

## Hinzugefügte / geänderte Tests

Alle 14 neuen Feature-Test-Dateien unter
`backend/tests/Feature/Domain/ActivityLog/` (aus T03–T08) sowie die
angepasste `DogDeletionRequestFactory.php` (T01), die Config-Erweiterung
(T02) und die angepasste `ActivityLogObserverTest.php` wurden gelesen und
kritisch geprüft — nicht blind als "implementiert, also korrekt"
übernommen. Ergebnis: inhaltlich solide, TESTING.md-konform (`it()`,
Factory-States, Groups `domain`+Feature-Name, Assertion-Stil korrekt nach
Domäne getrennt: HTTP/DB-Laravel-Style, Werte/Collections-Pest-`expect()`).

Wie bereits beim Schwester-Change `instrument-core-activity-log` (PR #109)
gefunden, lag dieselbe Lücke erneut vor: **eine echte Lücke gefunden und
geschlossen**:

- `backend/tests/Feature/Domain/ActivityLog/CustomerCreditActivityLogTest.php`:
  1 neuer Case — `update()` mit zwei gleichzeitig geänderten Spalten
  (`remaining_credits` + `status`), verifiziert, dass **beide** im
  `changes`-Feld erscheinen und eine dritte, unberührte Spalte
  (`total_credits`) abwesend bleibt.
- `backend/tests/Feature/Domain/ActivityLog/DogRegistrationRequestActivityLogTest.php`:
  1 neuer Case — analog, `status` + `reviewed_by` + `reviewed_at`
  gleichzeitig geändert (das ist exakt der reale Admin-Freigabe-Workflow,
  der in Produktion nie nur `status` isoliert ändert), `breed` bleibt
  unberührt und abwesend.

**Begründung der Lücke:** Alle 14 bestehenden `update`-Testfälle (T03–T07,
inkl. der beiden Status-Workflow-Tests in T06) ändern jeweils nur **ein**
Feld pro `update()`-Aufruf (`grep -n -- '->update(' tests/Feature/Domain/ActivityLog/*.php`
für die 14 neuen Dateien zeigt ausschließlich Einzel-Key-Arrays, mit
Ausnahme der beiden Status-Transition-Tests in T06, die ebenfalls je nur
ein Feld — `status` — setzen). Das beweist, dass `ActivityLogRecorder`/
`getChanges()`-Semantik *keine* unveränderten Spalten mitschleppt — es
beweist aber **nicht**, dass bei einer Änderung **mehrerer** Spalten in
einem einzigen `update()`-Aufruf auch tatsächlich **alle** geänderten
Spalten im Diff landen. Da der Mechanismus modellübergreifend identisch
ist (derselbe bereits im Schwester-Change verifizierte Code-Pfad), reichen
zwei zusätzliche Belegfälle in unterschiedlichen Domänen/Tasks
(`CustomerCredit` aus T03, `DogRegistrationRequest` aus T06) als
Regressionsschutz aus; eine Vervielfachung auf alle 14 Models wäre
redundant. Verhalten in beiden Fällen korrekt (siehe
Ausführungs-Ergebnis) — keine Implementierungslücke, nur eine
Test-Lücke, die jetzt geschlossen ist.

Keine bestehende Testdatei wurde entfernt, deaktiviert oder als
`skip`/`xit` markiert. Kein Produktivcode wurde verändert.

## Kritische Prüfung der übrigen Akzeptanzkriterien

### 14 Models — create/update/delete tatsächlich abgedeckt (nicht nur behauptet)

Für jedes der 14 Models wurde die zugehörige Testdatei vollständig
gelesen (nicht nur `tasks.md`-Häkchen vertraut):

- `AnnouncementActivityLogTest.php`, `PricingItemActivityLogTest.php`,
  `CreditPackageActivityLogTest.php`, `CustomerCreditActivityLogTest.php`,
  `TrainingSessionActivityLogTest.php` — je 3 Basis-Cases
  (created/updated/deleted), alle mit `assertDatabaseHas` +
  `ActivityLog::query()->...->toHaveCount(1)`, also tatsächlicher
  Nachweis statt reiner Annahme.
- `TrainingLogActivityLogTest.php` — 3 Basis-Cases + 1 zusätzlicher Case
  für die unredigierte `progress_notes`/`behavior_notes`-Protokollierung
  (erfüllt T04-Auflage).
- `DogAttachmentActivityLogTest.php`, `TrainingAttachmentActivityLogTest.php`
  — je 3 Basis-Cases + 1 zusätzlicher Case, der über
  `toEqualCanonicalizing()` explizit die vollständige Attributliste im
  `changes`-Feld verifiziert und `file_content`/`content` als fehlend
  nachweist (erfüllt T05-Auflage, stärker als nur "kein Crash").
- `DogRegistrationRequestActivityLogTest.php`,
  `DogDeletionRequestActivityLogTest.php` — je 3 Basis-Cases + 2
  Status-Transition-Cases (`pending→approved`, `pending→rejected` bei
  `DogDeletionRequest`; `pending→approved` bei `DogRegistrationRequest`),
  erfüllt T06-Auflage.
- `AnamnesisTemplateActivityLogTest.php`, `AnamnesisQuestionActivityLogTest.php`,
  `AnamnesisResponseActivityLogTest.php`, `AnamnesisAnswerActivityLogTest.php`
  — je 3 Basis-Cases, erfüllt T07.

Alle 14 Dateien folgen exakt demselben, bereits im Schwester-Change
etablierten Muster (`assertDatabaseHas` für Existenz/Felder,
`ActivityLog::query()->...->get()` + `expect(...)->toHaveCount(1)` für
Exaktheit, `$entries->first()->changes` + `toHaveKey()` für Diff-Inhalt).
Kein Fall von nur "Tasks.md abgehakt, aber kein Testcode vorhanden" —
jede Datei hat die volle Zeilenzahl, die dem Muster entspricht (70–101
Zeilen, siehe `wc -l`).

### `SettingNotObservedTest.php` — wasserdicht?

Ja. Datei (`backend/tests/Feature/Domain/ActivityLog/SettingNotObservedTest.php`)
deckt:

- `create` mit harmlosem Key (`company_name`) → kein Log-Eintrag.
- `create` + `update` mit `key = 'smtp_password'` (genau der in
  `design.md` als Risiko benannte Fall) → kein Log-Eintrag, weder beim
  Anlegen noch bei der Passwort-Änderung selbst.
- `delete` mit einem dritten Key (`maintenance_mode`) → kein Log-Eintrag.

Jeder Case nutzt sowohl `assertDatabaseMissing` (Laravel-Style, DB-Zustand)
als auch `expect(ActivityLog::query()->...->count())->toBe(0)`
(Pest-`expect()`, Wert) — doppelt abgesichert, nicht nur einer der beiden
Prüfungen. Der Datei-Kommentar (Zeilen 12–20) verweist explizit auf
`design.md`, Abschnitt "Bewusst ausgeschlossen: `Setting`", wie von T08
gefordert. Einzige denkbare Ergänzung (kein Muss): `delete` wurde nicht
zusätzlich mit `key = 'smtp_password'` wiederholt — das ist aber
redundant, da der Beobachtungsmechanismus nicht Key-sensitiv ist
(`Setting` ist schlicht nicht in `observed_models`, unabhängig vom Inhalt)
und der `update`-Case mit `smtp_password` bereits der für dieses Change
relevante Härtefall ist.

### `ActivityLogObserverTest.php` — weiterhin aussagekräftig nach Umstellung auf `InvoiceDeletionLog`?

Ja. Der Negativfall-Test (Zeile 133–156) wurde korrekt von `Announcement`
(jetzt beobachtet, seit diesem Change) auf `InvoiceDeletionLog` (weiterhin
dauerhaft unbeobachtet, eigenes Audit-Log) umgestellt. Verifiziert:
`InvoiceDeletionLog` taucht nicht in `config('activitylog.observed_models')`
auf (`backend/config/activitylog.php:49-75`, 25 Einträge, kein
`InvoiceDeletionLog`). Der Kommentar (Zeilen 134–142) begründet nachvollziehbar,
warum ohne Factory erzeugt wird (`deleted_by_user_id` nullable, sonst würde
transitiv ein beobachteter `User` angelegt). Der
`observed_models`-Inhaltstest (Zeile 158–186) wurde von "11 Models" auf
"alle 25 Models in exakter Reihenfolge" verschärft — `toBe()` statt
`toContain()`, also exakte Listenprüfung, keine Abschwächung.

### `DogDeletionRequestFactory`-States — tatsächlich genutzt und Statuswechsel nachgewiesen?

Ja. `backend/database/factories/DogDeletionRequestFactory.php` definiert
`pending()`, `approved()`, `rejected()`. Alle drei werden in
`DogDeletionRequestActivityLogTest.php` verwendet: `pending()` in allen
3 Basis-Cases, und die beiden Status-Transition-Tests rufen
`->pending()->create()` gefolgt von `->update(['status' => 'approved'])`
bzw. `'rejected'` — der Statuswechsel wird also durch ein echtes
`update()` erzeugt (nicht durch direktes Erzeugen im Zielstatus), was der
realen Nutzung entspricht und den geforderten Nachweis liefert.

**Abweichung von TESTING.md 3.1 gefunden (nicht durch Tester behoben,
da Produktivcode/Factory, nicht Testdatei):** In
`DogDeletionRequestFactory::approved()`/`rejected()` wird
`User::factory(['role' => 'admin'])` statt des existierenden
Factory-States `User::factory()->admin()` verwendet (vgl.
`backend/database/factories/UserFactory.php:54`, `admin()`-State
existiert). TESTING.md 3.1 verlangt Factory-States statt Magic Strings
explizit ("Tester-Agent darf NICHT auf Magic Strings ausweichen" — dort
für Tests adressiert; `database/factories/` ist aber kein Testfall im
Sinne des Mandats dieses Agenten, sondern von `dev-php` unter T01
geliefertes Produktivcode-adjazentes Artefakt). Funktional unkritisch
(`role` wird korrekt auf `'admin'` gesetzt, alle Tests grün), aber ein
Stil-Befund für den Reviewer/nächsten `dev-php`-Durchlauf. **Nicht
selbst behoben**, da außerhalb des Mandats ("Du fasst Produktivcode
nicht an").

## Akzeptanzkriterien-Abdeckung

### T01 — `DogDeletionRequestFactory`

- [x] `DogDeletionRequest::factory()->create()` persistiert einen
  gültigen Datensatz — alle 3 Basis-Cases in
  `DogDeletionRequestActivityLogTest.php` bauen darauf auf und laufen grün.
- [x] Mindestens ein State pro erlaubtem `status`-Wert — `pending()`,
  `approved()`, `rejected()` in der Factory, alle 3 in Tests genutzt.
- [x] `composer qa` läuft fehlerfrei.

### T02 — Config-Erweiterung

- [x] `config('activitylog.observed_models')` enthält genau 25 Einträge,
  `Setting` fehlt — `backend/config/activitylog.php:49-75` (manuell
  gezählt: 25) + `ActivityLogObserverTest.php::it listet in
  observed_models alle 25 models …` (exakte `toBe()`-Listenprüfung).
- [x] `composer qa` läuft fehlerfrei.

### T03 — Announcement, PricingItem, CreditPackage, CustomerCredit

- [x] Für alle 4 Models: `create`/`update`/`delete` abgedeckt — je eigene
  Testdatei, je 3 Cases.
- [x] **Ergänzt:** gleichzeitige Mehrfach-Feldänderung vollständig erfasst
  — `CustomerCreditActivityLogTest.php::it erfasst im changes-feld alle
  gleichzeitig geänderten spalten wenn remaining_credits und status in
  einem update-aufruf geändert werden`.
- [x] `composer qa` läuft fehlerfrei.

### T04 — TrainingSession, TrainingLog

- [x] Für beide Models: `create`/`update`/`delete` abgedeckt.
- [x] `TrainingLog`: `progress_notes`/`behavior_notes` unredigiert im
  `changes`-Feld nachgewiesen — `TrainingLogActivityLogTest.php::it
  speichert progress_notes und behavior_notes unredigiert …`.
- [x] `composer qa` läuft fehlerfrei.

### T05 — DogAttachment, TrainingAttachment

- [x] Für beide Models: `create`/`update`/`delete` abgedeckt.
- [x] Nur Datei-Metadaten (kein Dateiinhalt) im `changes`-Feld —
  `DogAttachmentActivityLogTest.php`/`TrainingAttachmentActivityLogTest.php::it
  speichert nur die datei-metadaten …`, verifiziert über
  `toEqualCanonicalizing()` der vollständigen Attributliste.
- [x] `composer qa` läuft fehlerfrei.

### T06 — DogRegistrationRequest, DogDeletionRequest

- [x] Für beide Models: `create`/`update`/`delete` abgedeckt.
- [x] Statusänderung (`pending`→`approved`/`rejected`) im `changes`-Feld
  sichtbar — je Modell mindestens 1 Transition-Test, `DogDeletionRequest`
  deckt beide Zielzustände ab.
- [x] **Ergänzt:** gleichzeitige Mehrfach-Feldänderung vollständig erfasst
  — `DogRegistrationRequestActivityLogTest.php::it erfasst im
  changes-feld alle gleichzeitig geänderten spalten wenn status,
  reviewed_by und reviewed_at in einem update-aufruf geändert werden`
  (entspricht dem realen Admin-Freigabe-Workflow).
- [x] `composer qa` läuft fehlerfrei.

### T07 — Die vier Anamnesis-Models

- [x] Für alle 4 Models: `create`/`update`/`delete` abgedeckt.
- [x] `composer qa` läuft fehlerfrei.

### T08 — Negativ-Test `Setting`

- [x] `Setting::create()`/`update()`/`delete()` erzeugen keinen
  `ActivityLog`-Eintrag — inkl. explizitem `smtp_password`-Fall.
- [x] Test-Kommentar verweist auf `design.md`, Abschnitt "Bewusst
  ausgeschlossen: `Setting`".
- [x] `composer qa` läuft fehlerfrei.

### T09 — Abschluss-QA

- [x] `composer qa` grün (siehe Ausführungs-Ergebnis, inkl. der beiden
  Ergänzungen dieses Reports).
- [ ] Testlauf gegen MySQL **zusätzlich** zu Postgres/SQLite — wie in
  `task-T09.notes.md` dokumentiert, lokal **nicht** ausführbar, weil
  `docker-compose.mysql.yml` im Repo weiterhin fehlt (bekannte, bereits
  offene Triage `20261215-1000-missing-local-mysql-compose.md`,
  strukturelles Infrastruktur-Defizit, kein Fehler dieses Changes). Keine
  neue Migration in diesem Change (nur `config/activitylog.php`,
  Test-Dateien, 1 Factory) — Risiko dadurch strukturell gering, da keine
  SQL-/Schema-Änderung DB-spezifisch divergieren kann.
- [x] Keine bestehenden Tests durch die neue Instrumentierung gebrochen
  — vollständiger `composer qa`-Lauf zeigt nur die erwartete Differenz
  (+2 gegenüber dem Stand vor den Tester-Ergänzungen, siehe
  Ausführungs-Ergebnis).
- [x] `config('activitylog.observed_models')` entspricht nach Merge
  beider Changes exakt den 25 vorgesehenen Models — siehe T02.

## Zusätzliche Prüfungen (über `tasks.md` hinaus, vom Tester-Agent selbst initiiert)

1. **Mehrfach-Feld-Diff-Vollständigkeit:** siehe oben — war die einzige
   reale Lücke (identisches Muster wie beim Schwester-Change), jetzt mit
   2 Testfällen in unterschiedlichen Tasks (T03, T06) geschlossen.
2. **Factory-Magic-String-Befund:** `DogDeletionRequestFactory` nutzt
   `User::factory(['role' => 'admin'])` statt `->admin()`-State — siehe
   oben, dokumentiert als Befund für Reviewer, nicht selbst behoben.
3. **Keine Bestandstest-Laxheit:** `ActivityLogObserverTest.php`-Anpassung
   (Announcement → InvoiceDeletionLog) wurde geprüft und bleibt
   aussagekräftig (siehe oben) — keine stillschweigende Abschwächung
   gefunden.

## Ausführungs-Ergebnis

### Gezielter Lauf — nur die beiden neuen Mehrfach-Feld-Tests

```
PASS  Tests\Feature\Domain\ActivityLog\CustomerCreditActivityLogTest
 ✓ it erzeugt genau einen activity-log-eintrag mit action created wenn… 0.40s
 ✓ it erzeugt genau einen activity-log-eintrag mit action updated und…  0.04s
 ✓ it erfasst im changes-feld alle gleichzeitig geänderten spalten wen… 0.03s
 ✓ it erzeugt genau einen activity-log-eintrag mit action deleted wenn… 0.03s

PASS  Tests\Feature\Domain\ActivityLog\DogRegistrationRequestActivityLogTest
 ✓ it erzeugt genau einen activity-log-eintrag mit action created wenn… 0.04s
 ✓ it erzeugt genau einen activity-log-eintrag mit action updated und…  0.02s
 ✓ it erzeugt genau einen activity-log-eintrag mit action deleted wenn… 0.02s
 ✓ it protokolliert eine statusänderung von pending zu approved unredi… 0.02s
 ✓ it erfasst im changes-feld alle gleichzeitig geänderten spalten wen… 0.03s

Tests:    9 passed (32 assertions)
```

### Vollständiger `composer qa`-Lauf (final, inkl. der beiden Ergänzungen)

```
Pint (lint):        [OK] No errors (406 files)
PHPStan (stan):     241 files, [OK] No errors
compat-check:       [OK] No errors (exit code 0, kein Output bei leerem Befund)
Pest (test):        3 skipped, 1158 passed (3625 assertions)
Duration: 48.24s
```

Die 3 "skipped" sind dieselben vorbestehenden, nicht mit diesem Change
zusammenhängenden Concurrency-`WARN`-Skips
(`InvoiceDunningRecorderConcurrencyTest`, `InvoicePaymentRecorderConcurrencyTest`)
wie in den Vorgänger-Changes — dokumentiertes SQLite-Limit, kein Fehler
dieses Changes.

Vorher (vor den beiden Ergänzungen): 1156 passed. Differenz: +2 (genau
die beiden neuen Testfälle), keine anderen Verschiebungen.

Alle 14 neuen `*ActivityLogTest`-Klassen sowie `SettingNotObservedTest`
und `ActivityLogObserverTest` erscheinen im Lauf als `PASS`.

## Fehler

Keine. Alle Tests (bestehend + ergänzt) grün, `composer qa` vollständig
grün. Ein Stil-Befund (Magic-String statt Factory-State in
`DogDeletionRequestFactory`) dokumentiert, aber nicht behoben, da
außerhalb des Tester-Mandats (Produktivcode-adjazentes Artefakt).
