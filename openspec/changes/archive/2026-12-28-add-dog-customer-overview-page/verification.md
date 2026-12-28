# Verification: add-dog-customer-overview-page

**Gesamtstatus:** nacharbeit-am-design-nötig (kleinere Korrekturen, keine Blocker für Architektur-Grundentscheidungen)

`openspec validate add-dog-customer-overview-page` → **"Change 'add-dog-customer-overview-page' is valid"** (strukturell ok).

---

## Bestätigt

### Backend — Datenmodell / Relationen
- `backend/app/Models/Dog.php:98,106,114,122,130` — `customer()`, `vaccinations()`, `bookings()`, `anamnesisResponses()`, `trainingLogs()` existieren exakt wie behauptet (design.md Z.6-8, Range 98-133 korrekt umfassend).
- `backend/app/Models/Dog.php:56-74` — `$fillable` enthält u. a. `owner_since`, `age_at_acquisition`, `origin` — bestätigt, inkl. Bezug auf den archivierten Change: `openspec/changes/dog-owner-history/` existiert im Repo.
- `backend/app/Models/Customer.php:98,106,114,122` — `dogs()`, `bookings()`, `credits()`, `invoices()` bestätigt. `user()`/`trainer()` existieren ebenfalls, aber bei **Zeile 82 und 90**, nicht im von design.md Z.12-14 zitierten Bereich `Customer.php:98-125` — die zwei BelongsTo-Relationen liegen außerhalb des zitierten Bereichs (siehe "Widerlegt").
- `backend/app/Models/AnamnesisResponse.php:64,72,80,88` — `dog()`, `template()`, `completedBy()`, `answers()` bestätigt (design.md Z.15-17).
- `backend/app/Models/Booking.php` — Migration `2025_12_22_184856_create_bookings_table.php:16` zeigt `training_session_id` **ohne** `->nullable()` — bestätigt "nicht nullable" (design.md Z.37). Enum-Erweiterung um `cancellation_requested` bestätigt in `2026_05_04_110001_add_cancellation_requested_status_to_bookings_table.php` (treiberabhängig für sqlite/pgsql/mysql). `course_run_id` nullable ergänzt via `2026_05_23_000003_add_course_run_id_to_bookings.php` — bestätigt.
- `backend/app/Models/TrainingSession.php:48-49,78,88,96,104,112` — Spalten `course_id`, `course_run_id`; Methoden `course()`, `courseRun()`, `trainer()`, `bookings()`, `trainingLogs()` bestätigt (design.md Z.45-52). `course_id` ist **nullable** in `2025_12_22_184838_create_sessions_table.php:15` (`$table->foreignId('course_id')->nullable()...`) — bestätigt die Kernaussage "jede Session, die zu einem Kurs gehört, hat course_id gesetzt" (Umkehrschluss: Sessions ohne Kurs haben `course_id = null`), Entscheidung 4s `?->course`-Code behandelt das korrekt.
- `backend/app/Models/Course.php:106`, `backend/app/Models/CourseRun.php:67,87` — `Course::runs()`, `CourseRun::course()`, `CourseRun::bookings()` bestätigt (design.md Z.58-60).
- Da `bookings.training_session_id` nicht nullable ist, hat jede Buchung immer eine `trainingSession` — bestätigt als direkte Konsequenz der Migration.

### Backend — Resources
- `backend/app/Http/Resources/DogResource.php:54-58` — `whenLoaded('customer')`, `whenLoaded('vaccinations')`, `whenLoaded('bookings')`, `whenLoaded('anamnesisResponses')`, `whenLoaded('trainingLogs')` bestätigt, keine Änderung nötig (design.md Z.63-68).
- `backend/app/Http/Resources/CustomerResource.php:42,47,48` — `fullAddress`, `user`, `trainer` Felder bestätigt (Grundlage für tasks.md T02 "dog.customer.user.fullName/email/phone", "dog.customer.fullAddress", "dog.customer.trainer.fullName").
- `backend/app/Http/Resources/UserResource.php:33` — `fullName` Feld bestätigt.
- `backend/app/Http/Resources/BookingResource.php` — **kein** `courseRun`-Feld vorhanden (design.md Entscheidung 4, Z.244-246 "fehlt") — bestätigt.
- `backend/app/Http/Resources/CourseRunResource.php` — **kein** `course`-Feld vorhanden (design.md Z.246-247 "fehlt ebenfalls") — bestätigt.
- `backend/app/Http/Resources/TrainingLogResource.php` — liefert bereits `attachments` über `TrainingAttachmentResource::collection($this->whenLoaded('attachments'))`; Shape identisch zum Frontend-Interface `TrainingAttachment` (`frontend/src/api/trainingAttachments.ts:3-13`: `id, trainingLogId, fileType, filePath, fileName, uploadedAt, downloadUrl, createdAt, updatedAt`) — bestätigt, die Wiederverwendung von `AttachmentList.vue` mit diesen Daten ist technisch kompatibel.
- `backend/app/Http/Controllers/Api/DashboardController.php:101-147` — kombiniert `stats`, `upcomingSessions`, `recentBookings` u. a. in einer `response()->json([...])` — bestätigt als Vorbild-Muster für Entscheidung 5.

