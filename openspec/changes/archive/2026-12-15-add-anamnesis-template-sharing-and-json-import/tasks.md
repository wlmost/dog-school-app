## 1. Datenbank (DB-kritisch)

### T01: Migration `anamnesis_template_shares`
- **Agent:** dev-php
- **Dateien:** `backend/database/migrations/<ts>_create_anamnesis_template_shares_table.php`
- **Abhängigkeiten:** keine
- **DB-kritisch:** JA — neue Tabelle. Siehe `design.md`, Teil B,
  Entscheidung 1, für die vollständige Kompatibilitäts-Begründung
  (ausschließlich `foreignId()->constrained()` + zusammengesetzter
  `unique()`-Index, keine Postgres-/MySQL-Sonderkonstrukte).
- **Beschreibung:** Migration anlegen mit `anamnesis_template_id`
  (`foreignId()->constrained()->onDelete('cascade')`), `trainer_id`
  (`foreignId()->constrained('users')->onDelete('cascade')`),
  `timestamps()`, zusammengesetztem `unique(['anamnesis_template_id',
  'trainer_id'])`. Kein Daten-Backfill nötig (additive, leere Tabelle).
- **Akzeptanzkriterien:**
  - [x] `php artisan migrate` läuft fehlerfrei in der lokalen
        Postgres-Docker-Umgebung.
  - [x] `docker compose -f docker-compose.yml -f docker-compose.mysql.yml up -d`
        + `php artisan migrate:fresh` läuft fehlerfrei gegen MySQL
        (`CLAUDE.md` Abschnitt 7.1). **Hinweis:** `docker-compose.mysql.yml`
        existiert nicht im Repo (siehe `task-T01.notes.md`); verifiziert
        stattdessen mit einem äquivalenten, nicht-committeten
        MySQL-8.0-Container (identische Parameter wie die CI-Matrix,
        `.github/workflows/ci.yml:21-45`). Dabei wurde ein echter
        MySQL-spezifischer Fehler gefunden und behoben (Index-Name > 64
        Zeichen) — siehe Notes.
  - [x] `down()` (`dropIfExists`) funktioniert auf beiden Treibern.
  - [x] Unique-Constraint verhindert doppelte Freigabe
        (`anamnesis_template_id` + `trainer_id`) auf beiden Treibern.

## 2. Backend — Gemeinsame Grundlage (Policy-Fix, geteilte Validierung)

### T02: `AnamnesisTemplatePolicy` korrigieren
- **Agent:** dev-php
- **Dateien:** `backend/app/Policies/AnamnesisTemplatePolicy.php`
- **Abhängigkeiten:** T06 (benötigt `sharedWithTrainers`-Relation für
  `view()`; T06 selbst hängt nur von T01 ab — Korrektur: die Architekten-
  Notiz referenzierte fälschlich T04, siehe Review-Hinweis vor T02-Start)
- **Beschreibung:** Vollständige Korrektur gemäß `design.md`, Abschnitt
  "Pre-existing Policy-Bugs": `viewAny()` → `true` für jeden
  authentifizierten Nutzer; `view()` → Admin immer, `is_default` immer,
  eigene Vorlage des Trainers, oder per `sharedWithTrainers` freigegebene
  Vorlage; `create()` → `$user->isAdminOrTrainer()`; `update()`/`delete()`
  → Admin nur für eigene (`trainer_id === null`) Vorlagen, Trainer nur für
  eigene (`trainer_id === $user->id`).
- **Akzeptanzkriterien:**
  - [x] Admin: `GET /anamnesis-templates` → 200 (vorher 403).
  - [x] Admin: `GET /anamnesis-templates/{id}` für eine beliebige Vorlage
        → 200 (vorher 403).
  - [x] Admin: `PUT`/`DELETE` auf eine selbst angelegte Default-Vorlage
        (`trainer_id = null`) → 200/204 (vorher 403).
  - [x] Admin: `PUT`/`DELETE` auf eine fremde Trainer-Vorlage → 403.
  - [x] Trainer A: `GET /anamnesis-templates/{id}` auf eine private
        Vorlage von Trainer B, **ohne** Freigabe → 403 (vorher 200, Bug).
  - [x] Trainer A: `GET /anamnesis-templates/{id}` auf eine private
        Vorlage von Trainer B, **mit** Freigabe (via `sharedWithTrainers`)
        → 200.
  - [x] Customer: `GET /anamnesis-templates/{id}` auf eine private
        Trainer-Vorlage → 403 (vorher 200, Bug); auf eine Default-Vorlage
        → 200 (unverändert).
  - [x] Trainer: `PUT`/`DELETE` auf eine an ihn freigegebene, fremde
        Vorlage → 403 (Freigabe gewährt nur Lesezugriff).
  - [x] Bestehende Tests zu `index()`/`show()` (sofern vorhanden) bleiben
        grün oder werden bewusst an das neue Soll-Verhalten angepasst.

