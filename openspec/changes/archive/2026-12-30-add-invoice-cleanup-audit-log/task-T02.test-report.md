# Test-Report: T01–T04 (Cross-Cutting-Review, abgelegt als T02-Report)

**Status:** alle-gruen

> Hinweis: Dieser Report deckt — wie beauftragt — gezielt Cross-Task-Lücken
> über alle vier Tasks (T01–T04) ab, wird aber gemäß Vorgabe unter dem
> Dateinamen `task-T02.test-report.md` abgelegt, da der Schwerpunkt der
> Ergänzungen im Backend-Cleanup-Endpunkt (T02) liegt.

## Geprüfte Bereiche

1. Atomarität bei Fehler zwischen Log-Erstellung und Rechnungs-Löschung
2. Verwaiste Verknüpfungen Ende-zu-Ende (Storno **und** Mahngebühr gleichzeitig)
3. Frontend-Backend-Vertrag (`invoiceCleanup.ts` vs. `InvoiceCleanupCandidateResource`)
4. Autorisierungs-Lücke Trainer (403)
5. Vollständige QA-Suite (Backend `composer qa`-Äquivalent + Frontend)

## Befunde

### 1. Atomarität — Lücke gefunden, ergänzt

Vor meiner Ergänzung gab es **keinen** Test, der einen echten
Fehlerfall zwischen `InvoiceDeletionLog::create()` und
`$invoice->delete()` innerhalb der `DB::transaction()` in
`InvoiceCleanupController::destroy()` (`backend/app/Http/Controllers/Api/InvoiceCleanupController.php:88-108`)
simuliert. Die acht Bestandstests in `InvoiceCleanupApiTest.php` prüfen
nur den Erfolgsfall und die Validierungs-/Autorisierungsfehler — keiner
erzwingt einen Fehler *innerhalb* der Transaktion.

**Ergänzt:** neuer Test, der per `Invoice::deleting(...)`-Event-Hook
(Eloquent-Lifecycle-Event, feuert innerhalb von `$invoice->delete()`,
also exakt zwischen Log-Erstellung und abgeschlossener Löschung) eine
`RuntimeException` wirft, und prüft, dass **weder** die Rechnung
gelöscht **noch** der Log-Eintrag persistiert wurde (echter
Rollback-Nachweis, nicht nur Code-Lesen). Pattern ist am bestehenden
Projekt-Idiom orientiert (`backend/tests/Feature/InvoiceApiTest.php:552-556`,
`withoutExceptionHandling()` + `expect(fn () => ...)->toThrow(...)`).

### 2. Verwaiste Verknüpfungen Ende-zu-Ende — Lücke bestätigt, ergänzt

Der bestehende Test „protokolliert die verknüpfte stornorechnung …"
deckte **nur** den Stornorechnung-Fall ab (wie vom Entwickler in
`task-T02.notes.md` bereits selbst dokumentiert: „Den … 404-Test gibt
es nicht mehr" bezog sich auf etwas anderes, aber die
Mahngebühren-Fall-Lücke war tatsächlich vorhanden — kein Test erzeugte
gleichzeitig eine Stornorechnung **und** ein Mahngebühren-Dokument für
dieselbe zu löschende Rechnung).

**Ergänzt:** neuer Test, der eine Rechnung mit **beiden** verknüpften
Dokumenten gleichzeitig anlegt (`document_type = 'cancellation'` und
`document_type = 'dunning_fee'`, beide mit `original_invoice_id` auf
die Zielrechnung), die Löschung durchführt und prüft:
- `InvoiceDeletionLog::linked_cancellation_invoice_id` enthält die
  korrekte ID der Stornorechnung,
- `InvoiceDeletionLog::linked_dunning_fee_invoice_ids` enthält die
  korrekte ID des Mahngebühren-Dokuments (als Array),
- beide Dokumente bleiben in der `invoices`-Tabelle bestehen, jeweils
  mit `original_invoice_id = null` (Nachweis der `nullOnDelete()`-Semantik
  für beide Fälle gleichzeitig, nicht nur isoliert).

### 3. Frontend-Backend-Vertrag — kein Befund

`frontend/src/api/invoiceCleanup.ts:28-45` (`InvoiceCleanupCandidate`)
direkt gegen `backend/app/Http/Resources/InvoiceCleanupCandidateResource.php:32-69`
(`toArray()`) geprüft, Feld für Feld:

