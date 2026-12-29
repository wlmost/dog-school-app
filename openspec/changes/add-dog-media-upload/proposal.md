## Why

Die Team-Übersichtsseite eines Mensch-Hund-Teams (`frontend/src/views/dogs/DogOverviewView.vue`,
Route `/app/dogs/:id`, Backend-Endpunkt `GET /api/v1/dogs/{dog}/overview`,
gebaut in `add-dog-customer-overview-page`, archiviert als
`openspec/changes/archive/2026-12-28-add-dog-customer-overview-page/`,
gemerged via PR #103) enthält aktuell nur einen Platzhalter-Abschnitt
"Medien" (`DogOverviewView.vue:200-206`): "Bilder, Videos und Dokumente
zu diesem Hund folgen in einem späteren Release." — ohne Upload-,
Anzeige- oder Lösch-Funktionalität. Das war eine bewusste Scope-Trennung
der User-Entscheidung vom 2026-12-28 (siehe
`openspec/triage/20261228-1839-mensch-hund-team-uebersicht.md`): Zwei
getrennte Changes, dieser hier liefert die tatsächliche Medien-Funktion
nach.

Für hundebezogene Dauermedien (unabhängig von einer einzelnen
Trainingseinheit) existiert im Bestand **keine** passende Struktur. Es
gibt zwar bereits `backend/app/Models/TrainingAttachment.php`
(`backend/database/migrations/2025_12_22_185053_create_training_attachments_table.php:14-25`),
aber das ist über `training_log_id` **ausschließlich** an eine einzelne
`TrainingLog`-Instanz gebunden (nicht nullable Foreign Key mit
`onDelete('cascade')`) — fachlich und technisch nicht geeignet für
Medien, die am Hund selbst und unabhängig von einzelnen Trainingseinheiten
dauerhaft bestehen bleiben sollen.

## What Changes

- **Neues, von `TrainingAttachment` getrenntes Attachment-Datenmodell**
  für hundebezogene Medien: Model `App\Models\DogAttachment`, Migration
  `dog_attachments` (Foreign Key `dog_id`, `onDelete('cascade')`,
  analog zum bestehenden Muster in
  `create_training_attachments_table.php`). Siehe `design.md`,
  Entscheidung 1, für die explizite Abwägung getrennt vs. polymorph.
- **Neue Upload-/Lösch-/Download-Endpunkte**, geschützt durch dasselbe
  `can:trainer`-Gate wie der bestehende Übersichts-Endpunkt
  (`backend/routes/api.php:123`): `POST /api/v1/dogs/{dog}/attachments`,
  `DELETE /api/v1/dog-attachments/{dogAttachment}`,
  `GET /api/v1/dog-attachments/{dogAttachment}/download`. **Zugriff:
  alle Trainer und Admin** (keine Uploader-Eigentümerschaft), **Sichtbarkeit
  ebenfalls nur für Trainer und Admin** — beides explizite
  User-Entscheidung, zuletzt am 2026-12-29 gegen den Code abgeglichen
  und bestätigt: Das für die neuen Routen genutzte `can:trainer`-Gate
  (`backend/app/Providers/AppServiceProvider.php:58-60`,
  `$user->isTrainer() || $user->isAdmin()`) deckt "Trainer und Admin"
  bereits vollständig ab — Admin ist darüber automatisch mit eingeschlossen,
  keine separate Zusatz- oder Ausschlussregel nötig. Bewusst abweichend
  von `TrainingAttachmentPolicy::delete()`
  (`backend/app/Policies/TrainingAttachmentPolicy.php:60-75`), die dort
  Trainer auf selbst erstellte Anhänge beschränkt.
- **Erweiterung von `GET /api/v1/dogs/{dog}/overview`** um die
  zusätzlich geladene Relation `attachments` (analog zum bestehenden
  Eager-Loading-Muster für `trainingLogs`/`bookings` in
  `DogController::overview()`), damit die Übersichtsseite die
  vorhandenen Medien ohne separaten Index-Request anzeigen kann (YAGNI
  — siehe `design.md`, Entscheidung 2).
- **Datei-Limits und erlaubte Typen** (final vom User am 2026-12-29
  bestätigt, siehe `design.md`): Bilder (jpg, jpeg, png, gif, webp)
  ≤5 MB, Videos (mp4, mov, avi) **≤512 MB ("best effort", explizite
  User-Entscheidung)**, Dokumente (pdf, doc, docx) ≤10 MB. Bild- und
  Dokument-Limit entsprechen dem ursprünglichen Triage-Vorschlag; das
  Video-Limit wurde vom User ausdrücklich auf 512 MB angehoben (deutlich
  über dem bisherigen 50-MB-Vorschlag), bewusst ohne Chunked-Upload und
  ohne Erfolgsgarantie je Hoster — siehe `design.md` Abschnitt
  "Shared-Hosting-Strategie" für die dazugehörige, vom User akzeptierte
  Risikobeschreibung. Mimetypen konsistent mit den bereits produktiv
  genutzten Listen in `StoreTrainingAttachmentRequest.php:30-34` und
  `DogController::uploadImage()` (`DogController.php:167`).
- **Storage:** `public`-Disk, Pfadschema
  `dog-attachments/{dog_id}/{uuid}.{ext}` — analog zum bestehenden
  `training-attachments/{training_log_id}/...`-Schema
  (`TrainingAttachmentController.php:90`), kein serverseitiges
  Transcoding (Shared-Hosting-Beschränkung, kein `exec`/`shell_exec`,
  CLAUDE.md Abschnitt 4.3), rohe Dateispeicherung.
- **Ersetzung des Medien-Platzhalters** in `DogOverviewView.vue`
  (Zeilen 200-206) durch tatsächliche Upload-UI (Datei-Auswahl-Button)
  und eine Galerie-/Listen-Anzeige. Die bestehende, bereits
  wiederverwendbare Komponente `frontend/src/components/AttachmentList.vue`
  (aktuell hart an das `TrainingAttachment`-Interface gebunden) wird
  dafür strukturell verallgemeinert statt dupliziert (siehe `design.md`,
  Entscheidung 3).

## Out of Scope

- **Serverseitiges Video-Transcoding/Thumbnail-Generierung:** Nicht
  möglich auf Shared Hosting (kein `exec`/`shell_exec`, kein
  Node/Worker zur Laufzeit, CLAUDE.md Abschnitt 3/4.3). Videos werden
  unverändert gespeichert und im Browser über das native `<video>`-Tag
  mit `preload="metadata"` dargestellt (bereits etabliertes Muster in
  `AttachmentList.vue:77-82`).
- **Rollen-Differenzierung beim Upload/Löschen** (z. B. Admin-only): per
  User-Entscheidung vom 2026-12-28, am 2026-12-29 erneut bestätigt,
  ausdrücklich nicht gewünscht — alle Trainer und Admin dürfen beides,
  ohne weitere Differenzierung.
- **Chunked Upload / Resumable Upload für große Videodateien:** Der
  User hat sich am 2026-12-29 bei der Entscheidung über das
  Video-Größenlimit explizit gegen Chunked Upload entschieden
  ("512 MB best effort" statt Chunking oder eines niedrigeren
  Kompromisswerts). Große Video-Uploads laufen als ein einzelner
  HTTP-Request, siehe `design.md` Abschnitt "Shared-Hosting-Strategie"
  für die damit verbundenen, bewusst akzeptierten Risiken.
- **Generalisierung/Polymorphisierung von `TrainingAttachment`:**
  bewusst nicht umgesetzt, siehe `design.md` Entscheidung 1. Bleibt ein
  separates, unverändertes Datenmodell.
- **Kunden-/Portalzugriff auf Medien:** Die gesamte Übersichtsseite ist
  bereits auf Trainer/Personal beschränkt (`can:trainer`-Gate,
  `add-dog-customer-overview-page`); dieser Change ändert daran nichts
  und führt auch keinen separaten Kundenzugriff auf Dog-Medien ein.
- **Lokale MySQL-Testumgebung (`docker-compose.mysql.yml`):** fehlt im
  Repo (bereits dokumentiert in
  `openspec/triage/20261215-1000-missing-local-mysql-compose.md`), ist
  aber kein Blocker — die CI-Matrix (`.github/workflows/ci.yml:19-45`,
  via dem bereits abgeschlossenen Change `add-db-matrix-ci`) prüft
  Migrationen bereits automatisch gegen MySQL **und** Postgres. Dieser
  Change behebt die lokale Komfort-Lücke nicht (separates, bereits
  erfasstes Thema).

## Capabilities

### New Capabilities
- `dog-media-upload`: Hochladen, Anzeigen und Löschen von Bildern,
  Videos und Dokumenten zu einem einzelnen Hund (unabhängig von
  einzelnen Trainingseinheiten), nutzbar von allen Trainern/Admins auf
  der bestehenden Team-Übersichtsseite.

### Modified Capabilities
- `dog-team-overview` (aus `add-dog-customer-overview-page`): Der
  Medien-Platzhalter-Abschnitt wird durch echte Funktionalität ersetzt;
  der bestehende Requirement-Text "reserviert einen Medien-Platzhalter
  ohne Upload-Funktionalität" wird durch dieses Change überholt (siehe
  Spec-Delta `specs/dog-team-overview/spec.md`, MODIFIED).