### Backend — Autorisierung (zentrale Prüfung, Punkt 1 des Auftrags)
- `backend/app/Policies/DogPolicy.php:29-38` — `view()`: Admin/Trainer dürfen jeden Hund sehen, Kunden nur den eigenen (`$dog->customer->user_id === $user->id`) — **bestätigt exakt wie behauptet**. Die Policy würde Kunden tatsächlich Zugriff auf den eigenen Hund gewähren, was der User-Entscheidung "Nur Trainer/Personal" widerspräche.
- `backend/app/Providers/AppServiceProvider.php:58-60` — `Gate::define('trainer', function ($user) { return $user->isTrainer() || $user->isAdmin(); });` existiert **bestätigt**, inhaltlich exakt wie behauptet (Zeilenbereich im design.md mit `54-64` leicht großzügig zitiert — der Trainer-Gate selbst liegt bei 58-60, Admin-Gate bei 54-56, Customer-Gate bei 62-64; alle drei liegen aber plausibel im zitierten Range). Kleinere Ungenauigkeit: design.md zitiert die Gate-Definition in Arrow-Function-Syntax (`fn ($user) => …`), tatsächlich ist es eine klassische `function ($user) { return …; }`-Closure — inhaltlich identisch, syntaktisch nicht exakt wie im Kontext-Text dargestellt (kosmetisch, kein Blocker).
- `backend/routes/api.php:89,208` — `Route::middleware('can:trainer')->get('/pricing-items/options', ...)` bzw. `.../trainers/options` — **bestätigt exakt** inkl. Zeilennummern (proposal.md Z.43-45, design.md Z.100-105).
- `backend/bootstrap/app.php` registriert **keinen** eigenen `can`-Alias; die Middleware-Alias `'can' => \Illuminate\Auth\Middleware\Authorize::class` ist Laravel-Default (bestätigt in `backend/vendor/laravel/framework/src/Illuminate/Foundation/Configuration/Middleware.php:785`). Da `composer.lock` `laravel/framework: v11.51.0` ausweist, ist `Route::middleware('can:trainer')` in Laravel 11 eine gültige, bereits produktiv im selben `routes/api.php` zweimal verwendete Syntax — **bestätigt, kein Laravel-Versions-Risiko**.
- `backend/routes/api.php:78` — die gesamte `v1`-Gruppe (inkl. Zeile 115 `apiResource('dogs', ...)` und Zeile 208) liegt unter `Route::prefix('v1')->middleware('auth:sanctum')->group(...)` — bestätigt, die neue Route wäre automatisch durch `auth:sanctum` abgesichert, HTTP 401 für nicht authentifizierte Zugriffe ist technisch plausibel.
- **Fazit zu Punkt 1 des Auftrags:** Die Architekten-Annahme ist in allen drei Teilfragen bestätigt: (a) das Gate existiert wie behauptet, (b) `DogPolicy::view()` ist tatsächlich zu permissiv für "Nur Trainer/Personal", (c) `can:trainer` ist in Laravel 11 gültige, bereits etablierte Middleware-Syntax.

### Backend — Routen
- `backend/routes/api.php:115-120` — `apiResource('dogs', ...)` sowie `/dogs/{dog}/vaccinations`, `/dogs/{dog}/training-logs`, `/dogs/{dog}/bookings`, `/dogs/{dog}/request-deletion`, `/dogs/{dog}/upload-image` — Zeilennummern exakt bestätigt (proposal.md Z.7-9, design.md Z.283-284).
- `backend/app/Http/Controllers/Api/DogController.php:48-52` — Trainer-Zuordnungsfilter in `index()` bestätigt exakt (design.md Z.189-190).
- `backend/app/Http/Controllers/Api/DogController.php:66-68` — Filter nach `customerId` in `index()` bestätigt exakt (tasks.md T03 Z.182-183).
- `backend/app/Http/Controllers/Api/DogController.php:109-114` — `show()` lädt nur `customer.user`, `vaccinations`, `trainingLogs` — bestätigt exakt (design.md Z.70-72).
- `backend/app/Http/Controllers/Api/DogController.php:257` — `bookings()` sortiert `orderBy('booking_date', 'desc')` — bestätigt exakt (design.md Z.209-210, Entscheidung 3).
- Alle Methoden `show()`, `bookings()`, `trainingLogs()`, `vaccinations()`, `requestDeletion()` in `DogController.php` rufen tatsächlich `$this->authorize('view', $dog)` auf — bestätigt die Konsistenz-Behauptung aus design.md Entscheidung 2 / tasks.md T01.
- `backend/app/Http/Controllers/Api/CustomerController.php:99-109` — `show()` lädt `user`, `trainer`, `dogs`, `bookings.trainingSession`, `credits.creditPackage`, `invoices.items` — bestätigt exakt (design.md Z.74-76, Zeilenbereich minimal abweichend: 99-109 statt 103-113, inhaltlich deckungsgleich).

