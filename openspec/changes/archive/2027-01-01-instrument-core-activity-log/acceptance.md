# Abnahme: instrument-core-activity-log

**Status:** bereit-für-user-review

## Prüfprotokoll

### 0. Strukturelle Validität

`openspec validate instrument-core-activity-log --strict` → `Change 'instrument-core-activity-log' is valid`.

### 1. Vollständigkeit

Alle sieben Tasks (T01–T07) in `tasks.md` sind mit `[x]` markiert, jedes
Akzeptanzkriterium ist im `task-T01-T07.test-report.md` mit einem konkreten
Testfall/einer konkreten Fundstelle belegt, nicht nur abgehakt. `git log
--oneline main..HEAD` zeigt 10 Commits: 1 Spec-Commit, 7 Task-Commits
(`feat`), 2 Nacharbeits-Commits aus der Test-/Review-Schleife
(`9f9735b` Mehrfach-Feld-Diff-Ergänzung, `592a053` Magic-String-Fix). `git
diff main...feature/instrument-core-activity-log --stat` zeigt 29 geänderte
Dateien: genau `backend/config/activitylog.php` (Produktivcode), 14
Test-Dateien (11 neue + 3 angepasste Bestandsdateien) und die
openspec-Artefakte — keine unerwarteten Dateien.

### 2. Spec-Konformität — Stichproben gegen Diff

- **`backend/config/activitylog.php`** (voller Inhalt gelesen): `observed_models`
  enthält exakt die 11 in `proposal.md`/`tasks.md` T01 genannten
  Klassennamen, alphabetisch, keine weiteren. `redacted_attributes` enthält
  `['password', 'remember_token', 'bank_iban', 'bank_bic']`. Der
  Kommentarblock über `observed_models` wurde korrekt von "Intentionally
  empty" auf den tatsächlichen Stand (11 von 25 Kandidaten-Models
  beobachtet, Rest folgt in `instrument-remaining-activity-log`)
  aktualisiert. Deckt sich wortgleich mit `design.md`/`proposal.md` und dem
  Spec-Delta in `specs/activity-log-infrastructure/spec.md`.
- **Kein Code in `app/Observers/`, `app/Services/`, `app/Providers/`
  angefasst** — wie in `proposal.md` angekündigt; der Diff bestätigt das
  (`git diff --stat` zeigt diese Verzeichnisse nicht).
- **Spec-Delta-Szenarien** (`specs/activity-log-infrastructure/spec.md`):
  "11 Models beobachtet", "Restliche Fachmodelle weiterhin nicht
  beobachtet", "SEPA-Bankdaten redigiert", "Rollenänderung unredigiert
  sichtbar" — jedes dieser Szenarien hat eine 1:1-Entsprechung in den
  neuen Testfällen laut Test-Report (T01, T05, T06).
- **DB-kritisch:** Dieser Change enthält laut `tasks.md` für jede Task
  explizit `DB-kritisch: NEIN` (reine Config-Erweiterung, keine Migration,
  keine raw SQL). Verifiziert: `git diff --stat` enthält keine Datei unter
  `database/migrations/`. Damit entfällt die in CLAUDE.md Abschnitt
  "Projektspezifische Workflow-Regeln" geforderte MySQL/Postgres-Migration-Prüfung
  strukturell — es gibt keine Migration zu prüfen.

### 3. Review-Befunde

- **Muss:** keine (`task-T01-T07.review.md`, Gesamtempfehlung "ok").
- **Sollte:** 3 Befunde (Magic-String-Statuswerte statt Factory-States in
  `BookingActivityLogTest.php`, `CourseRunActivityLogTest.php`,
  `PaymentActivityLogTest.php`) — alle drei behoben in Commit `592a053`,
  verifiziert im Diff: `Booking::factory()->confirmed()->make()->status`,
  `CourseRun::factory()->completed()->make()->status`,
  `Payment::factory()->pending()->create(...)` ersetzen die Literale.
- **Könnte:** 2 Befunde, beide bewusst offen gelassen, nicht blockierend:
  1. Die Pest-Group-Konvention (`'domain', '<entität>'` statt
     `'activity-log'`) ist sinnvoll, aber in `TESTING.md` noch nicht
     offiziell dokumentiert — Kandidat für eine `TESTING.md`-Ergänzung vor
     `instrument-remaining-activity-log`.
  2. Kein dedizierter Testfall für die Redaktion von `remember_token`
     (nur `password` ist getestet, obwohl beide in derselben Config-Liste
     stehen) — günstiger zusätzlicher Regressionsschutz, aber vom
     Spec-Delta nicht gefordert.

### 4. Test-Ergebnisse

- Status laut `task-T01-T07.test-report.md`: alle-gruen.
- Eigener Nachvollzug: `docker compose exec php composer qa` erneut
  ausgeführt (finale Bestätigung vor Gate 2) — Pint: `[OK] No errors`,
  PHPStan: 240/240 Dateien, `[OK] No errors`, compat-check: keine Ausgabe
  (= keine 8.3/8.4-Verstöße), Pest: **1105 passed (3472 assertions), 3
  skipped**. Die 3 Skips sind dieselben bekannten, vorbestehenden
  Concurrency-Tests (`InvoiceDunningRecorderConcurrencyTest`,
  `InvoicePaymentRecorderConcurrencyTest`), die eine echte MVCC-Datenbank
  brauchen und unter SQLite grundsätzlich übersprungen werden — nicht mit
  diesem Change zusammenhängend.
