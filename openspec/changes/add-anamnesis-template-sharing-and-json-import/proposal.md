## Why

Trainer müssen Anamnesevorlagen aktuell ausschließlich manuell über
`AnamnesisTemplateFormModal.vue` anlegen; ein Import aus einer
vorbereiteten JSON-Datei (z. B. von einer anderen Hundeschule übernommen)
ist nicht möglich. Außerdem kann ein Trainer eine eigene Vorlage bisher
nicht gezielt mit einzelnen Kollegen teilen — sie bleibt entweder rein
privat oder (nur als Admin-Vorlage) global sichtbar. Bei der
Code-Verifikation für diesen Change wurden zusätzlich zwei
Berechtigungs-Bugs im Bestand gefunden, die ohne Korrektur jede neue
Sharing-Logik unterlaufen würden (siehe `design.md`, Abschnitt
"Pre-existing Policy-Bugs"):

- `AnamnesisTemplatePolicy::viewAny()`/`view()`
  (`backend/app/Policies/AnamnesisTemplatePolicy.php:15-26`) schließen
  `admin` explizit aus (`$user->role !== 'admin'`) — ein Admin kann heute
  weder die Vorlagenliste noch eine einzelne Vorlage über die API laden,
  obwohl die Admin-Rolle laut Anforderung Vorlagen anlegen und verwalten
  soll. Es existiert **kein** `Gate::before()`-Admin-Bypass
  (`backend/app/Providers/AppServiceProvider.php:53-64` definiert nur
  benannte Gates `admin`/`trainer`/`customer`, keinen globalen Bypass) —
  der Ausschluss wirkt also tatsächlich.
- `AnamnesisTemplatePolicy::view()` prüft **keinerlei Eigentümerschaft**:
  Jeder authentifizierte Trainer oder Customer kann aktuell **jede**
  fremde private Vorlage per `GET /api/v1/anamnesis-templates/{id}`
  abrufen, unabhängig von `trainer_id`. Eine neue, gezielte
  Freigabe-Funktion wäre ohne Behebung dieses Bugs wirkungslos, weil
  private Vorlagen schon heute für alle Trainer per direktem ID-Zugriff
  einsehbar sind.

## What Changes

- **JSON-Upload für Anamnesevorlagen** (neuer Endpunkt
  `POST /api/v1/anamnesis-templates/import`, Multipart-Upload mit
  `file`-Feld). Die Datei wird ausschließlich im Request-Body geparst,
  validiert und direkt in die bestehenden Eloquent-Modelle übernommen —
  **kein** `Storage::put()`/persistenter Datei-Upload (Shared-Hosting-
  Restriktion, siehe `CLAUDE.md` Abschnitt 3/4.3). Admins und Trainer
  dürfen hochladen; Admin-Uploads erhalten automatisch `trainer_id = null`
  und `is_default = true`, Trainer-Uploads `trainer_id = <eigene ID>` und
  `is_default = false`.
- **Rollenbasierte Herkunft von `trainer_id`/`is_default` statt
  Client-Payload** (betrifft auch den bestehenden
  `POST /api/v1/anamnesis-templates`-Endpunkt): Aktuell kann ein Trainer
  über `StoreAnamnesisTemplateRequest` theoretisch `isDefault: true`
  mitsenden und seine eigene Vorlage damit global sichtbar machen; ebenso
  kann `UpdateAnamnesisTemplateRequest` nachträglich `isDefault` ändern.
  Beides wird geschlossen: `isDefault` wird aus beiden Request-Schemas
  entfernt und ausschließlich serverseitig aus der Rolle des
  authentifizierten Nutzers abgeleitet (siehe `design.md`, Entscheidung
  "Serverseitige Herkunft von `is_default`").
- **Policy-Fixes** (sicherheitsrelevant, siehe `design.md`):
  - `viewAny()`: Admin darf wieder zugreifen (Listen-Sichtbarkeit bleibt
    weiterhin zeilenbasiert im Controller gefiltert).
  - `view()`: Eigentümerschaft/Sichtbarkeit wird jetzt korrekt geprüft —
    Admin immer, Standard-Vorlagen immer, eigene Vorlage des Trainers,
    oder an den Trainer gezielt freigegebene Vorlage. Andere Trainer und
    Customers verlieren den bisherigen (fehlerhaften) Vollzugriff auf
    fremde private Vorlagen.
  - `create()`: erlaubt jetzt zusätzlich `admin`.
  - `update()`/`delete()`: erlauben jetzt zusätzlich Admin für die von
    ihm selbst angelegten Standard-Vorlagen (`trainer_id === null`); für
    Trainer unverändert nur die eigene Vorlage. Freigabe-Empfänger dürfen
    weiterhin **nicht** bearbeiten/löschen.
