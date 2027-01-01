# Proposal: add-admin-activity-log-page

## Why

Dritter und letzter Change des Admin-Aktivitätsprotokoll-Rollouts (siehe
`openspec/changes/archive/2026-12-31-add-activity-log-infrastructure/rollout-plan.md:48-54`).
Die ersten beiden Changes haben die Infrastruktur und die vollständige
Instrumentierung aller 25 relevanten Fachmodelle sowie Login/Logout/
403-Ereignisse geliefert (`add-activity-log-infrastructure`,
`instrument-core-activity-log`, `instrument-remaining-activity-log`, alle
gemerged auf `main`). Das Protokoll füllt sich seitdem lückenlos
(`backend/config/activitylog.php:49-75` — 25 beobachtete Models), aber es
gibt **keinen Weg, es einzusehen**: keine Route, kein Controller, keine
Admin-Seite. Der eigentliche Zweck der Anforderung — nachträgliche
Erkennbarkeit von missbräuchlichen/illegalen Aktionen durch einen Admin
— ist damit bisher nicht nutzbar.

Dieser Change liefert den fehlenden Lese-Zugriff: einen Admin-only
Backend-Endpunkt mit Filtern und Pagination sowie eine neue Admin-Seite
im Frontend inkl. Sidebar-Navigationseintrag.

## What Changes

**Backend:**
- Neuer `App\Http\Controllers\Api\ActivityLogController` mit zwei
  Admin-only-Endpunkten, geschützt durch die bestehende
  `can:admin`-Middleware (Muster identisch zu
  `backend/routes/api.php:249-254` und `:259-261`):
  - `GET /api/v1/admin/activity-logs` — paginierte Liste, filterbar nach
    Nutzer (`userId`), Aktion (`action`), Erfolg/Fehlschlag (`outcome`),
    Subjekt-Typ (`subjectType`) und Zeitraum (`dateFrom`/`dateTo`).
  - `GET /api/v1/admin/activity-logs/filter-options` — liefert die
    tatsächlich im Protokoll vorkommenden Nutzer und Subjekt-Typen, damit
    die Filter-Dropdowns im Frontend nie leere/irrelevante Optionen
    zeigen (siehe `design.md` Entscheidung 4).
- Neue `App\Http\Resources\ActivityLogResource`.
- **Keine neue Migration, keine Config-Änderung.** Reine Lese-Funktion
  auf der bestehenden `activity_logs`-Tabelle
  (`backend/database/migrations/2026_12_31_100000_create_activity_logs_table.php`).

**Frontend:**
- Neues API-Modul `frontend/src/api/activityLogs.ts`.
- Neue Seite `frontend/src/views/admin/ActivityLogsView.vue`: paginierte
  Tabelle mit den fünf genannten Filtern, Muster analog zu
  `frontend/src/views/invoices/InvoicesView.vue` (Statusfilter,
  `usePagination`) und `frontend/src/views/invoices/InvoiceCleanupView.vue`
  (Admin-only Tabellen-Layout).
- Neue Route `ActivityLogs` in `frontend/src/router/index.ts`
  (`requiresAdmin: true`, identisches Muster zu `SettingsView`/
  `AnnouncementsView`/`InvoiceCleanup`).
- Neuer Sidebar-Navigationseintrag "Aktivitätsprotokoll" in
  `frontend/src/layouts/DefaultLayout.vue` (`roles: ['admin']`),
  analog zum Präzedenzfall
  `openspec/changes/archive/2026-12-31-fix-invoice-cleanup-nav-link`
  (dort wurde genau dieser fehlende Navigationseintrag für die
  Rechnungs-Bereinigungsseite nachgeliefert — dieser Change vermeidet
  denselben Fehler von Anfang an, indem der Navigationseintrag Teil
  dieses Changes ist, nicht eines Folge-Fixes).

**Explizit out of scope für V1** (siehe
`rollout-plan.md:14-23` und Auftrag, Abschnitt "Bindende
User-Entscheidungen", Punkt 5): Volltextsuche, CSV/PDF-Export. Diese
waren in der ursprünglichen Triage als offene Frage markiert und sind
nicht Teil des für diesen Change bindenden Scopes.

## Capabilities

### Modified Capabilities
- `activity-log-infrastructure`: ergänzt um zwei neue Requirements zur
  Admin-Einsicht (Zugriffsschutz, Filter/Pagination) — siehe
  `specs/activity-log-infrastructure/spec.md`. Die bestehenden
  Requirements dieser Capability (Beobachtete Model-Schreibaktionen,
  Login/Logout/Fehlversuch, 403-Protokollierung, Redaktion, Retention)
  bleiben unverändert; dieser Change ist rein additiv (ADDED, keine
  MODIFIED-Zeile an bestehenden Requirements).

### New Capabilities
_Keine._ Die Admin-Einsicht ist fachlich Teil derselben Capability wie
die Protokollierung selbst (kein eigenständiges Feature), siehe
`design.md` für die explizite Begründung gegen eine neue Capability.

## Impact

**Betroffene Dateien (neu):**
- `backend/app/Http/Controllers/Api/ActivityLogController.php`
- `backend/app/Http/Resources/ActivityLogResource.php`
- `backend/tests/Feature/Api/ActivityLogAdminApiTest.php`
- `frontend/src/api/activityLogs.ts` + `activityLogs.test.ts`
- `frontend/src/views/admin/ActivityLogsView.vue` + `.test.ts`

**Betroffene Dateien (geändert):**
- `backend/routes/api.php` (zwei neue Routen in einer neuen
  `can:admin`-Gruppe)
- `frontend/src/router/index.ts` (eine neue Route)
- `frontend/src/layouts/DefaultLayout.vue` (ein neuer
  Navigationseintrag)

**Nicht betroffen:**
- `backend/database/migrations/` — keine neue Migration, siehe oben.
- `backend/config/activitylog.php` — keine Änderung, die Liste der
  beobachteten Models ist bereits vollständig (`instrument-remaining-activity-log`).
- `App\Services\ActivityLogRecorder` / `App\Observers\ActivityLogObserver`
  — reine Lese-Seite, kein Eingriff in den Schreibpfad.

**DB-bezogen:** NEIN — keine Migration, nur Eloquent-Queries auf
bestehendem Schema (CLAUDE.md Abschnitt 4.2 entsprechend unkritisch).

**Breaking Change:** nein (rein additiv).

**Risiko:** niedrig-mittel. Kein neuer Schreibpfad, keine neue
Migration. Das einzige relevante Risiko ist Performance der Listen-Query
auf einer potenziell großen `activity_logs`-Tabelle ohne zusätzliche
Indizes über die drei in der Ursprungs-Migration bereits vorhandenen
(`action`, `outcome`, `created_at`, siehe
`2026_12_31_100000_create_activity_logs_table.php`) hinaus — siehe
`design.md` "Risiken/Trade-offs" für die Einschätzung, warum das für
V1 ausreicht.
