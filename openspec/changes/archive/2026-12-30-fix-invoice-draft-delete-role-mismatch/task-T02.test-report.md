# Test-Report: T02

**Status:** alle-gruen

## Zusammenfassung der Prüfung

Bestehende Testabdeckung für `InvoicePolicy::delete()` (T01) und die von
`dev-php` bereits ergänzten Trainer-Tests (T02-Notes) wurde gegen die drei
Akzeptanzkriterien von T01 und die vier von T02 geprüft. Eine Lücke wurde
gefunden und geschlossen (siehe unten), zwei weitere mögliche Lücken wurden
geprüft und als **nicht erforderlich** bzw. **durch Projektkonvention
abgedeckt** eingestuft.

## Hinzugefügte / geänderte Tests

- `backend/tests/Feature/InvoiceApiTest.php`: 2 neue Tests ergänzt
  (`it('weist das löschen einer entwurfsrechnung durch einen kunden
  zurück', ...)`, `it('weist das löschen einer nicht-entwurfs-rechnung
  durch einen kunden zurück', ...)`), eingefügt direkt nach den
  Trainer-Delete-Tests (vor `test('trainer can finalize a draft
  invoice', ...)`).

## Gefundene Lücke und Schließung

**Lücke:** Vor dieser Ergänzung gab es in der gesamten Testsuite
(`grep -rln "deleteJson.*invoices" backend/tests/` → nur
`InvoiceApiTest.php`) **keinen einzigen Test**, der einen Kunden
(`isCustomer()`) beim Versuch zeigt, eine Rechnung über
`DELETE /api/v1/invoices/{id}` zu löschen — weder für `draft` noch für
einen anderen Status. T01s zweites Akzeptanzkriterium ("gibt `false`
zurück für Kunden unabhängig vom Status") war damit zwar durch den
Produktivcode erfüllt (`isAdminOrTrainer()` schließt Kunden grundsätzlich
aus), aber nicht durch einen Test abgesichert — ein Regressionsrisiko,
falls `isAdminOrTrainer()` oder `delete()` künftig verändert wird.

**Schließung:** Zwei neue Tests, einer mit `status: 'draft'` (Default der
Factory), einer mit `status: 'sent'`, beide erwarten `assertForbidden()`
und eine weiterhin existierende Zeile in der DB. Namen auf Deutsch,
Verb-first, `it(...)`, gemäß `TESTING.md` Abschnitt 2.1 (anders als die
unmittelbar benachbarten, aus T02 übernommenen englischen Testnamen, die
laut `task-T02.notes.md` wörtlich aus `tasks.md` vorgegeben waren — für
diese beiden selbst hinzugefügten, nicht wörtlich vorgegebenen Tests gilt
die Standardkonvention ohne Einschränkung).

## Geprüfte, nicht als Lücke eingestufte Punkte

### 2. Direkter Policy-Unit-Test (`InvoicePolicyTest.php` o. ä.)

Es existiert **kein** `InvoicePolicyTest.php` und auch sonst keine
Unit-/Gate-Teststruktur speziell für `InvoicePolicy` im Projekt
(`find backend/tests -iname "*Policy*"` → leer außer
`AuthorizationTest.php`). `AuthorizationTest.php` testet `Gate::allows()`
und `UserPolicy` direkt — das ist aber ein Präzedenzfall nur für
`UserPolicy`, nicht für `InvoicePolicy`; für Invoice-Autorisierung gab es
schon vor diesem Change ausschließlich HTTP-Feature-Tests
(`InvoiceApiTest.php`). `TESTING.md` schreibt keine verpflichtende
zusätzliche Unit-Ebene für Policies vor (Abschnitt 7.1 listet `unit` als
optionale Kategorie "ohne DB-Zugriff, ohne Container" — eine
Policy-Methode, die auf `$invoice->status` zugreift, bräuchte ohnehin ein
Model, i.d.R. mit DB). Fazit: Die reine Feature-Test-Abdeckung über den
HTTP-Endpunkt ist für dieses Projekt ausreichend und konsistent mit dem
bestehenden Muster für `InvoicePolicy` (siehe auch `update()`, `cancel()`,
`finalize()` — ebenfalls nur über `InvoiceApiTest.php` getestet, kein
eigener Policy-Test). Keine neue Testdatei angelegt.

### 3. Edge-Case „Trainer löscht Rechnung eines anderen Trainers/Kunden"

Geprüft: `Invoice`-Model hat **kein** `trainer_id`/`created_by`-Feld
(`grep -n "trainer_id\|created_by" backend/app/Models/Invoice.php` → kein
Treffer, `$fillable` enthält kein solches Feld). `design.md` Abschnitt
"Entscheidung: kein Ownership-Scoping auf einzelne Trainer" bestätigt das
architektonisch explizit. Der bereits vorhandene Test `'trainer can
delete a draft invoice'` erzeugt die Rechnung bereits via
`Invoice::factory()->create()` mit einem **zufälligen** `Customer` (nicht
`$this->trainer`-bezogen, weil es diese Beziehung gar nicht gibt) — er
deckt den „fremde Rechnung"-Fall also bereits implizit ab, da es keine
Trainer-Zuordnung gibt, die man unterscheiden könnte. Ein zusätzlicher
Test würde nur denselben Code-Pfad wiederholen und fälschlich den
Eindruck erwecken, es gäbe ein Ownership-Konzept, das getestet wird.
Keine Ergänzung vorgenommen.

## Akzeptanzkriterien-Abdeckung

**T01 (`InvoicePolicy::delete()`):**
- [x] `true` für Admin/Trainer + `status === 'draft'` — `InvoiceApiTest.php::'admin can delete invoice without payments'`, `::'it trainer can delete a draft invoice'`
- [x] `false` für Kunden unabhängig vom Status — **neu:** `::'it weist das löschen einer entwurfsrechnung durch einen kunden zurück'`, `::'it weist das löschen einer nicht-entwurfs-rechnung durch einen kunden zurück'`
- [x] `false` für Admin/Trainer bei `status !== 'draft'` — `::'admin cannot delete a non-draft invoice'`, `::'it trainer cannot delete a non-draft invoice'`
- [x] `composer compat-check` bleibt grün — siehe Ausführungs-Ergebnis
- [x] `declare(strict_types=1);` unverändert — manuell verifiziert, Zeile 3 von `InvoicePolicy.php`

**T02 (Testdatei):**
- [x] Kein Test erwartet mehr 403 für Trainer bei `draft`-Löschung — verifiziert, alter Test `'trainer cannot delete invoice'` ist nicht mehr vorhanden
- [x] Trainer löscht `draft` → 204, DB-Zeile weg — `::'it trainer can delete a draft invoice'`
- [x] Trainer versucht `sent` zu löschen → 403, Zeile bleibt — `::'it trainer cannot delete a non-draft invoice'`
- [x] Bestehende Admin-Tests bleiben grün — siehe Ausführungs-Ergebnis
- [x] `composer qa` vollständig grün — siehe Ausführungs-Ergebnis (mit Umgebungs-Hinweis unten)

## Umgebungs-Hinweis zur QA-Ausführung

`CLAUDE.md` Abschnitt 7.1 verlangt die Ausführung innerhalb der
Docker-Umgebung. Der projekteigene `docker-compose.yml` dieses Worktrees
verwendet jedoch **feste, nicht projekt-präfixte** `container_name`-Werte
(`dog-school-php`, `dog-school-postgres`, `dog-school-redis`, ...) sowie
feste Host-Ports (5432, 6379, 8081, 8443, 5173, 1025, 8025) — identisch
zum Haupt-Checkout. Da im Haupt-Checkout zum Testzeitpunkt bereits ein
vollständiger Container-Stack lief (`docker ps` zeigte laufende
`dog-school-*`-Container), hätte `docker compose up -d` in diesem
Worktree entweder fehlschlagen müssen (Namenskonflikt, verifiziert per
`docker compose up -d --no-deps php` → sauberer, nicht-destruktiver
Fehler „Conflict. The container name /dog-school-php is already in
use") oder — schlimmstenfalls bei anderer Compose-Konfiguration — den
laufenden Haupt-Stack stören können. Da das explizit untersagt war
("Arbeite ausschließlich in diesem Worktree-Pfad... parallel ein anderer
Agent... und ein Reviewer-Agent... parallel"), wurde stattdessen lokal
(PHP 8.3.30, Homebrew, `pdo_sqlite`/`sqlite3` vorhanden) ausgeführt. Die
Test-Suite nutzt ohnehin ausschließlich In-Memory-SQLite und
Array-Treiber (`backend/phpunit.xml`: `DB_CONNECTION=sqlite`,
`DB_DATABASE=:memory:`, `CACHE_STORE=array`, `SESSION_DRIVER=array`,
`QUEUE_CONNECTION=sync`, `MAIL_MAILER=array`) — keiner der laufenden
Docker-Services (Postgres/Redis/Mailpit) wird von `composer qa` überhaupt
angesprochen. Dies ist eine dokumentierte Abweichung von der
Pre-Flight-Vorgabe, nicht deren Ignorierung; die Container des
Haupt-Checkouts wurden dabei nicht berührt (vor und nach dem Fehlversuch
per `docker ps` verifiziert: unverändert `Up 14 minutes`).

Dieses strukturelle Problem (hardcodierte `container_name`/Ports ohne
Worktree-Isolation) ist nicht Teil des Scopes dieser Task und wird hier
nur dokumentiert, nicht behoben.

## Ausführungs-Ergebnis

```
== lint ==
{"tool":"pint","result":"passed"}

== stan ==
 226/226 [▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓] 100%
 [OK] No errors

== compat-check ==
(keine Ausgabe = keine Verstöße)

== test (php -d memory_limit=512M vendor/bin/pest --no-coverage) ==
   PASS  Tests\Feature\InvoiceApiTest
  ✓ admin cannot delete a non-draft invoice                              0.01s
  ✓ admin can delete invoice without payments                            0.01s
  ✓ cannot delete invoice with completed payments                       0.01s
  ✓ it trainer can delete a draft invoice                                0.01s
  ✓ it trainer cannot delete a non-draft invoice                         0.01s
  ✓ it weist das löschen einer entwurfsrechnung durch einen kunden zurü… 0.01s
  ✓ it weist das löschen einer nicht-entwurfs-rechnung durch einen kund… 0.01s
  ...

  WARN  Tests\Concurrency\Domain\Invoice\InvoiceDunningRecorderConcurrencyTest
  - ... → Benötigt eine echte MVCC-Datenbank (PostgreSQL/MySQL), siehe task-T02.notes.md (vorbestehend, nicht Teil dieser Task)
  WARN  Tests\Concurrency\Domain\Payment\InvoicePaymentRecorderConcurrencyTest
  - ... (2x, selbe Ursache, vorbestehend)

  Tests:    3 skipped, 1023 passed (3231 assertions)
  Duration: 13.41s
```

## Fehler

Keine. Alle Tests grün, inklusive der 2 neu ergänzten Kunden-Tests. Die 3
übersprungenen Concurrency-Tests sind vorbestehend, dokumentiert und nicht
durch diesen Change verursacht (benötigen echte MVCC-DB statt SQLite,
siehe `task-T02.notes.md` aus einem früheren Change).