- **Gezielte Freigabe von Trainer-Vorlagen** (neue Pivot-Tabelle
  `anamnesis_template_shares`, neuer Endpunkt
  `PUT /api/v1/anamnesis-templates/{id}/shares` mit Body
  `{ trainerIds: number[] }`, ersetzt den kompletten Freigabe-Satz). Gilt
  für **alle** Trainer-Vorlagen (manuell erstellt oder importiert), nicht
  nur hochgeladene. Standard-Vorlagen (`is_default = true`) können nicht
  freigegeben werden (bereits global sichtbar) — der Endpunkt lehnt das
  mit HTTP 422 ab.
- **Frontend:** Upload-Steuerelement in der Vorlagen-Verwaltung
  (`AnamnesisView.vue`-Bereich um `AnamnesisTemplateFormModal.vue`), neue
  Freigabe-Verwaltungs-UI mit Trainer-Mehrfachauswahl (wiederverwendet
  `GET /api/v1/trainers/options`, bereits vorhanden), API-Client-
  Erweiterung in `frontend/src/api/anamnesis.ts`.

**BREAKING (klein, internes API-Contract):** `isDefault` wird aus den
Request-Bodies von `POST`/`PUT /api/v1/anamnesis-templates` ignoriert
(Laravel validiert nur deklarierte Felder, ein weiterhin gesendetes Feld
führt zu keinem Fehler, hat aber keine Wirkung mehr). Das bestehende
Frontend (`AnamnesisTemplateFormModal.vue:393`) sendet bereits hart
codiert `isDefault: false` — Verhalten bleibt für den bestehenden
Trainer-Flow unverändert, lediglich die (bisher ohnehin nicht genutzte)
Möglichkeit, es clientseitig zu manipulieren, entfällt.

## Capabilities

### New Capabilities
- `anamnesis-template-json-import`: JSON-Datei-Upload als alternativer
  Erstellungsweg für Anamnesevorlagen, inkl. Validierung, Shared-Hosting-
  konformer In-Memory-Verarbeitung und rollenbasierter
  `trainer_id`/`is_default`-Zuordnung.
- `anamnesis-template-sharing`: Gezielte Freigabe einer Trainer-Vorlage an
  ausgewählte andere Trainer (Pivot-Tabelle, Sync-Endpunkt,
  Sichtbarkeitserweiterung in Listen-/Detailansicht).

### Modified Capabilities
- `anamnesis-template-management`: Autorisierungsverhalten für
  `viewAny`/`view`/`create`/`update`/`delete` ändert sich (Admin-Zugriff
  korrigiert, Eigentümerschaftsprüfung bei `view()` neu eingeführt,
  `is_default` wird unveränderlich und serverseitig statt client-
  gesteuert).

## Impact

- **Scope:** Backend (PHP/Laravel) + Frontend (Vue/TypeScript). Neue
  Migration erforderlich (siehe `design.md`, als DB-kritisch markiert).
- **Betroffene Backend-Dateien (neu/geändert):**
  `backend/database/migrations/<ts>_create_anamnesis_template_shares_table.php`
  (neu), `backend/app/Models/AnamnesisTemplate.php`,
  `backend/app/Policies/AnamnesisTemplatePolicy.php`,
  `backend/app/Http/Controllers/AnamnesisTemplateController.php`,
  `backend/app/Http/Requests/StoreAnamnesisTemplateRequest.php`,
  `backend/app/Http/Requests/UpdateAnamnesisTemplateRequest.php`,
  `backend/app/Http/Requests/ImportAnamnesisTemplateRequest.php` (neu),
  `backend/app/Http/Requests/SyncAnamnesisTemplateSharesRequest.php` (neu),
  `backend/app/Http/Resources/AnamnesisTemplateResource.php`,
  `backend/app/Support/AnamnesisTemplatePayload.php` (neu),
  `backend/app/Services/AnamnesisTemplateImportParser.php` (neu),
  `backend/app/Exceptions/AnamnesisTemplateImportException.php` (neu),
  `backend/routes/api.php`.
- **Betroffene Frontend-Dateien (neu/geändert):**
  `frontend/src/api/anamnesis.ts`,
  `frontend/src/components/anamnesis/AnamnesisTemplateImportButton.vue`
  (neu), `frontend/src/components/anamnesis/AnamnesisTemplateSharingModal.vue`
  (neu), `frontend/src/views/anamnesis/AnamnesisView.vue`,
  `frontend/src/components/anamnesis/AnamnesisTemplateFormModal.vue`
  (Aufräumen des toten `isDefault`-Felds).
- **Sicherheitsrelevant:** JA — Policy-Änderungen an
  `AnamnesisTemplatePolicy` sowie Entfernen der Client-Kontrolle über
  `is_default`. Reviewer MUSS diesen Diff mit besonderer Sorgfalt prüfen
  (siehe `design.md`, Abschnitt "Pre-existing Policy-Bugs").
