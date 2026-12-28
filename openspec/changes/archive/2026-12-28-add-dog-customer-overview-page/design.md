## Kontext

Bestandscode-Referenzen (verifiziert auf `main`, 2026-12-28):

### Models / Relationen
- `backend/app/Models/Dog.php:98-133` — `customer()` (BelongsTo),
  `vaccinations()`, `bookings()`, `anamnesisResponses()`,
  `trainingLogs()` (alle HasMany). `$fillable`
  (`Dog.php:56-74`) enthält u. a. `owner_since`, `age_at_acquisition`,
  `origin` (Stammdaten-Felder aus dem archivierten Change
  `dog-owner-history`).
- `backend/app/Models/Customer.php:98-125` — `dogs()`, `bookings()`,
  `credits()`, `invoices()` (HasMany), `user()`, `trainer()`
  (BelongsTo).
- `backend/app/Models/AnamnesisResponse.php:64-91` — `dog()`
  (BelongsTo), `template()` (BelongsTo `AnamnesisTemplate`),
  `completedBy()` (BelongsTo `User`), `answers()` (HasMany).
- `backend/app/Models/TrainingLog.php:34-95` — **Wichtig:** Das
  Klassen-Docblock (`TrainingLog.php:19-26`) nennt veraltete Felder
  (`title`, `notes`, `log_date`, `recommendations`), die es in der
  Migration **nicht** gibt. Die tatsächlichen Spalten laut
  `backend/database/migrations/2025_12_22_185033_create_training_logs_table.php:14-27`
  sind `dog_id`, `training_session_id` (nullable), `trainer_id`,
  `progress_notes`, `behavior_notes`, `homework`, `created_at`,
  `updated_at` — **keine** `log_date`-Spalte. Die Scopes
  `scopeBetweenDates()` und `scopeRecent()`
  (`TrainingLog.php:100-112`) referenzieren dennoch `log_date` und sind
  damit bereits im Bestand fehlerhaft/tot (werden nirgends aufgerufen,
  siehe `grep -rn "scopeRecent\|scopeBetweenDates\|BetweenDates\|->recent("
  backend/app` — keine Treffer außerhalb der Modelldatei selbst). Dieser
  Change **nutzt diese Scopes nicht** und sortiert stattdessen nach
  `created_at` (siehe Entscheidung 3). Der Dead-Code ist ein
  bestehendes Problem, kein Gegenstand dieses Changes — ggf. eigener
  kleiner Cleanup-Change.
- `backend/app/Models/Booking.php:34-100` — Spalten laut
  `backend/database/migrations/2025_12_22_184856_create_bookings_table.php:14-29`:
  `training_session_id` (**nicht** nullable), `customer_id`, `dog_id`,
  `course_run_id` (nullable, ergänzt via
  `2026_05_23_000003_add_course_run_id_to_bookings.php`), `status`
  (enum `pending|confirmed|cancelled|cancellation_requested`, erweitert
  via `2026_05_04_110001_add_cancellation_requested_status_to_bookings_table.php:22`),
  `booking_date`, `attended` (boolean). Relationen: `session()`/
  `trainingSession()` (Alias, `Booking.php:73-84`), `customer()`,
  `dog()`, `courseRun()` (alle BelongsTo).
- `backend/app/Models/TrainingSession.php:47-58` — Spalten `course_id`
  (nullable), `course_run_id` (nullable, ergänzt via
  `2026_05_23_000002_add_course_run_id_to_training_sessions.php`, als
  zusätzliche Spalte **neben** dem bereits vorhandenen,
  nicht-nullable-artigen `course_id`— jede Session, die zu einem Kurs
  gehört, hat `course_id` gesetzt, unabhängig davon, ob sie zusätzlich
  einem `CourseRun` zugeordnet ist). `course()`, `courseRun()`,
  `trainer()` (BelongsTo), `bookings()`, `trainingLogs()` (HasMany).
  **Da `bookings.training_session_id` nicht nullable ist, hat jede
  Buchung immer eine `trainingSession`, und darüber (falls die Session
  zu einem Kurs gehört) immer Zugriff auf `trainingSession.course`.**
  Der Umweg über `booking.courseRun.course` ist für die Kursableitung
  nicht nötig (siehe Entscheidung 4).
- `backend/app/Models/Course.php:88-109`, `CourseRun.php:67-90` —
  `Course::runs()` (HasMany `CourseRun`), `CourseRun::course()`
  (BelongsTo), `CourseRun::bookings()` (HasMany).