## Impact

- **Scope:** Backend (PHP/Laravel: neue Migration, neues Model, neuer
  Controller, neue FormRequests, neue Resource, neue Policy, neue
  Routen, Erweiterung `DogController::overview()`/`DogResource`) +
  Frontend (Vue/TypeScript: neues API-Modul, Verallgemeinerung von
  `AttachmentList.vue`, Ersetzung des Medien-Platzhalters in
  `DogOverviewView.vue` durch Upload-UI).
- **Neue Backend-Dateien:** `backend/database/migrations/*_create_dog_attachments_table.php`,
  `backend/app/Models/DogAttachment.php`,
  `backend/app/Http/Controllers/Api/DogAttachmentController.php`,
  `backend/app/Http/Requests/StoreDogAttachmentRequest.php`,
  `backend/app/Http/Resources/DogAttachmentResource.php`,
  `backend/app/Policies/DogAttachmentPolicy.php`,
  `backend/database/factories/DogAttachmentFactory.php`,
  `backend/tests/Feature/Api/DogAttachmentApiTest.php`.
- **Geänderte Backend-Dateien:** `backend/routes/api.php`,
  `backend/app/Models/Dog.php` (neue Relation `attachments()`),
  `backend/app/Http/Resources/DogResource.php` (neues Feld
  `attachments`), `backend/app/Http/Controllers/Api/DogController.php`
  (Eager-Loading in `overview()` erweitert). Keine explizite
  Policy-Registrierung nötig — Laravel entdeckt `DogAttachmentPolicy`
  automatisch über die Namenskonvention, genauso wie `DogPolicy` und
  `TrainingAttachmentPolicy` bereits ohne Eintrag in einem
  `AuthServiceProvider` funktionieren (im Repo existiert kein
  `backend/app/Providers/AuthServiceProvider.php`, siehe `design.md`
  Kontext).
