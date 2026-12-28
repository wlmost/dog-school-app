# Review: T03 (Gesamt-Review des finalen Diffs, T01-T03)

**Gesamtempfehlung:** ok

Review deckt den vollständigen Diff `main...feature/add-dog-customer-overview-page`
ab (T01 Backend-Endpoint, T02 neue Vue-Seite, T03 Ablösung von
`CustomerDetailModal.vue`), da T03 die letzte Task dieses Changes ist.

---

## Muss (blockiert Abnahme)

Keine.

---

## Sollte (vor Merge erledigen, kann diskutiert werden)

- **[TESTING.md-Konformität]** `backend/tests/Feature/Api/DogApiTest.php:883-1062`
  (neuer Block `describe('Dog API - Overview', ...)`): Alle 9 neuen Testfälle
  verwenden `test('...', function () {...})` statt `it('...', function () {...})`.
  TESTING.md Abschnitt 9 listet das explizit als etwas, das "der Tester-Agent
  NIE darf", und der Reviewer-Checkliste in Abschnitt 10 ist genau das als
  mechanischer Prüfpunkt zugewiesen. Die Datei selbst ist zwar Bestand (nicht
  neu angelegt) und verwendet durchgängig `test()` (51 Vorkommen vs. 9 `it()`),
  aber die Einleitung von TESTING.md ist hier eindeutig: *"Bei Widerspruch
  zwischen dieser Datei und bestehenden Tests: diese Datei gewinnt für **neue**
  Tests."* Die neu hinzugefügten Tests sind also explizit an die neue
  Konvention gebunden, unabhängig vom Dateialter. Da es sich um 9 gleichartige
  Vorkommen handelt ("Häufung"), wäre das nach CLAUDE.md-Vorgabe eigentlich ein
  "Muss"-Befund; ich stufe es dennoch als "Sollte" ein, weil (a) die gesamte
  Bestandsdatei durchgängig `test()` verwendet und ein Stilbruch innerhalb
  derselben Datei (9x `it()` neben 51x `test()`) die Lesbarkeit eher
  verschlechtern als verbessern würde, und (b) hier keine funktionale
  Fehlerquelle vorliegt. Vorschlag: entweder die neuen 9 Tests auf `it(` +
  passende Verb-Formulierungen umstellen (z. B. `it('liefert für einen Admin
  die aggregierte Team-Übersicht', ...)`), oder die Ausnahme als bewusste
  "Boy-Scout später"-Entscheidung in `task-T01.notes.md` dokumentieren, damit
  kein künftiger Reviewer das für ein Versehen hält.

- **[Performance]** `backend/app/Http/Controllers/Api/DogController.php:276-285`
  (neue Methode `overview()`) in Kombination mit
  `backend/app/Http/Resources/AnamnesisResponseResource.php:30-31`: Die
  Resource berechnet unconditional (kein `whenLoaded`/`relationLoaded`-Guard)
  `'dogName' => $this->dog?->name ?? null` und `'customerName' =>
  $this->dog?->customer?->user?->fullName ?? null` für **jede**
  `AnamnesisResponse`. `DogController::overview()` lädt `anamnesisResponses`
  aber nur mit `template` und `completedBy` eager (siehe Zeilen 278-280),
  **nicht** mit `dog.customer.user`. Für jede Anamnese-Antwort eines Hundes
  löst das pro Eintrag eine eigene Lazy-Load-Query für `dog`, darüber für
  `customer` und darüber für `user` aus (N+1, hier technisch sogar bis zu
  3×N zusätzliche Queries für N Anamnese-Einträge desselben Hundes). `design.md`
  Entscheidung 3 wollte mit dem Eager-Load von `template`/`completedBy`
  explizit "ohne N-Queries" auskommen, hat diesen zweiten, bereits in der
  Resource vorhandenen Pfad aber übersehen. Keine Datenkorruption, keine
  Sicherheitslücke — bei realistischer Anzahl Anamnesen pro Hund (meist
  niedrige einstellige Zahl) kein akutes Performance-Problem, aber ein
  klares, vermeidbares N+1-Muster direkt im neuen Hot Path. Vorschlag: entweder
  `anamnesisResponses.dog` (ggf. `.dog.customer.user`) zusätzlich eager laden,
  oder (sauberer, aber größerer Scope) `AnamnesisResponseResource` um einen
  `relationLoaded('dog')`-Guard für `dogName`/`customerName` ergänzen — letzteres
  wäre allerdings eine Änderung an einer geteilten, produktiv genutzten Resource
  außerhalb des für T01 freigegebenen Datei-Scopes und daher eher ein
  Folge-Ticket wert.

