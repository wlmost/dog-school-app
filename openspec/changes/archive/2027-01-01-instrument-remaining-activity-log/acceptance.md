# Abnahme: instrument-remaining-activity-log

**Status:** bereit-für-user-review

## Prüfprotokoll

### 0. Strukturelle Validität

`openspec validate instrument-remaining-activity-log --strict` →
`Change 'instrument-remaining-activity-log' is valid`.

### 1. Vollständigkeit

Alle neun Tasks (T01–T09) in `tasks.md` sind mit `[x]` markiert; alle 22
Akzeptanzkriterien-Checkboxen im Dokument sind abgehakt, keine offene
Checkbox gefunden (`grep -c '\[ \]' tasks.md` → 0). `git log --oneline
main..HEAD` zeigt 13 Commits: 1 Spec-Commit (`a6855b9`), 9 Task-Commits
(`feat`/`test`), 2 Nacharbeits-Commits aus der Test-/Review-Schleife
(`a360c14` Mehrfach-Feld-Diff-Ergänzung, `0d1f5f9` Factory-State-Fix) und
1 Dokumentations-Commit (`4020dd5`). `git diff main...feature/instrument-remaining-activity-log
--stat` zeigt 36 geänderte Dateien: genau `backend/config/activitylog.php`
(Produktivcode), `backend/database/factories/DogDeletionRequestFactory.php`
(neu) + eine Ein-Zeilen-Anpassung an `DogRegistrationRequestFactory.php`,
17 Test-Dateien (14 neue Feature-Tests aus T03–T08, `SettingNotObservedTest.php`
aus T08, plus die angepasste `ActivityLogObserverTest.php`) und die
openspec-Artefakte — keine unerwarteten Dateien, keine Migration.

### 2. Spec-Konformität — Stichproben gegen Diff