### Resources (Antwortformat)
- `backend/app/Http/Resources/DogResource.php:26-60` — enthält bereits
  `whenLoaded('customer')`, `whenLoaded('vaccinations')`,
  `whenLoaded('bookings')`, `whenLoaded('anamnesisResponses')`,
  `whenLoaded('trainingLogs')`. **Keine Änderung an dieser Klasse
  nötig** — der neue Endpunkt lädt nur zusätzliche Relationen auf dem
  `Dog`-Model und übergibt es unverändert an `new DogResource($dog)`.
  Dasselbe Teil-Eager-Loading-Muster (nicht alle verschachtelten
  Relationen laden, `whenLoaded` blendet den Rest aus) ist bereits
  produktiv in `DogController::show()` (`DogController.php:109-114`,
  lädt nur `customer.user`, `vaccinations`, `trainingLogs`) und
  `CustomerController::show()`
  (`CustomerController.php:103-113`, lädt `user`, `trainer`, `dogs`,
  `bookings.trainingSession`, `credits.creditPackage`,
  `invoices.items`) im Einsatz.
- `backend/app/Http/Resources/CustomerResource.php:27-63`,
  `AnamnesisResponseResource.php:20-40`, `TrainingLogResource.php:20-35`,
  `BookingResource.php:27-50`, `CourseResource.php:20-46` — bestehende,
  unveränderte Resources, die vom neuen Endpunkt über die
  `DogResource`-Verschachtelung bzw. direkt (`CourseResource::collection`)
  genutzt werden.
- `backend/app/Http/Resources/TrainingAttachmentResource.php` — wird
  via `TrainingLogResource::attachments` (`TrainingLogResource.php:33`)
  mit ausgeliefert, sobald `trainingLogs.attachments` eager geladen
  wird (siehe Entscheidung 3). Das sind die bestehenden,
  trainingslog-gebundenen Anhänge (`training_log_id`,
  `TrainingAttachment.php:18-42`) — **nicht** die neuen,
  hunde-gebundenen Medien aus `add-dog-media-upload` (Out of Scope).

### Autorisierung
- `backend/app/Policies/DogPolicy.php:29-38` — `view()`: Admin/Trainer
  dürfen jeden Hund sehen; Kunden nur den eigenen
  (`$dog->customer->user_id === $user->id`). Diese Policy ist für die
  neue Übersichtsseite **zu permissiv** (Kunde dürfte eigenen Hund
  sehen), während der User am 2026-12-28 ausdrücklich "Nur
  Trainer/Personal" entschieden hat — explizit kein
  Kundenportal-Zugriff, auch nicht für den eigenen Hund.
- `backend/app/Providers/AppServiceProvider.php:54-64` —
  `Gate::define('trainer', fn ($user) => $user->isTrainer() ||
  $user->isAdmin())`. Bereits produktiv genutzt für genau diesen
  Zweck ("Admin oder Trainer, nie Customer") bei
  `GET /api/v1/trainers/options` (`backend/routes/api.php:208-209`)
  und `GET /api/v1/pricing-items/options`
  (`backend/routes/api.php:89-90`).
- `backend/app/Models/User.php:92-119` — `isAdmin()`, `isTrainer()`,
  `isCustomer()`, `isAdminOrTrainer()` (String-Vergleich auf
  `$this->role`).

### Bestehendes Frontend (zu ersetzen/anzubinden)
- `frontend/src/components/CustomerDetailModal.vue` (152 Zeilen) —
  zeigt nur Halter-Basisdaten, eine flache Hundeliste
  (Name/Rasse, `CustomerDetailModal.vue:70-78`) und Buchungen
  (`CustomerDetailModal.vue:81-94`). Wird komplett entfernt.
- `frontend/src/views/customers/CustomersView.vue:58,104-109,117,
  188-191,198-201` — `viewCustomer(customer)` setzt aktuell
  `selectedCustomer` und öffnet `CustomerDetailModal`
  (`showDetailModal.value = true`). Wird umgebaut auf Navigation.
- `frontend/src/views/dogs/DogsView.vue:42,197-200` — `viewDog(dog)` ist
  aktuell ein wirkungsloser Stub (`// Could open a detail modal here`).
  Wird auf Navigation umgebaut.
- `frontend/src/router/index.ts:6-13,84-95` — bestehende
  `RouteMeta`-Erweiterung inkl. `requiresRole?: 'admin' | 'trainer' |
  'customer'` und bestehende `/app/customers`, `/app/dogs`-Routen als
  Geschwister-Kinder unter `/app` (`DefaultLayout.vue`,
  `requiresAuth: true`).
