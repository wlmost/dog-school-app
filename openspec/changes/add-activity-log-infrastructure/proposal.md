## Why

Der User möchte als Admin ein Aktivitätsprotokoll einsehen können, um
nachträglich missbräuchliche/illegale Aktionen erkennen zu können
(Rückfrage-Hintergrund: `openspec/triage/20261231-1600-admin-activity-log.md`).
Die Recherche der Triage hat bestätigt: **Es existiert kein generischer
Audit-/Activity-Log-Mechanismus im Projekt.** `grep -i
"activitylog|audit"` über `backend/composer.json`/`backend/composer.lock`
liefert keinen Treffer; das einzige vorhandene Audit-Artefakt
(`backend/app/Models/InvoiceDeletionLog.php`, archivierter Change
`add-invoice-cleanup-audit-log`) ist bewusst eng auf das Hard-Delete
finalisierter Rechnungen zugeschnitten und nicht wiederverwendbar.

Der User hat die in der Triage offenen Fragen beantwortet (siehe
`rollout-plan.md`, Abschnitt "Bindende User-Entscheidungen") — insbesondere:
**alle** schreibenden Aktionen (nicht nur die in der Anfrage genannten
Beispiele), **inklusive Fehlversuche** (falsches Passwort, 403), mit
**zeitlich begrenzter Aufbewahrung** (~1-2 Jahre). Dieser Scope ist zu
groß für einen einzelnen Change (23 API-Controller, ~25 Models als
potenzielle Protokollierungsquellen, siehe Triage "Scope-Breite") und
wird deshalb in mehrere Changes zerlegt — siehe `rollout-plan.md` für den
Gesamtplan und die Begründung, warum dieser erste Change bereits
Login/Logout/Fehlversuch/403 mit abdeckt (kein separater
"Auth-Instrumentierungs-Change" nötig).

**Dieser Change liefert ausschließlich die generische Infrastruktur**,
die in Change 2 (`instrument-domain-activity-log`, noch nicht angelegt)
ohne weitere Architektur-Änderungen auf beliebig viele Fachmodelle
ausgeweitet werden kann — durch reines Ergänzen von Klassennamen in einer
Konfigurationsliste, nicht durch Schreiben von Hook-Code pro Model/
Controller (siehe `design.md` Entscheidung D1 für die Begründung dieses
Mechanismus).

## What Changes

- **Neue Migration + Model `ActivityLog`** (`backend/app/Models/ActivityLog.php`,
  Tabelle `activity_logs`), MySQL- **und** Postgres-kompatibel
  (CLAUDE.md Abschnitt 4.2) — siehe `design.md` Entscheidung D1 für das
  Schema.
- **Neuer Service `App\Services\ActivityLogRecorder`**: einziger
  Schreibpfad in die `activity_logs`-Tabelle, inkl. Redaktion sensibler
  Felder (z. B. `password`).
- **Neuer generischer Observer-Mechanismus**: `App\Observers\ActivityLogObserver`,
  registriert für jedes in `config('activitylog.observed_models')`
  gelistete Eloquent-Model via einer einzigen Schleife in
  `AppServiceProvider::boot()` (siehe `design.md` Entscheidung D1). Die
  Liste ist in diesem Change **bewusst leer** — das Befüllen mit
  tatsächlichen Fachmodellen ist Gegenstand von Change 2 (siehe
  "Out of Scope" unten und `rollout-plan.md`).
- **Neue Event-Listener für Login/Logout/Fehlversuch**, angehängt an
  Laravels eingebaute Auth-Events (`Illuminate\Auth\Events\Login`/
  `Failed`/`Logout`) — **ohne** Änderung an
  `backend/app/Http/Controllers/Api/AuthController.php`, da
  `Auth::attempt()`/`Auth::logout()` diese Events bereits intern feuern
  (siehe `design.md` Entscheidung D2).
- **Neuer zentraler Hook für Autorisierungsverweigerungen (HTTP 403)**:
  ein einziger `report()`-Callback für `AuthorizationException` in
  `backend/bootstrap/app.php`, der jede der 16 bestehenden
  `$this->authorize(...)`-Aufrufstellen (siehe `design.md` Entscheidung
  D3) sowie die `can:admin`/`can:trainer`-Route-Middleware
  automatisch mit abdeckt — **ohne** Änderung an einem der 16 Controller.