### Backend — TrainingLog-Diskrepanz (Punkt 3 des Auftrags)
- `backend/app/Models/TrainingLog.php:19-26` — Docblock nennt `log_date`, `title`, `notes`, `recommendations` — **bestätigt**, diese Felder existieren nicht in der Migration.
- `backend/database/migrations/2025_12_22_185033_create_training_logs_table.php:14-26` — tatsächliche Spalten: `dog_id`, `training_session_id` (nullable), `trainer_id`, `progress_notes`, `behavior_notes`, `homework`, Timestamps — **keine** `log_date`-Spalte — bestätigt exakt.
- `backend/app/Models/TrainingLog.php:100-112` — `scopeBetweenDates()` und `scopeRecent()` referenzieren `log_date` (`whereBetween('log_date', ...)`, `where('log_date', '>=', ...)`, `orderBy('log_date', ...)`) — bestätigt, diese Scopes sind tot/fehlerhaft, da `log_date` nicht existiert.
- `grep -rn "scopeRecent\|scopeBetweenDates" backend/app backend/database` liefert **ausschließlich** Treffer innerhalb von `TrainingLog.php` selbst (Definition) — bestätigt, keine Aufrufer im Bestand.
- **Fazit zu Punkt 3:** Vollständig bestätigt, keine Einschränkung.

### Frontend — CustomerDetailModal.vue und Ablösung (Punkt 4 des Auftrags)
- `frontend/src/components/CustomerDetailModal.vue` — `wc -l` ergibt exakt **152 Zeilen** — bestätigt.
- Zeilen 37-67 (Halter-Basisdaten: Name/E-Mail/Telefon/Adresse), 70-78 (flache Hundeliste), 81-94 (Buchungsliste), 133-151 (`getBookingStatusClass`/`getBookingStatusLabel`) — alle Zeilenangaben bestätigt exakt.
- `getBookingStatusClass`/`getBookingStatusLabel` (Zeilen 133-151) kennen nur `confirmed|pending|cancelled|attended`, **nicht** `cancellation_requested` — bestätigt die Behauptung aus tasks.md T02 ("fehlte dort bisher").
- `frontend/src/views/customers/CustomersView.vue` — alle zitierten Zeilen exakt bestätigt: `viewCustomer()` Aufruf Zeile 58, Import Zeile 117, Template-Einbindung Zeilen 104-109, Ref `showDetailModal` Zeile 129, `viewCustomer()`-Funktion Zeilen 188-191, `closeDetailModal()` Zeilen 198-201.
- `frontend/src/views/dogs/DogsView.vue` — `viewDog()`-Stub exakt Zeilen 197-200 inkl. Kommentar `// Could open a detail modal here` bei Zeile 198 — bestätigt exakt. `loadDogs()` Zeilen 153-180, `params`-Objekt Zeilen 158-161 — bestätigt.
- `grep -rln "CustomerDetailModal" frontend/src` liefert nur `CustomersView.vue` und die Komponente selbst — bestätigt: keine Testdatei und keine weiteren Referenzen im Bestand (tasks.md T03 Z.159-160 Behauptung "keine zugehörige Testdatei im Bestand vorhanden" bestätigt).
- `frontend/src/router/index.ts:6-11` (RouteMeta-Erweiterung inkl. `requiresRole`), `84-95` (bestehende `customers`/`dogs`-Routen) — bestätigt.
- `frontend/src/router/index.ts:194-209` — Guard-Logik für `requiresRole` (Admin immer Zugriff, sonst exakter Rollen-Match, Toast + Redirect auf Dashboard) — bestätigt inhaltlich; die im design.md zitierte Zeilenangabe `192-204` liegt knapp daneben (tatsächlich beginnt der Block bei 194, endet bei ca. 206), aber im Kern korrekt.

