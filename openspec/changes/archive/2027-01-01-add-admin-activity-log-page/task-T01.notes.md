# Notes: T01 — Admin-Endpunkte `GET /admin/activity-logs` und `GET /admin/activity-logs/filter-options`

## Implementierte Dateien

- `backend/app/Http/Controllers/Api/ActivityLogController.php` (neu) —
  `index()` und `filterOptions()`.
- `backend/app/Http/Resources/ActivityLogResource.php` (neu).
- `backend/routes/api.php:267-270` — neue `can:admin`-Gruppe direkt
  nach der Invoice-Cleanup-Gruppe, mit den beiden neuen Routen
  (`Z.268`/`Z.269`).
- `backend/tests/Feature/Api/ActivityLogAdminApiTest.php` (neu), Group
  `api`, `activity-log`.

## Übergabepunkt an T02 — Response-Contract

### `GET /api/v1/admin/activity-logs`

Paginierte Laravel-Standard-Resource-Collection
(`ActivityLogResource::collection($paginator)`), identisch zum übrigen
Projekt: `data` + `meta` (`current_page`, `last_page`, `total`,
`per_page`, snake_case — **kein** camelCase-Transform, kompatibel mit
`usePagination.ts` ohne Anpassung) + `links`.

**Jedes `data[]`-Element (`ActivityLogResource`):**

| Feld | Typ | Hinweis |
|---|---|---|
| `id` | `number` | |
| `createdAt` | `string` (ISO8601) oder `null` | `toIso8601String()` |
| `user` | `{ id: number, fullName: string, email: string } \| null` | `null` wenn `user_id` in der DB `null` ist (z. B. Login-Fehlversuch mit unbekannter E-Mail) |
| `actorLabel` | `string \| null` | meist die E-Mail des Akteurs zum Zeitpunkt der Aktion, auch wenn `user` später gelöscht wurde |
| `action` | `string` | einer von `created`, `updated`, `deleted`, `restored`, `force_deleted`, `login`, `logout`, `authorization_denied` |
| `outcome` | `string` | `success` oder `failure` |
| `subjectType` | `string \| null` | roher FQCN, z. B. `App\Models\Customer` (kein `morphMap` konfiguriert) — **exakt dieser Wert** muss beim Re-Submit als `subjectType`-Query-Parameter verwendet werden |
| `subjectLabel` | `string \| null` | `class_basename($subjectType)`, z. B. `Customer`, für die Anzeige |
| `subjectId` | `number \| null` | |
| `changes` | `Record<string, unknown> \| null` | **bereits redaktiert** (z. B. `password: "[REDACTED]"`), unverändert aus der DB, keine zusätzliche Redaktion im Frontend nötig/sinnvoll |
| `ipAddress` | `string \| null` | |
| `userAgent` | `string \| null` | |
| `route` | `string \| null` | |

**Query-Parameter (alle optional, camelCase):** `userId` (number),
`action` (string, einer der 8 Enum-Werte), `outcome` (`success`/`failure`),
`subjectType` (string, voller FQCN), `dateFrom` (`YYYY-MM-DD`, inklusiv,
Tagesanfang Server-Zeitzone), `dateTo` (`YYYY-MM-DD`, inklusiv,
Tagesende Server-Zeitzone), `page`, `perPage` (Standard `15`).
Sortierung ist immer `createdAt` absteigend, kein Sortier-Parameter.

**Beispiel-Response:**

```json
{
  "data": [
    {
      "id": 42,
      "createdAt": "2027-01-01T09:15:00+00:00",
      "user": { "id": 3, "fullName": "Max Mustermann", "email": "max@example.com" },
      "actorLabel": "max@example.com",
      "action": "updated",
      "outcome": "success",
      "subjectType": "App\\Models\\Customer",
      "subjectLabel": "Customer",
      "subjectId": 17,
      "changes": { "city": "Hamburg", "bank_iban": "[REDACTED]" },
      "ipAddress": "127.0.0.1",
      "userAgent": "Mozilla/5.0 ...",
      "route": "api/v1/customers/17"
    }
  ],
  "links": { "first": "...", "last": "...", "prev": null, "next": null },
  "meta": { "current_page": 1, "last_page": 3, "per_page": 15, "total": 42, "from": 1, "to": 15, "path": "..." }
}
```

### `GET /api/v1/admin/activity-logs/filter-options`

Kein `JsonResource`, direktes `response()->json([...])`. **Keine**
`data`-Hülle.

