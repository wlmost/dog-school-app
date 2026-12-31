# Abnahme: add-activity-log-infrastructure

**Status:** bereit-für-user-review

## Prüfprotokoll

### 0. Strukturelle Validität

`openspec validate add-activity-log-infrastructure --strict` → `Change 'add-activity-log-infrastructure' is valid` (vor **und** nach der unten beschriebenen Korrektur an `design.md`).

### 1. Vollständigkeit

Alle sechs Tasks (T01–T06) in `tasks.md` sind mit `[x]` markiert, und jedes Akzeptanzkriterium ist durch den Test-Report (`task-T01-T06.test-report.md`) mit einem konkreten Testfall belegt, nicht nur abgehakt (siehe Abschnitt "Akzeptanzkriterien-Abdeckung" dort, T01–T06 einzeln durchgegangen). `git diff main...feature/add-activity-log-infrastructure --stat` zeigt genau die in `tasks.md` je Task genannten Dateien plus die openspec-Artefakte — keine unerwarteten Dateien im Diff.

### 2. Spec-Konformität — Stichproben gegen Diff

- **`backend/config/activitylog.php`** (gelesen, voller Inhalt): `observed_models => []` — tatsächlich leer, wie von `proposal.md`/`design.md` D1 gefordert. Scope-Grenze zu Change 2 ist gewahrt, nicht nur behauptet.
- **`backend/bootstrap/app.php`** (Diff gelesen): enthält exakt `stopIgnoring(AuthorizationException::class)` + `report(...)->stop()`, keine Controller-Änderung, kein verändertes `can:admin`/`can:trainer`-Routing.
- **`backend/app/Http/Controllers/Api/AuthController.php`** (Diff gelesen): einzige Controller-Änderung ist der in `design.md` D2 angekündigte Logout-Einzeiler, inklusive Methoden-Injection `ActivityLogRecorder $recorder` (Review-Nachtrag aus `task-T04.notes.md`, Commit `555d9a1`) statt des ursprünglichen Service-Locators — deckt sich mit dem "Sollte"-Befund im Review.
- **DB-Portabilität:** Migration nutzt laut Reviewer- und Tester-Befund ausschließlich Schema-Builder-Methoden, kein `DB::raw()`, kein DB-`enum()` — konsistent mit `design.md` D5 und CLAUDE.md Abschnitt 4.2. `php artisan migrate:fresh` lief laut Test-Report gegen lokales Postgres fehlerfrei; MySQL wird durch die CI-Matrix abgedeckt (lokale MySQL-Absicherung technisch nicht möglich, siehe bekannte Infrastruktur-Lücke `project_missing_local_mysql_compose_triage` — kein Blocker für diesen Change, da CLAUDE.md-Anforderung durch CI erfüllt wird).

### 3. Review-Befunde

- **Muss:** keine.
- **Sollte:** 1 Befund (Service-Locator statt Methoden-Injection in `logout()`) — behoben, siehe Commit `555d9a1` und Nachtrag in `task-T04.notes.md`. Verifiziert im Diff: `logout(Request $request, ActivityLogRecorder $recorder)`.
- **Könnte:** 2 Befunde (Enum-Serialisierung im Error-Log-Context; Redaktions-Allowlist-Erweiterung für künftige Fachmodell-Attribute in Change 2) — bewusst offen gelassen, beide sind reine Verbesserungsvorschläge ohne Sicherheits-/Korrektheitsrelevanz für diesen Change, zweiter Punkt ist in `design.md` "Risiken/Trade-offs" bereits antizipiert. Nicht blockierend.

### 4. Test-Ergebnisse

