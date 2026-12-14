# T05 — `AnamnesisTemplateController` — `import()`-Endpunkt + rollenbasierte Herkunft

## Umgesetzt

- `backend/app/Http/Requests/ImportAnamnesisTemplateRequest.php` (neu):
  `authorize()` → `true` (Policy-Check bleibt im Controller, analog
  `StoreAnamnesisTemplateRequest`), `rules()` → `['file' => ['required',
  'file', 'max:1024']]`. Bewusst **ohne** `mimes:json`, siehe `design.md`
  Teil A, Entscheidung 1 — Begründung dort 1:1 übernommen (uneinheitliche
  Client-MIME-Types für `.json`).
- `backend/routes/api.php:152-153`: neue Zeile `Route::post('/anamnesis-templates/import',
  [AnamnesisTemplateController::class, 'import']);` direkt nach dem
  bestehenden `apiResource('anamnesis-templates', ...)`-Eintrag. Keine
  Kollision mit der `GET {anamnesisTemplate}`-Wildcard, da `POST` dort nur
  exakt auf `/anamnesis-templates` matcht (`store()`), nicht auf einen
  `{anamnesisTemplate}`-Parameter — Reihenfolge ist daher unkritisch
  (bestätigt durch den Smoke-Test, siehe unten).
- `backend/app/Http/Controllers/AnamnesisTemplateController.php`:
  - Konstruktor-Injection von `AnamnesisTemplateImportParser` (Precedent:
    stateless Service, analog `PaymentController`-Style, aber ohne dessen
    nullable-Default-Pattern, da `AnamnesisTemplateImportParser` keine
    eigenen Konstruktor-Abhängigkeiten hat).
  - Neue private Methode `createTemplateWithQuestions(array $data, User
    $user): AnamnesisTemplate` — setzt `$data['trainer_id']`/`$data['is_default']`
    **unconditional** aus `$user->isAdmin()` (Admin: `null`/`true`,
    sonst: `$user->id`/`false`), unabhängig davon, was `$data` vorher
    enthielt. Übernimmt die Transaktions-/Questions-Erstellungslogik 1:1
    aus dem bisherigen `store()`-Body.
  - `store()` umgestellt: ruft jetzt `createTemplateWithQuestions($request->validatedSnakeCase(),
    $request->user())` auf, statt die alte, feste
    `$request->validatedSnakeCase()['trainer_id'] = Auth::id()`-Zuweisung
    aus `StoreAnamnesisTemplateRequest` (T03) unverändert zu übernehmen.
    `StoreAnamnesisTemplateRequest::validatedSnakeCase()` setzt weiterhin
    `trainer_id` (T03-Scope, nicht angefasst) — das ist funktional
    irrelevant, da `createTemplateWithQuestions()` den Wert unconditional
    überschreibt.
  - Neue `import()`-Methode: `$this->authorize('create', AnamnesisTemplate::class)`,
    dann `$this->importParser->parse($request->file('file'))` in
    try/catch gegen `AnamnesisTemplateImportException` → HTTP 422 mit
    `$e->getMessage()`; im Erfolgsfall `createTemplateWithQuestions(...)`
    + HTTP 201, analog `store()`.

## Bewusste Scope-Entscheidungen

