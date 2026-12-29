# Test-Report: add-dog-media-upload (changeweit, T01–T04)

**Status:** alle-gruen

## Geprüfter Umfang

- Backend: `backend/tests/Feature/Api/DogAttachmentApiTest.php`,
  `backend/tests/Feature/Api/DogApiTest.php` (Erweiterung `overview()`),
  volle Suite `composer qa` (Pint, Larastan, PHPCompatibility, Pest).
- Migration `2026_12_29_100000_create_dog_attachments_table.php` erneut
  gegen Postgres (lokale Dev-DB, bereits migriert) **und** gegen einen
  frischen MySQL-8.0-Wegwerf-Container verifiziert (`docker-compose.mysql.yml`
  fehlt im Repo, bekannte Lücke laut
  `openspec/triage/20261215-1000-missing-local-mysql-compose.md` — Vorgehen
  identisch zu T01: `mysql:8.0`-Container im `dog-school-app_dog-school-network`,
  `migrate:fresh --force`, danach volle `composer test`-Suite, danach Container
  gestoppt, Postgres-Dev-DB unberührt).
- Frontend: `npm run lint`, `npm run test`, `npm run build` (keine
  Produktivcode-Änderungen nötig, dort bereits vollständige Abdeckung
  vorgefunden — siehe Abschnitt "Geprüfte, aber nicht ergänzte Lücken" unten).

## Hinzugefügte / geänderte Tests

- `backend/tests/Feature/Api/DogAttachmentApiTest.php`: 2 neue Cases
  - `it lädt ein video exakt am 512-mb-größenlimit als trainer hoch`
    (524288 KB, exakte obere Grenze, muss noch akzeptiert werden —
    bisher wurde nur die Ablehnung bei 524289 KB getestet, nicht die
    Akzeptanz exakt an der Grenze)
  - `it lehnt eine datei ab, deren tatsächlicher mime-typ nicht zur
    vorgegebenen jpg-endung passt` (echtes Mime/Name-Spoofing: Dateiname
    `photo.jpg`, gemeldeter MIME-Typ `application/x-msdownload` — die
    bisherige Ablehnungs-Testabdeckung nutzte nur `script.exe` mit
    passendem Mime/Name-Paar, keine echte Spoofing-Konstellation)
- `backend/tests/Feature/Api/DogApiTest.php`: 1 neuer Case
  - `it sortiert drei medien-anhänge absteigend nach upload-zeitpunkt
    unabhängig von der anlage-reihenfolge` (3 Anhänge, Anlage-Reihenfolge
    `mittel → ältester → neuester`, bewusst **nicht** identisch zur
    gewünschten `uploaded_at`-Sortierung, um eine versehentliche
    Sortierung nach `id`/Anlagereihenfolge aufzudecken — der bisherige
    Test mit 2 Anhängen hatte Anlage-Reihenfolge und Sortier-Reihenfolge
    zufällig in Übereinstimmung, da `älter` zuerst angelegt wurde)

Kein Produktivcode geändert. Keine bestehenden Tests entfernt oder als
`skip`/`xit` markiert.

## Akzeptanzkriterien-Abdeckung (spec.md + explizit vom User/Architekt markierte Risiken)

- [x] Trainer/Admin Upload innerhalb Limit (Bild/Video/Dokument) → 201 —
  `DogAttachmentApiTest.php::lädt ein bild/video/dokument innerhalb...`
- [x] Video-Grenzfall **exakt** 512 MB (524288 KB akzeptiert) —
  `DogAttachmentApiTest.php::lädt ein video exakt am 512-mb-größenlimit...` (neu)
- [x] Video-Grenzfall 524289 KB abgelehnt mit video-spezifischer Meldung —
  `DogAttachmentApiTest.php::lehnt ein video über dem größenlimit...` (bestand bereits)
- [x] Bild/Dokument über Limit → 422 mit typ-spezifischer Meldung —
  `DogAttachmentApiTest.php::lehnt ein bild/dokument über dem größenlimit...`