- Status: alle-gruen. Vollständiger `composer qa`-Lauf: Pint, PHPStan (Larastan), compat-check, Pest — 1061 passed, 3 vorbestehende, unabhängige Concurrency-Skips (SQLite-Limit, dokumentiert).
- Tester hat über reine Abdeckungsprüfung hinaus zwei echte Gegenproben durchgeführt: (a) T05-Fix testweise rückgängig gemacht (`->stop()` entfernt) → dedizierter Log-Rauschen-Test schlägt zuverlässig fehl, danach sauber zurückgesetzt (`git status --porcelain` leer); (b) Lücken bei `restored()`/`forceDeleted()` des Observers identifiziert und mit zwei neuen Testfällen (über `Dog`, eines der beiden `SoftDeletes`-Models) geschlossen.
- Kein ungetestetes Akzeptanzkriterium gefunden.

## Erfüllt

- Alle sechs Tasks vollständig umgesetzt, abgehakt und einzeln durch Tests belegt.
- Die reale Architektur-Abweichung in T05 (`AuthorizationException` steht in Laravels `Handler::$internalDontReport`; ein reiner `report()`-Hook ohne `stopIgnoring()`/`->stop()` hätte nie funktioniert) ist **sowohl vom Reviewer als auch vom Tester unabhängig verifiziert** — gegen den Vendor-Code (`Handler.php:143-145`, `:335-344`; `ReportableHandler.php:67-72`) und empirisch per Gegenprobe (Test schlägt ohne den Fix nachweislich fehl). Die Korrektur ist notwendig und korrekt.
- `design.md` Entscheidung D3 wurde von mir (Architekt, Abnahme-Modus) entsprechend aktualisiert: der ursprüngliche, fehlerhafte reine `report()`-Code wurde durch die tatsächlich implementierte Fassung (`stopIgnoring()` + `->stop()`) ersetzt, mit einem erklärenden Korrektur-Hinweis für künftige Leser (Change 2/3), warum die ursprüngliche Fassung nicht funktioniert hätte. Reine Dokumentationskorrektur, kein Code geändert. `openspec validate --strict` bleibt nach der Änderung grün.
- `config('activitylog.observed_models')` ist tatsächlich leer — Scope-Grenze zu Change 2 (`instrument-domain-activity-log`) ist im Code, nicht nur in der Spec, eingehalten.
- Der einzige "Sollte"-Befund des Reviewers (Service-Locator in `logout()`) wurde noch während der Implementierungsphase behoben, bevor der Change zur Abnahme kam.
- DB-Portabilität, PHP-8.2-Konformität und die "keine Controller-Änderung außer dem einen dokumentierten Logout-Einzeiler"-Linie sind durchgehend eingehalten.

## Offen / Nacharbeit

- Keine blockierende Nacharbeit.
- Zur Kenntnisnahme (kein Blocker, bereits vom Tester dokumentiert): lokale MySQL-Portabilitätsprüfung für T01 war wegen der fehlenden `docker-compose.mysql.yml` nicht durchführbar (bekannte, separat getriagte Infrastruktur-Lücke, siehe Projekt-Memory `project_missing_local_mysql_compose_triage`). Die GitHub-Actions-CI-Matrix deckt MySQL nach dem Push ab.
- Die beiden "Könnte"-Befunde aus dem Review (Enum-Serialisierung im Log-Context; Redaktions-Allowlist für Change 2) bleiben bewusst offen und sind für Change 2 (`instrument-domain-activity-log`) als Erinnerung vermerkt — kein Handlungsbedarf für diesen Change.

## Empfehlung an den User

Der Change ist inhaltlich und strukturell bereit für die Endabnahme (User-Gate 2): alle Tasks erfüllt, keine offenen "Muss"-Befunde, Tests vollständig grün inklusive zweier echter Gegenproben, Scope-Grenze zu Change 2 eingehalten, und die einzige reale Architektur-Abweichung (T05) ist doppelt verifiziert und jetzt auch in `design.md` korrekt dokumentiert. Nächster Schritt nach Freigabe: `openspec archive add-activity-log-infrastructure`, danach Zuschnitt von Change 2 (`instrument-domain-activity-log`) gemäß `rollout-plan.md`.