- **`backend/config/activitylog.php`** (Diff gelesen, Ausschnitt
  Zeilen 49–75 im Review/Test-Report zitiert): `observed_models` enthält
  nach diesem Change 25 Einträge — die 11 aus `instrument-core-activity-log`
  plus genau die 14 in `proposal.md`/`tasks.md` T02 benannten
  Klassennamen, `Setting` fehlt wie vorgesehen. Deckt sich mit dem
  Spec-Delta (`specs/activity-log-infrastructure/spec.md`, Szenario
  "Die verbleibenden 14 Fachmodelle sind ab diesem Change ebenfalls
  beobachtet").
- **Spec-Delta-Szenario "`Setting` bleibt bewusst unbeobachtet"**: durch
  `SettingNotObservedTest.php` (T08) 1:1 abgedeckt, inkl. des in
  `design.md` benannten `smtp_password`-Sonderfalls — laut Test-Report
  doppelt abgesichert (`assertDatabaseMissing` + `expect()->toBe(0)`),
  auch für `create`/`update`/`delete`.
- **Kein Code außerhalb von Config/Factory/Tests angefasst** — der
  `git diff --stat` bestätigt das; `app/Observers/`, `app/Services/`
  sind nicht im Diff, wie in `proposal.md` angekündigt (generischer
  Mechanismus aus `instrument-core-activity-log`/`add-activity-log-infrastructure`
  greift ohne Code-Änderung).
- **DB-kritisch:** Jede Task trägt laut `tasks.md` explizit
  `DB-kritisch: NEIN`. Verifiziert: keine Datei unter
  `database/migrations/` im Diff — die in CLAUDE.md geforderte
  Migration-Prüfung entfällt strukturell, es gibt keine Migration.

### 3. Review-Befunde

- **Muss:** keine (`task-T01-T09.review.md`, Gesamtempfehlung "ok").
- **Sollte:** 4 Befunde, alle nachweislich behoben:
  1. Magic-String `User::factory(['role' => 'admin'])` statt
     `->admin()`-State in `DogDeletionRequestFactory.php` — behoben in
     Commit `0d1f5f9`, verifiziert: `grep -n "User::factory" backend/database/factories/DogDeletionRequestFactory.php`
     zeigt jetzt zweimal `User::factory()->admin()` (Zeilen 57, 69).
  2. Ungenaue `design.md`-Behauptung, `smtp_password` enthalte ein
     "echtes Geheimnis" — präzisiert in Commit `4020dd5`: `design.md`
     beschreibt jetzt korrekt den leeren Seed-Wert und begründet den
     `Setting`-Ausschluss über die Spaltenstruktur, nicht über einen
     falschen Seed-Beleg.
  3. Falsche Modellzahl-Rechnung ("27 Dateien") in `design.md` —
     korrigiert in Commit `4020dd5`: `design.md` Zeile 5 nennt jetzt
     korrekt 28 Dateien (25 beobachtet + 3 ausgeschlossen).
  4. Fehlender Abweichungs-Vermerk für `TrainingAttachment` (im
     Rollout-Plan Tier 3 nicht gelistet, hier zusätzlich aufgenommen) —
     ergänzt in Commit `4020dd5`: `design.md` Zeilen 56–61 dokumentieren
     die Abweichung jetzt explizit, analog zu Entscheidung D2 im
     Schwester-Change.
- **Könnte:** 1 Befund, bewusst offen, nicht blockierend: Bindestrich-Komposita
  in Pest-Group-Namen (`customer-credit`, `dog-attachment` etc.) — laut
  Review bereits im Schwester-Change etabliertes, konsistentes Muster,
  kein Handlungsbedarf.

### 4. Test-Ergebnisse

- Status laut `task-T01-T09.test-report.md`: alle-gruen.
- Eigener Nachvollzug: `docker compose exec php composer qa` erneut
  ausgeführt (finale Bestätigung vor Gate 2) — Pint: `PASS` (406 Dateien),
  PHPStan: 241/241 Dateien, `[OK] No errors`, compat-check: keine
  Verstoß-Ausgabe (exit 0), Pest: **1158 passed (3625 assertions), 3
  skipped** — identisch zu den im Test-Report dokumentierten Werten. Die
  3 Skips sind dieselben bekannten, vorbestehenden Concurrency-Tests
  (`InvoiceDunningRecorderConcurrencyTest`, `InvoicePaymentRecorderConcurrencyTest`),
  die eine echte MVCC-Datenbank brauchen und unter SQLite grundsätzlich
  übersprungen werden — nicht mit diesem Change zusammenhängend.
- Der Tester hat eine echte Testlücke gefunden und geschlossen — exakt
  dasselbe Muster wie beim Schwester-Change: Mehrfach-Feld-`update()`
  wurde bislang nur mit Einzel-Feld-Änderungen getestet. Zwei neue
  Testfälle (`CustomerCreditActivityLogTest`, `DogRegistrationRequestActivityLogTest`)
  belegen jetzt, dass bei gleichzeitiger Änderung mehrerer Spalten in
  einem `update()`-Aufruf tatsächlich alle geänderten Spalten im
  `changes`-Feld landen und unveränderte Spalten fehlen — kein
  Implementierungsfehler, reiner Abdeckungsgewinn (+2 Tests, 1156 → 1158).
- Kein ungetestetes Akzeptanzkriterium gefunden; T09s MySQL-Teilkriterium
  ist als strukturell unausführbar dokumentiert (siehe "Offen" unten),
  nicht stillschweigend übersprungen.

## Erfüllt

- Alle neun Tasks vollständig umgesetzt, abgehakt und einzeln durch
  Tests belegt; alle 14 vorgesehenen Fachmodelle (Tier 3 des
  Rollout-Plans) sowie die fehlende `DogDeletionRequestFactory` sind
  nachgezogen.
- `config('activitylog.observed_models')` enthält nach diesem Change
  genau 25 Models (11 + 14), `Setting` bleibt wie geplant und begründet
  ausgeschlossen — der generische Observer-Mechanismus funktioniert
  ohne jede weitere Code-Änderung, wie in `design.md` Entscheidung D1
  geplant und vom Skeptiker in `verification.md` vorab bestätigt.
- Alle vier "Sollte"-Befunde aus dem Review sind behoben (Commits
  `0d1f5f9`, `4020dd5`), keine "Muss"-Befunde aufgetreten.
- Finaler `composer qa`-Lauf (eigens in Docker wiederholt, nicht nur aus
  dem Test-Report übernommen) bestätigt: Pint, PHPStan, compat-check,
  Pest alle grün, identisches Ergebnis wie im Test-Report (1158 passed,
  3625 Assertionen, 3 bekannte Skips).
- Keine bestehenden Tests wurden durch die neue Instrumentierung
  gebrochen; die notwendige Anpassung an `ActivityLogObserverTest.php`
  (Negativbeispiel von `Announcement`, jetzt beobachtet, auf
  `InvoiceDeletionLog` umgestellt) wurde vom Tester kritisch geprüft und
  als Präzisierung statt Abschwächung verifiziert.
- Der bewusste `Setting`-Ausschluss ist sowohl inhaltlich (`design.md`)
  als auch durch einen expliziten Regressionstest (`SettingNotObservedTest.php`)
  abgesichert — inklusive eines konkreten Vorschlags für einen
  Folge-Change (`extend-activity-log-key-based-redaction`), falls
  `Setting` später doch beobachtet werden soll.

## Offen / Nacharbeit

- Keine blockierende Nacharbeit.
- **Bekannte, vorbestehende Infrastruktur-Lücke (kein Blocker, identisch
  zum Schwester-Change):** Der in CLAUDE.md Abschnitt 7.1 ("Vor
  User-Gate 2") geforderte lokale MySQL-Matrix-Lauf (`docker compose -f
  docker-compose.yml -f docker-compose.mysql.yml up -d && php artisan
  migrate:fresh && composer test`) konnte nicht durchgeführt werden,
  weil `docker-compose.mysql.yml` im Repo weiterhin nicht existiert
  (offene Triage `openspec/triage/20261215-1000-missing-local-mysql-compose.md`,
  verifiziert: Datei noch in `triage/`, nicht in `triage/archive/`).
  Dieser Change enthält **keine Migration** (reine Config-Erweiterung +
  1 Factory + Tests), daher ist das strukturelle Risiko gering; die
  MySQL-Abdeckung erfolgt stattdessen über die GitHub-Actions-CI-Matrix
  nach dem Push. Die Lücke betrifft alle Changes in diesem Projekt
  gleichermaßen und ist bereits separat getriagt — kein neuer Befund
  dieses Changes.
- Das eine "Könnte"-Befund aus dem Review (Bindestrich-Komposita in
  Pest-Group-Namen) bleibt bewusst offen, nicht blockierend — laut
  Reviewer bereits konsistentes, etabliertes Muster.
- **Bewusste fachliche Lücke, dokumentiert und getestet, kein
  Implementierungsfehler:** `Setting` bleibt unbeobachtet. Empfehlung
  für einen eigenständigen Folge-Change `extend-activity-log-key-based-redaction`
  (aus `design.md` übernommen), falls Einstellungsänderungen künftig
  auch protokolliert werden sollen — nicht Teil dieses Rollouts.
- **Rollout-Gesamtstand:** Dies ist der letzte (dritte) Teil-Change der
  Domänen-Instrumentierung des Admin-Aktivitätsprotokolls. Mit der
  Freigabe dieses Changes sind die ersten beiden von drei geplanten
  Changes vollständig umgesetzt und gemergt
  (`add-activity-log-infrastructure` bereits archiviert,
  `instrument-core-activity-log` als PR #109 gemergt auf `main`,
  dieser Change folgt als dritter). **Offen bleibt danach im
  Gesamt-Rollout nur noch Change 3, `add-admin-activity-log-page`
  (Lese-UI für das Audit-Log) — noch nicht begonnen, kein Teil dieses
  Changes.**

## Empfehlung an den User

Der Change ist inhaltlich und strukturell bereit für die Endabnahme
(User-Gate 2): alle neun Tasks erfüllt, alle vier "Sollte"-Befunde aus
dem Review nachweislich behoben, keine offenen "Muss"-Befunde, Tests
vollständig grün (1158 passed, 3625 Assertionen, eigens nochmal
verifiziert), Spec-Deltas decken sich mit dem implementierten Code.
Beim Gate 2 lohnt sich ein Blick auf `git diff
main...feature/instrument-remaining-activity-log` — insbesondere
`backend/config/activitylog.php` (die zentrale Produktivcode-Änderung)
und `openspec/changes/instrument-remaining-activity-log/design.md`,
Abschnitt "Bewusst ausgeschlossen: `Setting`" (bewusste fachliche
Entscheidung, die der User kennen sollte, bevor er freigibt). Nächster
Schritt nach Freigabe: `openspec archive instrument-remaining-activity-log`,
danach PR-Vorschlag. Damit wären zwei der drei Domänen-Rollout-Changes
vollständig abgeschlossen; für eine vollständige Audit-Trail-Abdeckung
fehlt danach noch die Entscheidung über Change 3
(`add-admin-activity-log-page`, Lese-UI) sowie optional der oben
genannte Folge-Change für `Setting`.
