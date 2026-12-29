## Kontext

Bestandscode-Referenzen (verifiziert auf `main`, 2026-12-29):

### Bestehendes Attachment-Konzept (`TrainingAttachment`)
- `backend/app/Models/TrainingAttachment.php:27-113` — `$fillable`
  (`:36-42`): `training_log_id`, `file_type`, `file_path`, `file_name`,
  `uploaded_at`. `belongsTo(TrainingLog::class, 'training_log_id')`
  (`:61-64`). Helper `isImage()`/`isVideo()`/`isDocument()` (`:69-88`)
  und Scopes `scopeImages()`/`scopeVideos()`/`scopeDocuments()`
  (`:93-112`).
- `backend/database/migrations/2025_12_22_185053_create_training_attachments_table.php:14-25` —
  `$table->foreignId('training_log_id')->constrained()->onDelete('cascade')`
  (nicht nullable, zwingend an **eine** Trainingseinheit gebunden),
  `$table->enum('file_type', ['image', 'video', 'document'])`,
  `file_path`, `file_name`, `uploaded_at` (`dateTime`), Indizes auf
  `training_log_id` und `file_type`.
- `backend/app/Http/Controllers/Api/TrainingAttachmentController.php:62-109` —
  `store()`: Mime-Typ-Erkennung (`getFileTypeFromMime()`, `:160-171`),
  Extension-Whitelist `jpg,jpeg,png,gif,webp,mp4,mov,avi,pdf,doc,docx`
  (`:78`), Dateiname-Sanitizing (`preg_replace('/[^A-Za-z0-9_-]/', '_',
  ...)`, `:84`), eindeutiger Dateiname via `uniqid().'_'.time()`
  (`:86`), Speicherung über `$file->storeAs('training-attachments/'.
  $trainingLogId, $uniqueFilename, 'public')` (`:89-93`).
- `backend/app/Http/Requests/StoreTrainingAttachmentRequest.php:27-35` —
  Validierung: `file` ist `required|file|max:51200|mimes:jpg,jpeg,png,
  gif,webp,mp4,mov,avi,pdf,doc,docx` — **ein einziges** `max` (50 MB) für
  **alle** Dateitypen, keine Typ-abhängige Größenbeschränkung. Dieser
  50-MB-Wert ist für `DogAttachment` **nicht** mehr das Vorbild für
  Videos (siehe Entscheidung 5a/Shared-Hosting-Strategie — Video-Limit
  dort 512 MB), bleibt aber weiterhin das Vorbild für Bild-/Dokument-Limits
  und für die grundsätzliche Zwei-Schritt-Validierungslogik.
- `backend/app/Policies/TrainingAttachmentPolicy.php:11-91` —
  `create()`: `isAdmin() || isTrainer()` (`:46-49`). `delete()`
  (`:60-75`): Admin darf alles löschen; **Trainer dürfen nur
  Anhänge löschen, deren zugehöriger `TrainingLog.trainer_id` ihrer
  eigenen User-ID entspricht** (`:68-73`) — Uploader-Eigentümerschaft.
  **Das ist die Policy-Semantik, die der User für Dog-Medien
  ausdrücklich NICHT will** (alle Trainer dürfen alles löschen,
  unabhängig vom Uploader).
- `backend/app/Http/Resources/TrainingAttachmentResource.php:16-33` —
  liefert `filePath` roh aus, `downloadUrl` über `route(
  'training-attachments.download', $this->id)`. **Keine** fertige
  öffentliche Anzeige-URL im JSON — das Frontend baut sie selbst
  (`frontend/src/api/trainingAttachments.ts:79-81`:
  `getPublicUrl(filePath)` konkateniert `${baseURL}/storage/${filePath}`
  manuell).
- `backend/database/factories/TrainingAttachmentFactory.php` —
  existierende Factory als Vorbild für `DogAttachmentFactory`.
- `backend/tests/Feature/TrainingAttachmentTest.php` — existierender
  Testfall als stilistisches Vorbild (Pest), allerdings **nicht** unter
  `tests/Feature/Api/`, wo die Projekt-API-Tests laut Konvention sonst
  liegen (z. B. `DogApiTest.php`) — der neue Test für Dog-Attachments
  wird unter `tests/Feature/Api/DogAttachmentApiTest.php` angelegt,
  konsistent mit `DogApiTest.php`, nicht mit dem älteren,
  abweichenden Pfad von `TrainingAttachmentTest.php`.

### Dog-Model und bestehende Übersichtsseite
- `backend/app/Models/Dog.php:46-163` — `$fillable` (`:56-74`), Relationen
  `customer()`, `vaccinations()`, `bookings()`, `anamnesisResponses()`,
  `trainingLogs()` (alle `HasMany`/`BelongsTo`, `:98-133`). **Keine**
  `attachments()`-Relation vorhanden — muss neu ergänzt werden.
  `SoftDeletes` ist aktiv (`:49`, `use SoftDeletes;`), siehe
  DB-Portabilität/Risiken unten zur Cascade-Semantik.
