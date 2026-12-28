# Notes T02: Neue Vue-Seite `DogOverviewView.vue` mit Routing

## Änderung

- `frontend/src/router/index.ts`: neue Kind-Route unter `/app` ergänzt,
  direkt nach `'dogs'` (Zeile 90-95): `{ path: 'dogs/:id', name:
  'DogOverview', component: () => import('@/views/dogs/
  DogOverviewView.vue'), meta: { title: 'Team-Übersicht', requiresRole:
  'trainer' } }`. Der bestehende Guard (`router/index.ts:194-207`) greift
  automatisch — Customer wird mit Toast "Kein Zugriff" auf `Dashboard`
  umgeleitet, konsistent zur Backend-Middleware `can:trainer` aus T01.
- `frontend/src/views/dogs/DogOverviewView.vue` (neu): lädt
  `GET /api/v1/dogs/{route.params.id}/overview` via `apiClient.get` in
  `onMounted`, Grundgerüst mit `loading`/`error`/`forbidden`-Refs analog
  zu `DogsView.vue`/`CustomersView.vue`, zusätzlich ein `notFound`-Ref für
  die 404-Unterscheidung (404 unterdrückt wie `forbidden` den
  "Erneut laden"-Button, da ein erneuter Versuch bei einem nicht
  existierenden Hund sinnlos wäre). Sechs inhaltliche Abschnitte
  (Halter-Stammdaten, Hunde-Stammdaten, Anamnesen, Geplante Trainings,
  Durchgeführte Trainings, Kurse) als `<section class="card">`-Blöcke mit
  je einer `<h2>`-Überschrift, plus ein siebter, rein informativer
  Medien-Platzhalter-Block ohne jegliches Upload-Element.
  - Anamnesen: Anzeigename über `response.completedByUser?.fullName`
    (nicht `completedBy`, das ist nur die rohe FK-ID, siehe
    `AnamnesisResponseResource.php:25`). Kein Link zu den
    Einzelantworten, da keine Routen-Detailansicht pro
    `AnamnesisResponse`-ID im Bestand existiert (`AnamnesisView.vue`
    öffnet Antworten nur über ein Modal innerhalb derselben Seite, kein
    `:id`-Routenparameter) — wie in `tasks.md` als Fallback vorgesehen
    ("sonst nur Anzeige der Metadaten ohne Verlinkung").
  - Geplante Trainings: `getBookingStatusClass`/`getBookingStatusLabel`
    1:1 aus dem (noch vorhandenen, erst in T03 zu entfernenden)
    `CustomerDetailModal.vue:133-151` übernommen, ergänzt um den dort
    fehlenden Status `cancellation_requested` (Klasse `orange`, Label
    "Stornierung angefragt").
  - Durchgeführte Trainings: `progressNotes`/`behaviorNotes`/`homework`/
    `trainer.fullName`/`createdAt`; vorhandene `attachments` pro Eintrag
    optional über `AttachmentList.vue` mit `:can-delete="false"`,
    `:show-filters="false"`, `view-mode="list"` (kompaktere Darstellung
    für einen einzelnen Trainingslog-Eintrag als die Standard-Grid-Ansicht).
  - Kurse: `name`, `courseType` (Label-Mapping identisch zu
    `CoursesView.vue:getCourseTypeLabel`), `status` (Label-Mapping
    identisch zu `CoursesView.vue:courseStatusLabel`).
- `frontend/src/views/dogs/DogOverviewView.test.ts` (neu): 14 Tests
  (Ladezustand, korrekter Endpunkt-Aufruf mit Routen-ID, alle sieben
  Abschnitts-Überschriften, Halter-/Hunde-Stammdaten-Rendering,
  Anamnese-Anzeigename über `completedByUser` statt `completedBy`,
  `cancellation_requested`-Badge, Trainingsdokumentation inkl. Anhänge
  ohne Löschen-Button, Kursliste, vier Leer-Zustände, Medien-Platzhalter
  ohne Datei-Input/Formular/Zusatz-API-Call, 404-/403-/generische
  Fehlerbehandlung).

