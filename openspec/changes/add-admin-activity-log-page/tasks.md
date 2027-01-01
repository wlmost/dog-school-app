# Tasks für add-admin-activity-log-page

> Gemischter Backend+Frontend-Change (CLAUDE.md Abschnitt 2): getrennte
> Tasks pro Agent, mit explizitem Übergabepunkt. T02 und T03 dürfen
> erst starten, nachdem T01 abgeschlossen ist und die exakte
> Response-Form aus `task-T01.notes.md` bekannt ist (Vorbild: T03/T04
> im archivierten Change `2026-12-30-add-invoice-cleanup-audit-log`).

## T01: Admin-Endpunkte `GET /admin/activity-logs` und `GET /admin/activity-logs/filter-options`
- **Agent:** dev-php
- **Dateien:** `backend/app/Http/Controllers/Api/ActivityLogController.php`
  (neu), `backend/app/Http/Resources/ActivityLogResource.php` (neu),
  `backend/routes/api.php`,
  `backend/tests/Feature/Api/ActivityLogAdminApiTest.php` (neu)
- **Abhängigkeiten:** keine (Infrastruktur, Models, Enums, Config
  existieren bereits vollständig).
- **DB-kritisch:** NEIN — keine neue Migration, reine Eloquent-Queries
  auf der bestehenden `activity_logs`-Tabelle (siehe `design.md`
  "DB-Portabilität").
- **Beschreibung:**
  1. `ActivityLogController::index(Request $request): AnonymousResourceCollection`:
     - `ActivityLog::query()->with('user')`.
     - Filter exakt nach `design.md` Entscheidung 3 (`userId`, `action`,
       `outcome`, `subjectType`, `dateFrom`, `dateTo`), jeweils über
       `$request->has(...)` einzeln optional, Muster identisch zu
       `TrainingSessionController.php:33-53`. `dateFrom`/`dateTo`
       über `whereDate('created_at', '>=', ...)` bzw.
       `whereDate('created_at', '<=', ...)`.
     - `->orderBy('created_at', 'desc')->paginate($request->input('perPage', 15))`.
     - Ausgeliefert über `ActivityLogResource::collection(...)`.
  2. `ActivityLogResource`: Felder `id`, `createdAt` (ISO8601, über
     `$this->created_at?->toIso8601String()`), `user` (`null` oder
     `{ id, fullName, email }`, via `$this->whenLoaded('user', fn () => [...])`),
     `actorLabel`, `action` (`$this->action->value`), `outcome`
     (`$this->outcome->value`), `subjectType` (roher Wert),
     `subjectLabel` (`$this->subject_type ? class_basename($this->subject_type) : null`),
     `subjectId`, `changes` (unverändert aus dem Cast, **keine** erneute
     Redaktion — siehe `design.md` Entscheidung 2), `ipAddress`,
     `userAgent`, `route`.
  3. `ActivityLogController::filterOptions(): JsonResponse`: liefert
     `{ users: [...], subjectTypes: [...] }` exakt nach `design.md`
     Entscheidung 4 — nur tatsächlich vorkommende `user_id`/
     `subject_type`-Werte, aufgelöst zu `{ id, fullName, email }` bzw.
     `{ value, label }` (`label` via `class_basename()`).
  4. Neue Routen in `backend/routes/api.php`, direkt nach der
     Invoice-Cleanup-Gruppe (`:259-262`), exakt nach dem Muster aus
     `design.md` Entscheidung 1:
     ```php
     Route::middleware('can:admin')->group(function () {
         Route::get('/admin/activity-logs', [ActivityLogController::class, 'index']);
         Route::get('/admin/activity-logs/filter-options', [ActivityLogController::class, 'filterOptions']);
     });
     ```
  5. Neue Pest-Tests in `ActivityLogAdminApiTest.php` (`TESTING.md`
     beachten: Factory-States statt Magic Strings für Rollen, Gruppen
     setzen). Mindestens: `index` für Admin liefert 200 + paginierte
     Liste; `index`/`filterOptions` für Trainer/Kunde liefern 403;
     jeder der fünf Filter schränkt die Liste korrekt ein (auch
     kombiniert getestet, z. B. `action` + `outcome`); `filterOptions`
     liefert nur tatsächlich vorkommende Nutzer/Subjekt-Typen, nicht
     alle 25 beobachteten Model-Klassen; `changes` in der Antwort
     enthält den bereits redaktierten Wert unverändert (kein
     zusätzliches Double-Redacting, kein Leak eines nicht-redaktierten
     Werts).