### T03: `AnamnesisTemplatePayload`-Support-Klasse + Refactoring von Store/Update
- **Agent:** dev-php
- **Dateien:** `backend/app/Support/AnamnesisTemplatePayload.php` (neu),
  `backend/app/Http/Requests/StoreAnamnesisTemplateRequest.php`,
  `backend/app/Http/Requests/UpdateAnamnesisTemplateRequest.php`
- **Abhängigkeiten:** keine
- **Beschreibung:** Neue Klasse `AnamnesisTemplatePayload` mit statischen
  Methoden `rules(): array` (bestehende Feld-Validierung **ohne**
  `isDefault`, zusätzlich `'questions' => ['array', 'max:100']`, siehe
  `design.md` Teil A, Entscheidung 2+4) und `mapToAttributes(array
  $validated): array` (camelCase→snake_case-Mapping, liefert `name`,
  `description`, `questions` — **kein** `trainer_id`/`is_default`, die
  werden jetzt zentral in T05 serverseitig gesetzt). Beide bestehenden
  FormRequests nutzen diese Klasse statt eigener Regel-/Mapping-Kopien.
  `isDefault` wird aus `UpdateAnamnesisTemplateRequest::rules()` und
  `::validatedSnakeCase()` vollständig entfernt (kein `is_default`-Update
  nach Erstellung mehr möglich).
- **Akzeptanzkriterien:**
  - [x] `POST /anamnesis-templates` mit `isDefault: true` im Body (als
        Trainer) führt **nicht** zu `is_default = true` in der DB.
  - [x] `PUT /anamnesis-templates/{id}` mit `isDefault: true` im Body
        (als Trainer, Eigentümer) ändert `is_default` **nicht**.
  - [x] `POST /anamnesis-templates` mit mehr als 100 Fragen → HTTP 422.
  - [x] Bestehende Tests zu `questions`-Sync (siehe
        `specs/anamnesis-template-management/spec.md`) bleiben grün —
        das Mapping-Verhalten für `questions[]` ändert sich inhaltlich
        nicht, nur der Ort der Definition.
  - [x] Kein verbleibender Codepfad liest `isDefault`/`is_default` direkt
        aus einem Request-Body (`composer stan`/Review bestätigt).

## 3. Backend — Teil A: JSON-Upload

### T04: `AnamnesisTemplateImportException` + `AnamnesisTemplateImportParser`
- **Agent:** dev-php
- **Dateien:** `backend/app/Exceptions/AnamnesisTemplateImportException.php`
  (neu), `backend/app/Services/AnamnesisTemplateImportParser.php` (neu)
- **Abhängigkeiten:** T03 (nutzt `AnamnesisTemplatePayload::rules()`/
  `::mapToAttributes()`)
- **Beschreibung:** Eigene Exception-Klasse (`extends
  \RuntimeException`, Präzedenzfall `InvoiceOverpaymentException`,
  `CLAUDE.md` Abschnitt 6). Parser-Service liest `UploadedFile::get()`
  (kein `Storage::put()`), dekodiert mit `json_decode(..., true, 512,
  JSON_THROW_ON_ERROR)` in try/catch gegen `\JsonException`
  (`json_validate()` ist laut `CLAUDE.md` Abschnitt 4.1 verboten, PHP
  8.3+), validiert das dekodierte Array gegen
  `AnamnesisTemplatePayload::rules()` via `Validator::make()`, wirft bei
  Fehlern `AnamnesisTemplateImportException` mit sprechender Nachricht,
  liefert sonst `AnamnesisTemplatePayload::mapToAttributes(...)`.