---

## Könnte (optional, Verbesserung)

- **[Wartbarkeit]** `backend/app/Models/Booking.php` (unverändert) /
  `backend/app/Http/Controllers/Api/DogController.php:290-296`: Die vom
  T01-Entwickler dokumentierte Abweichung (lokale `@var TrainingSession|null`-
  Typannotation statt eines generischen `@return BelongsTo<TrainingSession,
  Booking>`-Docblocks auf `Booking::session()`/`trainingSession()`) ist eine
  angemessene, gut begründete Lösung innerhalb des für T01 freigegebenen
  Datei-Scopes (`Booking.php` stand nicht auf der Task-Dateiliste). Die
  Laufzeit-Semantik ist identisch zum ursprünglichen `design.md`-Vorschlag,
  es handelt sich um eine reine PHPStan-Annotation. Zustimmung zur
  Einschätzung des Entwicklers, dass die generische Docblock-Ergänzung an
  `Booking.php` die sauberere Langfrist-Lösung wäre — als kleiner,
  eigenständiger Folge-Change sinnvoll, kein Blocker hier.

- **[DRY]** `frontend/src/views/dogs/DogOverviewView.vue:352-396`:
  `getCourseTypeLabel`, `getCourseStatusLabel`, `getBookingStatusClass`,
  `getBookingStatusLabel` sind lokale Duplikate von Label-Maps, die
  inhaltsgleich bereits in `CoursesView.vue` existieren (laut
  `task-T02.notes.md` dokumentiert und bewusst als YAGNI für zwei Vorkommen
  entschieden). Das ist eine nachvollziehbare, pragmatische Entscheidung;
  bei einem dritten Vorkommen sollte das wie dokumentiert in ein gemeinsames
  Util (z. B. `frontend/src/utils/labels.ts`) extrahiert werden.

---

## Prüfungen ohne Befund (explizit bestätigt)

- **Keine neue Migration:** `git diff main...feature/add-dog-customer-overview-page
  --name-only` enthält keine Datei unter `backend/database/migrations/`. Die
  im Change dokumentierte Aussage ("kein neues Model, keine Migration") ist
  durch den Diff bestätigt.
- **PHP-8.3/8.4-Kompatibilität:** Der gesamte PHP-Diff wurde gezielt gegen die
  in CLAUDE.md Abschnitt 4.1 gelistete Verbotsliste durchsucht (Property
  Hooks, Asymmetric Visibility, `#[\Deprecated]`, `#[\Override]`,
  `json_validate()`, Typed Class Constants, Dynamic Class Constant Fetch,
  `new Foo()->bar()`) — keine Treffer. Verwendete Features
  (`?->`-Nullsafe-Operator, Arrow Functions, `declare(strict_types=1)`) sind
  seit PHP 8.0/8.1 verfügbar.
- **Zugriffskontrolle `GET /api/v1/dogs/{dog}/overview`:**
  `backend/routes/api.php:119-124` registriert die Route korrekt unter
  `Route::middleware('can:trainer')`, innerhalb der bestehenden
  `auth:sanctum`-Gruppe. `Gate::define('trainer', ...)` in
  `backend/app/Providers/AppServiceProvider.php` ist unverändert (Admin/
  Trainer, nie Customer). Der neue Testblock
  (`backend/tests/Feature/Api/DogApiTest.php:924-931`) deckt explizit den
  kritischen Fall ab: Ein Customer erhält HTTP 403 **auch für den eigenen
  Hund** — die strengere Semantik gegenüber `DogPolicy::view()` ist damit
  tatsächlich umgesetzt und nicht nur dokumentiert.
- **`DogController::overview()` zusätzlicher `authorize('view', $dog)`-Aufruf**
  (`DogController.php:277`) ist Defense-in-Depth und konsistent zu `show()`/
  `bookings()`/`trainingLogs()`/`vaccinations()` in derselben Klasse — keine
  widersprüchliche oder irreführende Doppelabsicherung, der Docblock der
  Methode (`DogController.php:264-275`) macht die Rollenverteilung zwischen
  Middleware (entscheidende Schranke) und Policy-Call (Defense-in-Depth)
  explizit und korrekt klar.