- `frontend/src/router/index.ts:192-204` — Guard-Logik für
  `requiresRole`: Admin hat immer Zugriff, andere Rollen müssen exakt
  matchen (`userRole === 'admin' || userRole === requiredRole`). Mit
  `requiresRole: 'trainer'` sind damit exakt Admin+Trainer zugelassen,
  Customer wird mit Toast "Kein Zugriff" auf `Dashboard` umgeleitet —
  identische Semantik zum Backend-Gate `can:trainer`.
- `frontend/src/components/AttachmentList.vue:263-341` — bestehende,
  wiederverwendbare Komponente zur Anzeige von
  `TrainingAttachment[]` (Grid/Listen-Ansicht, Lightbox-artiges Öffnen).
  Kann optional für die Anzeige von Anhängen pro
  Trainingsdokumentations-Eintrag wiederverwendet werden (siehe
  `tasks.md`, T02); **nicht** für die neuen, hunde-gebundenen Medien aus
  `add-dog-media-upload`.

### Tests (Vorbild für T01)
- `backend/tests/Feature/Api/DogApiTest.php:15,717` — Pest-Datei mit
  `uses(RefreshDatabase::class)` und bestehendem Block
  `describe('Dog API - Related Resources', ...)` (Zeile 717) für
  `vaccinations`/`bookings`/`trainingLogs`-Endpunkte. Dient als Vorbild
  und Anknüpfungspunkt für einen neuen Block
  `describe('Dog API - Overview', ...)`.

## Entscheidungen

### Entscheidung 1: Ein Endpunkt pro Hund statt pro Kunde

**Begründung (fachlich, nicht erneut beim User erfragt, da aus dem
Datenmodell ableitbar):** Ein "Mensch-Hund-Team" ist per Datenmodell
eine Halter-Hund-Kombination (`Customer::hasMany(Dog::class)`,
`Dog.php:98-101`). Ein Kunde mit mehreren Hunden hat mehrere Teams, kein
einzelnes aggregiertes. Deshalb gibt es **einen** Endpunkt
`GET /api/v1/dogs/{dog}/overview`, der die zugehörigen Halter-Daten über
`DogResource::customer` mitliefert — **keinen** separaten
`GET /api/v1/customers/{customer}/overview`. Wird ein Kunde mit genau
einem Hund ausgewählt, navigiert das Frontend direkt zur Team-Ansicht
dieses einen Hundes; bei mehreren (oder null) Hunden zur (ggf. gefilterten)
Hundeliste, aus der ein konkretes Team gewählt wird (siehe T03).

### Entscheidung 2: Autorisierung über Route-Middleware `can:trainer`, nicht über `DogPolicy::view()`

**Bindend laut User-Entscheidung (Triage, 2026-12-28): "Nur
Trainer/Personal", kein Kundenportal-Zugriff.** `DogPolicy::view()`
(`DogPolicy.php:29-38`) würde einem Kunden den eigenen Hund erlauben —
zu permissiv für diese Seite. Die neue Route wird deshalb **zusätzlich**
über `Route::middleware('can:trainer')->get('/dogs/{dog}/overview',
[DogController::class, 'overview'])` registriert (exakt dasselbe,
bereits etablierte Muster wie `/trainers/options` und
`/pricing-items/options`). `DogController::overview()` ruft
**zusätzlich** `$this->authorize('view', $dog)` auf — konsistent zu
jeder anderen Methode in `DogController` (`show()`, `bookings()`,
`trainingLogs()`, `vaccinations()` tun dasselbe) —, auch wenn das für
Trainer/Admin aktuell nie ablehnt (Defense-in-Depth: falls
`DogPolicy::view()` künftig verschärft wird, z. B. um eine
Trainer-Zuordnungsprüfung analog zu `DogController::index()`
(`DogController.php:48-52`), greift sie automatisch auch hier). Die
**tatsächlich entscheidende** Schranke gegen Kunden ist die
Middleware, nicht die Policy — das wird im PR/Review explizit
hervorgehoben, damit kein Reviewer fälschlich annimmt, `DogPolicy`
allein reiche aus.