- `backend/database/migrations/2025_12_22_184754_create_dogs_table.php:14-34` —
  `$table->id()`, `$table->softDeletes()` (`:30`). Primärschlüssel via
  Laravels Standard-`id()` (BIGINT UNSIGNED AUTO_INCREMENT/BIGSERIAL,
  plattformneutral).
- `backend/app/Http/Resources/DogResource.php:26-60` — Muster
  `'profileImageUrl' => $this->profile_image ? Storage::disk('public')
  ->url($this->profile_image) : null` (`:46-48`) — eine fertige,
  Server-seitig gebaute Public-URL im JSON, **anders** als
  `TrainingAttachmentResource` (siehe oben). Liefert bereits
  `whenLoaded('customer'|'vaccinations'|'bookings'|'anamnesisResponses'|
  'trainingLogs')` (`:54-58`) — **keine** `attachments`-Zeile, muss
  ergänzt werden.
- `backend/app/Http/Controllers/Api/DogController.php:277-330` —
  `overview()`: lädt aktuell `customer.user`, `customer.trainer`,
  `anamnesisResponses` (+ `template`, `completedBy`), `trainingLogs`
  (+ `trainer`, `attachments` — **das sind die `TrainingAttachment`s
  pro Trainingslog, nicht die neuen Dog-Medien**), `bookings` (+
  `trainingSession.course`). Antwortformat:
  `response()->json(['dog' => new DogResource($dog), 'courses' =>
  CourseResource::collection($courses)])`.
- `backend/app/Http/Controllers/Api/DogController.php:162-184` —
  `uploadImage()`: Vorbild für Dog-bezogenen Einzeldatei-Upload.
  Validierung `image|mimes:jpg,jpeg,png,gif,webp|max:5120` (5 MB,
  `:167`), Löschen der alten Datei vor dem Speichern der neuen
  (`:174-176`), Dateiname via `'dog_'.$dog->id.'_'.Str::uuid().'.'.
  $extension` (`:178`), Speicherung via `storeAs('dog-images', ...,
  'public')` (`:179`).
- `backend/app/Policies/DogPolicy.php:29-38` — `view()`:
  `isAdminOrTrainer()` ODER (Customer UND eigener Hund). **Nicht**
  die eigentliche Schranke für die Übersichtsseite — das ist die
  Route-Middleware `can:trainer` (siehe nächster Punkt).
- `backend/routes/api.php:123-124` — `Route::middleware('can:trainer')
  ->get('/dogs/{dog}/overview', [DogController::class, 'overview'])`.
  Dasselbe, bereits etablierte Gate wird für die neuen
  Dog-Attachment-Routen wiederverwendet (siehe Entscheidung 4).
- `backend/app/Providers/AppServiceProvider.php:54-64` —
  `Gate::define('trainer', fn ($user) => $user->isTrainer() ||
  $user->isAdmin())`.
- `backend/app/Models/User.php:92,100,116` — `isAdmin()`, `isTrainer()`,
  `isAdminOrTrainer()`.
- Im Repo existiert **kein** `backend/app/Providers/AuthServiceProvider.php`
  (`find backend/app/Providers -iname "*Auth*"` liefert keinen Treffer).
  Policies wie `DogPolicy` und `TrainingAttachmentPolicy` werden also
  über Laravels automatische Konventions-Erkennung
  (`App\Models\{X}` → `App\Policies\{X}Policy`) gefunden, nicht über
  eine explizite Map. `DogAttachmentPolicy` braucht deshalb **keine**
  zusätzliche Registrierung.

### Frontend: bestehende Komponenten
- `frontend/src/views/dogs/DogOverviewView.vue:200-206` — aktueller
  Medien-Platzhalter (statischer Text, kein Markup/State dafür).
  `DogOverviewView.vue:211-397` (`<script setup lang="ts">`) hat
  bereits `loading`/`error`/`forbidden`/`notFound`-Refs und
  `loadOverview()` — wird für die neue Upload-/Lösch-Logik erweitert,
  nicht neu geschrieben.
- `frontend/src/components/AttachmentList.vue:263-341` — Props:
  `attachments: TrainingAttachment[]` (`:269`, importiert aus
  `@/api/trainingAttachments`), `canDelete`, `viewMode`, `showFilters`.
  Die Komponente nutzt vom importierten Typ nur die Felder `id`,
  `fileType`, `filePath`, `fileName`, `uploadedAt`, `downloadUrl`
  (geprüft gegen das gesamte Template, Zeilen 1-261) — **keine**
  Training-Log-spezifischen Felder wie `trainingLogId`. Strukturell ist
  die Komponente also bereits generisch nutzbar, nur die **Typannotation**
  bindet sie unnötig eng an `TrainingAttachment` (siehe Entscheidung 3).
  Ruft zudem direkt `trainingAttachmentsApi.getPublicUrl()`
  (`:306-308`, Import `:266`) — **das** ist eine echte Kopplung an das
  Training-Attachment-API-Modul, die bei Wiederverwendung aufgelöst
  werden muss (Lösung: `getPublicUrl` als Prop/Funktion statt fest
  verdrahteten Import, siehe Entscheidung 3).