- **Retention via Laravels `Prunable`-Trait** (kein eigener
  Artisan-Command nötig — Laravel liefert `model:prune` bereits mit) +
  ein neuer Scheduler-Eintrag in `backend/routes/console.php`
  (`schedule:run`-kompatibel, kein Daemon, siehe CLAUDE.md Abschnitt
  4.3), Standard-Retention 730 Tage, über `.env` konfigurierbar.
- **Neue PHP-Enums** `App\Enums\ActivityAction`,
  `App\Enums\ActivityOutcome` für typsichere Aktions-/Ergebniswerte
  (DB-Spalten bleiben portable `string`, siehe `design.md`).

## Out of Scope

- **Instrumentierung der eigentlichen Fachmodelle** (Customer, Dog,
  Course, Booking, Invoice, Payment, ...) — Change 2
  (`instrument-domain-activity-log`, siehe `rollout-plan.md`). Dieser
  Change liefert den Mechanismus, nicht die konkrete Abdeckung.
- **Admin-UI/Leseendpunkt** für das Protokoll — Change 3
  (`add-admin-activity-log-page`, inkl. Sidebar-Navigationseintrag).
- **IP-Geolocation, Volltextsuche, Export (CSV/PDF)** — nicht gefordert,
  YAGNI für V1.
- **Protokollierung fehlgeschlagener Model-Validierungen** (422) oder
  nicht-autorisierter, aber authentifizierter Lesezugriffe — die
  User-Entscheidung nennt explizit falsches Passwort und 403; eine
  Ausweitung auf weitere Fehlerklassen ist nicht beauftragt (YAGNI,
  vermeidet unnötiges Rauschen im Protokoll).
- **Rekonstruktion von Ereignissen vor Einführung dieses Changes** — laut
  User-Entscheidung technisch nicht gefordert.

## Capabilities

### New Capabilities
- `activity-log-infrastructure`: Generischer Mechanismus zur
  Protokollierung schreibender Aktionen (erfolgreich und fehlgeschlagen)
  inkl. Login/Logout/Autorisierungsverweigerung, mit Redaktion
  sensibler Felder und zeitlich begrenzter Aufbewahrung.

### Modified Capabilities
_Keine._ Dieser Change ist rein additiv und ändert kein bestehendes
Verhalten (kein Controller-Code wird geändert, nur ein neuer
Exception-Report-Hook und neue, automatisch entdeckte Listener ergänzt).

## Impact

- **Scope:** Ausschließlich Backend (PHP/Laravel). Kein Frontend-Anteil
  in diesem Change (die Admin-Seite folgt in Change 3).
- **DB-bezogen (kritisch):** JA — neue Migration `activity_logs`. MUSS
  MySQL- **und** Postgres-kompatibel sein (CLAUDE.md Abschnitt 4.2/7,
  siehe `design.md` Abschnitt "DB-Portabilität").
- **Queue-/Scheduler-bezogen:** JA — neuer Scheduler-Eintrag für
  `model:prune`. Läuft über `schedule:run` per Hoster-Cron, **kein**
  Daemon, **keine** Annahme eines dauerhaften Queue-Workers (CLAUDE.md
  Abschnitt 4.3). Die Protokollierung selbst läuft bewusst **synchron**
  im Request-Zyklus, nicht über die Queue — siehe `design.md`
  Entscheidung D4 für die Begründung.
- **Breaking Change:** nein (rein additiv; keine bestehende
  API-Antwortform, Route oder Policy wird verändert).
- **Sicherheits-/Compliance-Charakter:** Dieser Change selbst führt
  keine neuen Zugriffspfade auf personenbezogene Daten ein, legt aber
  die Grundlage für ein System, das IP-Adressen und E-Mail-Adressen
  (bei Login-Versuchen) persistiert — datenschutzrechtlich relevant,
  siehe `design.md` Abschnitt "Risiken / Trade-offs". Retention (730
  Tage Standard) ist bewusst begrenzt, siehe `rollout-plan.md`.