**Bewusst keine zusätzliche Trainer-Zuordnungsprüfung** (wie bei
`DogController::index()`, das Trainer nur Hunde ihrer eigenen Kunden
sehen lässt, `DogController.php:48-52`): Alle anderen
Einzelhund-Detailrouten (`show`, `bookings`, `trainingLogs`,
`vaccinations`) erlauben bereits jedem Trainer/Admin jeden Hund zu
sehen (`DogPolicy::view()` prüft nur `isAdminOrTrainer()`, keine
Zuordnung). Die neue Übersichtsseite ist eine Aggregation genau dieser
Einzelrouten und übernimmt deren bestehende Sichtbarkeits-Semantik
konsistent (DRY/Konsistenz), statt eine abweichende, strengere Regel
einzuführen. Das deckt sich mit der User-Entscheidung "Alle Trainer"
beim verwandten Upload-Thema.

### Entscheidung 3: Sortierung und geladene Relationen

- `anamnesisResponses`: sortiert nach `completed_at` absteigend
  (neueste zuerst), zusätzlich `template` und `completedBy` eager
  geladen (für Anzeige von Template-Name und ausführendem Nutzer ohne
  N+1-Queries).
- `trainingLogs`: sortiert nach `created_at` absteigend. **Nicht**
  `log_date` (existiert nicht, siehe Kontext). Zusätzlich `trainer` und
  `attachments` eager geladen (Anzeige von Autor und ggf. vorhandenen
  Trainings-Anhängen über das bestehende `TrainingAttachment`-Konzept).
- `bookings`: sortiert nach `booking_date` absteigend (konsistent mit
  `DogController::bookings()`, `DogController.php:257`, die exakt
  dasselbe Kriterium verwendet. **Korrektur gegenüber einer früheren
  Fassung dieses Dokuments:** `CustomerController::bookings()`
  (`CustomerController.php:176-186`) ist **kein** Beleg für dieses
  Kriterium — die Methode sortiert tatsächlich nach `created_at`
  absteigend, nicht nach `booking_date`
  (`CustomerController.php:183`: `->orderBy('created_at', 'desc')`).
  Das ist für diesen Change unerheblich, da `DogController::bookings()`
  bereits ein passendes, korrektes Vorbild liefert), zusätzlich
  `trainingSession.course` eager geladen. Die Seite zeigt **alle**
  Buchungen (nicht nur zukünftige) mit ihrem bestehenden Status/
  `attended`-Flag (`BookingResource.php:33-41` liefert bereits
  `isConfirmed`, `isCancelled`, `attended`), damit Trainer sowohl
  anstehende als auch bereits wahrgenommene Termine im selben
  "Geplante Trainings"-Abschnitt einsehen können. Diese Formulierung
  übernimmt wortgetreu die in der Triage bereits bestätigte Zuordnung
  ("`Booking`/`CourseRun` = geplant, `TrainingLog` = durchgeführt") ohne
  zusätzliche Datums-Filterlogik im Backend (YAGNI) — die Unterscheidung
  "geplant vs. bereits wahrgenommen" bleibt rein clientseitig über die
  vorhandenen Status-/`attended`-Felder sichtbar (siehe T02).
- `customer`: `user` und `trainer` eager geladen (für Name/Kontakt des
  Halters und des zuständigen Trainers).

### Entscheidung 4: Kursliste wird im Controller abgeleitet, keine Erweiterung von `BookingResource`/`CourseRunResource`

Da jede `Booking` immer eine `trainingSession` hat (nicht nullable,
siehe Kontext) und jede Session, die zu einem Kurs gehört, `course_id`
gesetzt hat, reicht `bookings.trainingSession.course` aus, um für jede
Buchung den zugehörigen Kurs zu ermitteln — unabhängig davon, ob die
Buchung zusätzlich einem `CourseRun` zugeordnet ist. Der Controller
leitet daraus eine deduplizierte Kursliste ab:

```php
$courses = $dog->bookings
    ->map(fn ($booking) => $booking->trainingSession?->course)
    ->filter()
    ->unique('id')
    ->values();
```

**Bewusst keine Erweiterung von `BookingResource` um ein
`courseRun`-Feld** (das aktuell fehlt, `BookingResource.php:27-50`) oder
von `CourseRunResource` um ein `course`-Feld (fehlt ebenfalls,
`CourseRunResource.php:25-37`): Eine Erweiterung dieser geteilten,
produktiv genutzten Resource-Klassen würde die Angriffsfläche dieses
Changes unnötig vergrößern (mehr Dateien, mehr Regressionsrisiko in
bestehenden Endpunkten wie `GET /api/v1/bookings`), ohne dass die
Kursableitung das bräuchte. Entscheidung für den schmaleren, lokal
im Controller berechneten Weg (KISS).

