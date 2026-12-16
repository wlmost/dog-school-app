# Abnahme: fix-trainer-invoice-settings-access

**Status:** bereit-für-user-review

## Zusammenfassung

Trainer sahen im Rechnungs-Formular (`InvoiceFormModal.vue`) und in der
Rechnungs-Detailansicht (`InvoiceDetailModal.vue`) immer "MwSt (19%)", weil
beide Komponenten `GET /api/v1/settings` aufriefen, um die Einstellung
`company_small_business` zu lesen — diese Route ist jedoch `can:admin`-only
(`backend/routes/api.php:220-224` nach dieser Änderung, vormals 212-215),
der daraus resultierende HTTP-403 wurde nur mit `console.error` geloggt und
still auf `isSmallBusiness = false` zurückgefallen. Die serverseitige
Rechnungsberechnung und das PDF waren nicht betroffen (lesen
`Setting::get()` direkt ohne Policy-Check) — reiner Anzeige-Bug für die
Trainer-Rolle.

**T01 (Backend, `5a1522f`):** Neue, schlanke Route
`GET /api/v1/settings/invoice-relevant`, gated mit `can:trainer`
(schließt Admin ein), liefert ausschließlich die sechs
rechnungsrelevanten `company_*`-Settings als flaches camelCase-Objekt.
Least Privilege: kein voller Settings-Zugriff für Trainer, bestehender
`GET/PUT /api/v1/settings` bleibt unverändert admin-only (durch
Regressionstests abgesichert).

**T02 (Frontend, `e7fd1a6`):** Beide Vue-Komponenten rufen jetzt den neuen
Endpoint auf und lesen `response.data.data.companySmallBusiness` direkt
(kein fehleranfälliges `find()` über ein zusammengespreadetes Array mehr).
Fehlschläge beim Laden lösen jetzt `handleApiError(...)` aus (sichtbarer
Toast) statt eines stillen `console.error`-Fallbacks; `isSmallBusiness`
bleibt konservativ bei `false`, wenn das Laden fehlschlägt.

## Pre-Flight-Ergebnis (vor User-Gate 2, CLAUDE.md Abschnitt 7.1)

Alle Läufe in der laufenden Docker-Umgebung ausgeführt
(`docker compose exec php composer qa`, `docker compose exec node npm run test`).

```
composer lint         → PASS (Pint, 346 files)
composer stan         → [OK] No errors (Larastan, 220/220)
composer compat-check → 0 Verstöße (phpcs gegen PHP-8.2-Baseline)
composer test (Pest)  → 981 passed, 3 skipped (3065 assertions)
                         (3 Skips vorbestehend/MVCC-bedingt, keine Regression,
                         siehe task-test-report.md)

npm run test (Vitest) → 33 Testdateien, 406 Tests, alle grün
                         (inkl. InvoiceFormModal.test.ts 4/4,
                         InvoiceDetailModal.test.ts mit den 4 neuen
                         Kleinunternehmerregelung-Tests)
```

`openspec validate fix-trainer-invoice-settings-access --strict` → **valid**.

**Merge-Konflikt-Risiko gegen main:** Keines. `main` (lokal, `790ca3f`) und
`origin/main` (`b86f432`) sind seit Branch-Erstellung auseinandergelaufen
(zusätzliche gemergte Changes `remove-multiselect-question-type` und
`fix-invoice-pdf-single-item-pagebreak`), aber `git diff main..origin/main`
und der Feature-Branch-Diff haben **keine gemeinsamen Dateien** (geprüft
per `comm -12` auf beiden Dateilisten — leere Schnittmenge). Insbesondere
berührt `fix-invoice-pdf-single-item-pagebreak` zwar
`backend/resources/views/pdf/invoice.blade.php`, das aber von diesem
Change explizit nicht angefasst wird. Kein Rebase vor dem Mergen nötig,
nur das lokale `main` sollte vor dem eigentlichen PR noch mit
`git pull` aktualisiert werden (separat von diesem Change).

## Entscheidung zu den Reviewer-Befunden (`task-review.md`)

**Muss:** keine.

**Sollte (3 Befunde):**

1. **Redundante `(bool)`/`(int)`-Casts in
   `SettingsController::invoiceRelevant()`** (vormals Zeilen 49/54) —
   **behoben** in diesem Abnahme-Schritt (ungetrackter Commit folgt).
   `Setting::getByGroup()` castet bereits über `Setting::castValue()`
   anhand der `type`-Spalte; die doppelten Casts waren funktional
   wirkungslos, aber irreführend. Entfernt, Kommentar ergänzt, warum der
   `??`-Fallback allein für fehlende Settings zuständig ist. Trivial,
   risikofrei (reine Lesbarkeit, kein Verhaltensunterschied, bestätigt durch
   erneuten grünen `composer qa`-Lauf inkl. des Boolean-Cast-Tests).
2. **Fehlender Testfall: `company_small_business` explizit `false` (Typ
   `boolean`, Wert `'0'`) statt nur "fehlt in der DB"** — **zurückgestellt.**
   Risiko gering: `Setting::castValue()` wird bereits an anderer Stelle für
   denselben `type='boolean'`-Zweig getestet, und der vorhandene Test
   deckt sowohl `true` (`liefert company_small_business als boolean statt
   als string`) als auch den Fehlt-Fall (Default `false`) ab. Eine explizite
   Lücke bleibt für "vorhanden und `false`", ist aber reine
   Testabdeckungs-Verbesserung ohne bekannten Fehlerverdacht — keine
   Blockade für die Abnahme. Empfehlung: bei nächster Berührung dieser
   Testdatei ergänzen (`dev-php`).
3. **`loadSettings()`-Code-Duplikation zwischen `InvoiceFormModal.vue` und
   `InvoiceDetailModal.vue`** — **zurückgestellt**, bereits in `design.md`
   (Abschnitt "Risks/Trade-offs") als bewusster YAGNI/KISS-Non-Goal
   dokumentiert. Empfehlung für ein `useInvoiceSettings`-Composable bleibt
   gültig, ist aber kein Blocker für diesen fokussierten Bugfix.

**Könnte (2 Hinweise):** beide rein dokumentarisch/Nice-to-have
(Code-Kommentar zur Routing-Reihenfolge, zusätzlicher 401-Grund-Test) —
nicht behoben, nicht blockierend, keine weitere Aktion nötig.

## Offene Fachfragen an den User

Keine. Response-Shape (flaches camelCase-Objekt), Wahl des Gates
(`can:trainer` statt Erweiterung von `can:admin`) und der Umgang mit dem
bereits identifizierten toten Code (`Api\SettingsController`,
`SettingPolicy`, unverändert gelassen) sind in `design.md` begründet
entschieden und durch den Skeptiker (`verification.md`) bestätigt — keine
Rückfrage nötig. Einzige offene Empfehlung (kein Fachfrage-Blocker): ein
separater Folge-Triage-Eintrag für die Bereinigung des toten
Settings-Codes sowie optional für die Erweiterung von
`frontend/e2e/invoices.spec.ts` um einen Trainer-Login-Fall (siehe
`task-test-report.md`, "Nicht testbar / bewusst ausgelassen").

## Empfehlung an den User

Der Change ist inhaltlich vollständig, spec-konform, review- und
testabgenommen (0 Muss-Befunde, alle Tests grün) und ohne
Merge-Konflikt-Risiko gegen main — bereit für die Endabnahme (User-Gate 2).
