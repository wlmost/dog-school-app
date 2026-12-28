## Why

Trainer und Personal müssen aktuell mehrere getrennte Ansichten/Routen
öffnen, um sich ein vollständiges Bild von einem "Mensch-Hund-Team" zu
machen: `GET /api/v1/customers/{customer}` für Halter-Stammdaten,
`GET /api/v1/dogs/{dog}` für Hunde-Stammdaten,
`GET /api/v1/dogs/{dog}/training-logs` (`backend/routes/api.php:117`) für
die Trainingsdokumentation, `GET /api/v1/dogs/{dog}/bookings`
(`backend/routes/api.php:118`) für Buchungen und separat die
Anamnese-Übersicht. Im Frontend existiert für Kunden nur
`frontend/src/components/CustomerDetailModal.vue` (152 Zeilen) — ein
kleines Modal mit ausschließlich Halter-Basisdaten (Name, E-Mail,
Telefon, Adresse, `CustomerDetailModal.vue:37-67`), einer flachen
Hunde-Liste ohne Details (`CustomerDetailModal.vue:70-78`) und einer
Buchungsliste (`CustomerDetailModal.vue:81-94`). Es fehlen Anamnesen,
Trainingsdokumentation und Kurse vollständig. Für Hunde existiert gar
keine Detailansicht: `DogsView.vue:197-200` hat `viewDog(dog)` nur als
Stub ohne Wirkung (Kommentar `// Could open a detail modal here`,
`frontend/src/views/dogs/DogsView.vue:198`).

Der User möchte beim Auswählen eines Kunden oder Hundes auf einen Blick
alle relevanten Informationen zum Mensch-Hund-Team sehen: Stammdaten des
Halters, Stammdaten des Hundes, Anamnesen, geplante und durchgeführte
Trainings sowie Kurse. Laut User-Entscheidung vom 2026-12-28 (siehe
Triage) wird diese Anforderung in zwei Changes aufgeteilt; dieser Change
deckt ausschließlich die aggregierende Übersichtsseite ab. Der
Medien-Upload (Bilder/Videos/Dokumente) ist expliziter Gegenstand des
Folge-Changes `add-dog-media-upload` und wird hier nicht implementiert
(siehe "Out of Scope" unten).

## What Changes

- **Neuer Read-only-Endpoint `GET /api/v1/dogs/{dog}/overview`**
  (`DogController::overview()`), der bestehende, bereits vorhandene
  Eloquent-Relationen bündelt (`Dog::customer()`, `Customer::user()`,
  `Customer::trainer()`, `Dog::anamnesisResponses()`,
  `Dog::trainingLogs()`, `Dog::bookings()`,
  `Booking::trainingSession()->course()`) und daraus zusätzlich eine
  deduplizierte Kursliste ableitet. **Kein neues Model, keine Migration**
  — reine Aggregation bestehender Daten (siehe `design.md`).
- **Zugriffsbeschränkung auf Trainer/Personal:** Die neue Route ist über
  `Route::middleware('can:trainer')` geschützt — dasselbe bereits
  etablierte Gate wie bei `GET /api/v1/trainers/options`
  (`backend/routes/api.php:208-209`) und
  `GET /api/v1/pricing-items/options` (`backend/routes/api.php:89-90`).
  Kunden erhalten HTTP 403, auch für ihren eigenen Hund — bewusst
  **strenger** als die bestehende `DogPolicy::view()`
  (`backend/app/Policies/DogPolicy.php:29-38`), die Kunden für eigene
  Hunde sonst erlauben würde. Das entspricht der User-Entscheidung
  "Nur Trainer/Personal" vom 2026-12-28.
- **Neue Vue-Seite `DogOverviewView.vue`** unter der Route
  `/app/dogs/:id` (Name `DogOverview`, `meta.requiresRole = 'trainer'`),
  die die aggregierten Daten lädt und in Abschnitten darstellt:
  Halter-Stammdaten, Hunde-Stammdaten, Anamnesen, geplante Trainings
  (Buchungen), durchgeführte Trainings (Trainingsdokumentation), Kurse,
  sowie ein **Platzhalter-Abschnitt "Medien"** ohne Upload-Funktionalität
  (Hinweistext, dass Bilder/Videos/Dokumente in einem Folge-Release
  erscheinen — siehe "Out of Scope").
