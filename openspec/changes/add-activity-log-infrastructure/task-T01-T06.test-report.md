# Test-Report: T01–T06 (add-activity-log-infrastructure)

**Status:** alle-gruen

## Hinzugefügte / geänderte Tests

Alle sechs von den Dev-Notes dokumentierten Testdateien existierten bereits
und waren inhaltlich solide; ich habe sie kritisch geprüft (nicht blind
übernommen) und drei echte Lücken mit zusätzlichen Testfällen geschlossen:

- `backend/tests/Feature/Api/AuthActivityLogTest.php`: 1 neuer Case —
  dedizierter Sicherheitstest, der bei einem Login-Fehlversuch mit falschem
  Passwort explizit sowohl das eingegebene Klartext-Passwort als auch den
  korrekten Passwort-Hash gegen den kompletten (nicht nur die erwarteten
  Spalten) `activity_logs`-Datensatz prüft.
- `backend/tests/Feature/Api/AuthorizationActivityLogTest.php`: 2 neue Cases
  — (1) verschärfte Regression für die 403-Antwort (exakte
  Message/Exception-Klasse + feste Menge an JSON-Top-Level-Keys statt nur
  `assertJsonStructure(['message'])`), (2) `Log::spy()`-Test, der
  nachweist, dass der neue `stopIgnoring()`/`report()`-Hook **keinen**
  zusätzlichen Eintrag im normalen Log-Kanal erzeugt.
- `backend/tests/Feature/ActivityLogObserverTest.php`: 2 neue Cases — die
  Observer-Methoden `restored()` und `forceDeleted()` waren in keiner
  bestehenden Testdatei abgedeckt (nur `created`/`updated`/`deleted` über
  `Setting`, das keine `SoftDeletes` nutzt). Testweise Registrierung auf
  `Dog` (eines von nur zwei Models mit `SoftDeletes`) deckt jetzt beide
  Pfade ab.

Keine bestehende Testdatei wurde entfernt, deaktiviert oder als
`skip`/`xit` markiert. Kein Produktivcode wurde verändert (siehe
"Gegenprobe" unten für eine kurz angewandte, sofort wieder rückgängig
gemachte Ausnahme zur Verifikation der Testschärfe).

## Akzeptanzkriterien-Abdeckung

### T01 — Migration, Enums, Model, Factory

- [x] `php artisan migrate`/`migrate:fresh` läuft fehlerfrei — verifiziert
  gegen die lokale Docker-Postgres-Instanz (`DB_CONNECTION=pgsql` lt.
  `.env`), siehe Ausführungs-Ergebnis. **MySQL konnte lokal nicht
  zusätzlich verifiziert werden** — `docker-compose.mysql.yml`
  existiert in diesem Repo nicht (bereits bekannte Infrastruktur-Lücke,
  siehe Projekt-Memory `project_missing_local_mysql_compose_triage`,
  eigener offener Triage-Eintrag). Die GitHub-Actions-Matrix
  (`.github/workflows/ci.yml`, `matrix.db: [mysql, pgsql]`) baut den
  PHP-Container pro DB selbst und deckt MySQL nach dem Push ab — das ist
  kein Ersatz für den lokalen Pre-Flight-Check, aber die einzig verfügbare
  Absicherung in dieser Umgebung.
- [x] `ActivityLog::factory()->create()` persistiert/liefert `changes` als
  Array, `action`/`outcome` als Enum-Instanzen — getestet in
  `ActivityLogTest.php::it castet changes als array und action/outcome als
  enum-instanzen`.
- [x] `composer qa` — grün (siehe unten).

### T02 — `ActivityLogRecorder`

- [x] `recordModelChange()` korrektes `subject_type`/`subject_id` +
  redigierte Felder — `ActivityLogRecorderTest.php::it persistiert einen
  activity-log-eintrag mit redigiertem passwort-feld bei
  recordModelChange`.
- [x] `recordSecurityEvent()` ohne `subject_type`/`subject_id`, korrektes
  `outcome` — `ActivityLogRecorderTest.php::it persistiert einen
  activity-log-eintrag ohne subject bei recordSecurityEvent`.
- [x] Schreibfehler wirft nichts, löst `Log::error()` aus —
  `ActivityLogRecorderTest.php::it wirft keine exception wenn das
  schreiben fehlschlägt und loggt stattdessen einen fehler`.
- [x] `composer qa` — grün.

### T03 — `ActivityLogObserver`

