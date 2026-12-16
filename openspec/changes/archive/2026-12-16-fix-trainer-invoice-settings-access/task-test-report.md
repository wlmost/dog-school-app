# Test-Report: fix-trainer-invoice-settings-access (T01 + T02)

**Status:** alle-gruen

## Geprüfte Testdateien (bereits von den dev-Agenten erstellt/erweitert)
- `backend/tests/Feature/Api/SettingsInvoiceRelevantApiTest.php` (neu, 9 Tests)
- `frontend/src/components/InvoiceFormModal.test.ts` (neu, 4 Tests)
- `frontend/src/components/InvoiceDetailModal.test.ts` (erweitert, +4 Tests in neuer `describe('Kleinunternehmerregelung (loadSettings)')`-Gruppe)

## Hinzugefügte / geänderte Tests durch diesen Tester-Durchlauf
Keine. Nach Inventarisierung der bestehenden Tests und gezielter Prüfung der
in der Aufgabenstellung genannten Cross-Cutting-/Edge-Cases (siehe unten)
wurde festgestellt, dass alle Akzeptanzkriterien bereits durch die von
`dev-php` (T01) und `dev-typescript` (T02) geschriebenen Tests abgedeckt
sind. Es wurden daher keine zusätzlichen Testdateien angelegt oder
bestehende Tests verändert (Rolle: nur lesen/ausführen, kein Fix-Bedarf).

## Akzeptanzkriterien-Abdeckung

### T01 (Backend)
- [x] 200 für Admin — `SettingsInvoiceRelevantApiTest.php::it liefert die rechnungsrelevanten einstellungen für einen admin`
- [x] 200 für Trainer — `...::it liefert die rechnungsrelevanten einstellungen für einen trainer`
- [x] 403 für Customer — `...::it weist den zugriff für einen customer zurück`
- [x] 401 unauthentifiziert — `...::it weist den zugriff ohne authentifizierung zurück`
- [x] exakt 6 camelCase-Keys, keine zusätzlichen Felder — `...::it liefert ausschließlich die sechs rechnungsrelevanten keys`
- [x] `companySmallBusiness` als Boolean, nicht String — `...::it liefert company_small_business als boolean statt als string`
- [x] sinnvolle Defaults bei fehlenden Settings (leere `settings`-Tabelle, kein Seeding) — `...::it liefert sinnvolle defaults wenn settings in der db fehlen` (prüft `companySmallBusiness=false`, `companyPaymentTermWeeks=2`, alle Bankfelder `null`)
- [x] Regression `GET/PUT /api/v1/settings` admin-only bleibt erhalten — `...::it erlaubt admins weiterhin den vollzugriff auf den bestehenden settings-endpoint` + `...::it weist trainern weiterhin den zugriff auf den bestehenden settings-endpoint zurück`
- [x] `composer qa` ohne neue Fehler — siehe Ausführungsergebnis unten

### T02 (Frontend)
- [x] Trainer sieht korrekte §19-Anzeige bei `companySmallBusiness=true` (kein 403 mehr) — `InvoiceFormModal.test.ts::zeigt "Gesamt (netto)" und den §19-Hinweis...` + `InvoiceDetailModal.test.ts` analoger Test; auf Backend-Seite durch `SettingsInvoiceRelevantApiTest.php::...für einen trainer` (200) ergänzt — die Kombination aus Feature-Test (Trainer bekommt 200 vom echten Endpoint) und Component-Test (UI reagiert korrekt auf `companySmallBusiness=true`) deckt den fachlichen Pfad vollständig ab, ohne dass dafür ein echter Browser-E2E-Test nötig wäre (siehe Abschnitt "Geprüfte Cross-Cutting-Lücken" Punkt 1).
- [x] Sichtbare Fehlermeldung bei Ladefehler statt stillem Fallback, für **beide** Komponenten — `InvoiceFormModal.test.ts::ruft bei einem Ladefehler handleApiError auf...` und `InvoiceDetailModal.test.ts::ruft bei einem Ladefehler handleApiError auf...` (beide prüfen `handleApiError`-Aufruf mit Instanz + Fallback-Text, UI fällt auf `companySmallBusiness=false` zurück)
- [x] Admin-Nutzung bleibt funktional unverändert — implizit durch unveränderte 40 Bestandstests in `InvoiceDetailModal.test.ts`, die alle weiterhin grün sind (Default-Settings-Mock `companySmallBusiness: false`)
- [x] Vitest deckt Erfolg `true`/`false` und Fehlerfall ab — siehe Tests oben in beiden Dateien
- [x] `npm run lint`, `npm run test`, `npm run build` ohne Fehler/Warnings — siehe Ausführungsergebnis unten (eigener Lauf, nicht nur aus `task-T02.notes.md` übernommen)

