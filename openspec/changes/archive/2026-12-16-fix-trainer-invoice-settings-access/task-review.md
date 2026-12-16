# Review: T01 + T02 — fix-trainer-invoice-settings-access

**Gesamtempfehlung:** ok

Geprüft: vollständiger Diff `git diff main...feature/fix-trainer-invoice-settings-access`
gegen `proposal.md`, `design.md`, `tasks.md`, `verification.md`,
`task-T01.notes.md`, `task-T02.notes.md`, `TESTING.md`, `CLAUDE.md`.

## Muss (blockiert Abnahme)

Keine.

## Sollte (vor Merge erledigen, kann diskutiert werden)

- **[Lesbarkeit/DRY]** `backend/app/Http/Controllers/SettingsController.php:49` und `:54`:
  `(bool) ($company['company_small_business'] ?? false)` bzw.
  `(int) ($company['company_payment_term_weeks'] ?? 2)` casten erneut, obwohl
  `Setting::getByGroup()` (`backend/app/Models/Setting.php:103-115` via
  `castValue()`, Zeile 130-143) bereits auf `boolean`/`integer` typcastet.
  Funktional korrekt und harmlos (Doppel-Cast ändert das Ergebnis nicht), aber
  der Cast suggeriert fälschlich, `getByGroup()` liefere rohe Strings. Vorschlag:
  entweder Kommentar ergänzen, warum trotzdem gecastet wird (z. B. Robustheit
  gegen fehlerhafte `type`-Spalten in der DB), oder Cast weglassen, da die
  Garantie bereits im Model liegt.
- **[Testabdeckung]** `backend/tests/Feature/Api/SettingsInvoiceRelevantApiTest.php`:
  Kein Test für den Fall, dass `company_small_business` in der DB mit
  `type = 'boolean'` und `value = '0'` existiert (explizit `false`, nicht nur
  fehlend). Der vorhandene Test "liefert sinnvolle defaults wenn settings in
  der db fehlen" (Zeile 76-90) deckt nur den Fehlt-Fall ab, nicht den
  Existiert-aber-false-Fall. Geringes Risiko, da `castValue()` bereits
  anderswo (`SettingsValidationTest`, laut `task-T01.notes.md`) indirekt
  geprüft wird, aber für diesen neuen Endpoint selbst fehlt die explizite
  Abdeckung dieses Zweigs.
- **[Konsistenz/DRY]** `frontend/src/components/InvoiceFormModal.vue:218-223`
  und `frontend/src/components/InvoiceDetailModal.vue:296-301`: `loadSettings()`
  ist nach dem Fix in beiden Dateien weiterhin identisch (gleicher Bug wie vor
  dem Fix, nur jetzt korrekt). Bereits in `design.md` (Abschnitt "Risks/Trade-offs")
  als bewusstes YAGNI/KISS-Trade-off dokumentiert und als Non-Goal markiert —
  kein neuer Befund, nur zur Vollständigkeit bestätigt: Empfehlung für
  `useInvoiceSettings`-Composable bleibt gültig, ist aber kein Blocker für
  diesen Change.

## Könnte (optional, Verbesserung)

- **[Stil]** `backend/routes/api.php:211-218`: Der Kommentar vor der neuen Route
  ist hilfreich und begründet die Registrierungsreihenfolge; zur Konsistenz mit
  dem Vorbild `/trainers/options` (Zeile 199-204) könnte zusätzlich explizit
  erwähnt werden, dass hier anders als dort **keine** Wildcard-Kollisionsgefahr
  besteht (steht bereits so in `task-T01.notes.md`, aber nicht im Code-Kommentar
  selbst) — rein dokumentarisch, kein funktionales Problem.
- **[Testabdeckung]** Kein expliziter Test, dass `GET /api/v1/settings/invoice-relevant`
  für einen nicht authentifizierten Request wirklich via Sanctum-Middleware und
  nicht zufällig über die `can:trainer`-Gate selbst 401 statt 403 liefert
  (der vorhandene Test `weist den zugriff ohne authentifizierung zurück`,
  Zeile 38-41, prüft nur das Ergebnis, nicht den Grund) — Nice-to-have, kein
  Mangel.

## Lob (kurz, was gut gelöst wurde)

- **Least Privilege sauber umgesetzt:** `SettingsController::invoiceRelevant()`
  (`backend/app/Http/Controllers/SettingsController.php:43-57`) liefert exakt
  die sechs gewünschten Keys per explizitem Array-Mapping, kein generisches
  Durchreichen von `$company`. Geprüft gegen `backend/database/seeders/SettingsSeeder.php:19-33`:
  die `company`-Gruppe enthält weitere, nicht-rechnungsrelevante Felder
  (`company_name`, `company_street`, `company_email`, `company_tax_id` etc.) —
  keines davon taucht in der Response auf. Kein Leck.
- **Bestehender `/settings`-Endpoint unangetastet und per Regressionstest
  abgesichert:** `backend/routes/api.php:220-224` (ehemals 212-215) ist
  unverändert admin-only; `SettingsInvoiceRelevantApiTest.php:94-108` prüft
  explizit, dass Admin weiterhin Zugriff hat und Trainer weiterhin 403 bekommt
  — genau der im Proposal geforderte Vorher/Nachher-Vergleich.
- **Sichtbare Fehlerbehandlung korrekt und konservativ:** Beide `catch`-Blöcke
  (`InvoiceFormModal.vue:220-223`, `InvoiceDetailModal.vue:298-301`) rufen
  `handleApiError(err, ...)` auf (zeigt laut `frontend/src/utils/errorHandler.ts:11-80`
  einen Toast, u. a. spezifisch für 403/401/500) und setzen weiterhin
  `isSmallBusiness.value = false` als konservativen Fallback (MwSt wird im
  Zweifel ausgewiesen, nicht fälschlich §19 UStG unterstellt) — exakt wie in
  `design.md` gefordert.
- **PHP-8.2-Kompatibilität eingehalten:** Kein Verstoß gegen CLAUDE.md
  Abschnitt 4.1 im Diff (`declare(strict_types=1)` vorhanden, keine Property
  Hooks, kein `#[\Override]`, keine Typed Class Constants, kein
  `new Foo()->bar()` ohne Klammern).
- **Testdatei folgt TESTING.md mechanisch korrekt:**
  `SettingsInvoiceRelevantApiTest.php` nutzt `it(...)` (kein `test(...)`),
  `uses()->group('api', 'setting')` (zweistellig, erste Group passt zum Pfad
  `tests/Feature/Api/`), Factory-States (`User::factory()->admin()/->trainer()/->customer()`,
  keine Magic-String-Rollen), Laravel-Style-HTTP-Assertions (`assertOk()`,
  `assertForbidden()`, `assertUnauthorized()`) und Pest-`expect()` für
  Werte/Sammlungen (`toHaveKeys`, `toBeTrue`, `toBeFalse`, `toBe`) — keine
  Checklisten-Abweichung aus TESTING.md Abschnitt 10 gefunden.
- **Frontend-Tests decken die drei geforderten Fälle sauber ab**
  (`InvoiceFormModal.test.ts:78-108`, analog `InvoiceDetailModal.test.ts`):
  Erfolg mit `companySmallBusiness: true`, Erfolg mit `false`, Fehlerfall mit
  Assertion auf `handleApiError`-Aufruf und konservativem UI-Fallback.
