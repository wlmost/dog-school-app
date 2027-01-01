## Kontext

Bestandscode-Referenzen (verifiziert auf `main`, Stand 2027-01-01, nach
Merge von PR #110 / `instrument-remaining-activity-log`):

### Datenmodell (unverändert, nur gelesen)
- `backend/database/migrations/2026_12_31_100000_create_activity_logs_table.php` —
  Schema: `id`, `user_id` (nullable, `nullOnDelete()`), `actor_label`,
  `action`, `outcome`, `subject_type`/`subject_id` (`nullableMorphs`),
  `changes` (json, nullable), `ip_address`, `user_agent`, `route`,
  Timestamps. Indizes auf `action`, `outcome`, `created_at`.
- `backend/app/Models/ActivityLog.php:48-80` — `$fillable`, `casts()`
  (`changes` → `array`, `action` → `ActivityAction`, `outcome` →
  `ActivityOutcome`), Relationen `user(): BelongsTo` (`:82-88`),
  `subject(): MorphTo` (`:92-95`).
- `backend/app/Enums/ActivityAction.php` — 8 Werte: `created`,
  `updated`, `deleted`, `restored`, `force_deleted`, `login`, `logout`,
  `authorization_denied`.
- `backend/app/Enums/ActivityOutcome.php` — 2 Werte: `success`,
  `failure`.
- `backend/config/activitylog.php:49-75` — 25 beobachtete Fachmodelle
  (vollständig seit `instrument-remaining-activity-log`).

### Redaktion passiert bereits beim Schreiben
- `backend/app/Services/ActivityLogRecorder.php:57` —
  `'changes' => $this->redact($changes)` in `recordModelChange()`.
  `redact()` (`:103-112`) ersetzt jeden in
  `config('activitylog.redacted_attributes')` gelisteten Schlüssel
  (`password`, `remember_token`, `bank_iban`, `bank_bic`, siehe
  `backend/config/activitylog.php:86`) durch `'[REDACTED]'`, **bevor**
  der Eintrag persistiert wird.
- **Konsequenz (wichtig für diesen Change):** Die `changes`-Spalte in
  der DB enthält bereits redaktierte Werte. Der neue Lese-Endpunkt
  liefert `changes` unverändert aus der DB aus — eine zweite Redaktion
  im `ActivityLogResource` wäre redundant und potenziell sogar
  irreführend (sie könnte den Eindruck erwecken, die Resource sei die
  Stelle, die Datenschutz durchsetzt; das ist aber ausschließlich der
  Recorder beim Schreiben, siehe Entscheidung 2).
- `backend/app/Services/ActivityLogRecorder.php:55` —
  `'subject_type' => $model->getMorphClass()`. Es ist **kein**
  `Relation::morphMap()` konfiguriert (`grep -rn "morphMap"
  backend/app/Providers/` liefert keinen Treffer) — `subject_type`
  enthält also den vollen FQCN, z. B. `App\Models\Customer`, nicht
  einen kurzen Alias.

### Autorisierung — bestehendes Admin-Gate-Muster (wiederverwendet, nicht geändert)
- `backend/app/Providers/AppServiceProvider.php:55-57` —
  `Gate::define('admin', fn ($user) => $user->isAdmin())`.
- `backend/routes/api.php:249-254` (Announcements), `:259-262`
  (Invoice Cleanup) — beide nutzen exakt
  `Route::middleware('can:admin')->group(function () { ... })` mit
  flachen `/admin/...`-Pfaden (kein `Route::prefix('admin')`). Dieses
  Muster wird für die neuen Routen 1:1 übernommen (Entscheidung 1).
- `backend/app/Models/User.php:92-95` — `isAdmin(): bool`.
- `backend/app/Models/User.php:124` — `getFullNameAttribute()`
  (liefert `$this->full_name`, bereits von `TrainerOptionResource`
  genutzt).

### Pagination/Filter-Konventionen (bestehendes Muster, wiederverwendet)
- `backend/app/Http/Controllers/Api/DogRegistrationRequestController.php:62-66` —
  `->orderBy('created_at', 'desc')->paginate($request->input('perPage', 15))`,
  ausgeliefert über eine `JsonResource::collection()`. Identisches Muster
  in `DogController.php:94`, `CustomerCreditController.php:60`,
  `TrainingSessionController.php:68`, `InvoiceController.php:136,383`.
- `backend/app/Http/Controllers/Api/TrainingSessionController.php:29-53` —
  Filter-Parameter werden per `$request->has('x')`/`$request->input('x')`
  einzeln auf die Query angewendet, camelCase-Query-Parameter
  (`courseId`, `trainerId`, `startDate`, `endDate`, `status`).
- `frontend/src/composables/usePagination.ts` — erwartet eine
  `PaginationMeta` mit `current_page`, `last_page`, `total`, `per_page`
  (snake_case — das ist Laravels Standard-`LengthAwarePaginator`-Meta,
  **kein** camelCase-Transform). `frontend/src/views/invoices/InvoicesView.vue:204,215-220`
  zeigt das vollständige Zusammenspiel: `usePagination()` plus ein
  einzelner `<select v-model="filterStatus">`-Filter mit hart codierten
  Status-Optionen (`:6-13`).

### Frontend — bestehendes Admin-only-Seiten- und Navigationsmuster
- `frontend/src/router/index.ts:134-136` (`InvoiceCleanup`), weitere
  `requiresAdmin: true`-Routen für `SettingsView`/`AnnouncementsView`
  — Router-Guard bei `:200` (`if (to.meta.requiresAdmin &&
  !authStore.isAdmin) { ... }`).
- `frontend/src/layouts/DefaultLayout.vue:233-238` — Navigationseintrag
  "Rechnungs-Bereinigung" (`roles: ['admin']`, Icon `TrashIcon`),
  eingefügt durch den archivierten Change
  `2026-12-31-fix-invoice-cleanup-nav-link`, der genau diesen
  Navigationseintrag nachliefern musste, weil er im ursprünglichen
  Rechnungs-Cleanup-Change vergessen wurde (siehe dessen
  `proposal.md`). **Lehre für diesen Change:** der Navigationseintrag
  ist Teil von T03, nicht optional/nachgelagert.
- `frontend/src/views/invoices/InvoiceCleanupView.vue:1-80` — Tabellen-
  Layout-Muster für eine neue Admin-only-Seite (Ladezustand, Fehler-
  zustand, Tailwind-Tabellenklassen identisch zu `InvoicesView.vue`).
- `frontend/node_modules/@heroicons/vue/24/outline/ShieldCheckIcon.js` —
  vorhanden, noch nicht in `DefaultLayout.vue` importiert (verifiziert
  per `ls`), passend für ein Sicherheits-/Audit-Thema (Entscheidung 8).

## Goals / Non-Goals

**Goals:**
- Admin kann alle Protokolleinträge einsehen, paginiert.
- Filterbar nach Nutzer, Aktion, Zeitraum, Subjekt-Typ,
  Erfolg/Fehlschlag (exakt die fünf im Rollout-Plan und vom User
  bestätigten Dimensionen).
- Erreichbar über einen Sidebar-Navigationseintrag, nicht nur per
  direkter URL.

**Non-Goals (für V1, siehe Auftrag Punkt "Bindende User-Entscheidungen", 5.):**
- Volltextsuche über `changes`/`actor_label`/`route`.
- CSV-/PDF-Export.
- Löschen/Bearbeiten einzelner Protokolleinträge über die UI (das
  Protokoll ist laut `design.md` des Infrastruktur-Changes bewusst nur
  über `model:prune`/Retention veränderbar, nicht manuell).
- Eine generische "alle Nutzer"-Verwaltungs-API — siehe Entscheidung 4.

## Entscheidungen

### Entscheidung 1: Routen-Registrierung nach dem Announcements-/Invoice-Cleanup-Muster

Neue `Route::middleware('can:admin')->group(...)`-Gruppe in
`backend/routes/api.php`, direkt nach der Invoice-Cleanup-Gruppe
(`:262`), mit zwei flachen `/admin/activity-logs`-Pfaden:

```php
Route::middleware('can:admin')->group(function () {
    Route::get('/admin/activity-logs', [ActivityLogController::class, 'index']);
    Route::get('/admin/activity-logs/filter-options', [ActivityLogController::class, 'filterOptions']);
});
```

Kein `apiResource` (reine Lesefunktion, kein Store/Update/Destroy).
Keine Kollisionsgefahr zwischen `filter-options` und einem
Wildcard-Pfad, da hier — anders als beim `/trainers/options`-Fall
(`routes/api.php:222-227`) — kein `{activityLog}`-Parameter-Pfad
existiert, der `filter-options` fälschlich matchen könnte.

### Entscheidung 2: Keine erneute Redaktion im Resource/Controller

`ActivityLogResource` liefert `changes` unverändert aus dem Model-Cast
(`array`) aus. Die Redaktion ist bereits beim Schreiben erfolgt
(`ActivityLogRecorder.php:57`, siehe Kontext) — ein zweiter
Redaktionsschritt beim Lesen hätte keinen Effekt (die Werte sind
bereits `'[REDACTED]'`) und würde nur Komplexität ohne Nutzen
hinzufügen.

### Entscheidung 3: Filter-Parameter (camelCase, einzeln optional)

| Query-Parameter | Spalte/Bedingung | Typ |
|---|---|---|
| `userId` | `user_id = ?` | int |
| `action` | `action = ?` (ein Wert aus `ActivityAction`) | string |
| `outcome` | `outcome = ?` (`success`/`failure`) | string |
| `subjectType` | `subject_type = ?` (voller FQCN) | string |
| `dateFrom` | `created_at >= ?` (Tagesanfang) | string (`Y-m-d`) |
| `dateTo` | `created_at <= ?` (Tagesende) | string (`Y-m-d`) |
| `page`, `perPage` | Standard-Pagination | int |

Jeder Filter ist über `$request->has(...)` einzeln optional, exakt nach
dem Muster aus `TrainingSessionController.php:33-53`. Sortierung immer
`created_at` absteigend (neueste zuerst) — kein Sortier-Parameter in
V1, da nicht angefordert.

### Entscheidung 4: `filter-options`-Endpunkt statt generischer Nutzerliste

Es existiert keine generische "alle Nutzer"-API in diesem Projekt
(`/trainers/options` liefert nur Trainer, siehe
`TrainerController.php:50-59`; eine kundenumfassende Liste gibt es
nicht). Statt eine neue, breite Nutzerverwaltungs-API dafür zu bauen
(YAGNI, nicht Teil des Auftrags), liefert `filterOptions()`:

```json
{
  "users": [{ "id": 3, "fullName": "Max Mustermann", "email": "max@example.com" }],
  "subjectTypes": [{ "value": "App\\Models\\Customer", "label": "Customer" }]
}
```

— jeweils nur **tatsächlich im Protokoll vorkommende** Werte
(`ActivityLog::query()->whereNotNull('user_id')->distinct()->pluck('user_id')`
bzw. `->whereNotNull('subject_type')->distinct()->pluck('subject_type')`,
dann aufgelöst). Vorteil: Das Dropdown zeigt nie Optionen, für die es
ohnehin keine Treffer gibt, und muss nicht mit der 25-Einträge-Liste aus
`config('activitylog.observed_models')` synchron gehalten werden, wenn
diese sich künftig ändert.

`action`- und `outcome`-Optionen werden **nicht** über diesen Endpunkt
geliefert — es sind zwei feste, kleine, seit `add-activity-log-infrastructure`
stabile Enums (8 bzw. 2 Werte). Das Frontend codiert sie hart mit
deutschen Labels, exakt nach dem bestehenden Muster des
Status-Filters in `InvoicesView.vue:6-13` (der die Rechnungsstatus
ebenfalls hart codiert, nicht aus einem Backend-Endpunkt bezieht).

### Entscheidung 5: `subjectType` bleibt der rohe FQCN, `subjectLabel` für die Anzeige

`ActivityLogResource` liefert sowohl `subjectType` (roher Wert wie in
der DB, z. B. `App\Models\Customer` — nötig, damit ein Klick auf einen
Filter-Options-Eintrag exakt den gespeicherten Wert zurück an den
Index-Endpunkt schicken kann) als auch `subjectLabel`
(`class_basename($this->subject_type)`, z. B. `Customer`) für die
menschenlesbare Anzeige in der Tabelle. Kein neues `morphMap` — das
würde historische, bereits gespeicherte Einträge inkonsistent zu neuen
machen und ist außerhalb des Auftrags dieses Changes.

### Entscheidung 6: Kein neuer Eintrag in `specs/` als eigene Capability

Die Admin-Einsicht ist die Lese-Seite derselben Capability, die die
Schreibseite bereits beschreibt (`activity-log-infrastructure`). Eine
neue Capability (z. B. `admin-activity-log-page`) würde den fachlichen
Zusammenhang künstlich aufspalten — beide Seiten beschreiben dasselbe
Feature ("wer hat wann was gemacht, nachvollziehbar für Admins"). Diese
Sicht wird damit bestätigt: Requirements werden als ADDED in die
bestehende Capability-Datei eingefügt, nicht in eine neue.

### Entscheidung 7: Pagination identisch zum Standard-Muster

`->orderBy('created_at', 'desc')->paginate($request->input('perPage', 15))`,
ausgeliefert über `ActivityLogResource::collection(...)`. Kompatibel
mit dem bestehenden Frontend-Composable `usePagination.ts` ohne
Anpassung (`current_page`/`last_page`/`total`/`per_page` kommen direkt
aus Laravels `LengthAwarePaginator`-`meta`-Block, den
`JsonResource::collection()` automatisch mitliefert).

### Entscheidung 8: Sidebar-Icon `ShieldCheckIcon`

Neuer Navigationseintrag "Aktivitätsprotokoll" mit `ShieldCheckIcon`
(Sicherheits-/Audit-Konnotation, passend zum eigentlichen Zweck
"Angreifer-Erkennung" aus der Triage). Eingefügt direkt nach dem
bestehenden Eintrag "Rechnungs-Bereinigung"
(`DefaultLayout.vue:233-238`), vor "Einstellungen" — beides sind
Admin-only-Verwaltungsfunktionen, die sinnvoll gruppiert bleiben.

## DB-Portabilität (CLAUDE.md Abschnitt 4.2/7)

**Unkritisch.** Keine neue Migration. Alle Queries sind reines
Eloquent (`where`, `whereNotNull`, `distinct`, `orderBy`, `paginate`) —
kein `DB::raw()`, kein `whereRaw()`, keine plattformspezifischen
Operatoren. Läuft identisch auf MySQL (Demo/Produktion) und Postgres
(lokal).

## Risiken / Trade-offs

- **Performance bei großer `activity_logs`-Tabelle:** Die Filter nutzen
  teilweise die bestehenden Indizes auf `action`, `outcome`,
  `created_at` (explizit per `$table->index(...)` in der Migration,
  siehe Kontext). `subject_type`/`subject_id` sind über
  `nullableMorphs()` automatisch als zusammengesetzter Index angelegt
  (Laravel-Standardverhalten von `morphs()`/`nullableMorphs()`).
  **`user_id` hat dagegen keinen expliziten Index** — die Migration
  setzt nur `foreignId('user_id')->constrained(...)`, ohne
  zusätzliches `->index()` oder `$table->index('user_id')`. Auf MySQL
  legt InnoDB für eine Fremdschlüssel-Spalte automatisch einen Index
  an; auf PostgreSQL (lokale Entwicklungsumgebung) geschieht das
  **nicht** automatisch. Der `userId`-Filter dieses Changes führt auf
  Postgres also einen ungeindexten `WHERE user_id = ?`-Scan aus. Für
  V1 als hinnehmbar eingestuft (kein gemessenes Problem, Tabelle durch
  Retention begrenzt) — aber explizit als Risiko benannt, nicht
  stillschweigend als "bereits indiziert" angenommen. Ein Folge-Change
  mit `$table->index('user_id')` wäre die naheliegende Lösung, falls
  sich das als tatsächlicher Engpass herausstellt.
- **`filter-options` wird bei jedem Seitenaufruf neu berechnet:** kein
  Caching in V1 (YAGNI ohne gemessenes Problem). Die Query ist ein
  `DISTINCT` über zwei indizierte Spalten einer Tabelle, die durch die
  Retention-Policy (`retention_days`, Standard 730 Tage) ohnehin
  begrenzt wächst.
- **`dateFrom`/`dateTo` ohne Zeitzone-Parameter:** Verwendet die
  Server-Zeitzone (Laravel-Standard, wie im restlichen Projekt). Kein
  neues Problem, das dieser Change einführt.
