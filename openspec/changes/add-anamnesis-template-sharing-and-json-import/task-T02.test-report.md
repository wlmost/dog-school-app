# Test-Report: T02

**Status:** alle-gruen

## Hintergrund

Laut `task-T02.review.md` ("Sollte"-Befund) wurden die drei
sicherheitskritischsten Szenarien von T02 — AC 6 (Freigabe gewährt
Lesezugriff), AC 7 (Customer wird auf private Vorlage abgelehnt) und
AC 8 (Freigabe gewährt kein Update/Delete) — bislang ausschließlich
über eine temporäre, nie committete Testdatei (`_T02VerificationTest.php`,
siehe `task-T02.notes.md`) verifiziert und existierten in **keiner**
dauerhaften Form im Repo. Diese Lücke wird mit diesem Report geschlossen.

## Hinzugefügte / geänderte Tests

- `backend/tests/Feature/AnamnesisTemplateAuthorizationTest.php` (neu):
  8 neue Testfälle, Gruppe `api, anamnesis` (Pfad-Konvention von
  `AnamnesisTemplateApiTest.php` übernommen, das als bestehendes
  Pendant ebenfalls direkt in `tests/Feature/` statt `tests/Feature/Api/`
  liegt — `tasks.md` schreibt zudem exakt diesen Dateipfad für T13 vor).
  Keine bestehende Testdatei wurde verändert; `AnamnesisTemplateApiTest.php`
  deckt die übrigen fünf T02-Akzeptanzkriterien (Admin-Liste/-Einzelansicht,
  Admin-403 auf fremde Vorlage) bereits sauber ab und musste nicht
  ergänzt werden.

## Akzeptanzkriterien-Abdeckung (T02, alle 8 funktionalen Kriterien)

- [x] Admin: `GET /anamnesis-templates` → 200 — getestet in
      `AnamnesisTemplateApiTest.php::admin can list anamnesis templates`
      (bereits vorhanden, Zeile 55).
- [x] Admin: `GET /anamnesis-templates/{id}` → 200 — getestet in
      `AnamnesisTemplateApiTest.php::admin can view any anamnesis template`
      (bereits vorhanden, Zeile 185).
- [x] Admin: `PUT`/`DELETE` auf eigene Default-Vorlage → 200/204 — **neu**
      getestet in
      `AnamnesisTemplateAuthorizationTest.php::erlaubt dem admin das aktualisieren einer eigenen default-vorlage`
      und `::erlaubt dem admin das loeschen einer eigenen default-vorlage`.
- [x] Admin: `PUT`/`DELETE` auf fremde Trainer-Vorlage → 403 — getestet in
      `AnamnesisTemplateApiTest.php::admin cannot update template` (Zeile 466)
      und `::admin cannot delete template` (Zeile 497, bereits vorhanden).
- [x] Trainer A ohne Freigabe auf private Vorlage von Trainer B → 403 —
      **neu** getestet in
      `AnamnesisTemplateAuthorizationTest.php::lehnt den zugriff eines trainers ohne freigabe auf eine private vorlage eines anderen trainers ab`.
- [x] Trainer A mit Freigabe (via `sharedWithTrainers`) → 200 — **neu**
      getestet in
      `AnamnesisTemplateAuthorizationTest.php::gewaehrt einem trainer mit freigabe lesezugriff auf eine private vorlage eines anderen trainers`.
- [x] Customer: private Trainer-Vorlage → 403, Default-Vorlage → 200 —
      **neu** getestet in
      `AnamnesisTemplateAuthorizationTest.php::lehnt den zugriff eines customers auf eine private trainer-vorlage ab`
      und `::gewaehrt einem customer lesezugriff auf eine default-vorlage`.
- [x] Trainer mit Freigabe darf NICHT `PUT`/`DELETE` (403, Freigabe = nur
      Lesezugriff) — **neu** getestet in
      `AnamnesisTemplateAuthorizationTest.php::lehnt das aktualisieren einer freigegebenen vorlage durch den freigegebenen trainer ab`
      und `::lehnt das loeschen einer freigegebenen vorlage durch den freigegebenen trainer ab`.