- **Akzeptanzkriterien:**
  - [x] Ungültiges JSON (Syntaxfehler) → `AnamnesisTemplateImportException`
        mit Nachricht "kein gültiges JSON" o. ä.
  - [x] Valides JSON, aber falsches Schema (z. B. `name` fehlt) →
        `AnamnesisTemplateImportException` mit Validierungs-Detail.
  - [x] Valides JSON im bekannten Schema → liefert Array mit `name`,
        `description`, `questions` im snake_case-Format, identisch zur
        bestehenden `store()`-Pipeline.
  - [x] Kein Aufruf von `json_validate()` im Diff (PHPCompatibility/
        `composer compat-check` bestätigt PHP-8.2-Konformität).
  - [x] Unit-Test deckt beide Fehlerfälle und den Erfolgsfall ab.

### T05: `AnamnesisTemplateController` — `import()`-Endpunkt + rollenbasierte Herkunft
- **Agent:** dev-php
- **Dateien:** `backend/app/Http/Controllers/AnamnesisTemplateController.php`,
  `backend/app/Http/Requests/ImportAnamnesisTemplateRequest.php` (neu),
  `backend/routes/api.php`
- **Abhängigkeiten:** T02, T03, T04
- **Beschreibung:** `ImportAnamnesisTemplateRequest` (`file`-Feld,
  `['required', 'file', 'max:1024']` — 1 MB, siehe `design.md` Teil A,
  Entscheidung 2 — bewusst **ohne** `mimes:json`-Regel, Begründung siehe
  `design.md`). Neue Route `POST /api/v1/anamnesis-templates/import`
  neben dem bestehenden `apiResource('anamnesis-templates', ...)`-Eintrag
  (`routes/api.php:152`). Neue private Methode
  `createTemplateWithQuestions(array $data, User $user):
  AnamnesisTemplate` (gemeinsam für `store()` und `import()`, setzt
  `trainer_id`/`is_default` ausschließlich aus `$user->isAdmin()` ab,
  siehe `design.md` Teil A, Entscheidung 6). `store()` wird auf diese
  gemeinsame Methode umgestellt. `import()` ruft
  `$this->authorize('create', AnamnesisTemplate::class)`, danach den
  Parser aus T04, fängt `AnamnesisTemplateImportException` und liefert
  HTTP 422 mit der Fehlermeldung.
- **Akzeptanzkriterien:**
  - [x] Admin lädt valide JSON-Datei hoch → HTTP 201, `trainer_id =
        null`, `is_default = true`.
  - [x] Trainer lädt valide JSON-Datei hoch → HTTP 201, `trainer_id =
        <eigene ID>`, `is_default = false`.
  - [x] Customer lädt JSON-Datei hoch → HTTP 403 (`create`-Policy
        verweigert).
  - [x] Datei > 1 MB → HTTP 422 (Validierungsfehler auf `file`).
  - [x] Datei mit ungültigem JSON-Inhalt → HTTP 422 mit verständlicher
        Fehlermeldung (keine 500er).
  - [x] Nach dem Request existiert **keine** Datei im Storage-Verzeichnis
        (`Storage::disk(...)->allFiles()` im Test bleibt unverändert/leer
        — Regressionsschutz gegen versehentliches `Storage::put()`).
  - [x] `POST /anamnesis-templates` (bestehender Endpunkt) funktioniert
        nach dem Refactoring unverändert für Trainer und neu auch für
        Admin (vorher 403 für Admin, siehe T02).
  - [x] `composer qa` (lint + stan + compat-check + pest) läuft grün.

## 4. Backend — Teil B: Freigabe-Modell

### T06: `AnamnesisTemplate::sharedWithTrainers()`-Relation
- **Agent:** dev-php
- **Dateien:** `backend/app/Models/AnamnesisTemplate.php`
- **Abhängigkeiten:** T01
- **Beschreibung:** `belongsToMany(User::class,
  'anamnesis_template_shares', 'anamnesis_template_id',
  'trainer_id')->withTimestamps()`, siehe `design.md` Teil B,
  Entscheidung 2. Kein eigenes Pivot-Model (YAGNI).
