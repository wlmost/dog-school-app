# Test-Report: T05

**Status:** alle-gruen

## Hinweis zum Kontext

Laut `task-T05.notes.md` wurden die 8 Akzeptanzkriterien des Entwicklers nur
über einen temporären, bereits gelöschten Smoke-Test
(`tests/Feature/_T05SmokeTest.php`) verifiziert — es existierte bislang
**keine** permanente Testdatei für `POST /api/v1/anamnesis-templates/import`.
`tasks.md` ordnet die dauerhafte Abdeckung formal T13 zu. Da dies der
sicherheitsrelevante Kernendpunkt des gesamten Changes ist, wurde die
permanente Testdatei bereits jetzt angelegt, nicht erst bei T13.

## Hinzugefügte / geänderte Tests

- `backend/tests/Feature/AnamnesisTemplateImportTest.php` (neu): 11 neue Testfälle.
  Keine bestehende Testdatei wurde geändert.

## Akzeptanzkriterien-Abdeckung (T05)

- [x] Admin lädt valide JSON-Datei hoch → HTTP 201, `trainer_id = null`,
      `is_default = true` — getestet in
      `AnamnesisTemplateImportTest.php::erstellt beim admin-import eine
      default-vorlage ohne trainer-zuordnung`
- [x] Trainer lädt valide JSON-Datei hoch → HTTP 201, `trainer_id = <eigene
      ID>`, `is_default = false` — getestet in
      `AnamnesisTemplateImportTest.php::erstellt beim trainer-import eine
      eigene, nicht-default vorlage`
- [x] Customer lädt JSON-Datei hoch → HTTP 403 — getestet in
      `AnamnesisTemplateImportTest.php::weist den import fuer einen customer
      mit 403 zurueck` (inkl. Regressionsschutz: Vorlage wird nicht angelegt)
- [x] Datei > 1 MB → HTTP 422 (Validierungsfehler auf `file`) — getestet in
      `AnamnesisTemplateImportTest.php::lehnt eine import-datei groesser als
      1 mb mit einem validierungsfehler ab` (`UploadedFile::fake()->create('template.json',
      1025)`, 1025 KB > 1024 KB = 1 MB)
- [x] Datei mit ungültigem JSON-Inhalt → HTTP 422 mit verständlicher
      Fehlermeldung, keine 500er — getestet in
      `AnamnesisTemplateImportTest.php::lehnt eine import-datei mit
      ungueltigem json-inhalt mit 422 und einer verstaendlichen meldung ab`
      (prüft explizit `assertStatus(422)`, `status() !== 500` und
      nicht-leere, auf "JSON" verweisende `message`)
- [x] Nach dem Request existiert keine Datei im Storage — getestet in
      `AnamnesisTemplateImportTest.php::speichert die hochgeladene datei beim
      import nicht dauerhaft im storage` (`Storage::fake('local')` und
      `Storage::fake('public')`, `allFiles()` jeweils leer nach einem
      erfolgreichen Import)
- [x] `POST /anamnesis-templates` (bestehender Endpunkt) funktioniert
      weiterhin für Trainer und neu auch für Admin (201, korrekte
      `trainer_id`/`is_default`) — getestet in
      `AnamnesisTemplateImportTest.php::erstellt ueber den bestehenden
      store-endpunkt weiterhin eine vorlage fuer den trainer` und
      `::erstellt ueber den bestehenden store-endpunkt nach dem refactoring
      auch fuer den admin eine vorlage` (ergänzt die bereits bestehende
      Abdeckung in `AnamnesisTemplateApiTest.php`)
- [x] `composer qa` (lint + stan + compat-check + pest) läuft grün — siehe
      Ausführungs-Ergebnis unten.

## Zusätzlich abgedeckt (über die 8 AC hinaus)

- Valides JSON, aber fehlendes Pflichtfeld `name` (falsches Schema) → 422,
  keine 500er, keine angelegte Vorlage (`::lehnt eine valide json-datei mit
  fehlendem pflichtfeld name beim import ab`).
