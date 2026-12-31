# Rollout-Plan: Admin-Aktivitätsprotokoll

> Dieses Dokument ist der Gesamt-Zerlegungsplan für die Anforderung aus
> `openspec/triage/20261231-1600-admin-activity-log.md`. Es ist kein
> openspec-Artefakt im engeren Sinn (keine Change-ID, kein `openspec
> validate`-Ziel), sondern eine Orientierungshilfe, die bei jedem
> Folge-Change aktualisiert werden sollte (Checkbox abhaken, Abweichungen
> dokumentieren). Präzedenzfall für mehrteilige Rollouts in diesem Projekt:
> der Rechnungsworkflow-Rollout (`openspec/changes/archive/2026-08-11-add-invoice-bank-details`
> bis `2026-08-14-add-invoice-dunning-dashboard`, vier Changes).

## Bindende User-Entscheidungen (Stand 2026-12-31)

1. "Auch rückwirkend" = ab Einführung lückenlos, filterbar beliebig weit
   zurück ab diesem Zeitpunkt. Keine Rekonstruktion von Alt-Ereignissen.
2. Scope V1: **alle schreibenden Aktionen** (create/update/delete) im
   gesamten System — nicht nur die in der Anfrage genannten Beispiele.
3. **Fehlgeschlagene/abgelehnte Aktionen werden mitprotokolliert**
   (falsches Passwort, 403 wegen fehlender Berechtigung) — explizit zur
   Angreifer-Erkennung.
4. **Retention: zeitlich begrenzt** (~1-2 Jahre), kein unbegrenztes
   Wachstum — braucht einen Cron-gesteuerten Cleanup (`schedule:run`,
   kein Daemon auf Shared Hosting, CLAUDE.md Abschnitt 4.3).

## Warum 3 Changes statt der von der Triage vorgeschlagenen 4

Die Triage (Abschnitt "Empfohlene nächste Aktion") schlug vor:
1. `add-activity-log-infrastructure`
2. `instrument-auth-activity-log` (separat)
3. `instrument-domain-activity-log`
4. `add-admin-activity-log-page`

Nach Analyse des Bestandscodes (siehe `design.md` dieses Changes) wird
Schritt 2 bewusst **in Schritt 1 integriert**: Login/Logout/Fehlversuch
und die 403-Protokollierung sind kein Domänen-Instrumentierungs-Thema
("welche von 23 Controllern brauchen Logging"), sondern der **Beweis,
dass der generische Nicht-Model-Hook-Mechanismus funktioniert** — sie
hängen an Laravels eingebauten Auth-Events (`Illuminate\Auth\Events\Login`
/`Failed`/`Logout`, bereits intern bei jedem `Auth::attempt()`/
`Auth::logout()`-Aufruf gefeuert, siehe `design.md` Entscheidung D2) bzw.
an einem einzigen zentralen Exception-Hook für `AuthorizationException`
(`design.md` Entscheidung D3). Beides sind Teil der Infrastruktur selbst,
nicht einer einzelnen Fachdomäne — sie in einen eigenen Change
auszulagern, hätte nur den Infrastruktur-Change künstlich unvollständig
gemacht (der generische Mechanismus wäre sonst ungetestet, weil er ohne
mindestens einen echten Nicht-Model-Anwendungsfall nicht beweisbar ist).

**Resultierender 3-Changes-Plan:**

| # | Change-ID | Inhalt | Status |
|---|-----------|--------|--------|
| 1 | `add-activity-log-infrastructure` | Generisches `ActivityLog`-Model + Migration, `ActivityLogRecorder`-Service, config-gesteuerter Observer-Mechanismus (Liste der beobachteten Models zunächst **leer**), Login/Logout/Fehlversuch-Listener, zentraler 403-Hook, Retention via `Prunable` + Scheduler-Eintrag. | **dieser Change** |
| 2 | `instrument-domain-activity-log` | Befüllt `config('activitylog.observed_models')` mit den priorisierten Fachmodellen (siehe Abschnitt "Vorschlag Domänen-Reihenfolge" unten) — ein Eintrag pro Model, keine neuen Hook-Mechanismen. Je nach Umfang ggf. in 2 Sub-Changes (z. B. "Kunden/Hunde/Kurse" und "Rechnungen/Zahlungen/Einstellungen") weiter zerlegt — das entscheidet der Architekt beim Zuschnitt dieses Changes, nachdem Change 1 abgenommen ist. | offen |
| 3 | `add-admin-activity-log-page` | Backend: `GET /admin/activity-logs` (Filter: Nutzer, Aktion, Zeitraum, Subjekt-Typ, Erfolg/Fehlschlag; Pagination). Frontend: neue Admin-Seite + Sidebar-Navigationseintrag (analog zum Muster aus `openspec/changes/archive/2026-12-31-fix-invoice-cleanup-nav-link`). | offen |

## Vorschlag Domänen-Reihenfolge für Change 2 (unverbindlich, vom Architekten beim Zuschnitt von Change 2 zu verifizieren)

Basierend auf der Beispiel-Liste des Users und der Models unter
`backend/app/Models/` (siehe Triage, Abschnitt "Scope-Breite"):

1. **Kernbeispiele des Users:** `Customer`, `Dog`, `Course`, `CourseRun`,
   `Booking`, `Invoice`.
2. **Direkt angrenzend, hohes Missbrauchspotenzial:** `Payment`,
   `InvoiceDunning`, `User` (Rollenänderungen!), `Vaccination`.
3. **Übrige Fachmodelle:** `Announcement`, `PricingItem`,
   `CreditPackage`, `CustomerCredit`, `TrainingSession`, `TrainingLog`,
   `DogAttachment`, `DogRegistrationRequest`, `DogDeletionRequest`,
   `Setting`, Anamnesis-Models.

`InvoiceDeletionLog` selbst wird **nicht** zusätzlich beobachtet — dieses
Model ist bereits sein eigenes, zweckgebundenes Audit-Log
(`add-invoice-cleanup-audit-log`); es als "normales" Model zu
beobachten würde ein Audit-Log für ein Audit-Log erzeugen (kein
Erkenntnisgewinn, nur Rauschen).

## Nächste Schritte

1. **Dieser Change** (`add-activity-log-infrastructure`) durchläuft
   `@skeptic` → **User-Gate 1** → Implementierung → Review/Test →
   `@architect` Modus B → **User-Gate 2** → Archivierung → PR.
2. Erst danach: Triage-artiger Zuschnitt von Change 2
   (`instrument-domain-activity-log`) durch `@architect`, inkl. finaler
   Entscheidung, ob er in weitere Sub-Changes zerlegt werden muss (hängt
   vom tatsächlichen Umfang pro Model-Gruppe ab, insbesondere ob jedes
   Model eigene Redaktions-/Test-Besonderheiten braucht).
3. Danach Change 3 (`add-admin-activity-log-page`).