- [x] Beobachtetes Model erzeugt bei `create`/`update`/`delete` je einen
  korrekten Eintrag — `ActivityLogObserverTest.php` (drei bestehende
  Cases über `Setting`).
- [x] Nicht beobachtetes Model erzeugt keinen Eintrag —
  `ActivityLogObserverTest.php::it erzeugt keinen activity-log-eintrag
  wenn ein nicht beobachtetes model angelegt wird` (über `Course`).
- [x] `config('activitylog.observed_models')` bleibt leer —
  `ActivityLogObserverTest.php::it hält config aktivitylog
  observed_models weiterhin leer`.
- [x] `composer qa` — grün.
- **Zusätzlich geschlossene Lücke (nicht in `tasks.md` explizit gefordert,
  aber reale Produktivcode-Pfade ohne Testabdeckung):** `restored()` und
  `forceDeleted()` — beide jetzt über testweise Observer-Registrierung auf
  `Dog` abgedeckt (`ActivityLogObserverTest.php::it erzeugt einen
  activity-log-eintrag mit action restored …` /
  `::it erzeugt einen activity-log-eintrag mit action force_deleted …`).

### T04 — Login/Logout/Fehlversuch

- [x] Erfolgreicher/fehlgeschlagener Login + Logout erzeugen je genau
  einen Eintrag mit korrektem `outcome` — `AuthActivityLogTest.php`
  (vier bestehende Cases).
- [x] Kein Passwort (Klartext oder Hash) landet in `activity_logs` —
  **verschärft**: die bestehende Datei deckte nur den
  Erfolgsfall-plus-Logout-Kombinationsfall ab
  (`it speichert kein passwort im activity-log bei login und logout`).
  Ergänzt um einen dedizierten Test speziell für den Fehlversuchsfall mit
  falschem Passwort (`it speichert weder das eingegebene klartext-passwort
  noch den passwort-hash im activity-log-eintrag bei falschem passwort`),
  der den **kompletten** `activity_logs`-Datensatz (alle Spalten über
  `json_encode($row)`, nicht nur die Spalten, die der Code laut Design
  füllen sollte) sowohl gegen das eingegebene falsche Passwort als auch
  gegen den tatsächlichen Passwort-Hash des Users prüft.
- [x] Bestehende `AuthenticationTest.php`/`AuthorizationTest.php` bleiben
  grün — Teil des vollständigen `composer test`-Laufs (1061 passed, siehe
  unten), keine Regression.
- [x] `composer qa` — grün.

### T05 — Zentraler 403-Hook

- [x] Jede 403-Antwort (Middleware- und `$this->authorize()`-Pfad) erzeugt
  genau einen Eintrag — `AuthorizationActivityLogTest.php` (zwei
  bestehende Cases).
- [x] HTTP-403-Antwort bleibt unverändert — **verschärft**: die
  ursprüngliche Prüfung (`assertJsonStructure(['message'])`) wäre auch
  grün geblieben, wenn zusätzliche Keys in die Antwort gelangt wären.
  Ersetzt durch eine Prüfung der exakten Fehlermeldung
  (`'This action is unauthorized.'`), der exakten Exception-Klasse
  (`Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException`)
  und der vollständigen, festen Menge an JSON-Top-Level-Keys
  (`['message', 'exception', 'file', 'line', 'trace']`). Ein echter
  Byte-für-Byte-Vergleich des kompletten Response-Bodys ist in dieser
  Umgebung **nicht sinnvoll möglich**: `APP_DEBUG=true` im Testing-Env
  (keine Override in `phpunit.xml`, geerbt aus `.env`) bettet einen
  vollständigen PHP-Stacktrace mit Datei/Zeile in die JSON-Antwort ein,
  der sich bei jeder unrelated Code-Änderung irgendwo im Request-Pfad
  ändert — ein Byte-Vergleich wäre dadurch strukturell flaky, unabhängig
  von diesem Change. Strukturell ist eine Verhaltensänderung durch
  `report()` ohnehin ausgeschlossen: `Illuminate\Foundation\Exceptions\Handler::reportThrowable()`
  (der `report()`-Callback-Pfad) und die Response-Rendering-Pipeline
  (`render()`) sind vollständig getrennte Codepfade — ein
  `reportable()`-Callback hat keinen Rückgabewert, der die Response
  beeinflusst.
  **Zusätzlich** empirisch verifiziert (Gegenprobe, siehe unten): Ohne
  `->stop()` bleibt die HTTP-Antwort tatsächlich identisch — die einzige
  beobachtbare Auswirkung ist zusätzliches Logging, nicht die Response.