### Entscheidung 5: Antwortformat — kombiniertes JSON statt eines einzelnen Resource-Objekts

```php
return response()->json([
    'dog' => new DogResource($dog),
    'courses' => CourseResource::collection($courses),
]);
```

Das Muster "mehrere Resources/abgeleitete Daten in einem
`response()->json([...])` kombinieren" ist bereits etabliert in
`DashboardController` (`backend/app/Http/Controllers/Api/
DashboardController.php:101-147` kombiniert `stats`,
`upcomingSessions`, `recentBookings` u. a. in einer Antwort). Halter-,
Anamnese-, Trainings- und Hunde-Stammdaten stecken bereits vollständig
in `dog` (über die bestehende `DogResource`-Verschachtelung), `courses`
ist der einzige Teil, der nicht über eine native Relation auf `Dog`
erreichbar ist (Kurse hängen an Buchungen, nicht direkt am Hund) und
deshalb als Geschwister-Feld ausgeliefert wird.

### Entscheidung 6: Route-Platzierung — kein Konflikt mit `apiResource('dogs', ...)`

Anders als beim Vorbild `/trainers/options`
(`backend/routes/api.php:204-209`, dort **musste** die Options-Route
vor der `apiResource`-Registrierung stehen, weil `options` sonst als
`{trainer}`-Wildcard der `show`-Route interpretiert worden wäre) gibt es
hier **kein** Kollisionsrisiko: `/dogs/{dog}/overview` ist ein
zusätzliches Pfadsegment hinter der `{dog}`-ID, kein alternativer Wert
für `{dog}` selbst — genau wie die bereits bestehenden
`/dogs/{dog}/vaccinations`, `/dogs/{dog}/training-logs`,
`/dogs/{dog}/bookings` (`backend/routes/api.php:116-118`). Die neue
Route kann deshalb an beliebiger Stelle **nach**
`Route::apiResource('dogs', DogController::class)`
(`backend/routes/api.php:115`) registriert werden, am saubersten direkt
neben den bestehenden `/dogs/{dog}/...`-Zeilen.

## DB-Portabilität

Keine Migration, kein neues Model, kein raw SQL. Die neue Methode nutzt
ausschließlich Eloquent (`$dog->load([...])`,
`$dog->bookings->map(...)->filter()->unique('id')`) — reine
In-Memory-Collection-Operationen auf bereits geladenen Daten, keine
zusätzlichen DB-spezifischen Queries. MySQL/Postgres-Frage aus
`CLAUDE.md` Abschnitt 4.2 stellt sich hier nicht.

## Risiken / Trade-offs

- **`TrainingLog`-Docblock-Diskrepanz (Kontext oben):** Das bestehende
  Klassen-Docblock ist irreführend (nennt `title`/`log_date`, die es
  nicht gibt). Dieser Change behebt das Docblock **nicht** (kein
  Produktivverhalten betroffen, reine Doku-Ungenauigkeit) — wird hier
  nur dokumentiert, damit `dev-php` in T01 nicht versehentlich auf
  `log_date` sortiert und einen Laufzeitfehler produziert. Ein
  Cleanup des Docblocks und der toten Scopes wäre ein separater,
  trivialer Change.
- **`DogPolicy::view()` bleibt bewusst unverändert**, obwohl sie für
  diese eine Route zu permissiv wäre — die Beschränkung passiert
  ausschließlich über die Route-Middleware. Risiko: Ein künftiger
  Entwickler könnte einen weiteren Endpunkt auf Basis von
  `DogPolicy::view()` bauen und dabei fälschlich annehmen, Kunden seien
  damit automatisch ausgeschlossen. Mitigation: explizite Dokumentation
  hier und im PR-Review-Hinweis (siehe `tasks.md`, T01
  Akzeptanzkriterien).
- **Ein Kunde mit mehreren Hunden hat keine "Kunden-Gesamtübersicht"**
  (Entscheidung 1) — bewusste Scope-Entscheidung, da vom User nicht
  gefordert und fachlich nicht eindeutig ("Team" ist pro Hund definiert).
  Falls später gewünscht, eigener Folge-Change.

## Migrationspfad

Nicht zutreffend — additive Erweiterung (neue Route, neue Seite), kein
Rollout-Risiko für Bestandsdaten. Die Entfernung von
`CustomerDetailModal.vue` ist ein reiner Frontend-Build-Schritt ohne
Datenmigration.
