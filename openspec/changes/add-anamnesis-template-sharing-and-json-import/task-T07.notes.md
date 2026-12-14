# T07 — Sync-Endpunkt für Freigaben

## Umsetzung

- **Route** (`backend/routes/api.php:155`): neue Zeile
  `Route::put('/anamnesis-templates/{anamnesisTemplate}/shares', [AnamnesisTemplateController::class, 'syncShares']);`
  direkt nach der bestehenden `questions`-Route, innerhalb derselben
  `auth:sanctum`-Gruppe wie der bestehende `apiResource`-Eintrag.
  Implizites Route-Model-Binding wie bei der `questions`-Route.
- **Request** (`backend/app/Http/Requests/SyncAnamnesisTemplateSharesRequest.php`,
  neu): `authorize()` liefert `true` (Muster identisch zu
  `StoreAnamnesisTemplateRequest`/`ImportAnamnesisTemplateRequest` —
  die eigentliche Autorisierung passiert im Controller). `rules()`:
  `trainerIds` → `['present', 'array']`, `trainerIds.*` →
  `['integer', Rule::exists('users', 'id')->where('role', 'trainer')]`
  — exakt wie in `design.md` Teil B, Entscheidung 3 vorgegeben. Zusätzliche
  Hilfsmethode `trainerIds(): array` liefert die validierten IDs direkt
  (kapselt den Zugriff auf `validated()['trainerIds']`, Precedent:
  `UpdateDogRequest::validatedSnakeCase()`).
- **Controller** (`backend/app/Http/Controllers/AnamnesisTemplateController.php`):
  neue Methode `syncShares(SyncAnamnesisTemplateSharesRequest $request,
  AnamnesisTemplate $anamnesisTemplate): AnamnesisTemplateResource`,
  eingefügt vor `destroy()`. Ablauf: `$this->authorize('update',
  $anamnesisTemplate)` (Policy aus T02, bereits vorhanden — Trainer nur
  für eigene Vorlagen, Admin nur für eigene `trainer_id === null`-Default-
  Vorlagen), dann `abort_if($anamnesisTemplate->is_default, 422, '...')`,
  dann `$anamnesisTemplate->sharedWithTrainers()->sync($request->trainerIds())`
  (Relation aus T06), dann `load(['trainer', 'sharedWithTrainers'])` und
  Rückgabe als `AnamnesisTemplateResource` (Rückgabetyp/Stil identisch zu
  `show()`/`update()` — kein `->response()`-Wrapping nötig, da Status 200
  Standard ist).

## Warum kein `sharedWithTrainerIds`-Feld in der Response sichtbar ist

`AnamnesisTemplateResource` enthält aktuell kein `sharedWithTrainerIds`-
Feld — das kommt erst mit T08 (eigene Task, bedingte Sichtbarkeit nur für
Eigentümer/Admin). T07 lädt die Relation bereits vor (`load([...,
'sharedWithTrainers'])`), damit T08 das Feld ergänzen kann, ohne die
Controller-Methode nochmal anzufassen. Die Akzeptanzkriterien von T07
verlangen nur "Response mit geladener `sharedWithTrainers`-Relation",
nicht die Response-Feld-Sichtbarkeit selbst — die Tests verifizieren die
Persistierung daher über `assertDatabaseHas`/`assertDatabaseMissing` auf
`anamnesis_template_shares` sowie über `$template->fresh()->sharedWithTrainers`
(Pest-`expect()`), nicht über ein JSON-Feld.

## Tests

Neue permanente Datei `backend/tests/Feature/AnamnesisTemplateSharingTest.php`
(`uses()->group('api', 'anamnesis')`, Muster identisch zu
`AnamnesisTemplateImportTest.php`), sechs Testfälle — exakt eins pro
Akzeptanzkriterium aus `tasks.md`/T07:

1. Eigentümer-Trainer setzt `trainerIds` → HTTP 200, Freigabe in
   `anamnesis_template_shares` persistiert.
2. Erneuter Aufruf mit anderer Liste ersetzt den kompletten Satz
   (alter Eintrag per `assertDatabaseMissing` weg, neuer per
   `assertDatabaseHas` da, zusätzlich `expect(...)->toBe([...])` auf die
   geladene Relation).
3. Fremder Trainer (nicht Eigentümer) → HTTP 403, keine Freigabe
   persistiert.
4. Aufruf auf eine `is_default`-Vorlage (hier: durch Admin, da Default-
   Vorlagen `trainer_id = null` haben und nur Admin sie laut Policy
   `update()` anfassen dürfte) → HTTP 422, keine Freigabe persistiert.
5. `trainerIds` mit einer Customer-ID bzw. einer Admin-ID (zwei separate
   Aufrufe in einem Testfall) → je HTTP 422 mit
   `assertJsonValidationErrors(['trainerIds.0'])`.
6. Admin ruft den Endpunkt auf eine fremde Trainer-Vorlage auf → HTTP 403
   (Policy `update()` erlaubt Admin nur `trainer_id === null`).

Alle sechs Tests grün (siehe `composer qa`-Lauf unten).

## Annahmen

- Für Testfall 4 wurde bewusst der Admin als Aufrufer gewählt (nicht der
  Eigentümer-Trainer), weil sonst unklar wäre, ob ein 422 durch die
  `is_default`-Prüfung oder durch eine zufällige Eigentümerschafts-
  Übereinstimmung zustande kommt — eine Default-Vorlage hat `trainer_id =
  null`, sodass laut Policy `update()` ausschließlich ein Admin sie
  überhaupt passieren könnte; damit testet der Fall gezielt die
  `abort_if(is_default)`-Prüfung und nicht die Autorisierung.
- `Rule::exists('users', 'id')->where('role', 'trainer')` erzeugt bei
  mehreren ungültigen IDs im selben Request-Array je einen eigenen
  Fehlerschlüssel (`trainerIds.0`, `trainerIds.1`, …) — im Testfall 5
  wurden Customer- und Admin-ID bewusst in zwei getrennten Requests
  geprüft, um das jeweils eindeutig auf `trainerIds.0` zu verifizieren.

## Abgleich mit Abhängigkeiten

- T02 (Policy-Korrektur) und T06 (`sharedWithTrainers`-Relation) sind
  bereits vorhanden und wurden unverändert wiederverwendet — keine
  Anpassung an `AnamnesisTemplatePolicy.php` oder
  `AnamnesisTemplate.php` in dieser Task nötig.

## QA

```
docker compose exec php sh -lc "composer qa"
```

Ergebnis: `pint` (345 Dateien, PASS), `phpstan` (0 Fehler), `phpcs`
(`.phpcs-baseline.xml`, 0 Verstöße), `pest` (958 passed, 3 skipped —
die drei Skips sind vorbestehende Concurrency-Tests, die eine echte
MVCC-Datenbank benötigen, siehe `task-T02.notes.md` eines früheren
Changes, unabhängig von T07). Alle 6 neuen Tests in
`AnamnesisTemplateSharingTest.php` grün.

## Keine Anpassung nötig an

- `AnamnesisTemplateResource.php` (Teil von T08).
- `AnamnesisTemplate.php` (Relation bereits aus T06 vorhanden).
- `AnamnesisTemplatePolicy.php` (Korrektur bereits aus T02 vorhanden).
