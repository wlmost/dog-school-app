# Tasks für add-dog-media-upload

## T01: Migration, Model, Factory und Policy für `DogAttachment`
- **Agent:** dev-php
- **Dateien:** `backend/database/migrations/<timestamp>_create_dog_attachments_table.php`
  (neu), `backend/app/Models/DogAttachment.php` (neu),
  `backend/app/Models/Dog.php` (neue Relation `attachments()`),
  `backend/database/factories/DogAttachmentFactory.php` (neu),
  `backend/app/Policies/DogAttachmentPolicy.php` (neu)
- **Abhängigkeiten:** keine
- **DB-kritisch:** JA — neue Migration. MUSS MySQL- **und**
  Postgres-kompatibel sein (CLAUDE.md Abschnitt 4.2). Siehe `design.md`
  Abschnitt "DB-Portabilität" und Entscheidung 5 für den exakten
  Schema-Vorschlag und die Begründung (ausschließlich
  Schema-Builder-Methoden, `$table->enum()` statt plattformspezifischer
  Typen, keine `DB::raw()`-Aufrufe).
- **Beschreibung:**
  1. Neue Migration `dog_attachments` anlegen, exakt nach dem in
     `design.md` Entscheidung 5 vorgegebenen Schema: `id`, `dog_id`
     (`foreignId()->constrained()->onDelete('cascade')`), `file_type`
     (`enum('image','video','document')`), `file_path` (`string`),
     `file_name` (`string`), `uploaded_at` (`dateTime`), `timestamps()`,
     Indizes auf `dog_id` und `file_type`. 1:1 am Vorbild
     `backend/database/migrations/2025_12_22_185053_create_training_attachments_table.php`
     orientiert, nur `training_log_id` → `dog_id`.
  2. Model `App\Models\DogAttachment` anlegen, analog zu
     `backend/app/Models/TrainingAttachment.php:27-113`: `$fillable`
     (`dog_id`, `file_type`, `file_path`, `file_name`, `uploaded_at`),
     `casts()` (`uploaded_at`, `created_at`, `updated_at` als
     `datetime`), `belongsTo(Dog::class)`, Helper `isImage()`/
     `isVideo()`/`isDocument()`, Scopes `scopeImages()`/`scopeVideos()`/
     `scopeDocuments()`. `declare(strict_types=1);` nicht vergessen
     (CLAUDE.md Abschnitt 6).
  3. `Dog::attachments(): HasMany` in `backend/app/Models/Dog.php`
     ergänzen (direkt neben den bestehenden `HasMany`-Relationen,
     `Dog.php:111-133`), zusätzlich den Docblock der Klasse
     (`Dog.php:40-45`) um `@property-read Collection<int,
     DogAttachment> $attachments` ergänzen.
  4. Factory `DogAttachmentFactory` anlegen, Vorbild
     `backend/database/factories/TrainingAttachmentFactory.php`
     (States für `image`/`video`/`document`, falls dort vorhanden —
     sonst analog zu `DogFactory`-Konventionen aus `TESTING.md`
     Abschnitt 3 neu aufbauen).
  5. Policy `App\Policies\DogAttachmentPolicy` anlegen:
     - `create(User $user): bool` → `$user->isAdminOrTrainer()`.
     - `delete(User $user, DogAttachment $dogAttachment): bool` →
       `$user->isAdminOrTrainer()` — **bewusst ohne**
       Uploader-Eigentümerschaftsprüfung (Unterschied zu
       `TrainingAttachmentPolicy::delete()`, siehe `design.md`
       Entscheidung 1/4 für die Begründung — User-Entscheidung "alle
       Trainer dürfen löschen").
     - **Keine** explizite Registrierung nötig (Laravel-Konvention,
       siehe `design.md` Kontext — im Repo existiert kein
       `AuthServiceProvider.php`).
- **Akzeptanzkriterien:**
  - [x] `php artisan migrate` (lokal, Postgres) und die CI-Matrix
        (`.github/workflows/ci.yml`, MySQL **und** Postgres) laufen die
        neue Migration ohne Fehler durch.
  - [x] `Dog::attachments()` liefert alle `DogAttachment`-Datensätze
        des Hundes.
  - [x] `DogAttachmentPolicy::create()`/`delete()` erlauben Admin und
        Trainer, verweigern Customer — unabhängig davon, wer den
        Anhang ursprünglich hochgeladen hat.
  - [x] `composer qa` (lint, stan, compat-check, pest) läuft
        fehlerfrei.

## T02: Upload-/Lösch-/Download-Endpunkte und Erweiterung der Team-Übersicht
- **Agent:** dev-php
- **Dateien:** `backend/app/Http/Controllers/Api/DogAttachmentController.php`
  (neu), `backend/app/Http/Requests/StoreDogAttachmentRequest.php`
  (neu), `backend/app/Http/Resources/DogAttachmentResource.php` (neu),
  `backend/routes/api.php`,
  `backend/app/Http/Controllers/Api/DogController.php` (Erweiterung
  `overview()`), `backend/app/Http/Resources/DogResource.php`
  (neues Feld `attachments`),
  `backend/tests/Feature/Api/DogAttachmentApiTest.php` (neu),
  `backend/tests/Feature/Api/DogApiTest.php` (Erweiterung bestehender
  `overview`-Tests um `attachments`)
- **Abhängigkeiten:** T01 (benötigt `DogAttachment`-Model, Policy,
  Factory)
- **DB-kritisch:** NEIN — reine Eloquent-/Controller-/Resource-Arbeit,
  keine weitere Migration.
- **Beschreibung:**
  1. `StoreDogAttachmentRequest`: `authorize(): bool` → `true`
     (Autorisierung läuft über Policy im Controller, Projektkonvention
     siehe `StoreTrainingAttachmentRequest.php:17`). `rules()`: `file`
     → `required|file|mimes:jpg,jpeg,png,gif,webp,mp4,mov,avi,pdf,doc,
     docx` (**ohne** `max:`-Regel hier). Zusätzlich `withValidator()`
     implementieren: nach Basisvalidierung den Mime-Typ des
     hochgeladenen Files prüfen und je nach Kategorie die
     typ-spezifische Größengrenze durchsetzen (Bild 5120 KB, Video
     524288 KB / 512 MB, Dokument 10240 KB) — exakter Ansatz in
     `design.md` Abschnitt "Shared-Hosting-Strategie" beschrieben
     (Video-Limit final vom User am 2026-12-29 auf 512 MB "best effort"
     festgelegt). Bei Überschreitung
     `$validator->errors()->add('file', '<typ-spezifische deutsche
     Fehlermeldung>')`.
  2. `DogAttachmentController::store(StoreDogAttachmentRequest $request,
     Dog $dog): JsonResponse`: `$this->authorize('create',
     DogAttachment::class)`, Mime-basierte Typ-Erkennung (dieselbe
     Logik wie
     `TrainingAttachmentController::getFileTypeFromMime()`,
     `TrainingAttachmentController.php:160-171` — als private Methode
     in `DogAttachmentController` übernehmen, keine gemeinsame
     Hilfsklasse einführen, YAGNI), Dateiname-Schema
     `'dog_'.$dog->id.'_'.Str::uuid().'.'.$extension` (Muster aus
     `DogController::uploadImage()`, `DogController.php:178`),
     Speicherung via `$file->storeAs('dog-attachments/'.$dog->id,
     $filename, 'public')`, Anlage des `DogAttachment`-Datensatzes,
     Antwort `(new DogAttachmentResource($dogAttachment))->response()
     ->setStatusCode(201)`.
  3. `DogAttachmentController::destroy(DogAttachment $dogAttachment):
     JsonResponse`: `$this->authorize('delete', $dogAttachment)`,
     Datei von der `public`-Disk löschen falls vorhanden (Muster aus
     `TrainingAttachmentController::destroy()`,
     `TrainingAttachmentController.php:143-155`), Datensatz löschen,
     `response()->json(null, 204)`.
  4. `DogAttachmentController::download(DogAttachment $dogAttachment):
     StreamedResponse`: `$this->authorize('view', $dog)` wobei `$dog =
     $dogAttachment->dog` (kein `view`-Gate auf `DogAttachment` selbst
     nötig, siehe `design.md` Entscheidung 4), dann analog
     `TrainingAttachmentController::download()`
     (`TrainingAttachmentController.php:126-138`).
  5. `DogAttachmentResource`: Felder `id`, `dogId`, `fileType`,
     `filePath`, `fileName`, `uploadedAt`, `url` (**zusätzlich**, via
     `Storage::disk('public')->url($this->file_path)` — siehe
     `design.md` Entscheidung 5, bewusster Unterschied zu
     `TrainingAttachmentResource`), `downloadUrl` (via
     `route('dog-attachments.download', $this->id)`), `createdAt`,
     `updatedAt`.
  6. Neue Routen in `backend/routes/api.php`, innerhalb derselben
     `can:trainer`-Middleware-Gruppe wie die bestehende
     `/dogs/{dog}/overview`-Route (`backend/routes/api.php:123-124`):
     ```php
     Route::middleware('can:trainer')->group(function () {
         Route::post('/dogs/{dog}/attachments', [DogAttachmentController::class, 'store']);
         Route::delete('/dog-attachments/{dogAttachment}', [DogAttachmentController::class, 'destroy']);
         Route::get('/dog-attachments/{dogAttachment}/download', [DogAttachmentController::class, 'download'])
             ->name('dog-attachments.download');
     });
     ```
  7. `DogController::overview()` erweitern: im bestehenden `$dog->load([
     ...])`-Aufruf (`DogController.php:281-292`) zusätzlich
     `'attachments' => fn ($query) => $query->orderBy('uploaded_at',
     'desc')` ergänzen.
  8. `DogResource::toArray()` um `'attachments' =>
     DogAttachmentResource::collection($this->whenLoaded('attachments'))`
     ergänzen (`DogResource.php:53-58`, neue Zeile neben den
     bestehenden `whenLoaded`-Feldern).
  9. Neue Pest-Tests in `backend/tests/Feature/Api/DogAttachmentApiTest.php`
     (Vorbild: Struktur von `backend/tests/Feature/Api/DogApiTest.php`,
     `TESTING.md` Factory-States verbindlich nutzen, keine Magic
     Strings für Rollen). Mindestens: Upload durch Trainer/Admin (201),
     Upload durch Customer (403), Upload mit zu großer/falscher Datei
     (422 mit typ-spezifischer Meldung), Löschen durch **einen anderen
     Trainer als den Uploader** (muss 204 sein — expliziter Test für die
     "alle Trainer dürfen löschen"-Regel, Abgrenzung zu
     `TrainingAttachmentPolicy`), Löschen durch Customer (403),
     Download-Route liefert die Datei aus. Bestehenden
     `overview`-Testblock in `DogApiTest.php` um eine Prüfung erweitern,
     dass `attachments` im Antwort-JSON enthalten ist.
- **Akzeptanzkriterien:**
  - [ ] `POST /api/v1/dogs/{dog}/attachments` liefert für Trainer/Admin
        HTTP 201 mit dem neuen Anhang (inkl. `url`), für Customer
        HTTP 403.
  - [ ] Ein Bild >5 MB, ein Video >512 MB bzw. ein Dokument >10 MB wird
        mit HTTP 422 und einer typ-spezifischen deutschen
        Fehlermeldung abgelehnt; ein Bild ≤5 MB/Video ≤512 MB/Dokument
        ≤10 MB wird akzeptiert. Für die Video-Grenzprüfung reicht ein
        `UploadedFile::fake()->create('large-file.mp4', 524289,
        'video/mp4')` (Größe in KB, **kein** echtes 512-MB-Fixture
        nötig) — exaktes Vorbild bereits im Bestand:
        `backend/tests/Feature/TrainingAttachmentTest.php:162`
        (`UploadedFile::fake()->create('large-file.mp4', 51201,
        'video/mp4'); // 50MB + 1KB`), hier nur mit dem neuen
        512-MB-Grenzwert statt 50 MB.
  - [ ] Eine Datei mit nicht erlaubter Erweiterung (z. B. `.exe`) wird
        mit HTTP 422 abgelehnt.
  - [ ] `DELETE /api/v1/dog-attachments/{id}` liefert für **jeden**
        Trainer/Admin HTTP 204, unabhängig davon, wer den Anhang
        hochgeladen hat; für Customer HTTP 403. Die zugehörige Datei
        wird von der `public`-Disk entfernt.
  - [ ] `GET /api/v1/dog-attachments/{id}/download` liefert die Datei
        für Trainer/Admin aus, HTTP 403 für Customer.
  - [ ] `GET /api/v1/dogs/{dog}/overview` liefert zusätzlich
        `dog.attachments` (sortiert nach `uploadedAt` absteigend).
  - [ ] Bestehende Tests in `DogApiTest.php` (alle Blöcke, inkl.
        `overview`) bleiben grün (keine Regression).
  - [ ] `composer qa` läuft fehlerfrei.

## T03: `AttachmentList.vue` verallgemeinern und `dogAttachments.ts`-API-Modul
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/components/AttachmentList.vue`,
  `frontend/src/components/AttachmentList.test.ts` (neu),
  `frontend/src/api/dogAttachments.ts` (neu),
  `frontend/src/api/dogAttachments.test.ts` (neu)
- **Abhängigkeiten:** T02 (benötigt die reale Response-Form von
  `DogAttachmentResource` für das `dogAttachments.ts`-Interface)
- **Beschreibung:**
  1. `frontend/src/api/dogAttachments.ts` anlegen, Struktur analog zu
     `frontend/src/api/trainingAttachments.ts:1-85`: Interface
     `DogAttachment` (`id`, `dogId`, `fileType`, `filePath`, `fileName`,
     `uploadedAt`, `url`, `downloadUrl`, `createdAt`, `updatedAt` —
     Feldnamen exakt wie von `DogAttachmentResource` aus T02
     geliefert), `uploadAttachment(dogId: number, file: File):
     Promise<DogAttachment>` (POST `/api/v1/dogs/${dogId}/attachments`
     als `FormData`), `deleteAttachment(id: number): Promise<void>`
     (DELETE `/api/v1/dog-attachments/${id}`), `getDownloadUrl(id:
     number): string`, `getPublicUrl` **entfällt** hier bewusst
     gegenüber dem Vorbild — die URL kommt bereits fertig vom Backend
     als `url`-Feld (siehe `design.md` Entscheidung 5), kein
     clientseitiges Zusammensetzen nötig.
  2. `AttachmentList.vue` verallgemeinern (siehe `design.md`
     Entscheidung 3 für den exakten Plan):
     - Neues, schmales Interface `GenericAttachment` (Felder `id`,
       `fileType`, `filePath`, `fileName`, `uploadedAt`, `downloadUrl`)
       definieren und als Prop-Typ für `attachments` verwenden statt
       des bisherigen `TrainingAttachment[]`.
     - Neue, optionale Prop `getPublicUrl?: (filePath: string) =>
       string`, Default `trainingAttachmentsApi.getPublicUrl` (damit
       der bestehende Aufrufer `DogOverviewView.vue:171-178`
       unverändert funktioniert, ohne die Prop zu übergeben).
       `viewAttachment()` (`AttachmentList.vue:310-314`) nutzt die Prop
       statt des fest importierten `trainingAttachmentsApi`.
     - Import von `TrainingAttachment`-Typ aus
       `@/api/trainingAttachments` entfernen, falls dadurch nicht mehr
       benötigt.
  3. Neue Tests: `AttachmentList.test.ts` prüft insbesondere, dass die
     Komponente mit einem `GenericAttachment[]`-Array funktioniert, das
     **nicht** über `trainingLogId` verfügt (reiner Strukturtyp-Test),
     und dass eine übergebene `getPublicUrl`-Prop tatsächlich für den
     Link in `viewAttachment()` verwendet wird statt des Defaults.
     `dogAttachments.test.ts` mockt `apiClient` (Vitest, Vorbild:
     bestehende API-Tests im Projekt, z. B. Muster aus anderen
     `frontend/src/api/*.test.ts`-Dateien, falls vorhanden — sonst
     analog zu Komponenten-Tests mit `vi.mock`).
- **Akzeptanzkriterien:**
  - [ ] `AttachmentList.vue` kompiliert und funktioniert unverändert
        für den bestehenden Aufrufer in `DogOverviewView.vue:171-178`
        (Training-Log-Anhänge) — keine Regression.
  - [ ] `AttachmentList.vue` akzeptiert ein `DogAttachment[]`-Array
        (aus `dogAttachments.ts`) ohne TypeScript-Fehler.
  - [ ] `npm run lint`, `npm run test` (Vitest) laufen fehlerfrei.
  - [ ] `npm run build` (inkl. `vue-tsc -b`) läuft ohne Warnings durch.

## T04: Medien-Abschnitt in `DogOverviewView.vue` mit echter Upload-/Lösch-Funktionalität
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/views/dogs/DogOverviewView.vue`,
  `frontend/src/views/dogs/DogOverviewView.test.ts`
- **Abhängigkeiten:** T03 (benötigt `dogAttachments.ts` und die
  verallgemeinerte `AttachmentList.vue`)
- **Beschreibung:**
  1. Den bestehenden Platzhalter-Abschnitt "Medien"
     (`DogOverviewView.vue:200-206`) ersetzen durch:
     - Einen Datei-Auswahl-Button (`<input type="file"
       accept=".jpg,.jpeg,.png,.gif,.webp,.mp4,.mov,.avi,.pdf,.doc,
       .docx" @change="handleUpload">`, versteckt hinter einem
       sichtbaren Button, Standard-Pattern für File-Inputs).
     - `handleUpload()`: ruft `dogAttachmentsApi.uploadAttachment(
       dog.value.id, file)` auf, fügt das zurückgegebene Attachment bei
       Erfolg lokal zu `dog.value.attachments` hinzu (kein Reload der
       gesamten Übersicht, siehe `design.md` Entscheidung 2). Bei
       Fehler (z. B. 422 wegen Größen-/Typlimit): Fehlermeldung aus der
       Backend-Response (`err.response.data.errors.file[0]` bzw.
       `message`) dem Nutzer anzeigen (gleiches Muster wie bestehende
       Fehlerbehandlung in `loadOverview()`, `DogOverviewView.vue:
       312-323`).
     - `<AttachmentList :attachments="dog.attachments ?? []"
       :can-delete="true" :get-public-url="dogAttachmentsApi
       .getPublicUrl" view-mode="grid" @delete="handleDelete" />`
       — **Hinweis:** `dogAttachmentsApi` liefert laut T03 **kein**
       `getPublicUrl` mehr (URL kommt direkt im `url`-Feld vom
       Backend) — stattdessen `:get-public-url="(filePath: string) =>
       dog.attachments?.find(a => a.filePath === filePath)?.url ?? ''"`
       verwenden, **oder** (einfacher, bevorzugt) `AttachmentList.vue`
       in T03 so erweitern, dass sie bei vorhandenem `url`-Feld auf dem
       Attachment-Objekt selbst dieses direkt nutzt statt über
       `getPublicUrl(filePath)` zu gehen. **Diese Detailentscheidung
       liegt bei T03/dev-typescript** (siehe `design.md` Entscheidung 3,
       "Detailentscheidung bei T03") — T04 baut auf dem Ergebnis auf und
       muss ggf. an die dort getroffene Lösung angepasst werden, statt
       sie hier vorwegzunehmen.
     - `handleDelete(attachment)`: Bestätigungsdialog ist bereits in
       `AttachmentList.vue::deleteAttachment()`
       (`AttachmentList.vue:320-324`) enthalten (nutzt natives
       `confirm()`), die View muss nur noch auf das `delete`-Event
       reagieren: `dogAttachmentsApi.deleteAttachment(attachment.id)`
       aufrufen, bei Erfolg den Eintrag lokal aus
       `dog.value.attachments` entfernen.
  2. Lade-/Fehlerzustand für den Upload-Vorgang selbst (separater
     `uploading`-Ref, keine Vermischung mit dem bestehenden
     `loading`-Ref für den initialen Seitenaufbau).
- **Akzeptanzkriterien:**
  - [ ] Der Medien-Abschnitt zeigt einen Upload-Button und, falls
        vorhanden, die bereits hochgeladenen Medien des Hundes (Bilder/
        Videos als Vorschau, Dokumente als Icon — über
        `AttachmentList.vue`).
  - [ ] Ein erfolgreicher Upload erscheint ohne vollständigen
        Seiten-Reload sofort in der Liste.
  - [ ] Ein abgelehnter Upload (zu groß/falscher Typ) zeigt eine
        verständliche Fehlermeldung, ohne die Seite in einen
        Fehlerzustand zu versetzen.
  - [ ] Löschen eines Anhangs (nach Bestätigung) entfernt ihn ohne
        vollständigen Seiten-Reload aus der Liste.
  - [ ] `npm run lint`, `npm run test` (Vitest) laufen fehlerfrei.
  - [ ] `npm run build` läuft ohne Warnings durch.
