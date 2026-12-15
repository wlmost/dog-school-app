# Triage: Anamnesevorlagen-Import per JSON-Upload

**Pfad:** groß (hochgestuft nach Klärung der Rückfragen — siehe unten; ursprünglich als "standard" eingeschätzt, bevor das Freigabe-/Sharing-Modell dazukam)
**Geschätzter Umfang:** deutlich größer als ursprünglich angenommen — neue Pivot-Tabelle, Policy-Umbau, zwei rollenabhängige Upload-Flows, Freigabe-Verwaltungs-UI. Vermutlich 15+ Dateien, PHP (Laravel-Backend) + TypeScript/Vue (Frontend).
**Risiko:** mittel-hoch — neuer File-Upload-Endpunkt mit Validierung von Nutzerinhalt (JSON-Struktur), Shared-Hosting-Einschränkung beim Dateisystem muss beachtet werden (Abschnitt 3/4.3 CLAUDE.md); **neue Migration nötig** für die Freigabe-Pivot-Tabelle (MySQL-/Postgres-Kompatibilität durch Architekt zu bestätigen); bestehende `AnamnesisTemplatePolicy` muss angepasst werden (aktuell: `create()` erlaubt nur `trainer`-Rolle, `viewAny`/`view` schließen `admin` sogar explizit aus — vermutlich ein Admin-Bypass an anderer Stelle, vom Architekten zu verifizieren).
**Klarheit:** geklärt — siehe Abschnitt "Geklärte Rückfragen" unten.

## Geklärte Rückfragen (User-Antworten, 2026-12-14)

- **Upload-Ort:** Nur in der Vorlagen-Verwaltung (`AnamnesisTemplateFormModal.vue`-Bereich), nicht im Ausfüll-Formular.
- **JSON-Schema:** Bestehendes `store()`-Format übernehmen (`name`, `description`, `isDefault`, `questions[]` mit `questionText`/`questionType`/`options`/`isRequired`/`order`) — kein neues Mapping/Format.
- **Rohdaten-Aufbewahrung:** Nein, nur der geparste Inhalt wird übernommen (keine Spalte für die Original-Upload-Datei).
- **Berechtigung (User-Vorgabe, wörtlich):** "Es sollen Admins und Trainer Vorlagen hochladen können. Die Admins sollen nicht im Namen eines Trainers hochladen. Die Vorlagen der Admins sind für alle Trainer zugreifbar, während die hochgeladenen Vorlagen von Trainer standardmäßig nur den hochladenden Trainer zur Verfügung stehen. Dieser soll aber die Möglichkeit haben, diese Vorlagen für andere Trainer zur Verfügung zu stellen."
  - **Geltungsbereich der Freigabe-Logik:** Gilt für **alle** Trainer-Vorlagen, nicht nur hochgeladene — einheitliche Regel unabhängig von der Erstellungsart (manuell erstellt oder per JSON importiert).
  - **Freigabe-Art:** Gezielte Freigabe an **ausgewählte** Trainer (nicht ein globaler "für alle Trainer sichtbar"-Schalter) — erfordert eine neue Pivot-Tabelle (z. B. `anamnesis_template_shares` mit `anamnesis_template_id` + `trainer_id`) und UI zur Trainer-Auswahl.
  - **Admin-Upload:** Setzt automatisch `is_default = true` (nutzt die bestehende `is_default`-Logik 1:1, kein neues Sichtbarkeitsfeld für Admin-Vorlagen nötig). `trainer_id` bleibt `null`.
- **Dateigröße/Fragenlimit:** nicht explizit vom User vorgegeben — Architekt soll einen sinnvollen Default festlegen (z. B. analog zu bestehenden Validierungsregeln in `StoreAnamnesisTemplateRequest`, falls dort schon Limits existieren).

## Anforderung (Zusammenfassung)

Im Anamnese-Bereich soll es möglich werden, eine Anamnesevorlage als JSON-Datei
hochzuladen, statt sie nur manuell über die bestehende UI
(`AnamnesisTemplateFormModal.vue`) zu erstellen. Die hochgeladene Vorlage soll
dauerhaft gespeichert werden, damit sie später beim Ausfüllen eines
Anamnesebogens (`AnamnesisFormModal.vue`) wie jede andere Vorlage ausgewählt
werden kann.

## Bestandsaufnahme im Repo (geprüfte Referenzen)

- Backend: `AnamnesisTemplate`-Model, Migration
  `backend/database/migrations/2025_12_22_184934_create_anamnesis_templates_table.php`
  (Felder: `trainer_id`, `name`, `description`, `is_default`), zugehörige
  `AnamnesisQuestion`-Tabelle für Fragen pro Vorlage.
- Backend: `AnamnesisTemplateController` (`backend/app/Http/Controllers/AnamnesisTemplateController.php`)
  mit `index`/`store`/`show`/`update`/`destroy`/`questions` — `store()` nimmt
  bereits strukturierte JSON-Payload (inkl. `questions[]`) über
  `StoreAnamnesisTemplateRequest` entgegen und legt Vorlage + Fragen
  transaktional an. Es gibt **noch keinen** Datei-Upload-Endpunkt.
- Route: `Route::apiResource('anamnesis-templates', ...)` in
  `backend/routes/api.php:152` — kein Import-/Upload-Pfad vorhanden.