- [x] Bestehende 403-Tests bleiben grün — vollständiger Suite-Lauf (1061
  passed), keine Regression.
- [x] **Neu:** Kein Logging-Rauschen im normalen Log-Kanal durch
  `stopIgnoring()` — `AuthorizationActivityLogTest.php::it schreibt bei
  einer abgelehnten autorisierung keinen zusätzlichen eintrag in den
  normalen log-kanal` (`Log::spy()` + `Log::shouldNotHaveReceived('error'
  /'warning'/'critical')`). **Gegenprobe durchgeführt** (siehe
  Ausführungs-Ergebnis unten): mit testweise entferntem `->stop()` in
  `backend/bootstrap/app.php` schlägt genau dieser Test zuverlässig fehl
  (`Log::error` wird einmal aufgerufen) — die Produktivcode-Änderung wurde
  danach sofort und vollständig rückgängig gemacht
  (`git status --porcelain backend/bootstrap/app.php` zeigt keine
  Abweichung mehr), kein Produktivcode-Commit enthält diese temporäre
  Änderung.
- [x] `composer qa` — grün.

### T06 — Retention

- [x] `model:prune` entfernt nur Einträge älter als
  `retention_days`, inkl. Grenzfall (`<=`) —
  `ActivityLogPruningTest.php` (zwei bestehende Cases).
- [x] Scheduler-Eintrag ist `schedule:run`-kompatibel, kein Daemon —
  `ActivityLogPruningTest.php::it listet den neuen scheduler-eintrag für
  model-prune auf activitylog auf` (`Artisan::call('schedule:list')`).
- [x] Bestehender `queue:prune-failed`-Eintrag unverändert — nicht
  separat durch einen eigenen Test abgedeckt, aber durch
  `php artisan schedule:list`-Diff indirekt verifizierbar; keine
  Code-Änderung an dieser Zeile laut Diff (`git diff` zeigt nur eine
  additive Zeile danach).
- [x] `composer qa` — grün.

## Ausführungs-Ergebnis

### Gezielter Lauf — nur `--group=activity-log` (nach Ergänzungen)

```
PASS  Tests\Unit\Models\ActivityLogTest (4 Tests)
PASS  Tests\Unit\Services\ActivityLogRecorderTest (4 Tests)
PASS  Tests\Feature\ActivityLogObserverTest (7 Tests)
PASS  Tests\Feature\ActivityLogPruningTest (3 Tests)
PASS  Tests\Feature\Api\AuthActivityLogTest (6 Tests)
PASS  Tests\Feature\Api\AuthorizationActivityLogTest (4 Tests)

Tests:    28 passed (... assertions)
```

(Lauf vor der letzten Observer-Ergänzung: 26 passed; nach Ergänzung der
`restored`/`forceDeleted`-Tests: 28 passed — genaue Zahl im finalen
`composer qa`-Lauf unten enthalten.)

### Gegenprobe T05 (Log-Rauschen-Test), Produktivcode temporär verändert, sofort zurückgesetzt

```
# backend/bootstrap/app.php: ->stop() testweise entfernt
FAIL  Tests\Feature\Api\AuthorizationActivityLogTest
  ⨯ it schreibt bei einer abgelehnten autorisierung keinen zusätzlichen…
  FAILED  InvalidCountException
  Method error(<Any Arguments>) from Mockery_...LogManager should be called
  exactly 0 times but called 1 times.
Tests:    1 failed, 3 passed (13 assertions)

# git status --porcelain backend/bootstrap/app.php  →  (leer, zurückgesetzt)
```

Das bestätigt: der neue Test erkennt die in `task-T05.notes.md`
beschriebene reale Regression (fehlendes `->stop()` → Log-Rauschen)
zuverlässig, ist also kein Scheinbeweis.

### `php artisan migrate:fresh` gegen lokale Docker-Postgres

```
Dropping all tables ........................................... 53.51ms DONE
...
2026_12_31_100000_create_activity_logs_table ................... 4.60ms DONE
```

Läuft fehlerfrei durch, inkl. aller Bestandsmigrationen bis zur neuen
`activity_logs`-Tabelle.

### Vollständiger `composer qa`-Lauf (final, nach allen Ergänzungen)