- **Übergabepunkt an T02 (verbindlich in `task-T01.notes.md` zu
  dokumentieren):** exakte JSON-Feldnamen/Typen aus Schritt 2 und 3
  oben, inkl. eines Beispiel-Response-Bodies für beide Endpunkte.
- **Akzeptanzkriterien:**
  - [x] `GET /api/v1/admin/activity-logs` liefert für Admin 200 +
        paginierte, nach `createdAt` absteigend sortierte Liste; für
        Trainer/Kunde 403.
  - [x] Alle fünf Filter (`userId`, `action`, `outcome`, `subjectType`,
        `dateFrom`/`dateTo`) schränken die Liste korrekt ein, einzeln
        und kombiniert.
  - [x] `GET /api/v1/admin/activity-logs/filter-options` liefert für
        Admin 200 mit ausschließlich tatsächlich vorkommenden Nutzern/
        Subjekt-Typen; für Trainer/Kunde 403.
  - [x] `changes` in der Antwort ist identisch zum bereits beim
        Schreiben redaktierten DB-Wert.
  - [x] `composer qa` läuft fehlerfrei.

## T02: Frontend-API-Modul `activityLogs.ts`
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/api/activityLogs.ts` (neu),
  `frontend/src/api/activityLogs.test.ts` (neu)
- **Abhängigkeiten:** T01 (benötigt die reale Response-Form aus
  `task-T01.notes.md` — **nicht vor Abschluss von T01 beginnen**).
- **Beschreibung:**
  1. Interfaces `ActivityLogEntry` (alle Felder aus
     `ActivityLogResource`, siehe T01-Übergabepunkt),
     `ActivityLogFilters` (`userId?`, `action?`, `outcome?`,
     `subjectType?`, `dateFrom?`, `dateTo?`, `page?`, `perPage?`),
     `ActivityLogFilterOptions` (`users`, `subjectTypes`).
  2. `listActivityLogs(filters: ActivityLogFilters): Promise<{ data: ActivityLogEntry[], meta: PaginationMeta }>`
     — GET `/api/v1/admin/activity-logs` mit `filters` als
     Query-Params (Muster analog zu
     `frontend/src/views/invoices/InvoicesView.vue:215-220`, nur hier
     im API-Modul statt direkt in der View, damit T03 die View schlank
     halten kann).
  3. `getActivityLogFilterOptions(): Promise<ActivityLogFilterOptions>`
     — GET `/api/v1/admin/activity-logs/filter-options`.
  4. Tests mocken `apiClient` (Vitest, Vorbild: bestehende
     `frontend/src/api/*.test.ts`-Dateien), inkl. Weitergabe aller
     Filter-Parameter und 403-Fehlerfall.
- **Übergabepunkt an T03:** exportierte Typen/Funktionssignaturen aus
  Schritt 1-3.
- **Akzeptanzkriterien:**
  - [x] `npm run lint`, `npm run test` laufen fehlerfrei.
  - [x] `npm run build` läuft ohne Warnings durch.

## T03: Admin-Seite `ActivityLogsView.vue`, Route und Sidebar-Navigation
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/views/admin/ActivityLogsView.vue` (neu),
  `frontend/src/views/admin/ActivityLogsView.test.ts` (neu),
  `frontend/src/router/index.ts`, `frontend/src/layouts/DefaultLayout.vue`,
  `frontend/src/layouts/DefaultLayout.test.ts`
- **Abhängigkeiten:** T02.
- **Beschreibung:**
  1. Neue Route (Muster analog zu `InvoiceCleanup`,
     `frontend/src/router/index.ts:133-137`):
     ```ts
     {
       path: 'admin/activity-logs',
       name: 'ActivityLogs',
       component: () => import('@/views/admin/ActivityLogsView.vue'),
       meta: { title: 'Aktivitätsprotokoll', requiresAdmin: true }
     }
     ```
  2. `ActivityLogsView.vue`: Tabelle (Spalten: Zeitpunkt, Nutzer/
     `actorLabel`, Aktion, Erfolg/Fehlschlag, Subjekt (`subjectLabel` +
     `subjectId`), Route) mit fünf Filter-Controls oberhalb der
     Tabelle:
     - Select "Nutzer" — Optionen aus
       `getActivityLogFilterOptions().users` (lädt einmalig beim
       Mount, analog zum Laden-beim-Mount-Muster in
       `InvoiceCleanupView.vue`).
     - Select "Aktion" — hart codierte Optionen aus den 8
       `ActivityAction`-Werten mit deutschen Labels (z. B. "Angelegt",
       "Geändert", "Gelöscht", "Wiederhergestellt", "Endgültig
       gelöscht", "Login", "Logout", "Zugriff verweigert"), Muster
       analog zum hart codierten Status-Select in
       `InvoicesView.vue:6-13`.
     - Select "Erfolg/Fehlschlag" — hart codiert (`success` →
       "Erfolg", `failure` → "Fehlschlag").
     - Select "Subjekt-Typ" — Optionen aus
       `getActivityLogFilterOptions().subjectTypes` (`label` anzeigen,
       `value` als Query-Parameter senden).
     - Zwei Datumsfelder "Von"/"Bis" für `dateFrom`/`dateTo`.
     - Jede Filter-Änderung setzt die Seite über `resetPage()`
       zurück (Muster: `usePagination.ts`, analog zu
       `onFilterChange()` in `InvoicesView.vue:244`) und lädt neu.
  3. `usePagination()` für die Server-Pagination, identisch zum
     Muster in `InvoicesView.vue`.
  4. Tests: Liste rendert Einträge und Filter-Controls; jeder Filter
     löst einen neuen API-Aufruf mit korrektem Query-Parameter aus und
     setzt die Seite zurück; leere Liste zeigt einen Hinweistext
     (Muster: `InvoiceCleanupView.vue` "Keine ... gefunden.");
     Ladefehler zeigt eine Fehlermeldung mit Retry-Button (Muster:
     `InvoiceCleanupView.vue` Load-Error-State).
  5. Neuer Navigationseintrag in `DefaultLayout.vue`, direkt nach dem
     Eintrag "Rechnungs-Bereinigung" (`:233-238`), vor "Einstellungen":
     ```ts
     {
       name: 'Aktivitätsprotokoll',
       to: { name: 'ActivityLogs' },
       icon: ShieldCheckIcon,
       roles: ['admin']
     }
     ```
     `ShieldCheckIcon` aus `@heroicons/vue/24/outline` importieren
     (siehe `design.md` Entscheidung 8).
  6. Test-Ergänzung in `DefaultLayout.test.ts`: neuer Eintrag
     erscheint nur für die Rolle `admin`, analog zu den bestehenden
     Tests für "Trainer"/"Einstellungen"/"Rechnungs-Bereinigung".
- **Akzeptanzkriterien:**
  - [x] Seite ist nur für Admins erreichbar (`requiresAdmin: true`,
        Router-Guard greift identisch zu `InvoiceCleanup`).
  - [x] Alle fünf Filter funktionieren einzeln und kombiniert, lösen
        einen neuen, korrekt parametrisierten API-Aufruf aus und
        setzen die Pagination zurück.
  - [x] Sidebar zeigt den neuen Eintrag ausschließlich für Admins.
  - [x] `npm run lint`, `npm run test` laufen fehlerfrei.
  - [x] `npm run build` läuft ohne Warnings durch.
