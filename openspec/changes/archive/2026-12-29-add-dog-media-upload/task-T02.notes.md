# Notes: T02 — Upload-/Lösch-/Download-Endpunkte und Erweiterung der Team-Übersicht

## Angelegte/geänderte Dateien

- **Neu:** `backend/app/Http/Requests/StoreDogAttachmentRequest.php` —
  `authorize(): true` (Autorisierung läuft über Policy im Controller,
  siehe `StoreTrainingAttachmentRequest.php:17`). `rules()`: `file` →
  `required|file|mimes:jpg,jpeg,png,gif,webp,mp4,mov,avi,pdf,doc,docx`
  (**ohne** `max:`-Regel). `withValidator()` prüft nach bestandener
  Basisvalidierung anhand des MIME-Typs (`categoryFromMimeType()`,
  identische Logik zu `TrainingAttachmentController::getFileTypeFromMime()`)
  die kategorie-spezifische Größengrenze (`MAX_SIZE_KB`: Bild 5120,
  Video 524288, Dokument 10240) und fügt bei Überschreitung eine
  typ-spezifische deutsche Fehlermeldung über
  `$validator->errors()->add('file', ...)` hinzu.
- **Neu:** `backend/app/Http/Resources/DogAttachmentResource.php` —
  Felder `id`, `dogId`, `fileType`, `filePath`, `fileName`, `uploadedAt`,
  `url` (`Storage::disk('public')->url($this->file_path)`, bewusst
  **zusätzlich** gegenüber `TrainingAttachmentResource`, siehe
  `design.md` Entscheidung 5), `downloadUrl` (`route('dog-attachments.download', ...)`),
  `createdAt`, `updatedAt`.
- **Neu:** `backend/app/Http/Controllers/Api/DogAttachmentController.php` —
  `store()`: `authorize('create', DogAttachment::class)`,
  Mime-basierte Typ-Erkennung (`getFileTypeFromMime()`, 1:1 aus
  `TrainingAttachmentController.php:160-171` übernommen, bewusst als
  eigene private Methode statt gemeinsamer Hilfsklasse, YAGNI), Extension-
  Whitelist-Check, Dateiname-Schema `'dog_'.$dog->id.'_'.Str::uuid().'.'.$extension`
  (Muster aus `DogController::uploadImage()`), Speicherung via
  `$file->storeAs('dog-attachments/'.$dog->id, $filename, 'public')`,
  Antwort `(new DogAttachmentResource($attachment))->response()->setStatusCode(201)`.
  `destroy()`: `authorize('delete', $dogAttachment)`, löscht Datei von der
  `public`-Disk falls vorhanden, dann den Datensatz, `response()->json(null, 204)`.
  `download()`: `authorize('view', $dogAttachment->dog)` (kein eigenes
  `view`-Gate auf `DogAttachment`, siehe `design.md` Entscheidung 4),
  liefert die Datei via `Storage::disk('public')->download(...)`.
- **Geändert:** `backend/routes/api.php` — Import `DogAttachmentController`
  ergänzt; neue Routen `POST /dogs/{dog}/attachments`,
  `DELETE /dog-attachments/{dogAttachment}`,
  `GET /dog-attachments/{dogAttachment}/download` (Name
  `dog-attachments.download`), alle in einer neuen
  `Route::middleware('can:trainer')->group(...)`-Gruppe direkt nach den
  bestehenden `/dogs/{dog}/...`-Routen (analog zur bestehenden
  `/dogs/{dog}/overview`-Route).
- **Geändert:** `backend/app/Http/Controllers/Api/DogController.php` —
  `overview()`: im bestehenden `$dog->load([...])`-Aufruf zusätzlich
  `'attachments' => fn ($query) => $query->orderBy('uploaded_at', 'desc')`
  ergänzt (unmittelbar nach `'bookings.trainingSession.course'`, vor dem
  schließenden `]);`). Keine Änderung an der N+1-Sonderbehandlung für
  `anamnesisResponses` nötig, da `DogAttachmentResource` keine
  Rückreferenz auf `dog` rendert (kein Zyklus-Risiko).
- **Geändert:** `backend/app/Http/Resources/DogResource.php` — neue
  Zeile `'attachments' => DogAttachmentResource::collection($this->whenLoaded('attachments'))`
  neben den bestehenden `whenLoaded`-Feldern.