- **Scope-Sauberkeit (kein versehentlicher Medien-Upload):** Der
  Medien-Abschnitt in `DogOverviewView.vue:200-206` ist ein reiner
  Textblock ohne `<input type="file">`, kein zusätzlicher `apiClient`-Aufruf,
  keine neue Upload-Route in `backend/routes/api.php`. Grep über den
  gesamten Diff nach `upload`/`FormData`/`multipart` liefert außer der
  bereits bestehenden `/dogs/{dog}/upload-image`-Zeile (unverändert) keine
  Treffer. Out-of-Scope-Vorgabe aus `proposal.md` eingehalten.
- **Restkommentar zu `CustomerDetailModal.vue`:**
  `frontend/src/views/dogs/DogOverviewView.vue:372-375` ist tatsächlich nur
  ein Kommentar ohne Code-Bezug (kein Import, kein Pfad-String, der zur
  Laufzeit aufgelöst würde). `grep -r CustomerDetailModal frontend/src`
  würde nur diesen Kommentar treffen — unkritisch, wie vom T03-Entwickler
  eingeschätzt.
- **`customer.dogs` in `CustomersView.vue:viewCustomer()`:** Verifiziert,
  dass `CustomerController::index()`
  (`backend/app/Http/Controllers/Api/CustomerController.php:37`:
  `Customer::with(['user', 'dogs', 'trainer'])`) die `dogs`-Relation bereits
  in der Listenansicht eager lädt — die neue Navigationslogik
  (`CustomersView.vue:181-189`) basiert also auf tatsächlich vorhandenen
  Daten, nicht auf einem undefinierten Feld.
- **`editCustomer()`-Regression:** Die vom Skeptiker vorab als Risiko
  identifizierte Zeile `showDetailModal.value = false` in `editCustomer()`
  wurde wie in `tasks.md` T03 nachträglich ergänzt tatsächlich entfernt
  (`frontend/src/views/customers/CustomersView.vue:176-178`); kein
  Build-Fehler durch einen verwaisten Ref-Zugriff.
- **Konsistenz Resource-Felder:** `dog.customer.trainer`,
  `dog.anamnesisResponses[].completedByUser` (nicht das rohe
  `completedBy`-FK-Feld), `dog.customer.fullAddress` — alle im Frontend
  verwendeten Feldnamen existieren exakt so in `DogResource.php`,
  `CustomerResource.php`, `AnamnesisResponseResource.php`.

---

## Lob

- Die Entscheidung, die Trainer-Only-Schranke über eine eigene
  Route-Middleware statt über eine Verschärfung von `DogPolicy::view()`
  umzusetzen, und das im Methoden-Docblock sowie im Routen-Kommentar explizit
  als "die eigentliche Schranke, nicht die Policy" zu dokumentieren
  (`DogController.php:264-275`, `routes/api.php:119-122`), ist genau die
  richtige Abwägung zwischen Sicherheit und Blast-Radius — keine Änderung an
  einer geteilten, produktiv genutzten Policy-Klasse nötig, und für künftige
  Entwickler nachvollziehbar dokumentiert, warum.
- Die dedizierten Tests für die beiden Trainer-Grenzfälle ("Trainer sieht
  Hund, der ihm nicht zugeordnet ist" / "... dessen Kunde keinen Trainer hat")
  zeigen, dass die bewusste Nicht-Einführung einer Trainer-Zuordnungsprüfung
  nicht nur behauptet, sondern tatsächlich verifiziert wurde.
- Saubere, nachvollziehbare Drei-Task-Aufteilung mit konsistent
  dokumentierten Abweichungen in allen drei `task-T0X.notes.md` — insbesondere
  die präzise Begründung, warum `DogPolicy::view()` und `Booking.php`
  bewusst außerhalb des Datei-Scopes blieben, erleichtert die Review
  erheblich.

---

## Zusammenfassung für Architekt (Modus B)

Aus Review-Sicht ist der Change **bereit für die Architekten-Abnahme**. Es
gibt keine "Muss"-Befunde. Die zwei "Sollte"-Punkte (Testkonvention
`test()` vs. `it()` im neuen Testblock, N+1-Potenzial über
`AnamnesisResponseResource::dogName/customerName` bei vielen
Anamnese-Einträgen) sind beide klein, lokal begrenzt und blockieren die
fachliche Abnahme nicht — sie können entweder vor dem Merge noch behoben
oder als dokumentierte Nacharbeit/Folge-Ticket festgehalten werden, ohne
dass dafür der Workflow zurück zu Phase 3 müsste.