### Frontend — AttachmentList.vue Wiederverwendung (Punkt 5 des Auftrags)
- `frontend/src/components/AttachmentList.vue` — Datei existiert, `defineProps<Props>()` mit `canDelete?: boolean` (Default `true`), Nutzung in Templates via `v-if="canDelete"` an zwei Stellen (Lösch-Buttons) — bestätigt, `:can-delete="false"` würde beide Lösch-Buttons ausblenden und entspricht damit dem beschriebenen reinen Anzeige-Zweck.
- Die Komponente erwartet `attachments: TrainingAttachment[]` aus `frontend/src/api/trainingAttachments.ts` — Felder (`fileType`, `filePath`, `fileName`, `downloadUrl`, …) sind identisch zur Backend-`TrainingAttachmentResource`-Ausgabe, die über `trainingLogs.attachments` (eager load aus T01) mitgeliefert wird — bestätigt, die Wiederverwendung ist technisch konsistent und bleibt klar auf `TrainingAttachment`/`TrainingLog`-gebundene Anhänge beschränkt (kein Scope-Übergriff in `add-dog-media-upload`, da dort ein separates, noch nicht existierendes Dog-Medien-Konzept geplant ist — bestätigt durch Abwesenheit einer entsprechenden Struktur im aktuellen Bestand, siehe Triage Z.26-32).

### Backend — Tests
- `backend/tests/Feature/Api/DogApiTest.php:15` — `uses(RefreshDatabase::class);` bestätigt exakt.
- `backend/tests/Feature/Api/DogApiTest.php:717` — `describe('Dog API - Related Resources', function () {` bestätigt exakt als Zeilennummer.

---

## Widerlegt

- **design.md Z.209-212 (Entscheidung 3):** Behauptung "`bookings`: sortiert nach `booking_date` absteigend (konsistent mit … `CustomerController::bookings()`, `CustomerController.php:183`)" → **widerlegt**. Tatsächlich sortiert `CustomerController::bookings()` nach `orderBy('created_at', 'desc')` (bestätigt per `grep -n "orderBy" backend/app/Http/Controllers/Api/CustomerController.php` → Zeile 183 ist exakt `->orderBy('created_at', 'desc')`, nicht `booking_date`). Die Konsistenz-Begründung für die Sortierreihenfolge in T01 stützt sich damit auf ein falsches Vorbild; `DogController::bookings()` (Zeile 257, `booking_date` desc) ist dagegen korrekt zitiert. Kein Blocker für T01 selbst (T01 betrifft nur `DogController`), aber die Begründungskette in design.md ist an dieser Stelle fehlerhaft.

- **tasks.md T03 Z.175-176:** Behauptung "`editCustomer()` (Bearbeiten-Button, öffnet weiterhin `CustomerFormModal`) bleibt unverändert" → **widerlegt**. `editCustomer()` in `frontend/src/views/customers/CustomersView.vue` enthält bei Zeile 185 die Zeile `showDetailModal.value = false`. Da T03 Schritt 2 explizit anweist, den Ref `showDetailModal` (Zeile 129) zu entfernen, aber nur die Vorkommen in Template (104-109), `viewCustomer()` (188-191, wird ohnehin umgebaut) und `closeDetailModal()` (198-201) nennt, bleibt die Referenz in `editCustomer()` (Zeile 185) unerwähnt. Wird `showDetailModal` wie angewiesen entfernt, ohne Zeile 185 anzupassen, entsteht ein TypeScript-Compile-Fehler bzw. `npm run build`/`vue-tsc`-Fehler ("Cannot find name 'showDetailModal'"). Die Aussage "bleibt unverändert" ist damit sachlich nicht haltbar — die Datei muss an dieser Stelle zwingend mitgeändert werden, auch wenn die *Funktion* von `editCustomer()` (CustomerFormModal öffnen) unverändert bleibt.

- **tasks.md T02 Z.109-112 ("Anamnesen"-Abschnitt):** Behauptung, die Liste solle u. a. `completedBy` anzeigen → **teilweise widerlegt / irreführend**. In `backend/app/Http/Resources/AnamnesisResponseResource.php:24` liefert das Feld `completedBy` den **rohen FK-Wert** (`$this->completed_by`, vermutlich eine User-ID), **nicht** den Namen der ausführenden Person. Der tatsächliche verschachtelte User mit Namen liegt unter dem Feld `completedByUser` (`new UserResource($this->whenLoaded('completedBy'))`, Zeile 36). Wird die Frontend-Anzeige wörtlich nach tasks.md gebaut ("completedBy" anzeigen), würde eine rohe Zahl statt eines Namens dargestellt — der Task-Text müsste präzisieren, dass `completedByUser.fullName` (oder `fullName`-Äquivalent) gemeint ist.