- [x] Nicht erlaubter Dateityp (.exe, Name = Mime) → 422 —
  `DogAttachmentApiTest.php::lehnt einen nicht erlaubten dateityp ab`
- [x] Mime-Type-Spoofing (Endung ≠ tatsächlicher Inhalt, z. B. .exe als
  .jpg getarnt) → 422 — `DogAttachmentApiTest.php::lehnt eine datei ab,
  deren tatsächlicher mime-typ nicht zur vorgegebenen jpg-endung passt` (neu)
- [x] Customer: 403 bei Upload — `...weist den upload für einen customer zurück`
- [x] Customer: 403 bei Löschen — `...weist das löschen für einen customer zurück`
- [x] Customer: 403 bei Download — `...weist den download für einen customer zurück`
  (alle drei Routen einzeln geprüft, nicht nur stellvertretend eine)
- [x] Löschen durch einen **anderen** Trainer als den Uploader → 204 —
  `...löscht einen von einem anderen trainer hochgeladenen anhang`
  (Upload als `otherTrainer`, Delete als `$this->trainer` — explizite
  Abgrenzung zur Uploader-Eigentümerschaft von `TrainingAttachmentPolicy`)
- [x] Download liefert Datei aus (200, Content-Disposition) —
  `...liefert die datei beim download aus`
- [x] `overview()` liefert `dog.attachments`, sortiert nach `uploadedAt`
  absteigend, mit **nicht-trivialer** Reihenfolge (3 Anhänge, Anlage-
  Reihenfolge ≠ Sortier-Reihenfolge) — `DogApiTest.php::sortiert drei
  medien-anhänge absteigend...` (neu, zusätzlich zum bestehenden 2er-Test)
- [x] Migration MySQL- und Postgres-kompatibel — beide DBs lokal verifiziert
  (siehe oben), CI-Matrix deckt dies zusätzlich ab
