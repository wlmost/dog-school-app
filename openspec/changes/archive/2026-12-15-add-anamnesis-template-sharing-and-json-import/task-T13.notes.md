# T13 — Backend-Feature-Tests für Policy, Import, Sharing

## Ausgangslage (wichtig für das Verständnis dieser Notes)

Vor Beginn dieser Task wurde geprüft, ob die in der Task-Beschreibung
genannten Zieldateien bereits existieren (vorgeschriebener erster Schritt
laut Task-Text). Ergebnis: **alle drei Zieldateien existierten bereits**,
exakt unter den vorgeschlagenen Namen:

- `backend/tests/Feature/AnamnesisTemplateAuthorizationTest.php`
- `backend/tests/Feature/AnamnesisTemplateImportTest.php`
- `backend/tests/Feature/AnamnesisTemplateSharingTest.php`

Grund: Die vorherigen `dev-php`-Durchläufe für T02, T05, T07 und T08 haben
im selben Arbeitsschritt ("T0X review findings + ... tests", siehe
`git log`) bereits umfassende Pest-Feature-Tests für die jeweils eigene
Task ergänzt (z. B. Commits `2a2d9b2`, `bef54ab`, `4861fb0`, `32778f1`).
Diese Tests sind bereits Teil des Feature-Branches und laufen grün.

Diese Task (T13) bestand daher **nicht** im Neuschreiben der Dateien,
sondern in:

1. Vollständiger AC-für-AC-Verifikation (Mapping-Tabelle unten) gegen den
   tatsächlich implementierten Code (`AnamnesisTemplatePolicy.php`,
   `AnamnesisTemplateController.php`, `AnamnesisTemplateImportParser.php`,
   Requests, `AnamnesisTemplateResource.php`, `routes/api.php`) — nicht nur
   gegen `tasks.md`.
2. Identifikation von Lücken (keine gefunden, siehe unten).
3. Ausführung von `composer qa` und eines echten MySQL-Portabilitätstests.

Keine Testdatei musste ergänzt werden, da jedes Akzeptanzkriterium aus
T02/T05/T07/T08 bereits mindestens einen Testfall hat (siehe Mapping).
Es wurde **keine** Testdatei inhaltlich verändert — reine Verifikationstask.

## AC-Mapping: T02 (`AnamnesisTemplatePolicy` korrigieren)

| AC | Testfall | Datei |
|----|----------|-------|
| Admin: `GET /anamnesis-templates` → 200 | `admin can list anamnesis templates` | `AnamnesisTemplateApiTest.php:55` |
| Admin: `GET /anamnesis-templates/{id}` beliebige Vorlage → 200 | `admin can view any anamnesis template` | `AnamnesisTemplateApiTest.php:286` |
| Admin: `PUT`/`DELETE` eigene Default-Vorlage → 200/204 | `erlaubt dem admin das aktualisieren einer eigenen default-vorlage` / `... das loeschen einer eigenen default-vorlage` | `AnamnesisTemplateAuthorizationTest.php:19,34` |
| Admin: `PUT`/`DELETE` fremde Trainer-Vorlage → 403 | `admin cannot update template` / `admin cannot delete template` | `AnamnesisTemplateApiTest.php:637,668` |
| Trainer A ohne Freigabe auf private Vorlage von Trainer B → 403 | `lehnt den zugriff eines trainers ohne freigabe auf eine private vorlage eines anderen trainers ab` | `AnamnesisTemplateAuthorizationTest.php:48` |
| Trainer A mit Freigabe → 200 | `gewaehrt einem trainer mit freigabe lesezugriff auf eine private vorlage eines anderen trainers` | `AnamnesisTemplateAuthorizationTest.php:60` |
| Customer auf private Trainer-Vorlage → 403 | `lehnt den zugriff eines customers auf eine private trainer-vorlage ab` | `AnamnesisTemplateAuthorizationTest.php:74` |
| Customer auf Default-Vorlage → 200 | `gewaehrt einem customer lesezugriff auf eine default-vorlage` | `AnamnesisTemplateAuthorizationTest.php:86` |
| Trainer: `PUT`/`DELETE` auf freigegebene, fremde Vorlage → 403 | `lehnt das aktualisieren ...` / `lehnt das loeschen ... durch den freigegebenen trainer ab` | `AnamnesisTemplateAuthorizationTest.php:99,119` |
| Bestehende `index()`/`show()`-Tests bleiben grün | gesamte `AnamnesisTemplateApiTest.php` (46 Tests) läuft grün | `AnamnesisTemplateApiTest.php` |

## AC-Mapping: T05 (`import()`-Endpunkt + rollenbasierte Herkunft)

