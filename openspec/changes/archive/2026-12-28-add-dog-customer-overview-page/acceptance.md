# Abnahme: add-dog-customer-overview-page

**Status:** bereit-für-user-review

## Prüfung

- `openspec validate add-dog-customer-overview-page --strict` → **"Change
  'add-dog-customer-overview-page' is valid"** (strukturell ok).
- Diff `main...feature/add-dog-customer-overview-page` gegen `tasks.md`
  und `specs/dog-team-overview/spec.md` abgeglichen:
  `backend/app/Http/Controllers/Api/DogController.php` (neue Methode
  `overview()`) und `backend/routes/api.php` (neue Route mit
  `can:trainer`-Middleware) entsprechen wortgetreu T01 und den beiden
  Requirements "Trainer und Admin können die aggregierte Team-Übersicht
  … abrufen" und "Die Kursliste wird dedupliziert …" im Spec-Delta —
  identische Relationen/Sortierungen (`completed_at` desc,
  `created_at` desc, `booking_date` desc), identische
  Kurs-Dedup-Logik, identisches Antwortformat
  (`{dog, courses}`).
- Frontend-Diff (`DogOverviewView.vue`, `router/index.ts`,
  `CustomersView.vue`, `DogsView.vue`, Entfernung von
  `CustomerDetailModal.vue`) deckt die Requirements "Die Übersichtsseite
  ersetzt das bisherige Kunden-Detail-Modal" und "… reserviert einen
  Medien-Platzhalter ohne Upload-Funktionalität" ab; stichprobenartig
  gegen T02/T03 geprüft (Navigation Ein-Hund/Mehrere-Hunde/Kein-Hund,
  `requiresRole: 'trainer'`, Medien-Abschnitt ohne `<input type="file">`).
- Keine der Tasks greift über den in `proposal.md`/`tasks.md`
  freigegebenen Datei-Scope hinaus (`git diff --stat` zeigt ausschließlich
  die in T01-T03 gelisteten Dateien plus die zugehörigen Test- und
  Notes-Dateien) — kein Scope-Creep.
- Alle drei vom Skeptiker in `verification.md` als "vor Gate 1 zu
  korrigieren" benannten Punkte (falsches `CustomerController::bookings()`-
  Vorbild in design.md Entscheidung 3, fehlende `showDetailModal`-Bereinigung
  in T03, unklare `completedBy`- vs. `completedByUser`-Zuordnung in T02)
  sind im aktuell vorliegenden `design.md`/`tasks.md` bereits korrigiert
  (design.md Z.211-217, tasks.md T03 Z.180-184, tasks.md T02 Z.111-114)
  und die Korrekturen sind in der Implementierung sichtbar umgesetzt
  (`task-T03.notes.md` Z.19-22, `task-T02.notes.md` Z.23-24) — keine
  verbliebenen Widersprüche zwischen Verification und Ist-Stand.
- Alle Tasks T01-T03 in `tasks.md` sind vollständig mit `[x]` abgehakt,
  jede Akzeptanzkriterien-Zeile mit einem konkret benannten Test im
  `test-report.md` hinterlegt.
- `review.md` (Gesamt-Review T01-T03): Gesamtempfehlung **ok**, keine
  "Muss"-Befunde, zwei "Sollte"-Befunde (siehe unten).
- `test-report.md`: Status **alle-gruen**, 1003 Pest-Tests
  (3 vorbestehende, unabhängige Skips) + 441 Vitest-Tests grün,
  `npm run build` ohne Warnings, keine ungetesteten
  Akzeptanzkriterien gefunden.

## Entscheidung zu den zwei "Sollte"-Punkten

1. **`test()` statt `it()` in den neuen Testfällen
   (`DogApiTest.php:883-1062`):** Als **dokumentierte Nacharbeit/Follow-up**
   einordnen, nicht vor Gate 2 beheben. Begründung: Die betroffene Datei
   ist durchgängig (51 Bestandsvorkommen) auf `test()` aufgebaut; ein
   Stilbruch mit 9 `it()`-Aufrufen in genau dieser einen Datei würde die
   Lesbarkeit eher verschlechtern als die TESTING.md-Konformität
   verbessern. Es handelt sich um eine reine Stilfrage ohne funktionale
   Auswirkung — kein Blocker. Empfehlung: Bei einem künftigen,
   eigenständigen Change die gesamte Datei einheitlich auf `it()`
   umstellen (keine Mischung einzelner Testfälle), damit TESTING.md
   Abschnitt 9 für die Datei als Ganzes erfüllt ist.