- **Neue Frontend-Dateien:** `frontend/src/api/dogAttachments.ts`,
  `frontend/src/api/dogAttachments.test.ts`.
- **Geänderte Frontend-Dateien:**
  `frontend/src/components/AttachmentList.vue` (Prop-Typ
  verallgemeinert), `frontend/src/components/AttachmentList.test.ts`
  (falls vorhanden, sonst neu), `frontend/src/views/dogs/DogOverviewView.vue`
  (Medien-Abschnitt ersetzt), `frontend/src/views/dogs/DogOverviewView.test.ts`.
- **DB-bezogen (kritisch):** JA — neue Migration `dog_attachments`.
  MySQL- **und** Postgres-Kompatibilität ist Pflicht-Akzeptanzkriterium
  (CLAUDE.md Abschnitt 4.2/7), siehe `design.md` Abschnitt
  "DB-Portabilität" und `tasks.md` T01.
- **Shared-Hosting-relevant:** JA — Datei-Upload-Limits, Storage-Disk,
  kein Transcoding; siehe `design.md` Abschnitt "Shared-Hosting-Strategie".
- **Breaking Change:** nein (rein additiv; die Änderung an
  `dog-team-overview` ist eine Erweiterung des bestehenden
  Platzhalter-Abschnitts, keine Entfernung von Funktionalität für
  bestehende Nutzer).
- **Ehemals offene Design-Entscheidungen (laut Triage, "Noch offene
  Punkte") — vom User am 2026-12-29 final entschieden, kein weiterer
  Bestätigungsbedarf im Spec-Gate:**
  1. Getrenntes `DogAttachment`-Model statt Polymorphisierung von
     `TrainingAttachment` — vom User bestätigt (siehe `design.md`
     Entscheidung 1).
  2. Zugriffsrechte: Upload/Löschen für alle Trainer und Admin
     (`can:trainer`-Gate), Sichtbarkeit der gesamten Übersichtsseite
     ebenfalls nur für Trainer und Admin — vom User bestätigt und
     gegen `AppServiceProvider.php:58-60` verifiziert (siehe oben,
     "What Changes").
  3. Datei-Limits: Bilder ≤5 MB, Dokumente ≤10 MB wie vorgeschlagen;
     **Videos ≤512 MB ("best effort")**, abweichend vom ursprünglichen
     50-MB-Vorschlag — vom User am 2026-12-29 explizit so entschieden
     (siehe `design.md` Abschnitt "Shared-Hosting-Strategie" für die
     damit verbundene, vom User akzeptierte Risikoabwägung).
