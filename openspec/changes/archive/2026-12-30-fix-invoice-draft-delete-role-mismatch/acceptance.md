# Abnahme: fix-invoice-draft-delete-role-mismatch

**Status:** bereit-für-user-review

## Geprüft

- `openspec validate fix-invoice-draft-delete-role-mismatch --strict` →
  `Change 'fix-invoice-draft-delete-role-mismatch' is valid` (selbst
  erneut ausgeführt am 2026-12-30; war zuvor bereits von `dev-php`
  außerhalb der Sandbox nachgeholt und in `tasks.md` dokumentiert,
  Commit `a7cfbf9`).
- `tasks.md`: alle Tasks T01–T03 vollständig als erledigt markiert, alle
  Akzeptanzkriterien abgehakt.
- Finaler Diff `main...feature/fix-invoice-draft-delete-role-mismatch`
  gelesen und gegen `proposal.md`/`design.md` geprüft:
  - `backend/app/Policies/InvoicePolicy.php`: `delete()` exakt wie
    spezifiziert von `isAdmin()` auf `isAdminOrTrainer()` geändert,
    inkl. angepasstem Kommentar, Docblock unverändert — 1:1 Abgleich
    mit `design.md` bestätigt.
  - `backend/tests/Feature/InvoiceApiTest.php`: alter widersprüchlicher
    Test `'trainer cannot delete invoice'` ist vollständig entfernt. Vier
    neue Tests decken die Matrix ab: Trainer darf `draft` löschen (204,
    DB-Zeile weg), Trainer darf `sent` nicht löschen (403, Zeile bleibt),
    Kunde darf weder `draft` noch `sent` löschen (403, Zeile bleibt
    jeweils). Bestehende Admin-Tests unverändert.
  - Spec-Delta (`specs/invoice-status-lifecycle/spec.md`) gegen die
    Basis-Spec (`openspec/specs/invoice-status-lifecycle/spec.md:37-58`)
    abgeglichen: MODIFIED-Fassung ersetzt korrekt "ein Admin" durch "ein
    Admin oder Trainer" in beiden betroffenen Szenarien, restlicher Text
    identisch — Delta ist vollständig und passt zum finalen Code.
  - Keine Migration, kein raw SQL, keine Frontend-Änderung — deckt sich
    mit "Impact"/"Nicht betroffen" in `proposal.md`.
- Review (`task-T01.review.md`, gemeinsamer Bericht T01–T03):
  Gesamtempfehlung "ok", keine "Muss"-Befunde. Zwei "Sollte"-Befunde:
  (1) englische statt deutsche Testnamen bei den beiden Trainer-Tests —
  wurde nachträglich behoben (Commit `29091e7`, verifiziert im Diff:
  beide Testnamen sind jetzt deutsch/verb-erst); (2) fehlende
  `uses()->group(...)`-Zeile in der Testdatei — bewusst nicht
  nachgezogen, mit vertretbarer, dokumentierter Begründung (TESTING.md
  Abschnitt 7 ist an dieser Stelle doppeldeutig zwischen "neue Datei"
  und "neue Tests in bestehender Datei"; Datei hatte die Zeile bereits
  vor diesem Change nicht). Kein Blocker laut Reviewer, keine
  Einstufung als "Muss" ersichtlich, die dem widerspricht.
- Tests (`task-T02.test-report.md`): Status "alle-gruen". Tester hat
  eine echte Testlücke gefunden (kein Test für "Kunde darf nie löschen")
  und mit zwei zusätzlichen Tests geschlossen (Commit `3301993`). Voller
  Pest-Lauf: 1023 passed, 3 skipped (vorbestehende, projektfremde
  Concurrency-Tests, die eine echte MVCC-DB statt SQLite brauchen —
  nicht durch diesen Change verursacht). `composer qa`
  (Pint/PHPStan/PHPCompatibility/Pest) lief grün, wenn auch lokal via
  PHP 8.3 statt im Docker-Container (bekanntes, hier irrelevantes
  Container-Namenskollisions-Problem mit dem Haupt-Checkout, dokumentiert
  in `task-T02.test-report.md` — betrifft nur die Ausführungsumgebung,
  nicht SQLite-basierte Testlogik; kein DB-portabilitätsrelevanter Task,
  siehe unten).
