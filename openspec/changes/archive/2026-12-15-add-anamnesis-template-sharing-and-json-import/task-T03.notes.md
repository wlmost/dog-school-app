# T03: `AnamnesisTemplatePayload`-Support-Klasse + Refactoring von Store/Update — Notes

## Umsetzung

Neue Datei `backend/app/Support/AnamnesisTemplatePayload.php`, stateless
(nur statische Methoden), exakt nach dem Code-Vorbild in `design.md`,
Teil A, Entscheidung 4:

- `rules(): array` — identisch zur bisherigen Feld-Validierung aus
  `StoreAnamnesisTemplateRequest`, aber ohne `isDefault` und mit
  `'questions' => ['array', 'max:100']` statt `['array']` (Entscheidung 2:
  Fragenlimit).
- `mapToAttributes(array $validated): array` — liefert `name`,
  `description`, `questions` (gemappt). Liefert **kein**
  `trainer_id`/`is_default` — bleibt bewusst unabhängig vom
  authentifizierten Nutzer, damit der spätere JSON-Import-Parser (T04,
  kein `FormRequest`/`$this->user()`-Kontext) dieselbe Methode nutzen
  kann.
- Zusätzlich `mapQuestion(array $question): array` als `public static`
  Hilfsmethode (nicht in der Task-Beschreibung explizit gefordert, aber
  nötig für DRY, siehe unten) — kapselt das camelCase→snake_case-Mapping
  einer einzelnen Frage, von `mapToAttributes()` intern per
  First-Class-Callable-Syntax (`self::mapQuestion(...)`, PHP-8.1-Feature,
  laut `CLAUDE.md` Abschnitt 4.1 ausdrücklich erlaubt) aufgerufen.

### `StoreAnamnesisTemplateRequest`

`rules()` delegiert vollständig an `AnamnesisTemplatePayload::rules()`.
`validatedSnakeCase()` ruft `AnamnesisTemplatePayload::mapToAttributes()`
auf und ergänzt **nur** `trainer_id => $this->user()->id` (unverändert
zum bisherigen Verhalten — die vollständige rollenbasierte Ableitung von
`trainer_id`/`is_default` inkl. Admin-Sonderfall ist laut `tasks.md`
explizit Scope von **T05**, `createTemplateWithQuestions()`). `is_default`
wird **nicht mehr** gesetzt (weder aus dem Body noch per Default-Wert im
PHP-Code) — die DB-Spalte hat `default(false)`
(`backend/database/migrations/2025_12_22_184934_create_anamnesis_templates_table.php:18`),
wodurch neu erstellte Vorlagen bis T05 weiterhin korrekt mit
`is_default = false` angelegt werden.

### `UpdateAnamnesisTemplateRequest`

Hier war eine 1:1-Delegation an `AnamnesisTemplatePayload::rules()`
**nicht** direkt möglich, ohne das bestehende Partial-Update-Verhalten zu
brechen (per Task-Vorgabe ausdrücklich zu erhalten: "Verhalten für
questions[] bleibt inhaltlich identisch"). Grund (empirisch mit
`php artisan tinker` gegen den tatsächlichen Laravel-11-Validator
verifiziert, siehe unten):

- `name` muss bei `PUT` weiterhin optional bleibt (`sometimes` statt
  `required`) — sonst würden z. B. die bestehenden Tests `trainer can add
  new questions when updating template` und `updating template without
  the questions key leaves existing questions untouched` (PUT-Payload
  ohne `name`) mit 422 fehlschlagen.
- `questions.*.id` muss weiterhin eine eigene Regel haben
  (`['sometimes', 'integer']`) — ohne eine Regel für `id` entfernt
  Laravels `Validator::validated()` dieses Feld komplett aus dem
  validierten Array (verifiziert per Tinker-Test), was die
  "Frage per `id` aktualisieren"-Semantik (`syncQuestions()` im
  Controller) zerstören würde.
- `questions.*.questionText`/`questions.*.questionType` bleiben
  `required_with:questions` statt `required` (Tinker-Test bestätigt:
  funktional identisch zu `required`, solange `questions` überhaupt im
  Payload steht — reine Beibehaltung der bisherigen, dokumentierenden
  Regel, kein Verhaltensunterschied).

Lösung: `UpdateAnamnesisTemplateRequest::rules()` holt die Basis von
`AnamnesisTemplatePayload::rules()` (übernimmt dadurch automatisch
`description`, `questions` `array`+`max:100`, `options`, `isRequired`,
`order` sowie den Wegfall von `isDefault`) und überschreibt gezielt nur
die vier oben genannten Schlüssel. `validatedSnakeCase()` nutzt weiterhin
die bestehende "nur gesendete Felder einschließen"-Logik
(`isset`/`array_key_exists`) für Partial-Updates, ruft aber für das
Fragen-Mapping jetzt `AnamnesisTemplatePayload::mapQuestion()` auf
(DRY) und ergänzt danach optional das `id`-Feld — exakt das bisherige
Verhalten, nur mit der Mapping-Logik an einer zentralen Stelle.
`isDefault` wird aus `rules()` und `validatedSnakeCase()` vollständig
entfernt.