- **Ablösung von `CustomerDetailModal.vue`:** Die Komponente wird
  vollständig entfernt. `CustomersView.vue` navigiert beim Auswählen
  eines Kunden zur neuen Seite (direkt, wenn der Kunde genau einen Hund
  hat; sonst zur gefilterten Hundeliste, da die Übersicht fachlich pro
  Hund/Team und nicht pro Kunde existiert — ein Kunde mit mehreren Hunden
  hat mehrere Teams). `DogsView.vue` verdrahtet den bisherigen Stub
  `viewDog()` auf dieselbe Route.

## Out of Scope

- **Medien-Upload** (Bilder/Videos/Dokumente zu einem Hund hochladen,
  anzeigen, löschen): eigener Change `add-dog-media-upload` (separat
  geplant, lt. User-Entscheidung 2026-12-28). Diese Seite reserviert nur
  einen UI-Platzhalter dafür.
- **Vaccinations:** `Dog::vaccinations()` existiert bereits
  (`backend/app/Models/Dog.php:106-109`) und wird aktuell von
  `DogController::show()` genutzt, ist aber vom User nicht als
  Bestandteil der Übersicht genannt worden (Stammdaten, Anamnesen,
  Trainings, Kurse). Wird hier nicht ergänzt (YAGNI) — kann bei Bedarf
  als eigener, kleiner Folge-Change ergänzt werden.

## Capabilities

### New Capabilities
- `dog-team-overview`: Aggregierende, nur für Trainer/Personal
  sichtbare Übersichtsseite pro Hund (Mensch-Hund-Team), die
  Halter-Stammdaten, Hunde-Stammdaten, Anamnesen, geplante Trainings
  (Buchungen), durchgeführte Trainings (Trainingsdokumentation) und
  Kurse an einem Ort zusammenfasst, inklusive des zugehörigen
  Read-only-Backend-Endpunkts und der Ablösung von
  `CustomerDetailModal.vue`.

### Modified Capabilities
- keine bestehende Spec-Capability ändert ihr Verhalten; betroffene
  bestehende Dateien (`CustomersView.vue`, `DogsView.vue`) werden nur um
  Navigation ergänzt, ihre bisherigen CRUD-Flows bleiben unverändert.

## Impact

- **Scope:** Backend (PHP/Laravel: eine neue Controller-Methode, eine
  neue Route, kein neues Model, keine Migration) + Frontend
  (Vue/TypeScript: eine neue View, eine neue Route, Anpassungen an zwei
  bestehenden Views, Entfernen einer bestehenden Komponente).
- **Betroffene Backend-Dateien (neu/geändert):** `backend/routes/api.php`
  (neue Route), `backend/app/Http/Controllers/Api/DogController.php`
  (neue Methode `overview()`),
  `backend/tests/Feature/Api/DogApiTest.php` (neue Testfälle).
- **Betroffene Frontend-Dateien (neu/geändert):**
  `frontend/src/views/dogs/DogOverviewView.vue` (neu),
  `frontend/src/router/index.ts` (neue Route),
  `frontend/src/views/customers/CustomersView.vue` (Navigation statt
  Modal), `frontend/src/views/dogs/DogsView.vue` (Navigation statt
  Stub), `frontend/src/components/CustomerDetailModal.vue` (entfernt).
- **Sicherheitsrelevant:** mittel — neue Leseroute mit eigener, strengerer
  Rollenprüfung als die bestehende `DogPolicy::view()`; siehe `design.md`
  für die genaue Begründung und Abgrenzung.
- **DB-Portabilität:** nicht betroffen — keine Migration, kein neues
  Model, keine raw SQL (siehe `design.md`, Abschnitt "DB-Portabilität").
- **Breaking Change:** nein für die API (nur additiv). Für das Frontend
  ja im Sinne von "ersetzt" — `CustomerDetailModal.vue` wird entfernt,
  wie vom User am 2026-12-28 ausdrücklich so entschieden.