- Der Tester hat eine echte Testlücke gefunden und geschlossen
  (Mehrfach-Feld-`update()` — beweist, dass bei gleichzeitiger Änderung
  mehrerer Spalten tatsächlich alle im `changes`-Feld landen, nicht nur
  eine). Zusätzlich wurden die drei angepassten Bestandstests
  (`ActivityLogObserverTest`, `AuthActivityLogTest`,
  `AuthorizationActivityLogTest`) kritisch gegen Abschwächung geprüft —
  Ergebnis: Präzisierung, keine Verwässerung.
- Kein ungetestetes Akzeptanzkriterium gefunden.

## Erfüllt

- Alle sieben Tasks vollständig umgesetzt, abgehakt und einzeln durch
  Tests belegt.
- `config('activitylog.observed_models')` enthält jetzt exakt die 11 im
  Auftrag benannten Models; der generische Observer-Mechanismus aus
  `add-activity-log-infrastructure` (bereits produktiv) funktioniert ohne
  jede Code-Änderung — wie in `design.md` Entscheidung D1/D3 geplant und
  durch `verification.md` des Skeptikers vorab bestätigt.
- Zwei sicherheitsrelevante Redaktions-/Sichtbarkeits-Nachweise sind
  explizit getestet: `bank_iban`/`bank_bic` werden redigiert (`bank_account_holder`
  bewusst nicht), `User.role`-Änderungen bleiben unredigiert sichtbar
  (Nachvollziehbarkeit von Rollenänderungen war explizite Anforderung).
- Alle drei "Sollte"-Befunde aus dem Review sind behoben (Commit
  `592a053`), keine "Muss"-Befunde aufgetreten.
- Finaler `composer qa`-Lauf (eigens in Docker wiederholt, nicht nur aus
  dem Test-Report übernommen) bestätigt: Pint, PHPStan, compat-check,
  Pest alle grün, identisches Ergebnis wie im Test-Report (1105
  passed, 3 bekannte Skips).
- Keine bestehenden Tests wurden durch die neue Instrumentierung
  gebrochen; die drei notwendigen Anpassungen an Bestandstests
  (`ActivityLogObserverTest`, `AuthActivityLogTest`,
  `AuthorizationActivityLogTest`) sind nachvollziehbar durch die neue,
  gewollte Nebenwirkung begründet (z. B. `User`/`Customer`-`created`-Einträge
  durch Test-Setup) und wurden vom Tester als Präzisierung statt
  Abschwächung verifiziert.

## Offen / Nacharbeit

- Keine blockierende Nacharbeit.
- **Bekannte, vorbestehende Infrastruktur-Lücke (kein Blocker):** Der in
  CLAUDE.md Abschnitt 7.1 ("Vor User-Gate 2") geforderte lokale
  MySQL-Matrix-Lauf (`docker compose -f docker-compose.yml -f
  docker-compose.mysql.yml up -d && php artisan migrate:fresh && composer
  test`) konnte nicht durchgeführt werden, weil `docker-compose.mysql.yml`
  im Repo nicht existiert (offene Triage
  `openspec/triage/20261215-1000-missing-local-mysql-compose.md`). Dieser
  Change enthält **keine Migration** (reine Config-Erweiterung), daher ist
  das strukturelle Risiko gering; die MySQL-Abdeckung erfolgt stattdessen
  über die GitHub-Actions-CI-Matrix nach dem Push (`add-db-matrix-ci`).
  Die Lücke betrifft alle Changes in diesem Projekt gleichermaßen und ist
  bereits separat getriagt — kein neuer Befund dieses Changes.
- Die beiden "Könnte"-Befunde aus dem Review (Pest-Group-Konvention noch
  nicht in `TESTING.md` dokumentiert; fehlender `remember_token`-Redaktionstest)
  bleiben bewusst offen und sind als optionale Folgearbeit vermerkt —
  insbesondere die `TESTING.md`-Dokumentation der Group-Konvention ist ein
  guter Kandidat, bevor `instrument-remaining-activity-log` dasselbe Muster
  für 14 weitere Models fortsetzt.
- **Bekannte Dokumentations-Ungenauigkeit** (vom Skeptiker in
  `verification.md` bereits als nicht-blockierend eingestuft): `design.md`
  nennt "27 Dateien" in `backend/app/Models/`, tatsächlich sind es 28 —
  betrifft nur die Modellzahl-Buchhaltung im Fließtext, nicht die konkrete,
  einzeln verifizierte 11er-Liste dieses Changes. Rein kosmetisch, keine
  Korrektur erforderlich.

## Empfehlung an den User

Der Change ist inhaltlich und strukturell bereit für die Endabnahme
(User-Gate 2): alle sieben Tasks erfüllt, keine offenen "Muss"- oder
"Sollte"-Befunde, Tests vollständig grün (1105 passed, eigens nochmal
verifiziert), Spec-Deltas decken sich mit dem implementierten Code. Beim
Gate 2 lohnt sich ein Blick auf `git diff main...feature/instrument-core-activity-log`
— insbesondere `backend/config/activitylog.php` (die einzige
Produktivcode-Änderung) und stichprobenartig 1–2 der neuen
`*ActivityLogTest.php`-Dateien. Nächster Schritt nach Freigabe: `openspec
archive instrument-core-activity-log`, danach PR-Vorschlag. Der
Schwester-Change `instrument-remaining-activity-log` bleibt unberührt und
wartet auf seinen eigenen Durchlauf.