| Feld (Resource)          | Feld (TS-Interface)       | Übereinstimmung |
|---------------------------|----------------------------|------------------|
| `id`                       | `id: number`                | ✓ |
| `customerId`               | `customerId: number`        | ✓ |
| `invoiceNumber`             | `invoiceNumber: string`     | ✓ |
| `status`                    | `status: string`            | ✓ |
| `documentType`              | `documentType: 'cancellation' \| 'dunning_fee' \| null` | ✓ (Spalte liefert nur diese drei Werte, siehe `Invoice.php:135-151`) |
| `totalAmount` (float-cast)  | `totalAmount: number`       | ✓ |
| `issueDate` (`toDateString()`) | `issueDate: string`      | ✓ |
| `dueDate` (`toDateString()`)   | `dueDate: string`        | ✓ (Spalte `due_date` nicht nullable, `create_invoices_table.php:21`) |
| `notes`                      | `notes: string \| null`     | ✓ |
| `createdAt` (`toISOString()`) | `createdAt: string`       | ✓ |
| `customer` (`CustomerResource`, viele Felder) | `customer: { id, user: { id, fullName, email } }` | ✓ als **bewusste Teilmenge** (TS-Kommentar `invoiceCleanup.ts:4-10` dokumentiert das explizit; `id`/`user.id`/`user.fullName`/`user.email` existieren alle 1:1 in `CustomerResource.php`/`UserResource.php`) |
| `paymentsCount`             | `paymentsCount: number`     | ✓ |
| `paymentsTotal`             | `paymentsTotal: number`     | ✓ |
| `dunningsCount`             | `dunningsCount: number`     | ✓ |
| `hasCancellationInvoice`    | `hasCancellationInvoice: boolean` | ✓ |
| `dunningFeeInvoiceIds` (`pluck('id')->all()`, nie `null`) | `dunningFeeInvoiceIds: number[]` | ✓ |

Kein Mismatch gefunden. Kein zusätzlicher Test nötig — die bestehenden
Vitest-Mocks in `invoiceCleanup.test.ts` verwenden bereits exakt diese
Feldnamen (`makeCandidate()`, `invoiceCleanup.test.ts:16-39`).

### 4. Autorisierungs-Lücke Trainer — bereits abgedeckt, kein Befund

Beide Endpunkte haben bereits dedizierte Trainer-Tests:
- `it('verbietet trainer und kunde den zugriff auf die bereinigungsliste', …)`
  (`InvoiceCleanupApiTest.php:66-74`) — `GET .../cleanup-candidates` → 403 für Trainer.
- `it('verbietet trainer und kunde das endgültige löschen über die bereinigungsseite', …)`
  (`InvoiceCleanupApiTest.php:110-129`) — `DELETE .../cleanup` → 403 für Trainer, Rechnung bleibt bestehen.

Beide verwenden `User::factory()->trainer()->create()` (Factory-State,
keine Magic Strings). Kein zusätzlicher Test nötig.

## Hinzugefügte Tests

- `backend/tests/Feature/Api/InvoiceCleanupApiTest.php`: 2 neue Cases
  (Gruppe `api, invoice`, unverändert übernommen):
  1. `it('protokolliert stornorechnung und mahngebühren-dokument gemeinsam und lässt beide verwaist aber bestehen', …)`
  2. `it('rollt sowohl den audit-log-eintrag als auch das löschen zurück, wenn zwischen protokollierung und löschung ein fehler auftritt', …)`

## Akzeptanzkriterien-Abdeckung (ergänzend zu den bereits in `tasks.md` abgehakten Punkten)

- [x] T02, Kriterium „Eine verknüpfte Stornorechnung/Mahngebühren-Rechnung
      bleibt nach dem Löschen bestehen, nur mit genullter
      Rückverknüpfung" — jetzt auch für den Fall beider gleichzeitig
      vorhandenen Dokumente nachgewiesen, nicht nur isoliert für Storno.
- [x] design.md Entscheidung 5, Punkt 2 (Log hält Anzahl/IDs der
      verknüpften Dokumente fest) — für beide Dokumenttypen gleichzeitig
      verifiziert.
- [x] design.md Entscheidung 5, Punkt 2 „niemals ein Log ohne
      zugehöriges Löschen oder umgekehrt" (`DB::transaction()`) — jetzt
      durch einen echten Fehlerfall-Test bewiesen, nicht nur durch Lesen
      des Controller-Codes.
- [x] Autorisierung Trainer (403) — bereits vorhanden, verifiziert.
- [x] Frontend-Backend-Contract — verifiziert, keine Abweichung.

## Ausführungs-Ergebnis

### Backend (`InvoiceCleanupApiTest.php`, isoliert)

