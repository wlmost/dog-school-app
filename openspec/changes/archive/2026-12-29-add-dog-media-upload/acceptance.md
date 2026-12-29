# Abnahme: add-dog-media-upload

**Status:** bereit-für-user-review

## Geprüft

- `openspec validate add-dog-media-upload --strict` → `Change 'add-dog-media-upload' is valid` (Exit 0).
- `tasks.md`: alle 22 Akzeptanzkriterien über T01-T04 abgehakt (`[x]`), keine offenen Checkboxen (`grep -n '\[ \]'` liefert keinen Treffer).
- `git diff --stat main...feature/add-dog-media-upload`: 37 Dateien geändert, deckt sich mit der in `proposal.md` "Impact" gelisteten Datei-Liste (neue Backend-Dateien: Migration, `DogAttachment`-Model, Controller, FormRequest, Resource, Policy, Factory, Feature-Test; geänderte Backend-Dateien: `routes/api.php`, `Dog.php`, `DogResource.php`, `DogController.php`; neue/geänderte Frontend-Dateien: `dogAttachments.ts`(+Test), `AttachmentList.vue`(+Test), `DogOverviewView.vue`(+Test); zusätzlich `TrainingLogsView.vue` — von T03 selbst entdeckte, im Design nicht vorhergesehene zweite Call-Site, rein auf Typebene angepasst, in `task-T03.notes.md` dokumentiert).
- Backend-QA final selbst ausgeführt (`docker compose exec php composer qa`, nach dem letzten Fix-Commit `488efe9`): Pint/Larastan/PHPCompatibility je `[OK] No errors`, Pest `1020 passed, 3 skipped` (die 3 Skips sind vorbestehende, dokumentierte Concurrency-Tests, die eine echte MVCC-DB brauchen — unabhängig von diesem Change).
- Frontend-Tests final selbst ausgeführt (`docker compose exec node npm run test -- --run`): `39 passed (39 Testdateien), 456 passed (456 Tests)` — deckt sich mit `test-report.md`.
- User-Entscheidungen vom 2026-12-29 gegen Code verifiziert:
  - **Getrenntes Model:** `App\Models\DogAttachment` + Migration `dog_attachments` (`backend/database/migrations/2026_12_29_100000_create_dog_attachments_table.php`) — eigenständig, kein Polymorphismus, `TrainingAttachment` unverändert.
  - **Zugriff/Sichtbarkeit Trainer+Admin:** Alle drei neuen Routen (`POST /dogs/{dog}/attachments`, `DELETE /dog-attachments/{dogAttachment}`, `GET /dog-attachments/{dogAttachment}/download`) liegen in derselben `Route::middleware('can:trainer')`-Gruppe wie die bestehende `/dogs/{dog}/overview`-Route (`backend/routes/api.php:132-137`). `DogAttachmentPolicy::create()`/`delete()` beide `$user->isAdminOrTrainer()`, **ohne** Uploader-Eigentümerschaftsprüfung (bewusster Unterschied zu `TrainingAttachmentPolicy`) — Code gelesen und bestätigt.
  - **Datei-Limits:** `StoreDogAttachmentRequest::MAX_SIZE_KB` = Bild 5120 KB (5 MB), Video 524288 KB (512 MB), Dokument 10240 KB (10 MB) — exakt wie in `design.md`/`proposal.md` final festgelegt. Zweistufige Validierung (Mime-Whitelist in `rules()`, kategorie-spezifisches Limit in `withValidator()`) wie geplant umgesetzt.