- **Kein eigener Feature-Test für `import()`/den Store-Refactor committet.**
  `tasks.md` weist diese Tests explizit **T13** zu ("Backend-Feature-Tests
  für Policy, Import, Sharing", Abhängigkeit auf T05) — `T05`s eigener
  "Dateien"-Abschnitt listet keine Testdatei. Stattdessen wurde vor
  Abschluss ein temporärer, nicht committeter Smoke-Test
  (`tests/Feature/_T05SmokeTest.php`, nach Lauf gelöscht) gegen alle 8
  Akzeptanzkriterien ausgeführt — alle 6 Testfälle (16 Assertions)
  grün:
  - Admin-Import → 201, `trainer_id = null`, `is_default = true`.
  - Trainer-Import → 201, `trainer_id = <eigene ID>`, `is_default = false`.
  - Customer-Import → 403.
  - Datei > 1 MB (1025 KB) → 422 mit Validierungsfehler auf `file`.
  - Ungültiges JSON (`"{not valid json"`) → 422 mit nicht-leerer
    `message`, kein 500er.
  - Nach dem Request: `Storage::fake('local')->allFiles()` ist leer
    (Regressionsschutz gegen versehentliches `Storage::put()` — der
    Parser liest ausschließlich über `UploadedFile::get()`, siehe T04).
  - `POST /anamnesis-templates` funktioniert nach dem Refactoring
    unverändert für Trainer (`is_default = false`) und jetzt auch für
    Admin (`trainer_id = null`, `is_default = true`, vorher 403).
- **Einen bestehenden Test aus T03 korrigiert** (nicht neu angelegt):
  `backend/tests/Feature/AnamnesisTemplateApiTest.php`, Test `'setzt
  is_default beim admin-erstellten template nicht auf true wenn
  isDefault im create-payload gesetzt ist'` testete explizit das
  **Vor-T05-Verhalten** (siehe eigener Kommentar im Test: "die
  rollenbasierte serverseitige Ableitung ist erst T05-Scope"; bestätigt
  in `task-T03.notes.md` Zeile 32-38: "bleibt bis T05 korrekt mit
  is_default = false angelegt"). Nach der T05-Implementierung erstellt
  ein Admin jetzt grundsätzlich `is_default = true`-Vorlagen (Entscheidung
  6) — der Test schlug entsprechend fehl (`is_default: 1` statt
  erwarteter `false`). Umbenannt/korrigiert zu `'leitet
  is_default/trainer_id beim admin-erstellten template ausschließlich
  aus der rolle ab, nicht aus dem payload'`, Assertion jetzt
  `trainer_id => null, is_default => true`, Payload sendet bewusst
  `isDefault: false`, um zu belegen, dass das Ergebnis unabhängig vom
  Payload-Wert ist. Dies ist die einzige Testdatei-Änderung in diesem
  Task — notwendig, um `composer qa` grün zu halten, und von T03 selbst
  als T05-Folgearbeit vorhergesehen.
- `UpdateAnamnesisTemplateRequest.php` **nicht** angefasst — `isDefault`
  wurde dort bereits in T03 entfernt (siehe `task-T03.notes.md`); T05
  betrifft nur `trainer_id`/`is_default` bei der **Erstellung**, nicht
  beim Update. Bestehende Tests zu `update()`+`isDefault`
  (Zeile 583, 603) bleiben unverändert grün (Update ändert `is_default`
  nach wie vor nicht).

## Kompatibilitäts-Check (`CLAUDE.md` Abschnitt 4.1)

- Keine PHP-8.3/8.4-Features verwendet (kein `#[\Override]`, kein Typed
  Class Constant, kein `new Foo()->bar()` ohne Klammern, keine Property
  Hooks). `composer compat-check` (phpcs gegen `.phpcs-baseline.xml`)
  lief fehlerfrei.
- Konstruktor-Property-Promotion (`private readonly
  AnamnesisTemplateImportParser $importParser`) ist PHP-8.1-Feature,
  unproblematisch für das 8.2-Ziel.

## Checks

```
docker compose exec php composer qa
```
- `vendor/bin/pint --test` → grün (342 files, nach einem automatischen
  `vendor/bin/pint app/Http/Controllers/AnamnesisTemplateController.php`-Lauf
  für die PSR-12-Leerkörper-Formatierung des neuen Konstruktors —
  mechanischer Pint-Fix auf genau der einen, selbst geänderten Datei,
  kein projektweiter Reformat-Lauf).
- `vendor/bin/phpstan analyse` → "No errors" (Level 5, inkl. Larastan).
- `vendor/bin/phpcs --standard=.phpcs-baseline.xml ...` (`compat-check`)
  → fehlerfrei.
- `vendor/bin/pest --no-coverage` → 941 passed, 3 skipped (bestehende,
  dokumentierte SQLite-Concurrency-Skips, unverändert), 0 failed.

## Geänderte/neue Dateien

- `backend/app/Http/Requests/ImportAnamnesisTemplateRequest.php` (neu)
- `backend/app/Http/Controllers/AnamnesisTemplateController.php`
  (Konstruktor, `store()`, neue `import()`, neue private
  `createTemplateWithQuestions()`)
- `backend/routes/api.php` (neue `POST /anamnesis-templates/import`-Route)
- `backend/tests/Feature/AnamnesisTemplateApiTest.php` (ein Test korrigiert,
  siehe oben — kein neuer Testfall)

## Offene Punkte für Folge-Tasks

- T13 muss noch dedizierte, permanente Feature-Tests für `import()`
  anlegen (`AnamnesisTemplateImportTest.php`, laut `tasks.md` dort
  vorgesehen) — die oben gelisteten AC-Verifikationen liefen nur als
  temporärer, nicht committeter Smoke-Test.