```json
{
  "users": [
    { "id": 3, "fullName": "Max Mustermann", "email": "max@example.com" }
  ],
  "subjectTypes": [
    { "value": "App\\Models\\Customer", "label": "Customer" }
  ]
}
```

- `users`: nur `user_id`-Werte, die tatsächlich mindestens einmal in
  `activity_logs` vorkommen (`whereNotNull('user_id')->distinct()`),
  sortiert nach `last_name`, `first_name`.
- `subjectTypes`: nur `subject_type`-Werte, die tatsächlich vorkommen,
  alphabetisch nach dem rohen FQCN sortiert. `value` ist der exakte
  FQCN, der 1:1 als `subjectType`-Query-Parameter an `index()`
  geschickt werden muss; `label` ist `class_basename($value)` für die
  Anzeige.
- `action`/`outcome`-Optionen werden **nicht** über diesen Endpunkt
  geliefert (design.md Entscheidung 4) — T03 codiert die 8 bzw. 2
  Werte mit deutschen Labels hart im Frontend.

## Annahmen / Auffälligkeiten während der Implementierung

- **`ActivityLogObserver` ist global und ungefiltert** (bestätigt in
  `backend/app/Observers/ActivityLogObserver.php:31-34`): Jedes
  `created`/`updated`/`deleted`/... Event auf einem der 25 beobachteten
  Models erzeugt unconditional einen `activity_logs`-Eintrag — auch in
  Tests, auch bei Factory-Erzeugung ohne authentifizierten Akteur
  (`user_id` wird dann `null`, da `Auth::user()` zum Zeitpunkt der
  Erzeugung `null` ist). Das ist **kein Bug dieser Task**, sondern
  bestehendes, in den Domain-Tests (`tests/Feature/Domain/ActivityLog/*`)
  bereits genutztes Verhalten — aber es bedeutet: jeder neue Pest-Test
  in `ActivityLogAdminApiTest.php`, der `User::factory()->create()`
  (ohne expliziten `user_id`-Override auf einer verschachtelten
  Factory-Relation) oder ein anderes beobachtetes Model im Testkörper
  aufruft, erzeugt *zusätzliche*, nicht kontrollierte
  `activity_logs`-Zeilen. Die Tests in dieser Datei sind entsprechend
  so geschrieben, dass sie (a) `user_id` bei jedem
  `ActivityLog::factory()->create(...)`-Aufruf explizit setzen (verhindert
  eine verschachtelte `User::factory()`-Erzeugung über das
  Default-Attribut `'user_id' => User::factory()` in
  `ActivityLogFactory`) und (b) bei Filterprüfungen auf Enthaltensein
  (`toContain`/`not->toContain`) statt auf exakte Listengleichheit
  prüfen, wo die drei in `beforeEach` angelegten Nutzer (Admin/Trainer/
  Kunde) selbst `subject_type => User`-Einträge erzeugen. Für T02/T03
  ohne Relevanz (reine Backend-Test-Implementierungsdetail), aber
  dokumentiert, falls ein künftiger Backend-Task an dieser Testdatei
  weiterarbeitet.
- **Kein explizites `user_id`-Index-Risiko aus diesem Task behoben** —
  wie in `design.md` "Risiken/Trade-offs" benannt, bewusst nicht Teil
  von T01 (kein Folge-Change beauftragt).

## Akzeptanzkriterien — Status

- [x] `GET /api/v1/admin/activity-logs` liefert für Admin 200 +
      paginierte, nach `createdAt` absteigend sortierte Liste; für
      Trainer/Kunde 403.
- [x] Alle fünf Filter (`userId`, `action`, `outcome`, `subjectType`,
      `dateFrom`/`dateTo`) schränken die Liste korrekt ein, einzeln und
      kombiniert.
- [x] `GET /api/v1/admin/activity-logs/filter-options` liefert für
      Admin 200 mit ausschließlich tatsächlich vorkommenden Nutzern/
      Subjekt-Typen; für Trainer/Kunde 403.
- [x] `changes` in der Antwort ist identisch zum bereits beim Schreiben
      redaktierten DB-Wert.
- [x] `composer qa` läuft fehlerfrei (Pint: 409 files PASS, PHPStan:
      0 Fehler, PHPCS: No errors, Pest: 1169 passed, 3 skipped
      [vorbestehende, nicht mit diesem Change zusammenhängende
      Concurrency-Tests, die eine echte MVCC-DB benötigen]).