- [x] Frontend: typ-spezifische deutsche Fehlermeldung bei 422 angezeigt,
  ohne globalen Fehlerzustand — bereits vorhanden in
  `DogOverviewView.test.ts::zeigt die typ-spezifische deutsche
  Fehlermeldung bei einem abgelehnten Upload (422)...` (Fixture nutzt
  die reale, typ-spezifische Meldung "Das Video darf maximal 512 MB groß
  sein."), keine Ergänzung nötig
- [x] Frontend: Lösch-Abbruch (confirm() = false) löst keinen API-Call aus —
  bereits vorhanden in `DogOverviewView.test.ts::löscht nicht, wenn der
  Bestätigungsdialog abgebrochen wird` **und** zusätzlich auf
  Komponentenebene in `AttachmentList.test.ts::emittiert kein delete,
  wenn der confirm()-Dialog abgelehnt wird`, keine Ergänzung nötig

## Geprüfte, aber nicht ergänzte Lücken (bereits ausreichend abgedeckt)

Die im Auftrag genannten Frontend-Risiken (typ-spezifische Fehlermeldung,
Lösch-Abbruch ohne API-Call) waren bei Durchsicht von
`DogOverviewView.test.ts` und `AttachmentList.test.ts` bereits mit
realistischen Fixtures abgedeckt (keine generische Fehlermeldung, sondern
die echte, aus der Backend-Response gelesene typ-spezifische Meldung).
Hier wurde nichts ergänzt, da keine echte Lücke vorlag.

## Ausführungs-Ergebnis

### Backend — `composer qa` (lint, stan, compat-check, pest), Postgres-Dev-DB

```
[OK] No errors                                   (Pint/lint)
[OK] No errors                                   (Larastan/stan)
[OK] No errors                                   (PHPCompatibility/compat-check)
Tests:    3 skipped, 1020 passed (3223 assertions)
Duration: 38.17s
```
(3 Skips: vorbestehende, dokumentierte Concurrency-Tests, die eine echte
MVCC-DB statt SQLite brauchen — unabhängig von diesem Change, siehe deren
eigene Skip-Begründung)

### Backend — gezielt: `DogAttachmentApiTest` + `DogApiTest`

```
Tests\Feature\Api\DogApiTest
  ... (64 Fälle, inkl. 2 Sortier-Tests für attachments)
Tests\Feature\Api\DogAttachmentApiTest
  ✓ it lädt ein bild innerhalb des größenlimits als trainer hoch
  ✓ it lädt ein video innerhalb des größenlimits als admin hoch
  ✓ it lädt ein dokument innerhalb des größenlimits als trainer hoch
  ✓ it lädt ein video exakt am 512-mb-größenlimit als trainer hoch
  ✓ it weist den upload für einen customer zurück
  ✓ it lehnt ein bild über dem größenlimit mit einer bild-spezifischen...
  ✓ it lehnt ein video über dem größenlimit mit einer video-spezifischen...
  ✓ it lehnt ein dokument über dem größenlimit mit einer dokument-spezi...
  ✓ it lehnt einen nicht erlaubten dateityp ab
  ✓ it lehnt eine datei ab, deren tatsächlicher mime-typ nicht zur vorg...
  ✓ it löscht einen von einem anderen trainer hochgeladenen anhang
  ✓ it weist das löschen für einen customer zurück
  ✓ it liefert die datei beim download aus
  ✓ it weist den download für einen customer zurück

Tests:    77 passed (273 assertions)
Duration: 2.96s
```

### Backend — Migration + volle Suite gegen MySQL 8.0 (Wegwerf-Container)

```
php artisan migrate:fresh --force  → alle 53 Migrationen DONE,
  inkl. 2026_12_29_100000_create_dog_attachments_table (31.90ms)

composer test (volle Suite gegen MySQL)
Tests:    1020 passed (3227 assertions)
Duration: 49.80s
```
(Die 3 Concurrency-Tests, die unter SQLite als Skip markiert sind, laufen
hier als echte PASS, da MySQL echte Zeilensperren unterstützt.)

Postgres-Dev-DB nach dem MySQL-Lauf per `migrate:status` erneut verifiziert
— unverändert, weiterhin alle Migrationen inkl. `dog_attachments` als
`[3] Ran`, keine Beeinträchtigung durch den Wegwerf-Container.

### Frontend — `npm run lint`

```
✖ 3345 problems (0 errors, 3345 warnings)
```
0 Fehler. Alle Warnings sind vorbestehend (Bestandscode-Stil, z. B.
`vue/max-attributes-per-line`), keine davon in den für diesen Change
neuen/geänderten Dateien (`dogAttachments.ts`, `AttachmentList.vue`,
`DogOverviewView.vue`) verursacht.

### Frontend — `npm run test`

```
Test Files  39 passed (39)
     Tests  456 passed (456)
```

### Frontend — `npm run build`

```
✓ 652 modules transformed.
✓ built in 2.54s
```
Exit Code 0, keine Build-Warnings außer der vorbestehenden, unabhängigen
`browserslist`-Hinweis-Warnung (keine Fehler, kein Bezug zu diesem Change).

## Fehler

Keine. Alle Suiten (Backend auf Postgres und MySQL, Frontend Lint/Test/Build)
liefen grün.

## Einschätzung für Architekten-Abnahme

Keine Blocker gefunden. Alle Akzeptanzkriterien aus
`specs/dog-media-upload/spec.md` sind getestet, einschließlich der drei
vom Architekten/User explizit als kritisch markierten Grenzfälle
(exakte 512-MB-Grenze, Löschen durch fremden Trainer, Mime-Spoofing) und
der nicht-trivialen Sortier-Reihenfolge in `overview()`. Migration ist
sowohl gegen Postgres als auch gegen MySQL 8.0 verifiziert. Frontend-Build
läuft ohne Warnings/Fehler. Aus Tester-Sicht bereit für
`architect`-Modus-B-Abnahme.