- `frontend/src/api/trainingAttachments.ts:1-85` — Vorbild für das neue
  `frontend/src/api/dogAttachments.ts` (Struktur: Interface, Upload via
  `FormData`, `deleteAttachment()`, `getDownloadUrl()`, `getPublicUrl()`).
- `frontend/src/views/dogs/DogOverviewView.vue:171-178` — bestehende
  Verwendung von `AttachmentList` für `TrainingAttachment`s pro
  Trainingslog (`:can-delete="false"`) — bleibt unverändert; der neue
  Dog-Medien-Abschnitt ist ein **zweiter**, unabhängiger Einsatz
  derselben (verallgemeinerten) Komponente mit `:can-delete="true"`.

### Shared-Hosting-Rahmenbedingungen (CLAUDE.md)
- Abschnitt 3: Demo/Produktion = MySQL, eingeschränktes Dateisystem,
  kein `exec`/`shell_exec`, kein Node zur Laufzeit, kein dauerhafter
  Queue-Worker.
- Abschnitt 4.3: `storage:link` wird bereits genutzt
  (`backend/config/filesystems.php:76-78`, `public`-Disk
  `:41-48`, `url` via `env('APP_URL').'/storage'`).

## Entscheidungen

### Entscheidung 1: Getrenntes `DogAttachment`-Model statt Polymorphisierung von `TrainingAttachment`

**Geprüfte Alternative (polymorphe Lösung):** Ein gemeinsames
`Attachment`-Model mit `attachable_type`/`attachable_id`
(`morphTo()`), das sowohl `TrainingLog` als auch `Dog` als Owner
unterstützt. Das hätte eine einzige Tabelle, einen Controller, eine
Policy für beide Fälle.

**Dagegen entschieden, aus folgenden Gründen:**

1. **Migrationsrisiko am produktiven, bereits getesteten Bestand.**
   Eine Umstellung von `training_attachments` auf eine polymorphe
   Struktur verlangt entweder (a) eine Datenmigration bestehender Zeilen
   (ändert eine bereits produktiv genutzte Tabelle mit echten Daten —
   Rollback bei Fehlschlag ist auf Shared Hosting ohne Shell-Zugriff
   deutlich riskanter als eine rein additive neue Tabelle) oder (b) zwei
   parallele Strukturen trotzdem — was den vermeintlichen Vorteil
   zunichtemacht. Reine additive Changes (neue Tabelle, keine Änderung
   bestehender Tabellen) sind laut Vorbild-Change `design.md`
   ("Migrationspfad") und allgemeiner Projektpraxis das bevorzugte,
   risikoärmere Muster.
2. **Abweichende Fachsemantik bei der Löschberechtigung.**
   `TrainingAttachmentPolicy::delete()` beschränkt Trainer auf selbst
   hochgeladene Anhänge (Uploader-Eigentümerschaft über
   `trainingLog->trainer_id`, siehe Kontext). Die User-Entscheidung für
   Dog-Medien ist ausdrücklich **"alle Trainer dürfen löschen"** — keine
   Eigentümerschaftsprüfung. Eine gemeinsame Policy müsste intern nach
   `attachable_type` verzweigen, was die Single-Responsibility einer
   einzelnen Policy-Klasse verletzt und die Lesbarkeit beider Regeln
   verschlechtert, verglichen mit zwei kleinen, je in sich klaren
   Policy-Klassen (`DogAttachmentPolicy`, unverändertes
   `TrainingAttachmentPolicy`).
3. **Abweichende Lebensdauer/Kaskadierung.** `TrainingAttachment` hängt
   an einer einzelnen Trainingseinheit (`onDelete('cascade')` auf
   `training_log_id`, nicht nullable). Dog-Medien sollen dauerhaft am
   Hund bestehen bleiben, unabhängig von einzelnen Trainingseinheiten —
   das ist bereits der explizite Grund, warum `TrainingAttachment` für
   diesen Zweck fachlich nicht passt (siehe `proposal.md`, "Why").