- **Akzeptanzkriterien:**
  - [x] `$template->sharedWithTrainers` liefert die freigegebenen
        `User`-Instanzen (Rolle `trainer`).
  - [x] `$template->sharedWithTrainers()->sync([...])`/`attach()`/
        `detach()` funktionieren wie erwartet (Unit-Test).

### T07: Sync-Endpunkt für Freigaben
- **Agent:** dev-php
- **Dateien:** `backend/app/Http/Controllers/AnamnesisTemplateController.php`,
  `backend/app/Http/Requests/SyncAnamnesisTemplateSharesRequest.php`
  (neu), `backend/routes/api.php`
- **Abhängigkeiten:** T02, T06
- **Beschreibung:** Neue Route `PUT
  /api/v1/anamnesis-templates/{anamnesisTemplate}/shares`. Request
  validiert `trainerIds` (`present`, `array`, jedes Element `integer` +
  `Rule::exists('users', 'id')->where('role', 'trainer')`). Controller-
  Methode `syncShares()`: `$this->authorize('update', $anamnesisTemplate)`,
  `abort_if($anamnesisTemplate->is_default, 422, ...)` (Standard-Vorlagen
  nicht freigebbar, siehe `design.md` Teil B, Non-Goals), danach
  `sync()` und Response mit geladener `sharedWithTrainers`-Relation.
- **Akzeptanzkriterien:**
  - [x] Eigentümer-Trainer kann `trainerIds` setzen → HTTP 200, Freigabe
        in der Pivot-Tabelle persistiert.
  - [x] Erneuter Aufruf mit anderer `trainerIds`-Liste ersetzt den
        kompletten Freigabe-Satz (alte Einträge werden entfernt, die
        nicht mehr in der neuen Liste sind).
  - [x] Fremder Trainer (nicht Eigentümer) → HTTP 403.
  - [x] Aufruf auf eine `is_default`-Vorlage → HTTP 422.
  - [x] `trainerIds` enthält eine Customer- oder Admin-ID → HTTP 422
        (Validierungsfehler, `exists`-Regel mit Rollen-Constraint greift).
  - [x] Admin (nicht Eigentümer der konkreten Trainer-Vorlage) → HTTP 403
        (Freigabe bleibt Trainer-Ersteller-exklusiv, auch für Admin).

### T08: Sichtbarkeitserweiterung in `index()` + `AnamnesisTemplateResource`
- **Agent:** dev-php
- **Dateien:** `backend/app/Http/Controllers/AnamnesisTemplateController.php`,
  `backend/app/Http/Resources/AnamnesisTemplateResource.php`
- **Abhängigkeiten:** T06
- **Beschreibung:** `index()`-Query für Trainer um
  `orWhereHas('sharedWithTrainers', fn ($q) => $q->where('users.id',
  $user->id))` erweitern (siehe `design.md` Teil B, Entscheidung 4).
  `AnamnesisTemplateResource` um bedingtes `sharedWithTrainerIds`-Feld
  erweitern (nur sichtbar für Eigentümer-Trainer oder Admin, siehe
  `design.md` Teil B, Entscheidung 5). `show()` lädt zusätzlich
  `sharedWithTrainers`; `index()` lädt die Relation **nicht** (N+1-
  Vermeidung).
  **Kein zusätzlicher Lese-Endpunkt** für den Freigabe-Status — das
  Frontend nutzt den bestehenden `show()`-Response.
- **Akzeptanzkriterien:**
  - [x] Trainer B sieht eine ihm freigegebene Vorlage von Trainer A in
        `GET /anamnesis-templates` (Liste).
  - [x] Trainer C (ohne Freigabe) sieht dieselbe Vorlage **nicht** in der
        Liste.
  - [x] `GET /anamnesis-templates/{id}` für den Eigentümer-Trainer
        enthält `sharedWithTrainerIds` mit den aktuell freigegebenen
        Trainer-IDs.
  - [x] `GET /anamnesis-templates/{id}` für einen Nicht-Eigentümer
        (auch wenn ihm freigegeben) enthält **kein**
        `sharedWithTrainerIds`-Feld.
  - [x] `GET /anamnesis-templates` (Liste) führt durch die Änderung zu
        **keiner** zusätzlichen Query pro Zeile (N+1-Check im Test oder
        manuelle Query-Log-Prüfung).