- Reviewer-/Tester-Befunde:
  - Alle vier Task-Reviews (`task-T01.review.md` bis `task-T04.review.md`) haben **"Gesamtempfehlung: ok"**, keine "Muss"-Befunde in irgendeiner Review.
  - Das einzige "Sollte" (`task-T02.review.md`, DRY-Duplikat `categoryFromMimeType()`/`getFileTypeFromMime()`) ist durch Commit `488efe9` behoben: `StoreDogAttachmentRequest::categoryFromMimeType()` ist jetzt `public`, der Controller ruft diese Methode auf statt einer eigenen Kopie — per Diff und erneutem `composer qa`-Lauf verifiziert.
  - Die verbleibenden "Könnte"-Hinweise (T01: kosmetische Pfadschema-Abweichung im Factory-Default; T02: englische statt deutsche Fehlermeldung an einem praktisch unerreichbaren Code-Pfad; T04: Hinweis auf künftig ggf. uneinheitlichen Fehler-UI-Stil) sind in den jeweiligen Reviews explizit als optionale Verbesserungen ohne Handlungsbedarf markiert — zu Recht nicht umgesetzt, kein Blocker.
  - `test-report.md`: Status "alle-gruen", alle Akzeptanzkriterien inkl. der drei kritischen Grenzfälle (exakte 512-MB-Grenze, Löschen durch fremden Trainer, Mime-Spoofing) sowie Migration gegen Postgres **und** MySQL 8.0 (Wegwerf-Container) verifiziert.
- Spec-Konformität: `specs/dog-media-upload/spec.md` (ADDED) und `specs/dog-team-overview/spec.md` (MODIFIED) stichprobenartig gegen Implementierung/Tests geprüft — Szenarien (Upload-Grenzen, Löschen durch fremden Trainer, Customer-403 auf allen drei Routen, Sortierung in `overview()`, Medien-Abschnitt in der UI) sind jeweils durch konkrete Tests in `DogAttachmentApiTest.php`, `DogApiTest.php` und `DogOverviewView.test.ts` abgedeckt.

## Erfüllt

- Getrenntes `DogAttachment`-Datenmodell, MySQL- und Postgres-kompatible Migration (nur Schema-Builder-Methoden, keine Postgres-/MySQL-spezifischen Konstrukte).
- Upload-/Lösch-/Download-Endpunkte mit `can:trainer`-Gate + Policy-Defense-in-Depth, exakt nach User-Entscheidung "alle Trainer und Admin, keine Uploader-Einschränkung beim Löschen".
- Datei-Limits exakt wie final entschieden (Bild 5 MB, Dokument 10 MB, Video 512 MB "best effort"), inkl. dokumentiertem und vom User akzeptiertem Shared-Hosting-Risiko bei PHP-INI-Werten.
- Team-Übersicht liefert `dog.attachments` sortiert, Medien-Platzhalter in `DogOverviewView.vue` durch echte Upload-/Galerie-/Lösch-Funktionalität ersetzt, ohne Full-Page-Reload nach Mutation.
- `AttachmentList.vue` sauber verallgemeinert (DRY/Interface Segregation), bestehender Trainings-Log-Anwendungsfall bleibt unverändert funktionsfähig (inkl. der selbst gefundenen zweiten Call-Site `TrainingLogsView.vue`).
- Reviewer-"Muss"-Befunde: keine offenen. Das einzige "Sollte" ist behoben. Backend- und Frontend-QA nach dem Fix-Commit erneut grün (von mir selbst verifiziert, nicht nur aus den Agentenberichten übernommen).
- `openspec validate --strict`: grün.

## Offen / Nacharbeit

- Keine. Die drei verbleibenden "Könnte"-Hinweise sind laut Reviewer explizit optional und ohne Handlungsbedarf für diesen Change; sie sind rein dokumentarisch in den jeweiligen `task-T0X.review.md` festgehalten.
- Hinweis zur Nachvollziehbarkeit (kein Blocker): `verification.md` (Skeptiker) spiegelt noch den Zwischenstand mit Video-Limit 50 MB wider, da der Skeptiker-Lauf vor der finalen User-Entscheidung vom 2026-12-29 (512 MB) stattfand. `proposal.md`, `design.md`, `tasks.md` und der Code sind durchgehend konsistent auf 512 MB — die Diskrepanz betrifft nur das ältere Skeptiker-Artefakt, nicht die aktuelle Spec oder Implementierung.

## Empfehlung an den User

Der Change ist vollständig, spec-konform, durchgängig getestet (Backend auf Postgres **und** MySQL, Frontend Lint/Test/Build) und frei von offenen "Muss"-Befunden. Empfehlung: Freigabe für User-Gate 2, danach `openspec archive add-dog-media-upload` und PR.