| AC | Testfall |
|----|----------|
| Admin-Import → 201, `trainer_id=null`, `is_default=true` | `erstellt beim admin-import eine default-vorlage ohne trainer-zuordnung` |
| Trainer-Import → 201, `trainer_id=<eigene ID>`, `is_default=false` | `erstellt beim trainer-import eine eigene, nicht-default vorlage` |
| Customer-Import → 403 | `weist den import fuer einen customer mit 403 zurueck` |
| Datei > 1 MB → 422 | `lehnt eine import-datei groesser als 1 mb mit einem validierungsfehler ab` |
| Ungültiges JSON → 422, keine 500er | `lehnt eine import-datei mit ungueltigem json-inhalt mit 422 und einer verstaendlichen meldung ab` |
| Keine Datei im Storage nach Request | `speichert die hochgeladene datei beim import nicht dauerhaft im storage` |
| Bestehender `store()`-Endpunkt funktioniert für Trainer und Admin | `erstellt ueber den bestehenden store-endpunkt weiterhin eine vorlage fuer den trainer` / `... nach dem refactoring auch fuer den admin eine vorlage` |
| `composer qa` grün | Prozess-AC, siehe QA-Ergebnisse unten (kein Testfall, sondern Pipeline-Lauf) |

(alle in `AnamnesisTemplateImportTest.php`, bis auf das letzte AC)

## AC-Mapping: T07 (Sync-Endpunkt für Freigaben)

| AC | Testfall |
|----|----------|
| Eigentümer setzt `trainerIds` → 200, persistiert | `erlaubt dem eigentuemer-trainer das setzen von trainerids und persistiert die freigabe` |
| Erneuter Aufruf ersetzt kompletten Satz | `ersetzt bei einem erneuten aufruf den kompletten freigabe-satz` |
| Fremder Trainer → 403 | `weist den sync-aufruf eines fremden trainers mit 403 zurueck` |
| `is_default`-Vorlage → 422 | `lehnt den sync-aufruf auf eine default-vorlage mit 422 ab` |
| Customer-/Admin-ID in `trainerIds` → 422 | `lehnt trainerids mit einer customer- oder admin-id mit einem validierungsfehler ab` |
| Admin (nicht Eigentümer) → 403 | `weist den sync-aufruf eines admins auf eine fremde trainer-vorlage mit 403 zurueck` |

(alle in `AnamnesisTemplateSharingTest.php`)

## AC-Mapping: T08 (Sichtbarkeitserweiterung `index()` + Resource)

| AC | Testfall |
|----|----------|
| Trainer B sieht freigegebene Vorlage in Liste | `zeigt trainer b eine ihm freigegebene vorlage von trainer a in der liste an` |
| Trainer C (ohne Freigabe) sieht sie nicht | `zeigt trainer c die vorlage nicht an wenn sie ihm nicht freigegeben wurde` |
| `sharedWithTrainerIds` für Eigentümer-Trainer bei `show()` | `enthaelt sharedwithtrainerids fuer den eigentuemer-trainer beim abruf einer einzelnen vorlage` |
| `sharedWithTrainerIds` auch für Admin | `enthaelt sharedwithtrainerids auch fuer einen admin beim abruf einer einzelnen vorlage` |
| Kein `sharedWithTrainerIds` für Nicht-Eigentümer | `enthaelt kein sharedwithtrainerids feld fuer einen freigegebenen, aber nicht-eigentuemer trainer` |
| Keine zusätzliche Query pro Zeile (N+1) | `fuehrt beim auflisten zu keiner zusaetzlichen query pro freigegebener vorlage` |

(alle in `AnamnesisTemplateSharingTest.php`, Abschnitt "T08")

Zusätzlich enthält `AnamnesisTemplateSharingTest.php` mehrere
Edge-Case-Tests, die über die reinen ACs hinausgehen (bereits von
früheren `dev-php`/Review-Durchläufen ergänzt, z. B. Duplikat-Schutz bei
mehrfach gesendeter `trainerId`, leeres `trainerIds`-Array löscht alle
Freigaben, Eigentümer kann sich selbst freigeben — als dokumentierter,
nicht blockierender Befund).

## Verifikation gegen den Code (keine Lücke gefunden)

Folgende Implementierungsdateien wurden gegen die Testdateien
gegengelesen, um Halluzination auszuschließen:

- `backend/app/Policies/AnamnesisTemplatePolicy.php`
- `backend/app/Http/Controllers/AnamnesisTemplateController.php`
  (`index()`, `store()`, `import()`, `createTemplateWithQuestions()`,
  `show()`, `update()`, `syncShares()`)
- `backend/app/Services/AnamnesisTemplateImportParser.php`
- `backend/app/Http/Requests/ImportAnamnesisTemplateRequest.php`
- `backend/app/Http/Requests/SyncAnamnesisTemplateSharesRequest.php`
- `backend/app/Http/Resources/AnamnesisTemplateResource.php`
- `backend/routes/api.php:152-155`

