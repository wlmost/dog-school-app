# Tasks für add-dog-customer-overview-page

## T01: Neuer Read-only-Endpoint `GET /api/v1/dogs/{dog}/overview`
- **Agent:** dev-php
- **Dateien:** `backend/routes/api.php`,
  `backend/app/Http/Controllers/Api/DogController.php`,
  `backend/tests/Feature/Api/DogApiTest.php`
- **Abhängigkeiten:** keine
- **DB-kritisch:** NEIN — keine Migration, kein neues Model, nur
  Eloquent (`$dog->load([...])`, In-Memory-Collection-Operationen),
  siehe `design.md` Abschnitt "DB-Portabilität".
- **Beschreibung:**
  1. Neue Controller-Methode `DogController::overview(Dog $dog):
     JsonResponse` ergänzen. Zuerst `$this->authorize('view', $dog)`
     aufrufen (Defense-in-Depth, konsistent zu `show()`, `bookings()`,
     `trainingLogs()`, `vaccinations()` in derselben Klasse — siehe
     `design.md` Entscheidung 2 für die Begründung, warum das
     **nicht** die eigentliche Trainer-Only-Schranke ist).
  2. `$dog->load([...])` mit genau den in `design.md` Entscheidung 3
     festgelegten Relationen und Sortierungen:
     `customer.user`, `customer.trainer`,
     `anamnesisResponses` (sortiert `completed_at` absteigend),
     `anamnesisResponses.template`, `anamnesisResponses.completedBy`,
     `trainingLogs` (sortiert `created_at` absteigend — **nicht**
     `log_date`, siehe `design.md` Kontext zur
     `TrainingLog`-Docblock-Diskrepanz), `trainingLogs.trainer`,
     `trainingLogs.attachments`,
     `bookings` (sortiert `booking_date` absteigend),
     `bookings.trainingSession.course`.
  3. Kursliste ableiten (siehe `design.md` Entscheidung 4, exakter
     Code-Vorschlag dort) und per `CourseResource::collection(...)`
     ausliefern.
  4. Antwort als `response()->json(['dog' => new DogResource($dog),
     'courses' => CourseResource::collection($courses)])` (siehe
     `design.md` Entscheidung 5). Benötigtes `use
     App\Http\Resources\CourseResource;` ergänzen (andere Imports
     bereits vorhanden).
  5. Neue Route in `backend/routes/api.php` registrieren:
     `Route::middleware('can:trainer')->get('/dogs/{dog}/overview',
     [DogController::class, 'overview']);` — innerhalb der
     `auth:sanctum`-Gruppe, nach `Route::apiResource('dogs', ...)`
     (Zeile 115), z. B. direkt neben den bestehenden
     `/dogs/{dog}/...`-Zeilen 116-120. Siehe `design.md` Entscheidung 6
     zur Begründung, warum hier (anders als bei `/trainers/options`)
     keine Registrierungs-Reihenfolge-Falle besteht.
  6. Neuen Testblock `describe('Dog API - Overview', ...)` in
     `backend/tests/Feature/Api/DogApiTest.php` ergänzen (Vorbild:
     bestehender Block `describe('Dog API - Related Resources', ...)`,
     Zeile 717).
- **Akzeptanzkriterien:**
  - [x] `GET /api/v1/dogs/{dog}/overview` liefert für einen
        authentifizierten Admin HTTP 200 mit `dog` (inkl. `customer`,
        `anamnesisResponses`, `trainingLogs`, `bookings`) und `courses`.
  - [x] Dieselbe Route liefert für einen authentifizierten Trainer
        ebenfalls HTTP 200 — **auch** für einen Hund, dessen Kunde
        keinem bestimmten Trainer zugeordnet ist bzw. einem anderen
        Trainer zugeordnet ist (bewusst keine Zuordnungsprüfung, siehe
        `design.md` Entscheidung 2).
  - [x] Dieselbe Route liefert für einen authentifizierten Customer
        HTTP 403 — **auch wenn es der eigene Hund des Customers ist**
        (das ist der entscheidende Unterschied zu `DogPolicy::view()`
        und muss explizit getestet werden).
  - [x] Ohne Authentifizierung liefert die Route HTTP 401.
  - [x] `trainingLogs` in der Antwort sind absteigend nach `created_at`
        sortiert; `bookings` absteigend nach `booking_date`;
        `anamnesisResponses` absteigend nach `completed_at`.
  - [x] `courses` enthält jeden Kurs, über den der Hund mindestens eine
        Buchung hat, genau einmal (Dedupliziert über mehrere Buchungen
        desselben Kurses).
  - [x] Ein Hund ohne Buchungen/Anamnesen/Trainingslogs liefert HTTP 200
        mit leeren Arrays/Collections für die jeweiligen Felder (kein
        Fehler).
  - [x] Bestehende Tests in `DogApiTest.php` (Index/Show/Store/Update/
        Delete/Related Resources/Upload Image) bleiben grün (keine
        Regression).
  - [x] `composer qa` läuft fehlerfrei (lint, stan, compat-check, pest).