4. **Geringere Duplikation als befürchtet.** Die eigentliche
   Code-Duplikation zwischen den beiden Attachment-Stacks beschränkt
   sich auf Validierungs-/Storage-Boilerplate (Mime-Erkennung,
   Dateiname-Sanitizing, `storeAs(...)`), nicht auf Domänenlogik. Diese
   Duplikation ist gering, lokal begrenzt (jeweils ein Controller) und
   laut YAGNI/KISS kein ausreichender Grund, zwei fachlich
   unterschiedliche Domänen (Trainingsdokumentation vs. Hundestammdaten)
   künstlich über eine gemeinsame polymorphe Tabelle zu koppeln.
5. **Die Triage-Empfehlung (getrennt lassen) und die Analyse hier
   kommen zum selben Ergebnis.** Dieses Ergebnis wurde dem User am
   2026-12-29 explizit zur Bestätigung vorgelegt ("ein neues getrenntes
   Model") und von ihm bestätigt — kein offener Punkt mehr.

**Konsequenz:** Neues Model `App\Models\DogAttachment`, neue Migration
`dog_attachments` (siehe unten), analog zu `TrainingAttachment`
aufgebaut, aber mit `dog_id` statt `training_log_id` und einer eigenen
Policy ohne Uploader-Eigentümerschaftsprüfung.

### Entscheidung 2: Keine separate Index-Route für Dog-Attachments — Auslieferung über `DogController::overview()`

Die Team-Übersichtsseite ist der einzige Ort im Frontend, an dem
Dog-Medien angezeigt werden sollen (Triage: "auf der Übersichtsseite").
Ein zusätzlicher `GET /api/v1/dogs/{dog}/attachments`-Index-Endpunkt
wäre YAGNI — die bestehende `overview()`-Methode lädt bereits alle
anderen Relationen des Hundes in einem Request. Die neue Relation
`Dog::attachments()` wird deshalb zusätzlich in
`DogController::overview()` eager geladen (sortiert nach `uploaded_at`
absteigend, analog zur bestehenden Sortierung der anderen Relationen)
und über ein neues `DogResource`-Feld `attachments` ausgeliefert.

Benötigt werden deshalb nur:
- `POST /api/v1/dogs/{dog}/attachments` (Upload — nimmt die Dog-ID aus
  der Route, kein zusätzliches Formularfeld nötig)
- `DELETE /api/v1/dog-attachments/{dogAttachment}` (Löschen)
- `GET /api/v1/dog-attachments/{dogAttachment}/download` (Download,
  analog zu `training-attachments.download`)

Kein `index`, kein `show` auf `dog-attachments` — es gibt keinen
Use-Case dafür außerhalb der Übersichtsseite (die über `overview()`
bereits versorgt wird). Das Frontend aktualisiert nach erfolgreichem
Upload/Löschen lokal die Liste in-memory (optimistic update mit dem
vom Server zurückgegebenen Attachment-Objekt bzw. Entfernen per ID) statt
die komplette Übersichtsseite neu zu laden — analog zu etablierten
Mustern bei anderen Listen-Mutationen im Projekt (kein Full-Reload nach
Mutation).

### Entscheidung 3: `AttachmentList.vue` strukturell verallgemeinern statt duplizieren

Wie im Kontext oben belegt, verwendet `AttachmentList.vue`
inhaltlich nur eine generische Teilmenge von Feldern
(`id`, `fileType`, `filePath`, `fileName`, `uploadedAt`, `downloadUrl`)
und hat nur zwei echte Kopplungspunkte an `TrainingAttachment`:

1. Die TypeScript-Prop-Signatur `attachments: TrainingAttachment[]`
   (`AttachmentList.vue:269`).
2. Der fest verdrahtete Import
   `trainingAttachmentsApi.getPublicUrl()` (`AttachmentList.vue:266,
   306-308`).

**Lösung (DRY, Interface Segregation):**
- Neues, schmales Interface `GenericAttachment` (z. B. in
  `frontend/src/components/AttachmentList.vue` selbst exportiert, oder
  in einem neuen `frontend/src/types/attachment.ts` — Detailentscheidung
  bei T03/dev-typescript) mit genau den tatsächlich genutzten Feldern:
  `{ id: number; fileType: 'image' | 'video' | 'document'; filePath:
  string; fileName: string; uploadedAt: string; downloadUrl: string }`.
  `TrainingAttachment` (`frontend/src/api/trainingAttachments.ts:3-13`)
  und das neue `DogAttachment` (`frontend/src/api/dogAttachments.ts`)
  erfüllen dieses Interface strukturell bereits, ohne dass eine der
  beiden API-Dateien geändert werden muss.
- Prop-Typ auf `GenericAttachment[]` ändern.
- `getPublicUrl` wird zu einer **Prop** (Funktion `(filePath: string)
  => string`, Default bleibt optional auf
  `trainingAttachmentsApi.getPublicUrl` gesetzt, um die bestehende
  Verwendung in `DogOverviewView.vue:171-178` ohne Anpassung
  lauffähig zu halten) statt eines fest verdrahteten Imports. Der neue
  Dog-Medien-Abschnitt übergibt stattdessen
  `dogAttachmentsApi.getPublicUrl`.
- `deleteAttachment`-Emit bleibt wie bisher rein eventbasiert
  (`emit('delete', attachment)`) — die aufrufende View entscheidet,
  welche API sie für das tatsächliche Löschen aufruft. Keine Änderung
  an diesem bereits sauber entkoppelten Muster nötig.

Das ist eine **gezielte, kleine** Verallgemeinerung (wenige Zeilen),
keine große Refaktorierung — bewusst kein neues, komplett generisches
"Media"-Abstraktionslayer (YAGNI), da aktuell nur zwei konkrete
Verwendungsfälle existieren.

### Entscheidung 4: Autorisierung — `can:trainer`-Middleware + Policy ohne Uploader-Einschränkung

**Mit dem User am 2026-12-29 explizit bestätigt:** "Zugriff für alle
Trainer und Admin, Sichtbarkeit nur für Trainer und Admin." Gegen den
Code abgeglichen: `Gate::define('trainer', fn ($user) =>
$user->isTrainer() || $user->isAdmin())`
(`backend/app/Providers/AppServiceProvider.php:58-60`) deckt "Trainer
und Admin" bereits exakt ab — das für die neuen Routen vorgesehene
`can:trainer`-Gate (identisch zum bestehenden Gate der
`/dogs/{dog}/overview`-Route) ist also sowohl für Upload/Löschen als
auch für die Sichtbarkeit der gesamten Übersichtsseite bereits die
richtige, vollständige Schranke. Es ist **keine** zusätzliche
Admin-Sonderregel und **kein** Admin-Ausschluss nötig — diese
Entscheidung erfordert keine Code- oder Schema-Änderung gegenüber dem
ursprünglichen Entwurf, nur diese explizite Dokumentation.

Analog zu Entscheidung 2 in `add-dog-customer-overview-page`: Die
tatsächliche Zugriffsschranke gegen Kunden ist die Route-Middleware
`Route::middleware('can:trainer')`, nicht die Policy. Alle drei neuen
Routen werden in dieselbe `can:trainer`-Gruppe gelegt wie die
bestehende `/dogs/{dog}/overview`-Route. `DogAttachmentController`
ruft zusätzlich (Defense-in-Depth, konsistent zum Projektstil)
`$this->authorize('create', DogAttachment::class)` bzw.
`$this->authorize('delete', $dogAttachment)` auf.

`DogAttachmentPolicy`:
- `create()`: `$user->isAdminOrTrainer()` — **kein** Unterschied zu
  `TrainingAttachmentPolicy::create()`.
- `delete()`: `$user->isAdminOrTrainer()` — **bewusst ohne**
  Uploader-Eigentümerschaftsprüfung (im Unterschied zu
  `TrainingAttachmentPolicy::delete()`), weil der User für Dog-Medien
  ausdrücklich "alle Trainer dürfen löschen" entschieden hat.
- `view()`: wird nicht gesondert gebraucht, da es keine eigene
  `show`-Route gibt (Entscheidung 2) — Lesezugriff läuft ausschließlich
  über `overview()`, dort bereits durch `can:trainer` + `DogPolicy::view`
  (Defense-in-Depth) geschützt.

### Entscheidung 5: Datenmodell von `DogAttachment` und Storage-Pfadschema

```php
Schema::create('dog_attachments', function (Blueprint $table) {
    $table->id();
    $table->foreignId('dog_id')->constrained()->onDelete('cascade');
    $table->enum('file_type', ['image', 'video', 'document']);
    $table->string('file_path');
    $table->string('file_name');
    $table->dateTime('uploaded_at');
    $table->timestamps();

    $table->index('dog_id');
    $table->index('file_type');
});
```

1:1 am Vorbild `create_training_attachments_table.php` orientiert
(Laravel-Schema-Builder-Methoden, kein raw SQL, kein
plattformspezifischer Typ — siehe "DB-Portabilität" unten). **Bewusst
keine zusätzliche `uploaded_by`-Spalte:** Da ohnehin alle Trainer
alles löschen dürfen (Entscheidung 4) und kein Audit-Trail gefordert
wurde, wäre das Nachhalten des Uploaders aktuell ungenutzte
Zusatzkomplexität (YAGNI). Falls später ein Audit-Bedarf entsteht,
ist das eine additive Spalten-Migration als eigener, kleiner Change.

Storage: `public`-Disk (identisch zu `TrainingAttachment` und
`Dog::profile_image`), Pfadschema
`dog-attachments/{dog_id}/{filename}`, Dateiname
`'dog_'.$dog->id.'_'.Str::uuid().'.'.$extension` (Muster aus
`DogController::uploadImage()`, `DogController.php:178`, statt des
älteren `uniqid().'_'.time()`-Musters aus
`TrainingAttachmentController.php:86` — `Str::uuid()` ist das neuere,
bereits im selben Model-Kontext (`Dog`) etablierte Muster und wird aus
Konsistenzgründen hier übernommen).

`DogAttachmentResource` liefert zusätzlich eine fertige `url`
(`Storage::disk('public')->url($this->file_path)`), analog zu
`DogResource::profileImageUrl` — bewusst **robuster** als
`TrainingAttachmentResource`, das dem Frontend die URL-Konstruktion
überlässt (siehe Kontext). Das vermeidet eine weitere Stelle im
Frontend, die `${baseURL}/storage/${filePath}` von Hand zusammensetzen
muss.

## Shared-Hosting-Strategie

### Datei-Limits und erlaubte Typen (final vom User am 2026-12-29 entschieden)

| Kategorie | Erlaubte Erweiterungen/Mimes | Max. Größe |
|-----------|-------------------------------|------------|
| Bild      | jpg, jpeg, png, gif, webp     | 5 MB       |
| Video     | mp4, mov, avi                 | **512 MB** |
| Dokument  | pdf, doc, docx                | 10 MB      |

Begründung: identische Extension-/Mime-Listen wie die bereits
produktiv genutzten `StoreTrainingAttachmentRequest.php:33` (Bild/
Video/Dokument-Typen) und `DogController::uploadImage()`
(`DogController.php:167`, Bild-Typen) — keine neuen, ungeprüften
Formate. Bild (≤5 MB) und Dokument (≤10 MB) übernehmen den
ursprünglichen Triage-Vorschlag unverändert. Das **Video-Limit wurde
vom User explizit auf 512 MB angehoben** (ursprünglicher
Triage-Vorschlag: 50 MB) — dem User wurde dabei die Frage
"Wie soll mit dem Shared-Hosting-Risiko bei 512-MB-Video-Uploads
umgegangen werden?" vorgelegt; die Antwort war **"512 MB best effort"**
(explizit **nicht** Chunked/Resumable Upload, **nicht** ein
Kompromisswert wie 100 MB). Diese Entscheidung ist damit final, kein
weiterer Abstimmungsbedarf im Spec-Gate.

**Validierungsansatz (abweichend vom `max`-Rule-Muster von
`StoreTrainingAttachmentRequest`, das einen einzigen globalen
50-MB-Wert für alle Typen nutzt):** Da pro Kategorie unterschiedliche
Limits gelten, reicht eine einzelne statische `max:`-Regel nicht aus.
`StoreDogAttachmentRequest` validiert deshalb in zwei Schritten:
1. `file` ist `required|file|mimes:jpg,jpeg,png,gif,webp,mp4,mov,avi,
   pdf,doc,docx` (Typ-Whitelist, kein Größenlimit in dieser Regel).
2. In `withValidator()` wird nach bestandener Basisvalidierung anhand
   des erkannten Mime-Typs (`getMimeType()`, dieselbe Methode wie in
   `TrainingAttachmentController::getFileTypeFromMime()`,
   `TrainingAttachmentController.php:160-171` — die Hilfsfunktion wird
   1:1 in `DogAttachmentController` übernommen, da sie dieselbe
   Dateikategorisierung braucht) die passende Größengrenze geprüft
   (Bild 5120 KB, **Video 524288 KB (512 MB)**, Dokument 10240 KB) und
   bei Überschreitung ein `422` mit typ-spezifischer Fehlermeldung
   erzeugt (`$validator->errors()->add('file', '...')`). Das hält die
   Validierungslogik vollständig im FormRequest (konsistent mit dem
   Projektmuster "Validierung gehört in die FormRequest-Klasse") statt
   sie in den Controller zu verlagern.

### Storage-Strategie
- `public`-Disk wiederverwendet (keine neue Disk-Konfiguration nötig,
  `storage:link` ist bereits etabliert, CLAUDE.md Abschnitt 4.3).
- Kein serverseitiges Transcoding/Thumbnailing — rohe Dateispeicherung,
  identisch zum bestehenden `TrainingAttachment`-Ansatz. Begründung:
  kein `exec`/`shell_exec` auf Shared Hosting, keine
  Bildbearbeitungs-Bibliothek mit nativen Abhängigkeiten vorausgesetzt
  (GD/Imagick sind zwar auf den meisten Shared-Hosting-PHP-Stacks
  vorhanden, aber nicht garantiert — kein neues Hard-Requirement
  einführen, YAGNI).
- **Speicherverarbeitung bei 512-MB-Dateien (Memory-Risiko geprüft):**
  Sowohl der bestehende `TrainingAttachmentController::store()`
  (`TrainingAttachmentController.php:89-93`, `$file->storeAs(...)`)
  als auch `DogController::uploadImage()`
  (`DogController.php:179`, `$file->storeAs(...)`) nutzen bereits
  Laravels `UploadedFile::storeAs()`, das intern PHPs
  Temp-Upload-Mechanismus nutzt und die Datei **gestreamt** von der
  temporären Upload-Datei (von PHP selbst bereits auf Platte
  abgelegt, nicht im PHP-Prozessspeicher gehalten) zur Ziel-Disk
  kopiert — **kein** vollständiges Einlesen der Datei in den
  PHP-Arbeitsspeicher (`memory_limit`). Dieses Verhalten ist
  größenunabhängig: `DogAttachmentController::store()` übernimmt
  dasselbe `storeAs()`-Muster 1:1 (siehe Entscheidung 5/`tasks.md`
  T02), es ändert sich **nichts** an der Verarbeitungslogik zwischen
  50 MB und 512 MB. Das einzige real betroffene Limit ist deshalb
  `upload_max_filesize`/`post_max_size` auf PHP-INI-Ebene (siehe
  nächster Punkt), nicht `memory_limit`.
- **Dateigrößen-Validierung auf Anwendungsebene (FormRequest) ist
  kein Ersatz für die PHP-INI-Werte `upload_max_filesize`/
  `post_max_size` auf dem jeweiligen Hoster — bei 512 MB ist das
  ein akzeptiertes, dokumentiertes Betriebsrisiko, keine offene
  Frage:** Viele Shared-Hosting-Anbieter konfigurieren
  `upload_max_filesize`/`post_max_size` deutlich niedriger als
  512 MB (häufig im Bereich 8–128 MB). Liegt der Hoster-Wert unter
  512 MB, schlägt ein großer Video-Upload bereits auf PHP-Ebene fehl
  (HTTP 413 "Request Entity Too Large" bzw. ein von PHP geleerter
  `$_FILES`/`$request->file()`, der dann als Validierungsfehler
  "Datei fehlt" erscheint) — **bevor** die
  `StoreDogAttachmentRequest`-Validierung überhaupt greift. **Das ist
  die vom User bewusst gewählte "best effort"-Variante** (Entscheidung
  auf die Frage "Wie soll mit dem Shared-Hosting-Risiko bei
  512-MB-Video-Uploads umgegangen werden?", Antwort: "512 MB best
  effort"): kein Chunked/Resumable Upload, keine serverseitige
  Kompromittierung auf einen garantiert überall funktionierenden
  niedrigeren Wert. Konsequenzen, die damit bewusst in Kauf genommen
  werden:
  - Auf Hostern mit niedrigeren PHP-INI-Werten als 512 MB werden große
    Video-Uploads fehlschlagen, bis der Betreiber die Werte in
    `.env`/`php.ini`/`.htaccess`/Hoster-Panel (je nach Hoster
    unterschiedlich überschreibbar) auf mindestens die Zielgröße
    anhebt — ohne Erfolgsgarantie, da manche Shared-Hosting-Anbieter
    einen Hard-Cap setzen, der sich vom Kunden gar nicht überschreiben
    lässt.
  - Es gibt keinen automatisierten Fallback (z. B. clientseitige
    Komprimierung) — dieser Change liefert keinen.
  - Diese Grenzen gelten unverändert für Demo **und** Produktion
    (CLAUDE.md Abschnitt 3: beide Shared Hosting).

## DB-Portabilität (CLAUDE.md Abschnitt 4.2/7 — DB-bezogene Task, explizit geprüft)

- **Migration ist DB-kritisch markiert** (siehe `tasks.md`, T01).
- Ausschließlich Laravel-Schema-Builder-Methoden
  (`$table->id()`, `$table->foreignId()->constrained()->onDelete(
  'cascade')`, `$table->enum()`, `$table->string()`,
  `$table->dateTime()`, `$table->timestamps()`, `$table->index()`) —
  identisch zum bereits produktiv auf MySQL **und** Postgres
  verifizierten Vorbild `create_training_attachments_table.php` und
  `create_dogs_table.php` (beide nutzen bereits `$table->enum()` bzw.
  `$table->foreignId()->constrained()`). Kein `DB::raw()`, kein
  `whereRaw()`, keine Postgres-/MySQL-spezifischen Typen oder
  Operatoren (CLAUDE.md Abschnitt 4.2, verbotene Konstrukte werden
  nicht verwendet).
- `$table->enum('file_type', [...])`: Laravel kompiliert das für MySQL
  zu einer nativen `ENUM`-Spalte und für Postgres zu einer
  `CHECK`-Constraint auf einer `VARCHAR`-Spalte — beides vom
  Schema-Builder abstrahiert, kein manueller Plattform-Switch nötig.
  Dasselbe Muster ist bereits in `create_dogs_table.php:20` (`gender`)
  und `create_training_attachments_table.php:17` (`file_type`)
  produktiv im Einsatz.
- **Cascade-Verhalten bei `SoftDeletes` beachten:** `Dog` nutzt
  `SoftDeletes` (`Dog.php:49`). `onDelete('cascade')` auf
  `dog_id` greift nur bei einem **physischen** `DELETE`
  (`forceDelete()`), nicht beim Standard-`$dog->delete()` (Soft
  Delete setzt nur `deleted_at`). Das ist **identisches Verhalten**
  zu allen anderen `dog_id`-Fremdschlüsseln im Bestand (`vaccinations`,
  `bookings`, `anamnesis_responses`, `training_logs` — keiner davon
  wird beim Soft-Delete eines Hundes mit-gelöscht) und damit konsistent,
  kein neues Risiko. Dog-Attachments bleiben bei einem soft-gelöschten
  Hund als verwaiste Dateien/Datensätze bestehen, bis der Hund ggf.
  `forceDelete()`t wird — identisches Verhalten zu den bestehenden
  Relationen, hier bewusst nicht anders gelöst (kein Scope-Creep für
  dieses Change).
- **CI-Matrix:** `.github/workflows/ci.yml:14-45` führt die
  Backend-Tests bereits gegen MySQL **und** Postgres aus
  (`matrix.db: [mysql, postgres]`, Services `mysql:8.0`/`postgres:16`).
  Diese Migration wird dort automatisch mitgeprüft. Lokale
  MySQL-Verifikation gemäß CLAUDE.md Abschnitt 7.1
  (`docker-compose.mysql.yml`) ist laut
  `openspec/triage/20261215-1000-missing-local-mysql-compose.md`
  aktuell **nicht möglich**, da die Datei im Repo fehlt — das ist eine
  bereits erfasste, separate Lücke (reine lokale Komfort-Einschränkung,
  kein CI-Blindspot). `dev-php` kann sich bei Bedarf wie in
  vergleichbaren früheren Changes mit einem Wegwerf-MySQL-Container
  behelfen (siehe Referenz im Triage-Eintrag); das ist nicht Teil
  dieses Changes, hier nur zur Einordnung dokumentiert.

## Risiken / Trade-offs

- **Zwei strukturell sehr ähnliche Attachment-Stacks im Repo**
  (`TrainingAttachment` und `DogAttachment`) nach diesem Change — bewusst
  in Kauf genommen, siehe Entscheidung 1. Risiko: zukünftige
  Bugfixes (z. B. an der Mime-Erkennung) müssen ggf. an zwei Stellen
  nachgezogen werden. Mitigation: `DogAttachmentController` dokumentiert
  explizit den Verweis auf das Schwester-Muster in
  `TrainingAttachmentController`, damit ein Reviewer/zukünftiger
  Entwickler beide Stellen kennt.
- **`AttachmentList.vue`-Verallgemeinerung (Entscheidung 3) ist ein
  Eingriff in eine bestehende, bereits produktiv genutzte Komponente**
  (aktuell verwendet in `TrainingLogsView.vue` und
  `DogOverviewView.vue:171-178`). Risiko: Regressions bei bestehender
  Nutzung. Mitigation: Die Änderung ist rein strukturell (Prop-Typ
  verbreitern, `getPublicUrl` als Prop mit identischem Default), kein
  Verhaltenswechsel für bestehende Aufrufer, die `getPublicUrl` nicht
  explizit übergeben — vollständige Testabdeckung (bestehende Tests für
  `AttachmentList.vue`, falls vorhanden, bleiben grün; T03 ergänzt
  gezielt Tests für den neuen Prop-Pfad) ist Akzeptanzkriterium.
- **Dateigrößen-Validierung schützt nicht vor zu restriktiven
  PHP-INI-Werten einzelner Hoster, besonders relevant bei 512 MB**
  (siehe "Shared-Hosting-Strategie"). Kein Code-Risiko, sondern ein vom
  User am 2026-12-29 bewusst akzeptiertes Betriebsrisiko ("512 MB best
  effort", ausdrücklich ohne Chunked Upload und ohne
  Erfolgsgarantie je Hoster) — **kein offener Punkt mehr**, nur zur
  Nachvollziehbarkeit hier weiter dokumentiert.
- **Datei-Limits final:** Bild ≤5 MB, Dokument ≤10 MB, **Video ≤512 MB**
  — vom User am 2026-12-29 final bestätigt (siehe `proposal.md`,
  "Impact"), kein offener Punkt mehr für das Spec-Gate.

## Migrationspfad

Rein additiv: neue Tabelle, neues Model, neue Routen, eine neue
`whenLoaded`-Zeile in `DogResource` und eine zusätzliche eager-geladene
Relation in `DogController::overview()`. Keine Änderung an bestehenden
Tabellen, keine Datenmigration nötig. Der Medien-Platzhalter-Abschnitt
in `DogOverviewView.vue` wird ersetzt (kein Rollback-Datenrisiko, reiner
Frontend-Code).