Ergebnis: Testassertions (HTTP-Status-Codes, Fehlermeldungs-Fragmente wie
`'JSON'`, Feldnamen `trainerIds`/`sharedWithTrainerIds`, Routen-Pfade)
stimmen exakt mit dem implementierten Verhalten überein. Keine Lücke, kein
Korrekturbedarf.

## QA-Ergebnisse

Ausgeführt in der Docker-Umgebung (`docker compose exec php ...`), PHP
8.4.23-Container, wie von den übrigen Tasks dieses Changes auch genutzt.

### `composer qa` (lint + stan + compat-check + pest)

- Exit-Code 0.
- Pest-Lauf: **972 passed (3042 assertions), 3 skipped**.
- Die 3 Skips sind die bereits vor diesem Change dokumentierten
  Concurrency-Tests (`InvoiceDunningRecorderConcurrencyTest`,
  `InvoicePaymentRecorderConcurrencyTest`), die eine echte MVCC-Datenbank
  brauchen — `phpunit.xml` setzt für normale Testläufe `DB_CONNECTION=sqlite`
  (`:memory:`), daher laufen sie dort als Skip, nicht als Fehler. Siehe
  "MySQL-Portabilitätstest" unten, wo dieselben 3 Tests unter MySQL real
  ausgeführt wurden.
- Lint (Pint) und PHPStan/Larastan: keine Fehler/Warnungen.
- `composer compat-check` (PHPCompatibility gegen `testVersion 8.2`): keine
  Verstöße in den drei T13-Testdateien oder im sonstigen Diff dieses
  Changes.

### Gezielter Lauf der drei T13-Zieldateien

```
vendor/bin/pest tests/Feature/AnamnesisTemplateAuthorizationTest.php \
  tests/Feature/AnamnesisTemplateImportTest.php \
  tests/Feature/AnamnesisTemplateSharingTest.php
```

→ **39 passed (120 assertions)**: 8 (Authorization) + 11 (Import) + 20
(Sharing).

### MySQL-Portabilitätstest (DB-kritisch wegen T01, `CLAUDE.md` Abschnitt 7.1)

Wie bereits in `task-T01.notes.md` dokumentiert, existiert
`docker-compose.mysql.yml` **nicht** im Repository — nur
`docker-compose.yml` (Postgres). Gleiches, bereits etabliertes Vorgehen
wiederholt:

1. Einmaliger, nicht committeter `mysql:8.0`-Container
   (`dog-school-app-mysql-test`) im selben Docker-Netzwerk wie der
   Projekt-`php`-Container (`dog-school-app_dog-school-network`) gestartet,
   `MYSQL_DATABASE=dog_school_test`, `MYSQL_USER=test_user`/`test_password`.
2. `php artisan migrate:fresh --force` mit `DB_CONNECTION=mysql` +
   passenden `DB_HOST`/`DB_PORT`/`DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD`
   als Env-Override auf den bestehenden `php`-Container → **51 Migrationen
   fehlerfrei**, inkl. `anamnesis_template_shares` aus T01.
3. `composer test` mit denselben MySQL-Env-Overrides (überschreibt
   `phpunit.xml`s `DB_CONNECTION=sqlite`, da echte Prozess-Env-Variablen
   ohne `force="true"` in der XML-Konfiguration Vorrang haben) →
   **975 passed (3056 assertions), 0 skipped**. Die 3 zuvor unter SQLite
   übersprungenen Concurrency-Tests liefen unter MySQL vollständig und
   grün durch (echte MVCC-Zeilensperren).
4. Container nach dem Test entfernt (`docker rm -f
   dog-school-app-mysql-test`), keine neuen Dateien im Repo angelegt.

**Fazit:** DB-Portabilitäts-AC transparent und ehrlich verifiziert, exakt
nach dem in `task-T01.notes.md` etablierten Muster — keine Erfindung einer
nicht existierenden `docker-compose.mysql.yml`.

## Offene Punkte / Hinweise an Architekt

- Die in `task-T01.notes.md` bereits gemeldete Tooling-Lücke (fehlende
  `docker-compose.mysql.yml`) besteht weiterhin und wurde für T13 erneut
  manuell umgangen. Weiterhin als eigener Triage-/Folge-Eintrag empfohlen,
  damit künftige DB-kritische Tasks nicht jedes Mal einen Ad-hoc-Container
  von Hand aufsetzen müssen.
- Keine inhaltlichen Testlücken gefunden; T13 war im Kern eine
  Verifikations- und Dokumentationsaufgabe, da T02/T05/T07/T08 ihre Tests
  bereits im jeweils eigenen Task-Durchlauf mitgeliefert haben.