## T02: Neue Vue-Seite `DogOverviewView.vue` mit Routing
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/views/dogs/DogOverviewView.vue` (neu),
  `frontend/src/router/index.ts`
- **Abhängigkeiten:** T01 (benötigt `GET /api/v1/dogs/{dog}/overview`
  und dessen Response-Shape `{ dog: {...}, courses: [...] }`)
- **Beschreibung:**
  1. Neue Route in `frontend/src/router/index.ts` als Kind-Route unter
     `/app` ergänzen (analog zu den bestehenden Einträgen
     `'customers'`/`'dogs'`, Zeile 84-95):
     `{ path: 'dogs/:id', name: 'DogOverview', component: () =>
     import('@/views/dogs/DogOverviewView.vue'), meta: { title:
     'Team-Übersicht', requiresRole: 'trainer' } }`. Der bestehende
     Guard (`router/index.ts:192-204`) sorgt damit automatisch dafür,
     dass Kunden mit einem Toast "Kein Zugriff" auf `Dashboard`
     umgeleitet werden — konsistent zur Backend-Middleware
     `can:trainer` aus T01.
  2. `DogOverviewView.vue` neu anlegen (Komponenten-Grundgerüst analog
     zu `frontend/src/views/dogs/DogsView.vue`: `loading`/`error`/
     `forbidden`-Refs, `onMounted`-Ladeaufruf über `apiClient.get(
     '/api/v1/dogs/' + route.params.id + '/overview')`). Darstellung
     in Abschnitten (ein View, keine vorzeitige Aufsplittung in viele
     Unterkomponenten — YAGNI, siehe `design.md`):
     - **Halter-Stammdaten:** Name, E-Mail, Telefon
       (`dog.customer.user.fullName/email/phone`), Adresse
       (`dog.customer.fullAddress`), zuständiger Trainer
       (`dog.customer.trainer.fullName`).
     - **Hunde-Stammdaten:** Name, Rasse, Geburtsdatum, Geschlecht,
       Gewicht, Chipnummer, kastriert, Farbe, besondere Bedürfnisse,
       `ownerSince`/`ageAtAcquisition`/`origin` (alle bereits in
       `DogResource`, `DogResource.php:29-51`).
     - **Anamnesen:** Liste aus `dog.anamnesisResponses` (Template-Name
       über `template.name` bzw. das bereits denormalisierte
       `templateName`, `completedAt`; ausführender Nutzer über
       `completedByUser.fullName` — **nicht** über `completedBy`, das
       ist in `AnamnesisResponseResource`
       (`AnamnesisResponseResource.php:25`) die rohe `completed_by`-FK
       (ID), kein Anzeigename; Link/Button zu den Antworten, sofern
       dafür bereits eine bestehende Route existiert — sonst nur
       Anzeige der Metadaten ohne Verlinkung, kein neuer Scope).
     - **Geplante Trainings:** Liste aus `dog.bookings`
       (Kursname über `booking.trainingSession.course.name`,
       Sitzungsdatum, Status-Badge — Label-/Farblogik aus dem
       entfernten `CustomerDetailModal.vue:133-151`
       [`getBookingStatusClass`/`getBookingStatusLabel`] 1:1
       übernehmen, inkl. Ergänzung für den Status
       `cancellation_requested`, der dort bisher fehlte).
     - **Durchgeführte Trainings:** Liste aus `dog.trainingLogs`
       (`progressNotes`, `behaviorNotes`, `homework`, `trainer.fullName`,
       `createdAt`; vorhandene `attachments` pro Eintrag optional über
       die bestehende Komponente `frontend/src/components/
       AttachmentList.vue` mit `:can-delete="false"` anzeigen, da
       Löschen/Hochladen hier nicht Teil dieses Changes ist).
     - **Kurse:** Liste aus `courses` (Name, Typ, Status).
     - **Medien (Platzhalter):** statischer Hinweis-Block ohne
       Funktionalität, z. B. "Bilder, Videos und Dokumente zu diesem
       Hund folgen in einem späteren Release." — **kein**
       Upload-Formular, kein API-Aufruf (Out of Scope, siehe
       `proposal.md`).
  3. Fehlerbehandlung analog zu `DogsView.vue`/`CustomersView.vue`:
     404 (Hund existiert nicht) und generische Fehler über denselben
     `error`-Ref-Mechanismus abfangen und anzeigen.
- **Akzeptanzkriterien:**
  - [x] Route `/app/dogs/:id` lädt `DogOverviewView.vue` und zeigt alle
        sechs inhaltlichen Abschnitte (Halter, Hund, Anamnesen,
        Geplante Trainings, Durchgeführte Trainings, Kurse) plus den
        Medien-Platzhalter.
  - [x] Ein Hund ohne Anamnesen/Buchungen/Trainingslogs/Kurse zeigt für
        den jeweiligen Abschnitt einen Leer-Zustand (z. B. "Keine
        Anamnesen vorhanden") statt eines Fehlers oder einer leeren
        weißen Fläche.
  - [x] Ein ungültiger/nicht existierender `:id`-Parameter zeigt eine
        verständliche Fehlermeldung statt eines Absturzes.
  - [x] Der Medien-Platzhalter-Abschnitt enthält keinerlei
        Upload-Formular, keinen Datei-Input und keinen API-Aufruf.
  - [x] `npm run lint`, `npm run test` (Vitest) laufen fehlerfrei.
  - [x] `npm run build` läuft ohne Warnings durch.

## T03: `CustomerDetailModal.vue` entfernen, Navigation in `CustomersView.vue` und `DogsView.vue` verdrahten
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/views/customers/CustomersView.vue`,
  `frontend/src/views/dogs/DogsView.vue`,
  `frontend/src/components/CustomerDetailModal.vue` (löschen)