- Fehlendes `file`-Feld im Request → 422 mit `assertJsonValidationErrors(['file'])`.
- Import ohne `questions`-Feld im JSON legt 0 Fragen an (Grenzwert "keine
  Fragen").

## Ausführungs-Ergebnis

Ausgeführt in der Docker-Umgebung (`docker compose exec php ...`).

Neue Testdatei isoliert:
```
PASS  Tests\Feature\AnamnesisTemplateImportTest
 ✓ it erstellt beim admin-import eine default-vorlage ohne trainer-zuordnung
 ✓ it erstellt beim trainer-import eine eigene, nicht-default vorlage
 ✓ it weist den import fuer einen customer mit 403 zurueck
 ✓ it lehnt eine import-datei groesser als 1 mb mit einem validierungsfehler ab
 ✓ it lehnt eine import-datei mit ungueltigem json-inhalt mit 422 und einer verstaendlichen meldung ab
 ✓ it lehnt eine valide json-datei mit fehlendem pflichtfeld name beim import ab
 ✓ it speichert die hochgeladene datei beim import nicht dauerhaft im storage
 ✓ it erstellt ueber den bestehenden store-endpunkt weiterhin eine vorlage fuer den trainer
 ✓ it erstellt ueber den bestehenden store-endpunkt nach dem refactoring auch fuer den admin eine vorlage
 ✓ it fehlendes file-feld beim import wird als validierungsfehler abgelehnt
 ✓ it legt beim import keine fragen fuer eine vorlage ohne questions-feld im json an

Tests:    11 passed (41 assertions)
Duration: 0.67s
```

Volle Suite (`composer qa` = Pint --test + PHPStan/Larastan Level 5 +
PHPCompatibility `compat-check` gegen PHP 8.2 + `vendor/bin/pest`):
```
Pint (lint)        → keine Diffs, grün
PHPStan (stan)      → [OK] No errors
compat-check        → keine Verstöße gegen PHP-8.2-Ziel
Pest (composer test):
  Tests:    3 skipped, 952 passed (2978 assertions)
  Duration: 33.94s
```
Die 3 `skipped`/`WARN`-Fälle sind vorbestehende, dokumentierte
SQLite-Concurrency-Skips (`InvoiceDunningRecorderConcurrencyTest`,
`InvoicePaymentRecorderConcurrencyTest` — "Benötigt eine echte
MVCC-Datenbank (PostgreSQL/MySQL)"), unabhängig von T05, unverändert.

## Fehler

Keine. Alle neuen und bestehenden Tests sind grün.

## Annahmen / Hinweise

- Die Testdatei wurde unter `tests/Feature/` (nicht `tests/Feature/Api/`)
  angelegt — exakter Pfad war von der Aufgabenstellung vorgegeben und
  entspricht dem Precedent von `AnamnesisTemplateApiTest.php`,
  `AnamnesisTemplateAuthorizationTest.php` (ebenfalls `tests/Feature/`,
  Group `api`), statt dem in `TESTING.md` Abschnitt 7.1 tabellierten
  `Api/`-Unterordner. Boy-Scout-Regel greift hier nicht (neue Datei), aber
  Konsistenz mit den direkten Geschwister-Dateien zur gleichen Capability
  wurde höher gewichtet als die strikte Tabellen-Zuordnung.
- `max`-Validierung für Dateigrößen arbeitet in Kilobyte; `UploadedFile::fake()->create('template.json',
  1025)` erzeugt eine 1025-KB-Datei, die knapp über der konfigurierten
  `max:1024`-Regel (1 MB) liegt — bewusst knapp über der Grenze gewählt,
  kein Test auf die exakte Untergrenze (1024 KB akzeptiert), da das nicht
  in den 8 AC von T05 gefordert ist; `AnamnesisTemplateApiTest.php` /
  `AnamnesisTemplateImportParserTest.php` decken Grenzwerte bereits an
  anderer Stelle für `questions.max:100` ab.
- T13 ist weiterhin für die vollständige, übergreifende Abdeckung aller
  AC aus T02/T05/T07/T08 zuständig; diese Datei deckt ausschließlich T05
  ab und kann von T13 um weitere Szenarien ergänzt werden (z. B.
  Kombination Import + Sharing), ohne dass Dopplungen zu bereinigen wären.