## Abweichungen von `design.md`/`tasks.md`

Keine inhaltlichen Abweichungen. Ergänzungen, die `tasks.md` offen ließ
und hier pragmatisch entschieden wurden (siehe "Annahmen"):

- **Kein Link zu Anamnese-Antworten**, da laut Recherche keine
  route-adressierbare Detailansicht für eine einzelne
  `AnamnesisResponse` existiert (siehe oben) — exakt der in `tasks.md`
  vorgesehene Fallback.
- **Gender-Label-Mapping** (`male` → "Rüde", `female` → "Hündin")
  identisch zu `DogFormModal.vue:122-123` übernommen, da `tasks.md` nur
  "Geschlecht" ohne konkrete Darstellung vorgibt.
- **Zusätzlicher `notFound`-Ref** (nicht explizit in `tasks.md`
  gefordert, aber durch Akzeptanzkriterium "Ein ungültiger/nicht
  existierender `:id`-Parameter zeigt eine verständliche Fehlermeldung"
  motiviert): Backend-Route-Model-Binding auf `Dog` liefert für eine
  nicht existierende/ungültige ID HTTP 404 (Laravel wirft automatisch
  `ModelNotFoundException` → 404, auch bei nicht-numerischen IDs, da
  `Dog::find('abc')` kein Ergebnis liefert); das Frontend übersetzt das
  in die Meldung "Dieser Hund wurde nicht gefunden." und unterdrückt den
  Retry-Button (analog zu `forbidden`).

## Bewusst nicht umgesetzt (Out of Scope laut `tasks.md`/`proposal.md`)

- Kein Upload-Formular, kein Datei-Input, kein API-Aufruf im
  Medien-Abschnitt — durch Test `Medien-Platzhalter` explizit
  abgesichert (`apiClient.get` wird pro Seitenaufruf genau einmal
  aufgerufen).
- `CustomerDetailModal.vue` nicht gelöscht, `CustomersView.vue`/
  `DogsView.vue` nicht verdrahtet — das ist T03 und folgt als eigener
  Schritt (siehe Auftrag).

## QA-Ergebnisse (`frontend/`, ausgeführt via `docker compose exec node ...`)

- `npm run lint`: 0 Fehler (3402 Warnings, ausschließlich Bestand +
  dieselben, projektweit bereits als `warn` herabgestuften Regeln
  [`@vue/*max-attributes-per-line`, `*singleline-html-element-content-
  newline`, `vue/attributes-order`, `@typescript-eslint/no-explicit-any`
  u. a.] — keine neuen Fehler durch T02, Exit-Code 0).
- `npx vitest run`: 35 Testdateien, 434 Tests, alle grün — inkl. der 14
  neuen Tests für `DogOverviewView.vue` und aller bestehenden Tests
  (keine Regression, insbesondere `router/index.test.ts` bleibt grün
  trotz neuer Route).
- `npm run build` (`vue-tsc -b && vite build`): erfolgreich, keine
  TypeScript-Fehler, kein Warning-Output; eigener Chunk
  `DogOverviewView-*.js` (10.55 kB, lazy geladen über
  `component: () => import(...)`) wird erzeugt.

## Offene Punkte für Reviewer/Tester

- T03 (`CustomerDetailModal.vue` entfernen, Navigation in
  `CustomersView.vue`/`DogsView.vue` verdrahten) steht noch aus.
- `getBookingStatusClass`/`getBookingStatusLabel`/`getCourseTypeLabel`/
  `getCourseStatusLabel` sind bewusst lokal in `DogOverviewView.vue`
  dupliziert (keine Extraktion in ein gemeinsames Composable/Util) —
  identische Label-Maps existieren bereits in `CustomerDetailModal.vue`
  (wird in T03 entfernt) bzw. `CoursesView.vue`. Eine Dedupliziierung
  wäre YAGNI für zwei Vorkommen und war nicht Teil des Auftrags; bei
  einem dritten Vorkommen wäre eine Extraktion (z. B.
  `frontend/src/utils/labels.ts`) sinnvoll.