- [x] Bestehende `index()`/`show()`-Tests bleiben grün bzw. wurden bewusst
      angepasst — verifiziert durch vollständigen Lauf von
      `AnamnesisTemplateApiTest.php` (29/29 grün) und der gesamten Suite
      (siehe unten).

## Ausführungs-Ergebnis

Docker-Container `dog-school-php`, `docker compose exec php artisan test`
und `docker compose exec php composer qa`:

```
PASS  Tests\Feature\AnamnesisTemplateAuthorizationTest
 ✓ it erlaubt dem admin das aktualisieren einer eigenen default-vorlage      0.04s
 ✓ it erlaubt dem admin das loeschen einer eigenen default-vorlage           0.02s
 ✓ it lehnt den zugriff eines trainers ohne freigabe auf eine private ...   0.02s
 ✓ it gewaehrt einem trainer mit freigabe lesezugriff auf eine private ...  0.02s
 ✓ it lehnt den zugriff eines customers auf eine private trainer-vorlage ab 0.02s
 ✓ it gewaehrt einem customer lesezugriff auf eine default-vorlage          0.02s
 ✓ it lehnt das aktualisieren einer freigegebenen vorlage durch ...         0.02s
 ✓ it lehnt das loeschen einer freigegebenen vorlage durch ...              0.02s

Tests: 8 passed (15 assertions)
```

```
PASS  Tests\Feature\AnamnesisTemplateApiTest        (29 passed)
PASS  Tests\Feature\AnamnesisTemplateAuthorizationTest  (8 passed)
PASS  Tests\Feature\Domain\AnamnesisTemplateShareTest   (11 passed)

Tests: 49 passed (164 assertions)
```

Vollständiger `composer qa` (Pint, PHPStan/Larastan, PHPCompatibility
`compat-check`, Pest) im `php`-Container, Exit-Code 0:

```
Tests:    3 skipped, 920 passed (2894 assertions)
Duration: 33.30s
```

Die 3 `skipped` (`WARN`) sind vorbestehende, von diesem Change unabhängige
Concurrency-Tests (`InvoiceDunningRecorderConcurrencyTest`,
`InvoicePaymentRecorderConcurrencyTest`), die laut eigenem Hinweistext eine
echte MVCC-Datenbank (Postgres/MySQL) statt der SQLite-Testsuite benötigen
— bereits in `task-T02.notes.md` dokumentiert, nicht durch diese Test-Task
verursacht oder verändert.

Lint, Stan und Compat-Check liefen im selben `composer qa`-Durchlauf
ebenfalls fehlerfrei (Exit-Code 0 des Gesamtlaufs).

## Fehler

Keine. Alle Tests grün, keine Produktivcode-Änderungen nötig oder
vorgenommen.

## Anmerkungen

- Die neuen Tests verwenden ausschließlich Factory-States
  (`User::factory()->admin()/->trainer()/->customer()`,
  `AnamnesisTemplate::factory()->create([...])`) gemäß `TESTING.md`
  Abschnitt 3.1, keine Magic-String-Rollen.
- `sharedWithTrainers()->attach(...)` wird analog zum bestehenden
  `AnamnesisTemplateShareTest.php` (T06) verwendet, um den
  Freigabe-Zustand aufzubauen.
- HTTP-Assertions durchgängig Laravel-Style (`assertOk()`,
  `assertForbidden()`, `assertNoContent()`), DB-Zustand über
  `assertDatabaseHas()`/`assertDatabaseMissing()` — keine
  `expect($response->status())`-Verstöße.
- Die MySQL-Portabilitäts-Prüfung (`docker-compose.mysql.yml`) wurde für
  diesen rein Eloquent-basierten Policy-Test nicht erneut ausgeführt, da
  T02 keine SQL-/Migrations-Änderung enthält und bereits in T01 separat
  gegen MySQL verifiziert wurde (siehe `task-T01.test-report.md`); die
  neuen Tests nutzen ausschließlich Eloquent-Relationen
  (`sharedWithTrainers()->attach()`), kein raw SQL.