```
PASS  Tests\Feature\Api\InvoiceCleanupApiTest
✓ it listet nur nicht-draft-rechnungen inklusive zahlungs- und storno-warnhinweisen auf
✓ it verbietet trainer und kunde den zugriff auf die bereinigungsliste
✓ it löscht eine sent-rechnung samt zahlungen und positionen endgültig und protokolliert die kernmetadaten
✓ it verbietet trainer und kunde das endgültige löschen über die bereinigungsseite
✓ it lehnt das löschen einer draft-rechnung über die bereinigungsseite mit 422 ab
✓ it lehnt das löschen ohne begründung mit 422 ab
✓ it lehnt das löschen mit einer zu kurzen begründung mit 422 ab
✓ it protokolliert die verknüpfte stornorechnung und entfernt nur deren rückverknüpfung
✓ it protokolliert stornorechnung und mahngebühren-dokument gemeinsam und lässt beide verwaist aber bestehen
✓ it rollt sowohl den audit-log-eintrag als auch das löschen zurück, wenn zwischen protokollierung und löschung ein fehler auftritt

Tests:    10 passed (47 assertions)
```

### Backend (volle Suite, lokal PHP 8.3 + SQLite in-memory, kein Docker nötig — `phpunit.xml` setzt `DB_CONNECTION=sqlite`/`DB_DATABASE=:memory:`)

```
php -d memory_limit=1G vendor/bin/pest --no-coverage
...
WARN  Tests\Concurrency\Domain\Invoice\InvoiceDunningRecorderConcurrencyTest
- Benötigt eine echte MVCC-Datenbank (vorbestehend, nicht Teil dieses Changes)
WARN  Tests\Concurrency\Domain\Payment\InvoicePaymentRecorderConcurrencyTest
- Benötigt eine echte MVCC-Datenbank (vorbestehend, nicht Teil dieses Changes)

Tests:    3 skipped, 1030 passed (3270 assertions)
Duration: 14.96s
```

- `vendor/bin/pint --test` → `{"tool":"pint","result":"passed"}`
- `vendor/bin/phpcs --standard=.phpcs-baseline.xml app/ database/ config/ routes/` → keine Treffer (0 Verstöße)
- `vendor/bin/phpstan analyse --memory-limit=1G` → `[OK] No errors` (231 Dateien)

Hinweis zur Infrastruktur: `composer`-Binary war in dieser Shell nicht
verfügbar (`command not found: composer`), die einzelnen
`vendor/bin/*`-Tools (identisch zu den in `composer.json` unter `qa`
definierten Schritten) wurden daher direkt aufgerufen — inhaltlich
deckungsgleich mit `composer qa`. Mit Standard-`memory_limit=128M`
bricht die volle Pest-Suite mit „Allowed memory size exhausted" ab
(nicht mit diesem Change zusammenhängend, lokales PHP-CLI-Ini-Problem,
kein Docker-Namenskollisions-Fall wie in `task-T02.notes.md`
beschrieben) — mit `-d memory_limit=1G` lief sie fehlerfrei durch.

### Frontend (Vitest)

```
npm run test -- --run
Test Files  41 passed (41)
     Tests  470 passed (470)
```

### Frontend (Build)

```
npm run build
✓ 655 modules transformed.
✓ built in 1.64s
```
Kein Build-Fehler, keine Build-Warnings (nur der projektweite,
unveränderliche `browserslist`-Hinweis, kein Vite/`vue-tsc`-Warning).
`InvoiceCleanupView-MSNSbh-v.js` (9.63 kB) korrekt als eigener Chunk
enthalten.

### Frontend (Lint)

```
npm run lint
✖ 3390 problems (0 errors, 3390 warnings)
```
0 Fehler (Exit-Code 0). Die 3390 Warnungen sind ein **projektweiter,
vorbestehender Bestand** (Stil-Regeln wie `vue/max-attributes-per-line`,
`@typescript-eslint/no-explicit-any`) über praktisch die gesamte
Codebasis — auch `InvoiceCleanupView.vue` (dev-typescript, T04) enthält
einige davon (reine Formatierungs-Hinweise, keine Logikfehler). Das
projektseitige Akzeptanzkriterium ist laut CLAUDE.md Abschnitt 7.2
ausdrücklich `npm run build` **ohne Warnings**, nicht `npm run lint`
ohne Warnings — dieses Kriterium ist erfüllt (siehe oben). Kein
Test-Befund, da außerhalb des Scopes „Tests schreiben/ausführen"; zur
Kenntnisnahme für den Reviewer/Architekten, falls die ESLint-Baseline
irgendwann verschärft werden soll.

## Fehler

Keine. Alle (bestehenden + neu ergänzten) Tests sind grün, QA-Suite
fehlerfrei.