- Frontend: `frontend/src/components/anamnesis/AnamnesisTemplateFormModal.vue`
  (Vorlagen-Verwaltung, manuelles Erstellen/Bearbeiten) und
  `frontend/src/components/anamnesis/AnamnesisFormModal.vue` (Ausfüllen eines
  Anamnesebogens für einen Hund) — beides bestehende, getrennte Komponenten.
  Kein Datei-Upload-UI vorhanden.
- API-Client: `frontend/src/api/anamnesis.ts` — bisher keine Upload-Funktion.

## Rückfragen an den User (Klarheit = mehrdeutig)

Alle ursprünglichen Rückfragen wurden geklärt — siehe Abschnitt "Geklärte
Rückfragen" oben. Keine offenen Punkte mehr für den Architekten, außer dem
dort genannten Default für Dateigröße/Fragenlimit.

## Projektspezifische Risikohinweise für den Architekten

- **Shared Hosting (Abschnitt 3/4.3):** Die hochgeladene Datei darf nicht
  dauerhaft im Dateisystem abgelegt werden (eingeschränktes Dateisystem auf
  Demo/Produktion). Empfehlung: Datei im Request-Body parsen (`UploadedFile::get()`
  oder `json_decode` auf den Inhalt), validieren und direkt in die
  bestehenden Eloquent-Modelle (`AnamnesisTemplate`, `AnamnesisQuestion`)
  übernehmen — kein `Storage::put()` auf lokalem Dateisystem als dauerhafte
  Ablage.
- **PHP 8.2 (Abschnitt 4.1):** `json_validate()` ist in 8.2 nicht verfügbar —
  stattdessen `json_decode()` mit `JSON_THROW_ON_ERROR` + try/catch verwenden,
  wie in CLAUDE.md explizit vorgeschrieben.
- **Migration (Abschnitt 4.2, 7.1):** Neue Pivot-Tabelle für die
  Freigabe-Logik ist jetzt bestätigt nötig (z. B. `anamnesis_template_shares`
  mit `anamnesis_template_id` + `trainer_id`, beide `foreignId()->constrained()`,
  plus Unique-Index auf dem Paar). Reine Fremdschlüssel-Pivot-Tabelle ohne
  Postgres-/MySQL-Sonderkonstrukte — unkritisch laut Abschnitt 4.2, aber vom
  Architekten im `design.md` als DB-relevante Task zu markieren und gegen
  beide DBs zu testen (Abschnitt 7.1, `docker-compose.mysql.yml`).
- **Policy-Anpassung nötig:** `AnamnesisTemplatePolicy::create()` erlaubt
  aktuell nur `role === 'trainer'` (`backend/app/Policies/AnamnesisTemplatePolicy.php:31-34`)
  — muss um `admin` erweitert werden. `viewAny()`/`view()` schließen `admin`
  aktuell explizit aus (`role !== 'admin'`, Zeilen 15-26) — das wirkt wie ein
  Policy-Bug oder setzt einen `Gate::before()`-Admin-Bypass an anderer Stelle
  voraus (nicht geprüft). Der Architekt muss das vor der Task-Planung
  verifizieren, sonst könnten Admins ihre eigenen hochgeladenen Vorlagen
  nicht einsehen. `view()`/`update()`/`delete()` müssen zusätzlich die neue
  Freigabe-Pivot-Tabelle berücksichtigen (ein Trainer mit Freigabe darf die
  Vorlage sehen, aber nicht bearbeiten/löschen — nur der Ersteller darf das).
- **Exception-Handling:** Gemäß Abschnitt 6 der CLAUDE.md sollte für
  ungültige/fehlerhafte Upload-Dateien eine eigene Exception-Klasse
  (z. B. domänenspezifisch im Anamnese-Kontext) verwendet werden statt
  generischem `\Exception`.
- **Frontend-Akzeptanzkriterium (Abschnitt 7.1):** `npm run build` muss ohne
  Warnings laufen; neue Upload-Komponente ist TypeScript (`<script setup lang="ts">`).

## Empfohlene nächste Aktion

`@architect` (Modus A) soll basierend auf dieser Triage-Datei einen
openspec-Change vorschlagen (`/opsx:propose <change-id>`, z. B.
`add-anamnesis-template-sharing-and-json-import`). Alle ursprünglichen
Rückfragen sind geklärt (siehe oben) — der Architekt kann direkt mit
`proposal.md`/`design.md`/`tasks.md` beginnen. Wichtig für die Aufteilung:

- Mindestens zwei fachliche Teile, die im `design.md` getrennt benannt
  werden sollten: (1) JSON-Upload-Endpunkt + UI, (2) Freigabe-Modell
  (Pivot-Tabelle, Policy-Umbau, Freigabe-Verwaltungs-UI) — Letzteres gilt
  für **alle** Trainer-Vorlagen, nicht nur hochgeladene, ist also kein
  Anhängsel am Upload-Feature, sondern eine eigenständige Erweiterung des
  bestehenden `AnamnesisTemplate`-Modells.
- Vor der Task-Planung muss der Architekt den aktuellen Policy-Zustand
  verifizieren (siehe Risikohinweis zu `viewAny()`/`view()`/`admin`-Ausschluss
  oben) — ggf. kurz beim User nachfragen, falls der Code-Befund von der
  erwarteten Admin-Berechtigung abweicht.
- Aufgrund des gewachsenen Umfangs (Pfad jetzt "groß") mit Backend- und
  Frontend-Tasks für beide Teile rechnen; Aufteilung in `dev-php`- und
  `dev-typescript`-Tasks gemäß CLAUDE.md Abschnitt 2/7.2.