## Verifikation des Validator-Verhaltens (vor der Umsetzung)

Da die Store/Update-Regeln nicht wörtlich identisch sein können (siehe
oben), wurde das tatsächliche Verhalten von Laravels `Validator` in der
laufenden Docker-Umgebung per `php artisan tinker` empirisch geprüft
(nicht aus dem Gedächtnis angenommen), u. a.:

- Ein Feld ohne `required`/`sometimes` und mit abwesendem Schlüssel im
  Input validiert ohne Fehler und erscheint nicht in `validated()` —
  `sometimes` ist für nicht-implizite Regeln (`string`, `array`, `max`,
  …) funktional redundant, aber **nicht** für `required` (das schlägt bei
  Abwesenheit immer fehl, verifiziert).
- `questions.*.id` mit `sometimes`+`integer`: `id` bleibt in `validated()`
  erhalten, wenn im Input vorhanden. Ohne jegliche Regel für `id` wird es
  aus `validated()` entfernt, obwohl das übrige Array-Item validiert
  korrekt durchläuft.

## Weitere Prüfung: kein Codepfad liest `isDefault`/`is_default` schreibend aus dem Request-Body

`grep -rn "isDefault\|is_default" backend/app/Http/Requests/*.php
backend/app/Http/Controllers/AnamnesisTemplateController.php` zeigt nach
der Änderung nur noch:

- Die neuen Doc-Kommentare in den beiden FormRequests (siehe oben).
- Drei Stellen in `AnamnesisTemplateController::index()`
  (`backend/app/Http/Controllers/AnamnesisTemplateController.php:37,42,52-53`),
  die `isDefault`/`is_default` als **Lese-Filter** für die
  Listen-Query verwenden (`GET ...?isDefault=1`) — kein Schreibpfad,
  unverändert und außerhalb des Scopes von T03.

Kein verbleibender Schreibzugriff auf `is_default` aus einem
Request-Body-Wert existiert mehr.

## Permanente Tests ergänzt

`backend/tests/Feature/AnamnesisTemplateApiTest.php` um drei dauerhafte
Testfälle erweitert (bleiben im Repo, keine Wegwerfdateien):

1. `isDefault in the create payload does not set is_default on the new
   template` — `POST` mit `isDefault: true` als Trainer, Assertion
   `is_default => false` in der DB.
2. `creating a template with more than 100 questions is rejected` —
   `POST` mit 101 Fragen → HTTP 422, `assertJsonValidationErrors
   (['questions'])`.
3. `isDefault in the update payload does not change is_default on the
   template` — `PUT` mit `isDefault: true` auf eine eigene,
   `is_default = false`-Vorlage, Assertion bleibt `false`.

Alle bestehenden Tests zu `questions`-Sync (Create/Update, `id`-basiertes
Update/Delete, der realistische Frontend-Roundtrip-Test) wurden **nicht**
verändert und liefen unverändert grün durch.

## QA-Lauf (Docker, `docker compose exec php composer qa`)

- `pint --test` (lint): grün (338 Dateien).
- `phpstan analyse` (stan): grün, keine neuen Fehler.
- `phpcs --standard=.phpcs-baseline.xml` (compat-check): grün, zusätzlich
  gezielt gegen die drei neuen/geänderten Dateien verifiziert — keine
  PHP-8.3+/8.4-Konstrukte.
- `pest` (test): 923 passed, 3 skipped (vorbestehende,
  DB-unabhängige Concurrency-Skips, siehe T02-Notes) — 3 mehr als vor
  T03 durch die neuen permanenten Tests.

## Akzeptanzkriterien — Status

- [x] `POST /anamnesis-templates` mit `isDefault: true` (Trainer) → kein
  `is_default = true` in der DB. Verifiziert per permanentem Test.
- [x] `PUT /anamnesis-templates/{id}` mit `isDefault: true` (Eigentümer)
  → `is_default` unverändert. Verifiziert per permanentem Test.
- [x] `POST /anamnesis-templates` mit > 100 Fragen → HTTP 422.
  Verifiziert per permanentem Test.
- [x] Bestehende Tests zu `questions`-Sync bleiben grün — alle 10
  betroffenen Testfälle in `AnamnesisTemplateApiTest.php` liefen
  unverändert grün.
- [x] Kein verbleibender Codepfad liest `isDefault`/`is_default`
  schreibend direkt aus einem Request-Body — per `grep` verifiziert,
  `composer stan` grün.

## Offene Punkte / an nachfolgende Tasks

- `StoreAnamnesisTemplateRequest::validatedSnakeCase()` setzt
  `trainer_id` weiterhin immer auf `$this->user()->id`, auch für Admin
  (vorbestehendes, in T02-Notes dokumentiertes Verhalten). Die Korrektur
  für den Admin-Fall (`trainer_id = null`, `is_default = true`) ist
  explizit Scope von **T05** (`createTemplateWithQuestions()`), nicht von
  T03.
- `AnamnesisTemplateImportParser` (T04) nutzt
  `AnamnesisTemplatePayload::rules()`/`::mapToAttributes()` direkt, ohne
  Umweg über einen `FormRequest` — dafür wurde die Klasse bewusst
  user-unabhängig gehalten (siehe oben).