## 5. Frontend

### T09: API-Client erweitern
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/api/anamnesis.ts`
- **Abhängigkeiten:** T05, T07, T08 (Backend-Contract muss stehen)
- **Beschreibung:** `AnamnesisTemplate`-Interface um
  `sharedWithTrainerIds?: number[]` erweitern. Neue Funktionen in
  `anamnesisTemplatesApi`: `importFromFile(file: File):
  Promise<AnamnesisTemplate>` (POST `multipart/form-data` an
  `/api/v1/anamnesis-templates/import`, `FormData` mit Feld `file`) und
  `syncShares(id: number, trainerIds: number[]): Promise<AnamnesisTemplate>`
  (PUT an `/api/v1/anamnesis-templates/{id}/shares`, Body `{
  trainerIds }`).
- **Akzeptanzkriterien:**
  - [x] `importFromFile()` sendet `Content-Type: multipart/form-data`
        mit dem Feld `file`.
  - [x] `syncShares()` sendet den Body exakt im erwarteten Format
        (`{ trainerIds: number[] }`).
  - [x] Vitest-Tests für beide neuen Funktionen (Erfolgsfall + Fehlerfall
        mit 422-Response).
  - [x] `npm run build` läuft ohne TypeScript-Fehler/Warnings.

### T10: `AnamnesisTemplateImportButton.vue`
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/components/anamnesis/AnamnesisTemplateImportButton.vue`
  (neu), `frontend/src/views/anamnesis/AnamnesisView.vue`
- **Abhängigkeiten:** T09
- **Beschreibung:** Neue Komponente mit verstecktem
  `<input type="file" accept=".json,application/json">` + sichtbarem
  Button "JSON importieren", emittiert `imported` mit der neu erstellten
  Vorlage bzw. `error` mit der Fehlermeldung bei HTTP 422. In
  `AnamnesisView.vue` neben dem bestehenden "Neue Vorlage"-Button
  (Zeile 95) im Bereich der Vorlagen-Verwaltung einbinden; bei `imported`
  Template-Liste neu laden (`loadTemplates()`) und Erfolgsmeldung via
  `showSuccess()` (bestehendes Utility, siehe `errorHandler.ts`-Nutzung
  in `AnamnesisView.vue:307`); bei `error` via `handleApiError()`
  anzeigen.
- **Akzeptanzkriterien:**
  - [x] Button ist für Admin und Trainer sichtbar, für Customer **nicht**
        (Router-seitig gibt es keine Rollen-Guard auf `/anamnesis` —
        die Sichtbarkeit wird daher clientseitig über
        `authStore.user?.role` gesteuert, serverseitig ohnehin durch die
        `create`-Policy abgesichert, siehe T05).
  - [x] Erfolgreicher Import lädt die Vorlagenliste neu und zeigt die
        neue Vorlage an.
  - [x] Fehlerhafter Import (422) zeigt die Backend-Fehlermeldung an,
        ohne die Seite zu verlassen oder die bestehende Liste zu
        verlieren.
  - [x] Vitest-Komponententest deckt Erfolgs- und Fehlerfall ab.
  - [x] `npm run build` läuft ohne Warnings.