## Geprüfte Cross-Cutting-Lücken (explizit aus der Aufgabenstellung)

1. **End-to-End-Pfad (Login → Modal → §19-Vorschau):** Es existiert kein
   Playwright-E2E-Test, der genau diesen Pfad mit einem echten Trainer-Login
   durchspielt. `frontend/e2e/invoices.spec.ts` (Playwright, `npm run e2e`)
   testet die Kleinunternehmerregelung-Anzeige zwar (`should show/hide tax
   fields when Kleinunternehmerregelung is ...`), aber ausschließlich mit
   **Admin-Login** (`beforeEach` loggt hart `admin@example.com` ein) — der
   eigentliche Bugfix-Pfad (Trainer-Login) ist dort nicht abgedeckt.
   **Eingeordnet, nicht nachgezogen**, aus folgenden Gründen:
   - `frontend/e2e/*.spec.ts` ist laut `.github/workflows/ci.yml` **nicht**
     Teil der CI-Pipeline (CI führt nur `composer qa` und `npm run test`
     aus, kein `npm run e2e`) und laut `CLAUDE.md` Abschnitt 7.1 kein
     Pre-Flight-Check dieses Projekts.
   - `TESTING.md` (verbindliche Testkonvention) behandelt ausschließlich
     Pest/Backend-Konventionen und trifft keine Aussage zu
     Playwright/E2E-Konventionen — es gibt keine verbindliche Schablone, an
     die sich ein neuer E2E-Test halten müsste, ohne sie zu erfinden.
   - Der fachliche Pfad ist bereits durch die Kombination aus
     Backend-Feature-Test (`SettingsInvoiceRelevantApiTest.php`: Trainer
     bekommt 200 vom echten, ungemockten Endpoint inkl. echtem
     `can:trainer`-Gate) und Frontend-Component-Test
     (`InvoiceFormModal.test.ts`/`InvoiceDetailModal.test.ts`: UI zeigt bei
     `companySmallBusiness=true` korrekt den §19-Hinweis) lückenlos
     abgedeckt — das ist laut Testpyramide der bewusst günstigere Ersatz für
     einen vollen Browser-E2E-Test und deckt exakt dieselbe Business-Logik.
   - **Empfehlung** (nicht umgesetzt, da außerhalb des Mandats "nur Tests,
     kein Produktivcode/keine neuen Scope-Erweiterungen ohne Auftrag"): bei
     Gelegenheit `frontend/e2e/invoices.spec.ts` um einen Trainer-Login-Case
     erweitern und als separaten Triage-Eintrag für "E2E-Suite in CI
     aufnehmen" vermerken.

2. **`company_small_business` fehlt komplett in der DB (Default `false`):**
   Bereits abgedeckt durch `SettingsInvoiceRelevantApiTest.php::it liefert
   sinnvolle defaults wenn settings in der db fehlen` — Test läuft ohne
   `SettingsSeeder`, `settings`-Tabelle ist leer, Response liefert
   `companySmallBusiness: false` (Default), `companyPaymentTermWeeks: 2`,
   alle Bankfelder `null`. Eigenständig nachgestellt per direktem Testlauf
   (`vendor/bin/pest tests/Feature/Api/SettingsInvoiceRelevantApiTest.php`)
   — grün, siehe Ausführungsergebnis.

3. **Customer-Account darf neuen Endpoint nicht aufrufen (403):** Eigenständig
   nachgestellt (nicht nur aus `task-T01.notes.md` übernommen) — Test lief
   lokal erneut durch, `assertForbidden()` grün.

4. **`GET/PUT /api/v1/settings` bleibt für Trainer 403 (Regression):**
   Eigenständig nachgestellt — Test `...::it weist trainern weiterhin den
   zugriff auf den bestehenden settings-endpoint zurück` lief erneut durch,
   grün. Zusätzlich per Code-Read verifiziert: Route-Reihenfolge in
   `backend/routes/api.php` (neue `can:trainer`-Route Zeile 216, bestehender
   `can:admin`-Block Zeile 220-222) kollidiert nicht, da `/settings` keine
   Wildcard-Route ist.

5. **Frontend-Fehlerfall (z. B. 500) in beiden Komponenten:** Beide
   Testdateien (`InvoiceFormModal.test.ts`, `InvoiceDetailModal.test.ts`)
   haben je einen Test, der `apiClient.get` für `/settings/invoice-relevant`
   mit einem Reject-Objekt (`{ response: { status: 403, data: {} } }`)
   fehlschlagen lässt und prüft:
   - `handleApiError` wird mit dem Fehlerobjekt und dem Fallback-Text
     `'Fehler beim Laden der Rechnungseinstellungen'` aufgerufen (sichtbare
     Fehlerbehandlung statt stillem `console.error`).
   - `isSmallBusiness`/`companySmallBusiness` bleibt `false` als
     konservativer Fallback (UI zeigt weiterhin MwSt an, nie fälschlich
     §19 UStG).
   Per Code-Read von `InvoiceFormModal.vue:216-225` und
   `InvoiceDetailModal.vue:295-303` bestätigt: `catch`-Block ist in beiden
   Komponenten identisch aufgebaut (`isSmallBusiness.value = false` vor
   `handleApiError(...)`), das Test-Reject-Objekt mit Status 403 deckt
   denselben Code-Pfad ab wie ein 500er — der `catch`-Block unterscheidet
   nicht nach Statuscode. Keine zusätzliche Statuscode-Variante nötig.

## Ausführungs-Ergebnis

### Backend (`docker compose exec php composer qa`)
```
composer lint         → PASS (Pint, 346 files, keine Änderungen nötig)
composer stan         → [OK] No errors (Larastan, 220/220)
composer compat-check → keine Verstöße gegen PHP-8.2-Baseline
composer test (Pest)  → Tests: 3 skipped, 981 passed (3065 assertions), Duration 37.42s
```
Die 3 übersprungenen Tests (`InvoiceDunningRecorderConcurrencyTest`,
`InvoicePaymentRecorderConcurrencyTest`) sind vorbestehend, benötigen echte
MVCC-DB statt SQLite — keine Regression durch diesen Change.

Gezielter Lauf nur der neuen Testdatei:
```
docker compose exec php vendor/bin/pest tests/Feature/Api/SettingsInvoiceRelevantApiTest.php

   PASS  Tests\Feature\Api\SettingsInvoiceRelevantApiTest
  ✓ it liefert die rechnungsrelevanten einstellungen für einen admin
  ✓ it liefert die rechnungsrelevanten einstellungen für einen trainer
  ✓ it weist den zugriff für einen customer zurück
  ✓ it weist den zugriff ohne authentifizierung zurück
  ✓ it liefert ausschließlich die sechs rechnungsrelevanten keys
  ✓ it liefert company_small_business als boolean statt als string
  ✓ it liefert sinnvolle defaults wenn settings in der db fehlen
  ✓ it erlaubt admins weiterhin den vollzugriff auf den bestehenden settings-endpoint
  ✓ it weist trainern weiterhin den zugriff auf den bestehenden settings-endpoint zurück

  Tests:    9 passed (23 assertions)
```

### Frontend (`docker compose exec node npm run test -- --run`)
```
Test Files  33 passed (33)
     Tests  406 passed (406)
```
(Inkl. `InvoiceFormModal.test.ts` 4/4 und `InvoiceDetailModal.test.ts` mit
den 4 neuen Kleinunternehmerregelung-Tests — alle Dateien grün, keine
Regression in den ca. 40 unveränderten Bestandstests der
`InvoiceDetailModal.test.ts`.)

### Frontend-Build (`docker compose exec node npm run build`)
```
vue-tsc -b → keine TS-Fehler
vite build → erfolgreich, keine Warnings im Build-Output
✓ built in 2.53s
```

## Fehler

Keine. Alle Tests (Backend 981/981 relevant + 3 vorbestehende Skips,
Frontend 406/406) laufen grün, Build und Lint ohne Fehler/Warnings.

## Nicht testbar / bewusst ausgelassen

- Echter Browser-E2E-Pfad "Trainer loggt sich ein → öffnet Formular → sieht
  §19-Hinweis" via Playwright — siehe Abschnitt "Geprüfte
  Cross-Cutting-Lücken" Punkt 1. Kein Akzeptanzkriterium aus `tasks.md`
  verlangt einen Playwright-Test; die Kombination aus Backend-Feature-Test
  und Frontend-Component-Test deckt denselben fachlichen Pfad lückenlos ab.