- **Zeilenzitat-Ungenauigkeit (design.md Z.12-14):** "`backend/app/Models/Customer.php:98-125` — `dogs()`, `bookings()`, `credits()`, `invoices()` (HasMany), `user()`, `trainer()` (BelongsTo)" → der zitierte Zeilenbereich 98-125 deckt `dogs()` (98), `bookings()` (106), `credits()` (114), `invoices()` (122) korrekt ab, **nicht** aber `user()` (Zeile 82) und `trainer()` (Zeile 90) — diese liegen vor dem zitierten Bereich. Inhaltlich sind beide Relationen vorhanden, nur die Zeilenangabe für zwei der vier genannten Methoden ist falsch.

---

## Nicht auffindbar

Keine Behauptung konnte nicht verifiziert werden — alle im Change-Text genannten Dateien, Klassen, Methoden und Zeilenbereiche existieren im Repository (abgesehen von den oben genannten Abweichungen).

---

## Neue Elemente (Plausibilität)

- `DogController::overview(Dog $dog): JsonResponse` (neu, tasks.md T01) — kein Namenskonflikt mit bestehenden Methoden in `backend/app/Http/Controllers/Api/DogController.php` (geprüft per Read der gesamten Datei).
- Neue Route `GET /api/v1/dogs/{dog}/overview` — kein Kollisionsrisiko mit `apiResource('dogs', ...)` (Zeile 115) oder den bestehenden `/dogs/{dog}/...`-Routen (116-120), da zusätzliches Pfadsegment hinter `{dog}`, analog zu bestehenden Mustern — plausibel (design.md Entscheidung 6 bestätigt).
- `frontend/src/views/dogs/DogOverviewView.vue` (neu) — Pfad `frontend/src/views/dogs/` existiert bereits (`DogsView.vue` liegt dort), konsistenter Ort für eine neue dog-bezogene View.
- Neue Route `/app/dogs/:id` (Name `DogOverview`) als Kind-Route unter `/app` — kein Konflikt mit der bestehenden Route `dogs` (Pfad `'dogs'`, Name `'Dogs'`, Zeile 90-95): `:id`-Segment liegt unterhalb von `/app/dogs`, Vue-Router kann beide Routen nebeneinander auflösen (Geschwister-Pfad mit Parameter), plausibel.
- `CourseResource` wird im neuen Endpunkt importiert und verwendet (`use App\Http\Resources\CourseResource;`) — Klasse existiert bereits (`backend/app/Http/Resources/CourseResource.php`), Import ist einfache Ergänzung, plausibel.

---

## Empfehlung

Die Kernarchitektur-Entscheidungen sind solide durch den Code gedeckt: Das `can:trainer`-Gate existiert exakt wie behauptet, ist in Laravel 11 gültige Middleware-Syntax und wird bereits zweimal identisch produktiv eingesetzt; `DogPolicy::view()` ist tatsächlich zu permissiv für die geforderte "Nur Trainer/Personal"-Regel; die `TrainingLog`-Docblock-Diskrepanz und die toten Scopes sind exakt wie beschrieben; die Ablösung von `CustomerDetailModal.vue` ist zeilengenau nachvollziehbar; `AttachmentList.vue` samt `canDelete`-Prop existiert wie behauptet und ist für die reine Anzeige wiederverwendbar.

Vor Freigabe durch den User (Gate 1) sollte der Architekt drei konkrete Punkte nachbessern: (1) die falsche Zeilen-/Verhaltensbehauptung zu `CustomerController::bookings()` (sortiert nach `created_at`, nicht `booking_date`) aus der Begründungskette in design.md Entscheidung 3 entfernen oder korrigieren; (2) tasks.md T03 um die fehlende Anpassung von `showDetailModal.value = false` in `editCustomer()` (Zeile 185) ergänzen, da die Aussage "bleibt unverändert" sonst zu einem Build-Fehler führt; (3) in tasks.md T02 beim Anamnesen-Abschnitt klarstellen, dass für die Anzeige des Namens der ausführenden Person `completedByUser` (nicht das rohe `completedBy`-Feld) zu verwenden ist. Alle drei Punkte sind kleine, lokal begrenzte Korrekturen ohne Auswirkung auf die grundsätzliche Architektur oder den Scope-Schnitt — kein Showstopper, aber nötig, um T01-T03 ohne Zwischenstopp sauber implementieren zu können.