- DB-/Migrations-Bezug (CLAUDE.md Abschnitt "Projektspezifische
  Workflow-Regeln"): kein DB-bezogener Task. Reine
  Eloquent-/Policy-Änderung über ein bereits vorhandenes Model-Attribut
  (`role`), kein raw SQL, keine Migration — automatisch
  MySQL-/Postgres-neutral. Kein Matrix-Test gegen Postgres nötig.
- PHP-Kompatibilität (CLAUDE.md Abschnitt 4.1): einziger Methodenaufruf-
  Austausch innerhalb einer bestehenden Boolean-Expression, keine
  8.3/8.4-Syntax. `declare(strict_types=1);` unverändert vorhanden.
- Offene fachliche Fragen für User-Gate 2: **keine.** `proposal.md` und
  `design.md` enthalten eine explizit dokumentierte Design-Entscheidung
  ("kein Ownership-Scoping auf einzelne Trainer"), die direkt aus der
  bereits vom User getroffenen Triage-Entscheidung ("Auch Trainer",
  ohne Einschränkung auf "eigene" Rechnungen) sowie aus der Konsistenz
  mit den fünf übrigen rollenbasierten Policy-Methoden
  (`update()`/`finalize()`/`cancel()`/`send()`/`remind()`, keine davon
  kennt Ownership-Scoping) abgeleitet ist — keine offene Rückfrage,
  sondern eine begründete, bereits getroffene Entscheidung. Das größere
  Hard-Delete-/Audit-Log-Thema ist bewusst als separater Change
  `add-invoice-cleanup-audit-log` ausgeklammert (siehe "Out of Scope")
  und nicht Gegenstand dieses User-Gate-2.

## Erfüllt

- Rollen-Mismatch zwischen Frontend-Sichtbarkeit und Backend-Policy für
  das Löschen von Entwurfsrechnungen ist behoben: Trainer können jetzt
  wie Admins eigene Entwurfsrechnungen löschen, nicht-draft-Rechnungen
  bleiben für beide Rollen gesperrt, Kunden bleibt das Löschen in jedem
  Status verwehrt.
- Alle drei Tasks (T01 Policy, T02 Tests, T03 Spec-Delta) vollständig
  und spec-konform umgesetzt.
- Testabdeckung ist nach Tester-Ergänzung vollständig (inkl. der zuvor
  fehlenden Kunden-Fälle), alle Tests grün.
- `openspec validate --strict` erfolgreich.

## Offen / Nacharbeit

- **Kein Blocker für Code/Spec.** Ein rein prozeduraler Punkt: die Datei
  `openspec/changes/fix-invoice-draft-delete-role-mismatch/task-T01.review.md`
  (gemeinsamer Reviewer-Bericht für T01–T03) ist im Worktree vorhanden,
  aber **nicht committet** (`git status` zeigt sie als untracked,
  `git log` findet keinen Commit, der sie einführt). Laut
  `~/.claude/WORKFLOW.md` Schritt 9 gehört sie zum Commit-Paper-Trail.
  Empfehlung: vor der Archivierung (Schritt 13) noch
  `git add openspec/changes/fix-invoice-draft-delete-role-mismatch/task-T01.review.md`
  + Commit nachholen, damit die Review-Historie Teil des PRs wird. Kein
  Entwickler-Agent nötig, reine Doku-Nacharbeit.
- Zwei "Sollte"-Befunde aus dem Review sind dokumentiert, nicht
  blockierend (siehe oben): einer behoben, einer bewusst offen gelassen
  mit nachvollziehbarer Begründung.

## Empfehlung an den User

Fachlich und technisch bereit für die Endabnahme (User-Gate 2). Vor dem
Archivieren bitte nur noch den fehlenden Commit für
`task-T01.review.md` nachholen (siehe "Offen / Nacharbeit") — das ist
kein Grund, die Freigabe zu verzögern, kann im selben Schritt wie die
Archivierungs-Commit erledigt werden.