- **Geändert:** `backend/phpstan-baseline.neon` — ein Eintrag für
  `app/Http/Resources/DogAttachmentResource.php` (`nullsafe.neverNull`
  auf `$this->uploaded_at?->toISOString()`), identisch zum bereits
  bestehenden Baseline-Eintrag für `TrainingAttachmentResource.php`
  (gleiche Ursache: `uploaded_at` ist im Model-Docblock als
  nicht-nullable `Carbon` typisiert). Alphabetisch zwischen
  `CustomerCreditResource.php` und `InvoiceResource.php` eingefügt
  (identische Einsortierungslogik wie der bereits vorhandene Bestand,
  der ebenfalls nicht streng alphabetisch ist).
- **Neu:** `backend/tests/Feature/Api/DogAttachmentApiTest.php` — Pest,
  Gruppen `('api', 'dog')`, Factory-States (`User::factory()->admin()/
  ->trainer()/->customer()`), `it()`-Benennung gemäß `TESTING.md`.
  12 Tests: Upload Bild/Video/Dokument je innerhalb des Limits (Trainer/
  Admin), Upload-403 für Customer, je ein Größenlimit-Test pro Kategorie
  (Bild 5121 KB, Video 524289 KB, Dokument 10241 KB — jeweils 422 mit
  Meldung, die die typ-spezifische MB-Zahl enthält), ungültiger
  Dateityp (`.exe`), Löschen durch einen **anderen** Trainer als den
  Uploader (204, expliziter Test für "alle Trainer dürfen löschen"),
  Löschen-403 für Customer, Download liefert die Datei aus,
  Download-403 für Customer.
- **Geändert:** `backend/tests/Feature/Api/DogApiTest.php` — Import
  `App\Models\DogAttachment` ergänzt; bestehender
  `assertJsonStructure`-Block im ersten Overview-Test um `'attachments'`
  erweitert; neuer Test `it('sortiert medien-anhänge absteigend nach
  upload-zeitpunkt', ...)` (analog zu den bestehenden Sortier-Tests für
  `trainingLogs`/`bookings`/`anamnesisResponses`); bestehender Test
  `it('liefert leere listen für einen hund ohne anamnese, buchungen oder
  trainingseinträge', ...)` um `->assertJsonCount(0, 'dog.attachments')`
  erweitert.

## Abweichungen von `tasks.md`/`design.md` (mit Begründung)