```
Pint (lint):        [OK] No errors
PHPStan (stan):     379 files, PASS
compat-check:       [OK] No errors
Pest (test):        3 skipped, 1061 passed (3344 assertions)
Duration: 39.36s
```

Die 3 "skipped" sind vorbestehende, nicht mit diesem Change
zusammenhängende Concurrency-`WARN`-Skips
(`InvoiceDunningRecorderConcurrencyTest`,
`InvoicePaymentRecorderConcurrencyTest`) — dokumentiertes SQLite-Limit
(fehlende echte Zeilensperren), kein Fehler dieses Changes.

Hinweis zur Umgebung: Die Pest-Suite läuft laut `phpunit.xml`
(`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`) immer gegen SQLite,
unabhängig von der `.env`-Konfiguration des PHP-Containers (dort
`pgsql`). Der separate `migrate:fresh`-Lauf oben deckt daher die
DB-Portabilität der Migration ab, nicht den vollständigen Testlauf gegen
Postgres/MySQL — das entspricht der bestehenden Projekt-Infrastruktur
(siehe oben zu `docker-compose.mysql.yml`).

## Sicherheitskritische Prüfung — Passwort-Redaktion

Eigenständig (nicht nur auf Basis der Dev-Notes) geprüft:

1. **Login-Fehlversuch mit falschem Passwort:** neuer Test in
   `AuthActivityLogTest.php` prüft den kompletten DB-Zeileninhalt (alle
   Spalten über `json_encode($row)`) auf Abwesenheit sowohl des
   eingegebenen Klartext-Passworts als auch des korrekten Passwort-Hashs
   des Users. Grün.
2. **Code-Pfad-Review:** `LogFailedLogin::handle()` liest laut
   `task-T04.notes.md`/Code-Inspektion nur `$event->user?->email ??
   $event->credentials['email']`, nie `$event->credentials['password']`.
   `recordSecurityEvent()` nimmt kein `$changes`-Array entgegen, das
   überhaupt einen Passwort-Schlüssel enthalten könnte — strukturell
   kann für Login/Logout/403 kein Passwort in `changes` landen (das Feld
   bleibt für diese Events immer `null`, siehe D5).
3. **`recordModelChange()`-Redaktion:** `ActivityLogRecorderTest.php`
   bestätigt, dass ein explizit übergebenes `password`-Attribut durch
   `'[REDACTED]'` ersetzt wird — der Schlüssel bleibt sichtbar (bewusst,
   siehe `design.md`), der Wert nicht.

Kein Hinweis auf eine Stelle, an der ein Passwort/Hash versehentlich in
`activity_logs` landen könnte.

## Fehler

Keine. Alle Tests (bestehend + ergänzt) grün, `composer qa` grün,
Migration gegen Postgres grün.

## Offene Hinweise (kein Blocker, aber dem Architekten zur Abnahme vorzulegen)

1. **MySQL-Portabilität lokal nicht nachvollziehbar getestet** —
   `docker-compose.mysql.yml` fehlt im Repo trotz Referenz in
   `CLAUDE.md` Abschnitt 7.1 (bereits bekannte, separat getriagte Lücke).
   Die GitHub-Actions-CI-Matrix deckt MySQL nach dem Push ab; das ist für
   diesen Change ausreichend, aber die in `CLAUDE.md` vorgeschriebene
   lokale Vorab-Versicherung war technisch nicht durchführbar.
2. **`restored()`/`forceDeleted()` des Observers** hatten vor dieser
   Test-Ergänzung keinerlei Abdeckung — geschlossen, siehe oben. Für
   zukünftige in `observed_models` eingetragene Models (Change 2) sollte
   das als Muster übernommen werden, falls diese Models `SoftDeletes`
   nutzen.
3. Der "byte-identische 403-Antwort"-Test aus der Aufgabenstellung wurde
   bewusst **nicht** als literaler String-Vergleich umgesetzt (Begründung
   siehe T05-Abschnitt oben) — stattdessen eine strukturell gleichwertige,
   aber nicht auf Stacktrace-Zeilen fragile Prüfung. Falls ein echter
   Byte-Vergleich gewünscht ist, müsste `APP_DEBUG=false` für diesen
   einen Test erzwungen werden (z. B. über `config(['app.debug' =>
   false])` im Test) — das wurde bewusst nicht gemacht, um nicht implizit
   ein von der restlichen Suite abweichendes Debug-Verhalten zu testen,
   das in Produktion ohnehin anders aussieht (dort ist `APP_DEBUG=false`).