- **Abhängigkeiten:** T02 (benötigt die Route `DogOverview`)
- **Beschreibung:**
  1. `frontend/src/components/CustomerDetailModal.vue` löschen (keine
     zugehörige Testdatei im Bestand vorhanden, siehe `design.md`
     Kontext — nichts weiter zu entfernen).
  2. `CustomersView.vue`: Import von `CustomerDetailModal`
     (Zeile 117), das Template-Vorkommen (Zeile 104-109), den Ref
     `showDetailModal` (Zeile 129) und `closeDetailModal()`
     (Zeile 198-201) entfernen. `viewCustomer(customer)`
     (Zeile 188-191) umbauen:
     - Hat `customer.dogs` genau einen Eintrag: `router.push({ name:
       'DogOverview', params: { id: customer.dogs[0].id } })`.
     - Hat `customer.dogs` mehr als einen Eintrag: `router.push({
       name: 'Dogs', query: { customerId: String(customer.id) } })`.
     - Hat `customer.dogs` keinen Eintrag (leer/undefined): kein
       Navigationsversuch, stattdessen ein Hinweis-Toast über die
       bestehende `showWarning(title, message)`-Funktion
       (`frontend/src/utils/errorHandler.ts:97`), z. B. "Dieser Kunde
       hat noch keinen Hund."
     - `editCustomer(customer)` (Zeile 182-186) muss angepasst werden:
       Die Zeile `showDetailModal.value = false` (Zeile 185) referenziert
       den in diesem Schritt entfernten Ref `showDetailModal` und muss
       gelöscht werden, sonst entsteht ein TypeScript-/Build-Fehler
       (`showDetailModal` ist nicht mehr definiert). Nach der Anpassung
       besteht `editCustomer()` nur noch aus `selectedCustomer.value =
       customer` und `showFormModal.value = true` — das bisherige
       Verhalten (Öffnen von `CustomerFormModal` beim Klick auf
       "Bearbeiten") bleibt davon unberührt, da `CustomerFormModal`
       nichts mit `showDetailModal` zu tun hat.
  3. `DogsView.vue`: `viewDog(dog)` (Zeile 197-200, bisheriger Stub)
     umbauen zu `router.push({ name: 'DogOverview', params: { id:
     dog.id } })`. Zusätzlich `loadDogs()` (Zeile 153-180) um Auswertung
     von `route.query.customerId` ergänzen (als zusätzlicher
     `customerId`-Parameter im bestehenden `params`-Objekt,
     Zeile 158-161 — die Backend-Filterung existiert bereits,
     `DogController.php:66-68`), damit der unter T03.2 beschriebene
     Navigationsfall "mehrere Hunde" eine vorgefilterte Liste zeigt.
  4. Sicherstellen, dass keine verbleibenden Importe/Referenzen auf
     `CustomerDetailModal` im Projekt existieren (`grep -r
     CustomerDetailModal frontend/src` liefert keine Treffer mehr).
- **Akzeptanzkriterien:**
  - [ ] `frontend/src/components/CustomerDetailModal.vue` existiert
        nicht mehr; keine Datei im Projekt importiert sie noch.
  - [ ] Klick auf einen Kunden mit genau einem Hund in
        `CustomersView.vue` navigiert direkt zu
        `/app/dogs/{dieserHund}`.
  - [ ] Klick auf einen Kunden mit mehreren Hunden navigiert zu
        `/app/dogs?customerId={kunde}` und die Liste dort zeigt nur
        die Hunde dieses Kunden.
  - [ ] Klick auf einen Kunden ohne Hund zeigt einen Hinweis-Toast statt
        einer Navigation oder eines Fehlers.
  - [ ] Klick auf eine Hunde-Karte in `DogsView.vue` navigiert zu
        `/app/dogs/{dieserHund}`.
  - [ ] Der "Bearbeiten"-Button in `CustomersView.vue` öffnet weiterhin
        `CustomerFormModal` wie bisher (keine Regression).
  - [ ] `npm run lint`, `npm run test` (Vitest) laufen fehlerfrei.
  - [ ] `npm run build` läuft ohne Warnings durch.