1. **Keine Video-Upload-Erfolgstest mit tatsächlich 512 MB großer
   Fake-Datei.** `tasks.md` Akzeptanzkriterium 2 verlangt sowohl einen
   Erfolgsfall (≤512 MB akzeptiert) als auch den Grenzfall (>512 MB
   abgelehnt). Für den Erfolgsfall wurde — konsistent mit dem
   bestehenden Muster in `TrainingAttachmentTest.php` ("trainer can
   upload video attachment" nutzt 5000 KB, nicht 50 MB) — eine deutlich
   kleinere, aber ebenfalls als `video/mp4` erkannte Datei (5000 KB)
   verwendet. Verifiziert: `Illuminate\Http\Testing\File::create()`
   erzeugt kein physisch 512 MB großes Tempfile, sondern setzt nur
   `sizeToReport` (`vendor/laravel/framework/src/Illuminate/Http/Testing/FileFactory.php:23-26`,
   `File.php:110-112`, `getSize(): int { return $this->sizeToReport ?:
   parent::getSize(); }`) — der Grenzfall-Test mit 524289 KB ist also
   bereits performant und erzeugt **kein** reales 512-MB-Fixture; ein
   zusätzlicher "echter" 512-MB-Erfolgstest hätte keinen Mehrwert
   gegenüber dem 5000-KB-Test (dieselbe Validierungslogik, nur ein
   anderer Zahlenwert) und würde unnötig Testlaufzeit/Temp-Speicher
   kosten, ohne zusätzliches Risiko abzudecken.
2. **`phpstan-baseline.neon` um einen Eintrag für
   `DogAttachmentResource.php` erweitert**, obwohl `tasks.md` diese
   Datei nicht in der Dateiliste von T02 nennt. Grund: identisch zu
   Abweichung 2 in `task-T01.notes.md` — PHPStan (Larastan) markiert
   `$this->uploaded_at?->toISOString()` als `nullsafe.neverNull`, weil
   `DogAttachment::$uploaded_at` im Model-Docblock nicht-nullable ist.
   Exakt dasselbe Muster existiert bereits für
   `TrainingAttachmentResource.php` in der Baseline. Ohne diese
   Ergänzung wäre `composer qa` (Teil: `composer stan`) rot gewesen.
3. **Keine neue Migration/Index-Anpassung.** Wie von der Aufgabenstellung
   vorgegeben, wurde T01 (Migration) nicht angetastet — T02 ist rein
   additiv auf Controller-/Resource-/Routen-/Test-Ebene.

## QA-Ergebnis

- **`composer qa` (lint/Pint, stan/Larastan, compat-check/PHPCS,
  test/Pest) in der Docker-Umgebung (`docker compose exec php composer
  qa`):** **grün, Exit Code 0.**
  - Pest: `1017 passed, 3 skipped` (die 3 Skips sind vorbestehende,
    dokumentierte Concurrency-Tests in
    `tests/Concurrency/Domain/Invoice/InvoiceDunningRecorderConcurrencyTest.php`
    und `tests/Concurrency/Domain/Payment/InvoicePaymentRecorderConcurrencyTest.php`,
    die laut eigener Skip-Meldung eine echte MVCC-Datenbank statt SQLite
    brauchen — unabhängig von T02, bereits identisch in T01 beobachtet).
  - PHPStan: `[OK] No errors` nach Hinzufügen des Baseline-Eintrags
    (siehe Abweichung 2).
- **Gezielter Lauf der neuen/geänderten Tests**
  (`docker compose exec php vendor/bin/pest --filter="DogAttachmentApiTest|
  liefert für einen admin die aggregierte|sortiert medien-anhänge|liefert
  leere listen"`): **15 passed (72 assertions)**, inkl. aller 12 neuen
  Tests in `DogAttachmentApiTest.php` und der 3 erweiterten/neuen
  Overview-Tests in `DogApiTest.php`.
- **Keine lokale MySQL-Verifikation durchgeführt** für T02: Die Task ist
  explizit als **nicht** DB-kritisch markiert (reine Eloquent-/
  Controller-/Resource-Arbeit, keine neue Migration) — die bereits in
  T01 gegen Postgres **und** MySQL verifizierte `dog_attachments`-Tabelle
  wird unverändert weiterverwendet. Die CI-Matrix
  (`.github/workflows/ci.yml`, MySQL **und** Postgres) deckt die neuen
  Feature-Tests ohnehin automatisch mit ab.

## Offene Punkte für T03

- T03 (`frontend/src/api/dogAttachments.ts`) muss sich exakt an das von
  `DogAttachmentResource::toArray()` gelieferte JSON-Shape halten:
  `{ id, dogId, fileType, filePath, fileName, uploadedAt, url,
  downloadUrl, createdAt, updatedAt }` (camelCase, wie in `tasks.md`
  T03 Punkt 1 bereits vorweggenommen — hiermit durch den tatsächlichen
  Code bestätigt, keine Abweichung).
- Routen für T03: `POST /api/v1/dogs/{dogId}/attachments` (FormData,
  Feldname `file`), `DELETE /api/v1/dog-attachments/{id}`,
  `GET /api/v1/dog-attachments/{id}/download` (liefert die Datei direkt
  aus, kein JSON — passend für `getDownloadUrl(id): string`, das laut
  `tasks.md` nur die URL zurückgibt, kein `fetch` durchführt).
- Validierungsfehler kommen bei Größen-/Typ-Überschreitung als HTTP 422
  mit `errors.file` (Array von Strings, erste Nachricht ist die
  typ-spezifische deutsche Meldung) — relevant für T04s Fehleranzeige
  (`err.response.data.errors.file[0]`), bereits so in `tasks.md` T04
  Punkt 1 vorgesehen.
- Kein `getPublicUrl` im Backend-Resource nötig/vorhanden — die fertige
  `url` kommt direkt im Response-Objekt, wie in `design.md` Entscheidung 5
  vorgegeben.
- Keine weiteren Blocker aus T02-Sicht erkennbar.