### T11: `AnamnesisTemplateSharingModal.vue`
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/components/anamnesis/AnamnesisTemplateSharingModal.vue`
  (neu), `frontend/src/views/anamnesis/AnamnesisView.vue`
- **Abhängigkeiten:** T09
- **Beschreibung:** Neue Modal-Komponente nach dem Muster von
  `AnamnesisTemplateFormModal.vue` (Props `isOpen`, `template`). Lädt
  beim Öffnen die Trainer-Liste über `GET /api/v1/trainers/options`
  (Precedent: `CustomerFormModal.vue:350`, `CourseFormModal.vue:290` —
  direkter `apiClient.get(...)`-Aufruf, kein zentraler `trainers.ts`-
  Client nötig, YAGNI) und zeigt eine Mehrfachauswahl (Checkbox-Liste),
  vorbefüllt aus `template.sharedWithTrainerIds`. Der aktuell
  eingeloggte Trainer selbst wird aus der Auswahlliste entfernt (er hat
  ohnehin immer Zugriff). "Speichern" ruft
  `anamnesisTemplatesApi.syncShares(template.id, selectedIds)` auf. In
  `AnamnesisView.vue` einen neuen "Freigeben"-Button pro Template-Karte
  ergänzen (Zeilen 145-172), sichtbar **nur** wenn
  `!template.isDefault && template.trainerId === currentUser.id`
  (Precedent für `currentUser`: `CustomerFormModal.vue:262-263`,
  `useAuthStore()` + `computed(() => authStore.user)`).
- **Akzeptanzkriterien:**
  - [x] Button erscheint nur bei eigenen, nicht-default Vorlagen.
  - [x] Modal zeigt die aktuell freigegebenen Trainer vorausgewählt an
        (lädt dafür vorab `GET /anamnesis-templates/{id}` analog zu
        `openTemplateModal()`, `AnamnesisView.vue:344-356`).
  - [x] Speichern aktualisiert die Freigabe serverseitig und schließt
        das Modal.
  - [x] Fehlerfall (z. B. 403/422) zeigt eine verständliche Meldung,
        ohne das Modal unkontrolliert zu schließen.
  - [x] Vitest-Komponententest deckt Vorbefüllung, Auswahländerung und
        Speichern ab.
  - [x] `npm run build` läuft ohne Warnings.

### T12: Totes `isDefault`-Feld aus `AnamnesisTemplateFormModal.vue` entfernen
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/components/anamnesis/AnamnesisTemplateFormModal.vue`
- **Abhängigkeiten:** T03 (Backend ignoriert `isDefault` ab T03, Frontend-
  Aufräumen ist unabhängig vom Zeitpunkt, aber logisch nachgelagert)
- **Beschreibung:** Das hart codierte `isDefault: false` im
  `save()`-Payload (Zeile 393) entfernen — das Feld hat nach dem
  Backend-Refactoring keine Wirkung mehr und sollte nicht als toter,
  potenziell irreführender Code stehen bleiben (DRY/KISS).
- **Akzeptanzkriterien:**
  - [x] `save()`-Payload enthält kein `isDefault`-Feld mehr.
  - [x] Bestehende Vitest-Tests für diese Komponente (falls vorhanden)
        bleiben grün bzw. werden entsprechend angepasst.
  - [x] `npm run build` läuft ohne Warnings.

## 6. Tests (begleitend, siehe `TESTING.md`)

### T13: Backend-Feature-Tests für Policy, Import, Sharing
- **Agent:** dev-php
- **Dateien:** `backend/tests/Feature/AnamnesisTemplateImportTest.php`
  (neu), `backend/tests/Feature/AnamnesisTemplateSharingTest.php` (neu),
  `backend/tests/Feature/AnamnesisTemplateAuthorizationTest.php` (neu
  oder Erweiterung eines bestehenden Policy-Tests, falls vorhanden —
  `dev-php` prüft vor dem Anlegen, ob bereits ein passender Testfall
  existiert)
- **Abhängigkeiten:** T02, T05, T07, T08
- **Beschreibung:** Pest-Feature-Tests gemäß `TESTING.md`-Konventionen
  (Factory-States statt Magic Strings, Laravel-Style HTTP-Assertions,
  Gruppen) für alle in T02/T05/T07/T08 gelisteten Akzeptanzkriterien.
  Reine Werte-Assertions (z. B. Pivot-Inhalt, Exception-Nachrichten) über
  Pest `expect()`.
- **Akzeptanzkriterien:**
  - [x] Jedes Akzeptanzkriterium aus T02, T05, T07, T08 hat mindestens
        einen zugehörigen automatisierten Testfall.
  - [x] `composer test` läuft vollständig grün.
  - [x] `docker compose -f docker-compose.yml -f docker-compose.mysql.yml up -d`
        + `php artisan migrate:fresh` + `composer test` läuft ebenfalls
        vollständig grün (DB-Portabilitäts-Test, `CLAUDE.md` Abschnitt
        7.1, wegen T01). **Hinweis:** `docker-compose.mysql.yml` existiert
        nicht im Repo (siehe `task-T01.notes.md`); verifiziert stattdessen
        mit einem äquivalenten, nicht-committeten MySQL-8.0-Container im
        selben Docker-Netzwerk wie der Projekt-`php`-Container — siehe
        `task-T13.notes.md`.
