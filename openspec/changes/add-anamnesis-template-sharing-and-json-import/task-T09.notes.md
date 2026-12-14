# T09 — API-Client erweitern

## Umsetzung

Alle Änderungen in `frontend/src/api/anamnesis.ts`:

- **`AnamnesisTemplate`-Interface** um
  `sharedWithTrainerIds?: number[]` erweitert (optional, mit Kommentar,
  dass das Feld laut `AnamnesisTemplateResource::toArray()`
  (`backend/app/Http/Resources/AnamnesisTemplateResource.php:34-38`) nur
  für den Eigentümer-Trainer oder einen Admin im JSON erscheint — via
  `when()` fehlt der Schlüssel sonst komplett, nicht nur `null`).
- **`anamnesisTemplatesApi.importFromFile(file: File):
  Promise<AnamnesisTemplate>`** — baut ein `FormData` mit Feld `file`
  und postet via `apiClient.post<{ data: AnamnesisTemplate }>(
  '/api/v1/anamnesis-templates/import', formData, { headers: {
  'Content-Type': 'multipart/form-data' } })`, Rückgabe
  `response.data.data`. Stilistisches Precedent:
  `frontend/src/api/trainingAttachments.ts:49-60`
  (`uploadAttachment()`) — identisches Muster: `FormData` +
  expliziter `multipart/form-data`-Header statt automatischer
  Boundary-Erkennung, konsistent mit dem Rest des Projekts (auch
  `announcements.ts`/`settings.ts` nutzen dasselbe Muster für Datei-
  Uploads).
- **`anamnesisTemplatesApi.syncShares(id: number, trainerIds:
  number[]): Promise<AnamnesisTemplate>`** — `apiClient.put<{ data:
  AnamnesisTemplate }>(`/api/v1/anamnesis-templates/${id}/shares`, {
  trainerIds })`, Rückgabe `response.data.data`. Body-Form `{
  trainerIds }` entspricht exakt `SyncAnamnesisTemplateSharesRequest::
  rules()` (`trainerIds` als Top-Level-Array-Feld, keine Verschachtelung).
- Beide neuen Funktionen innerhalb des bestehenden
  `anamnesisTemplatesApi`-Objekts platziert (vor `duplicate()`), Route
  und Endpunkt-Pfade gegen `backend/routes/api.php:152-155` verifiziert
  (`POST /api/v1/anamnesis-templates/import`,
  `PUT /api/v1/anamnesis-templates/{anamnesisTemplate}/shares`).

Kein Umbau von `AnamnesisTemplate` zu einer Klasse/einem eigenen Typ für
die neuen Felder nötig — `trainerIds: number[]` ist ein einfacher,
flacher Parameter, YAGNI/KISS-konform analog zu den bestehenden
Funktionen im selben Objekt (`create()`, `update()`, `delete()`).

## Tests

Neue Datei `frontend/src/api/anamnesis.test.ts` (noch keine Tests für
dieses Modul vorhanden), Stil nach Precedent
`frontend/src/api/announcements.test.ts`/`settings.test.ts`
(`vi.mock('@/api/client', …)`, `vi.mocked(apiClient.<verb>)`):

**`importFromFile` (4 Tests):**
1. Postet an `/api/v1/anamnesis-templates/import` mit
   `config.headers === { 'Content-Type': 'multipart/form-data' }`.
2. Sendet ein `FormData` mit dem `File` unter dem Feld `file`.
3. Löst mit der aus der `data`-Hülle entpackten Vorlage auf.
4. Fehlerfall: `apiClient.post` lehnt mit `{ response: { status: 422,
   data: { message: … } } }` ab (Precedent für dieses Mock-Muster:
   `frontend/src/components/CourseFormModal.test.ts:114-116`) —
   `importFromFile()` wirft denselben Fehler unverändert durch
   (`rejects.toMatchObject(...)`).

**`syncShares` (5 Tests):**
1. PUT an `/api/v1/anamnesis-templates/9/shares`.
2. Body exakt `{ trainerIds: [4, 5] }`.
3. Leeres Array (`[]`) wird unverändert durchgereicht (Freigaben
   vollständig entfernen).
4. Löst mit der aktualisierten, entpackten Vorlage auf.
5. Fehlerfall: 422-Ablehnung wird unverändert durchgereicht.

Insgesamt 9 Tests, alle grün.

## QA

Ausgeführt im laufenden `node`-Docker-Service (`dog-school-node`, siehe
`docker compose ps`):

```
docker compose exec node npx eslint src/api/anamnesis.ts src/api/anamnesis.test.ts
# keine Ausgabe → keine Lint-Fehler/-Warnungen in den geänderten/neuen Dateien
docker compose exec node npm run test -- --run
# Test Files 28 passed (28), Tests 354 passed (354) — inkl. der 9 neuen
docker compose exec node npm run build
# vue-tsc -b && vite build → erfolgreich, keine TS-Fehler, keine Warnings
```

`npm run lint` (gesamtes Projekt) liefert weiterhin nur vorbestehende
Warnings in unveränderten Dateien (0 Errors, 3222 Warnings,
Bestandscode) — keine neuen Warnings durch diesen Task, verifiziert via
gezieltem `eslint`-Lauf nur auf den beiden geänderten/neuen Dateien.

## Annahmen

- Die Response-Form von `import()` und `syncShares()` ist identisch zur
  bestehenden `store()`/`update()`-Resource-Hülle (`{ data: {...} }`),
  bestätigt durch `AnamnesisTemplateController.php:117-119` (`import()`
  liefert `(new AnamnesisTemplateResource($template))->response()`) und
  `:254` (`syncShares()` liefert `new AnamnesisTemplateResource(...)`,
  automatisch in dieselbe `{ data: ... }`-Hülle serialisiert).
- Kein `accept: 'application/json'`-Override nötig für `importFromFile`
  — der globale `apiClient`-Default (`frontend/src/api/client.ts:38`)
  gilt weiterhin, nur `Content-Type` wird für den Request überschrieben.
- Keine Anpassung an bestehenden Aufrufern von `anamnesisTemplatesApi`
  nötig — T09 fügt nur neue Funktionen und ein optionales Feld hinzu,
  keine Signaturänderung an bestehenden Methoden.