2. **Potenzielles N+1 über `AnamnesisResponseResource::dogName/
   customerName`:** Ebenfalls als **dokumentierte Nacharbeit/Follow-up**
   einordnen. Begründung: Die Resource ist eine geteilte, produktiv
   genutzte Klasse außerhalb des für T01 freigegebenen Datei-Scopes
   (`tasks.md` T01 nennt nur `routes/api.php`, `DogController.php`,
   `DogApiTest.php`); eine Änderung daran hätte das Risiko dieses Changes
   unnötig vergrößert (mehr Dateien, mehr Regressionsrisiko in anderen
   Anamnese-Endpunkten). Bei realistischer Anzahl Anamnese-Einträge pro
   Hund (einstellig) ist die Performance-Auswirkung gering. Empfehlung:
   kleiner, eigenständiger Folge-Change, der entweder
   `anamnesisResponses.dog.customer.user` zusätzlich eager lädt oder
   `AnamnesisResponseResource` um einen `relationLoaded('dog')`-Guard
   ergänzt.

Beide Punkte sind klein, lokal begrenzt, bereits vom Reviewer und Tester
im Diff bestätigt dokumentiert und blockieren die fachliche Abnahme laut
`CLAUDE.md` ("Sollte" und "könnte" dokumentieren, nicht blockieren) nicht.
Kein Code wurde vom Architekten selbst geändert; falls eine Behebung vor
dem PR gewünscht ist, ist das eine separate, kleine Aufgabe für
`dev-php` (für Punkt 2) bzw. `dev-php`/Tester (für Punkt 1) — Entscheidung
liegt beim User.

## Erfüllt

- Backend-Endpoint `GET /api/v1/dogs/{dog}/overview` exakt wie in
  `proposal.md`/`design.md`/Spec-Delta beschrieben implementiert,
  inkl. korrekter Trainer-Only-Schranke über `can:trainer`-Middleware
  (nicht `DogPolicy::view()`), verifiziert durch dedizierte 403-Tests
  auch für den eigenen Hund des Customers.
- Neue Vue-Seite `DogOverviewView.vue` mit allen sechs geforderten
  Abschnitten plus Medien-Platzhalter ohne jegliche Upload-Funktionalität
  (Out-of-Scope-Abgrenzung zu `add-dog-media-upload` eingehalten).
- `CustomerDetailModal.vue` vollständig entfernt, Navigation in
  `CustomersView.vue` und `DogsView.vue` korrekt verdrahtet (Ein-Hund/
  Mehrere-Hunde/Kein-Hund-Fälle, Regressionsfreiheit des
  "Bearbeiten"-Flows verifiziert).
- Keine Migration, kein neues Model, keine DB-Portabilitätsrisiken
  (nur Eloquent/In-Memory-Collections) — konsistent zu CLAUDE.md
  Abschnitt 4.2.
- PHP-8.2-Kompatibilität durch Reviewer explizit gegen die
  Verbotsliste (CLAUDE.md 4.1) geprüft, keine Verstöße.
- Alle QA-Gates grün: `composer qa` (Pint/Larastan/Compat-Check/Pest),
  `npm run lint`, `npx vitest run`, `npm run build` (keine Warnings).
- Keine Regression in bestehenden Tests (Backend 60/60 Dog-API-Tests,
  Frontend 441/441 Vitest-Tests).

## Offen / Nacharbeit

- **Follow-up (nicht blockierend):** `DogApiTest.php` neue Testfälle
  nutzen `test()` statt `it()` — Vorschlag: eigenständiger Cleanup-Change
  für die gesamte Datei (siehe Entscheidung oben).
- **Follow-up (nicht blockierend):** Potenzielles N+1 in
  `AnamnesisResponseResource::dogName/customerName` bei vielen
  Anamnese-Einträgen pro Hund — Vorschlag: kleiner Folge-Change
  (eager-load-Erweiterung oder `relationLoaded`-Guard), siehe
  `task-T03.review.md`.
- **Bereits vorher bekannte, unabhängige Projektlücke (kein Befund
  dieses Changes):** `docker-compose.mysql.yml` fehlt weiterhin im Repo
  (siehe `task-T03.test-report.md`, offener Triage-Eintrag
  `missing-local-mysql-compose`). T01 ist DB-unkritisch, daher ohne
  Auswirkung auf diese Abnahme.

## Empfehlung an den User

Der Change ist inhaltlich, technisch und test-seitig vollständig und
konsistent zu Proposal, Design und Spec-Delta umgesetzt; es gibt keine
offenen "Muss"-Befunde. Empfehlung: **Freigabe für User-Gate 2** und
Übergang zu `openspec archive`, die beiden "Sollte"-Punkte als
dokumentierte Follow-ups (ohne eigenen Blocker-Status) im Auge behalten.
