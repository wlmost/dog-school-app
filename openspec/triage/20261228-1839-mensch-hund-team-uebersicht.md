# Triage: Mensch-Hund-Team-Übersichtsseite mit Medien-Upload

**Pfad:** gross
**Geschätzter Umfang:** ca. 20–30 Dateien (grob geschätzt, keine exakte Zählung möglich vor Architektur), Backend (PHP/Laravel: neue Migration, neues Model/Controller, neue Resource/Endpoint, Storage-Konfiguration) + Frontend (Vue/TypeScript: neue View/Route, mehrere neue Komponenten für Stammdaten-Anzeige, Timeline, Upload/Galerie)
**Risiko:** hoch — neue DB-Migration + komplett neue Datei-Upload-Funktionalität mit Shared-Hosting-Implikationen (Storage-Strategie, Dateigrößen-Limits, Dateisystem-Beschränkungen gemäß CLAUDE.md Abschnitt 3/4.3); zusätzlich potenzielle Berechtigungsfragen (wer darf die Übersichtsseite sehen, wer darf hochladen/löschen)
**Klarheit:** größtenteils geklärt — Aufteilung, Zugriffsrechte und Navigation sind per User-Entscheidung vom 2026-12-28 festgelegt (siehe unten); Detail-Fragen zu Datenmodell-Wiederverwendung und Datei-Limits bleiben Design-Aufgabe des Architekten

## Anforderung (Zusammenfassung)
Der User möchte: Wenn ein Kunde (Halter) oder Hund ausgewählt wird, soll eine
Übersichtsseite erscheinen, die Stammdaten des Halters und des Hundes,
Anamnesen, geplante und durchgeführte Trainings sowie Kurse auf einen Blick
zusammenfasst ("Mensch-Hund-Team" komplett sichtbar). Zusätzlich soll es dort
möglich sein, Bilder, Videos und Dokumente zu dem jeweiligen Hund hochzuladen.

## Repo-Realitätsabgleich (Befunde)

- Bestehende Models, die für die Aggregation relevant sind und bereits
  existieren: `backend/app/Models/Customer.php`, `backend/app/Models/Dog.php`,
  `backend/app/Models/AnamnesisResponse.php`, `backend/app/Models/TrainingLog.php`,
  `backend/app/Models/Booking.php`, `backend/app/Models/Course.php`,
  `backend/app/Models/CourseRun.php`. Die nötigen Relationen (`Dog::customer()`,
  `Dog::anamnesisResponses()`, `Dog::trainingLogs()`, `Dog::bookings()`,
  `Customer::dogs()`, `Customer::invoices()`) sind größtenteils bereits
  vorhanden — die reine Aggregations-Anzeige ist überwiegend ein
  Zusammenstellen bestehender Daten, keine neue Datenmodellierung.
- Es existiert bereits `backend/app/Models/TrainingAttachment.php` — ein
  Attachment-Model für Bild/Video/Dokument-Anhänge, aber **ausschließlich an
  `TrainingLog` gebunden** (`training_log_id`), nicht an `Dog` direkt. Für die
  vom User gewünschte "Bilder/Videos/Dokumente zu diesem Hund" (unabhängig von
  einer einzelnen Trainingseinheit) existiert **keine** passende Struktur —
  das ist neue Funktionalität (neues Model, neue Migration, neuer Controller,
  Storage-Handling).
- Es existiert bereits `frontend/src/components/CustomerDetailModal.vue`
  (152 Zeilen) — zeigt aktuell nur ein Modal mit Basis-Stammdaten des Kunden
  (Name, E-Mail, Telefon, Adresse). Es ist **keine** aggregierende
  Vollübersicht über Halter+Hund+Anamnesen+Trainings+Kurse+Medien. Die vom
  User gewünschte Seite ist also eine neue, deutlich umfangreichere
  Komponente/View, keine Erweiterung eines bestehenden kleinen Modals.
- `backend/config/filesystems.php` nutzt Standard-Laravel-Disks (`local`,
  `public` via `storage_path('app/public')` + `storage:link`). Für
  Video-/Dokument-Uploads auf Shared Hosting sind Dateigrößen-Limits,
  PHP `upload_max_filesize`/`post_max_size` auf Hoster-Seite sowie fehlender
  Transcoding-Zugriff (kein `exec`/`shell_exec`, siehe CLAUDE.md 4.3) relevant
  und müssen im Design explizit adressiert werden.

## Entscheidungen des Users (2026-12-28, Rückfragen im Chat beantwortet)

- **Aufteilung in Teil-Changes:** Ja, aufteilen. Zwei separate openspec-Changes:
  `add-dog-customer-overview-page` (Aggregations-UI) und
  `add-dog-media-upload` (neue Upload-Funktionalität).
- **Zugriffsrechte (Sichtbarkeit Übersichtsseite):** Nur Trainer/Personal
  (interner Bereich). Kein Kundenportal-Zugriff vorzusehen.
- **Zugriffsrechte (Upload/Löschen Medien):** Alle Trainer dürfen hochladen
  und löschen — keine granulare Rollen-Differenzierung (z. B. Admin-only)
  gewünscht.
- **Navigation/Einstiegspunkt:** Die neue Übersichtsseite **ersetzt**
  `frontend/src/components/CustomerDetailModal.vue`. Kein separates
  schlankes Modal daneben.

## Noch offene Punkte (an den Architekten zur Klärung/Festlegung im Design)

- **Verhältnis zu `TrainingAttachment`:** Soll die neue Dog-Medien-Funktion
  komplett getrennt von `TrainingAttachment` sein (zwei Attachment-Konzepte:
  eines pro Training, eines pro Hund), oder soll `TrainingAttachment`
  generalisiert/wiederverwendet werden (z. B. polymorphe Relation)? Das hat
  Auswirkungen auf Migration und Datenmodell. Nicht im Chat abgefragt —
  Architekt soll einen Vorschlag machen (Empfehlung: getrennt lassen, da
  `TrainingAttachment` an eine einzelne Trainingseinheit gebunden ist und
  eine andere Lebensdauer/Semantik hat als hundebezogene Dauermedien).
- **Datei-Limits & erlaubte Typen:** Welche Dateitypen/-größen sollen für
  Bilder, Videos und Dokumente erlaubt sein? Das ist auf Shared Hosting wegen
  `upload_max_filesize`/`post_max_size` und begrenztem Speicherplatz
  besonders relevant und muss im Design von `add-dog-media-upload`
  festgelegt werden (konservative Defaults vorschlagen, z. B. Bilder ≤5 MB,
  Videos ≤50 MB, Dokumente ≤10 MB — mit User im Review abstimmen).
- **"Geplante und durchgeführte Trainings":** Arbeitsannahme: `Booking`/
  `CourseRun` = geplant, `TrainingLog` = durchgeführt. Architekt soll das
  gegen den Code verifizieren (skeptic-Prüfung) statt neu zu erfragen.

## Ungeprüfte Referenzen
- "Übersichtsseite" als Begriff kommt im Repo an keiner Stelle als Route/View
  vor — es handelt sich um eine neu zu benennende View/Route.
- "Halter" wird im Code als `Customer` modelliert (kein Model namens `Owner`)
  — sprachliche Gleichsetzung zur Anforderung, keine Diskrepanz, aber zur
  Klarstellung hier vermerkt.

## Empfohlene nächste Aktion

`@architect` (Modus A) mit dem Auftrag, basierend auf dieser Triage-Datei
**zwei openspec-Changes anzulegen** (User-Entscheidung, siehe oben),
voraussichtlich:

1. `add-dog-customer-overview-page` — aggregierende Übersichtsseite
   (Backend: ein neuer Resource-Endpoint, der bestehende Relationen von
   `Dog`/`Customer` bündelt; Frontend: neue View + Komponenten, ersetzt
   `CustomerDetailModal.vue`, nur für internen Trainer-Bereich). Geringeres
   Risiko, da keine neue Migration nötig.
2. `add-dog-media-upload` — neues Attachment-Datenmodell für Dog-level Medien
   (getrennt von `TrainingAttachment`, Upload/Löschen für alle Trainer ohne
   Rollen-Differenzierung), Migration (MySQL/Postgres-Kompatibilität gemäß
   CLAUDE.md 4.2 prüfen), Storage-Strategie für Shared Hosting inkl.
   Datei-Limits-Vorschlag, Upload-/Galerie-UI.

Reihenfolge: Change 1 zuerst (geringeres Risiko, schneller Nutzen), danach
Change 2. Beide durchlaufen den vollen Workflow (Skeptiker, User-Spec-Gate)
gemäß Pfad "gross".
