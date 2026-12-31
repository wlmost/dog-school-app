# Review: T01 + T02

**Gesamtempfehlung:** ok

## Muss (blockiert Abnahme)

_Keine._

## Sollte (vor Merge erledigen, kann diskutiert werden)

_Keine._

## Könnte (optional, Verbesserung)

- **[Lesbarkeit]** `frontend/src/layouts/DefaultLayout.test.ts:119`: Jeder der drei neuen Tests ruft `mockAuth('admin')` / `mockAuth('trainer')` / `mockAuth('customer')` explizit auf, obwohl das äußere `beforeEach` (Zeile 61-64) bereits `mockAuth()` mit Default `'admin'` setzt. Für den Admin-Fall (Zeile 119) ist der Aufruf redundant. Das ist unschädlich und erhöht sogar die Lesbarkeit (Test ist ohne Blick ins `beforeEach` verständlich) — daher nur "könnte", kein Befund, der etwas ändern muss.
- **[Stil]** `frontend/src/layouts/DefaultLayout.vue:126`: `TrashIcon` wird ans Ende der Heroicons-Importliste angehängt statt alphabetisch einsortiert. Die bestehende Liste war aber ohnehin nicht alphabetisch sortiert (z. B. `UserIcon` vor `CalendarIcon`), insofern ist das konsistent mit dem Bestand und kein Stilbruch.

## Lob (kurz, was gut gelöst wurde)

- Die Umsetzung entspricht `design.md`/`tasks.md` exakt: neuer Eintrag `{ name: 'Rechnungs-Bereinigung', to: { name: 'InvoiceCleanup' }, icon: TrashIcon, roles: ['admin'] }` an der vorgegebenen Stelle zwischen "Rechnungen" und "Einstellungen" (`DefaultLayout.vue:232-237`), keine Änderung an der generischen Filterlogik (`DefaultLayout.vue:267`) nötig.
- `mockAuth()` wurde mit einem rückwärtskompatiblen Default-Parameter (`role: 'admin' | 'trainer' | 'customer' = 'admin'`, `DefaultLayout.test.ts:36`) erweitert — der Union-Type deckt sich exakt mit dem Typ in `frontend/src/stores/auth.ts:11` (`role: 'admin' | 'trainer' | 'customer'`). Alle drei bestehenden parameterlosen Aufrufe (`beforeEach` Zeile 63, sowie implizit innerhalb der bestehenden Tests) bleiben unverändert grün.
- Die drei neuen Tests decken exakt die drei in `specs/invoice-cleanup-audit-log/spec.md` geforderten Szenarien ab (admin sieht Eintrag + korrektes `to`-Ziel, trainer/customer sehen ihn nicht) — 1:1-Abdeckung der Spec-Requirements, keine Lücke, kein Overengineering.
- `findCleanupEntry()`-Hilfsfunktion (`DefaultLayout.test.ts:107-110`) vermeidet Duplikation über die drei Testfälle hinweg (DRY), ohne die Lesbarkeit der einzelnen Tests zu beeinträchtigen.
- Scope sauber eingehalten: keine Änderung an `router/index.ts`, `InvoicesView.vue` oder Backend-Dateien, wie in `proposal.md`/`design.md` explizit gefordert (per `git diff --stat` verifiziert — nur `DefaultLayout.vue`, `DefaultLayout.test.ts` und openspec-Artefakte geändert).
- Diff ist minimal und additiv (7 Zeilen in `DefaultLayout.vue`, +44/-2 in der Testdatei), kein Risiko für bestehende Navigation-Einträge.

## Hinweis zu TESTING.md

`TESTING.md` ist projektweit vorhanden, deckt inhaltlich aber ausschließlich Backend-Konventionen ab (Pest-Engine, `it()`-Stil, Factory-States, `uses()->group()`, Laravel-HTTP-Assertions) — für Vitest/Frontend-Tests gibt es keine dort oder anderswo im Repo dokumentierten verbindlichen Konventionen. Der neue Test folgt dem bestehenden Stil der Datei (`describe`/`it`, Kommentar-Blöcke als Regressionsbegründung, `mockX()`-Helper-Muster) konsistent fort — das ist die sinnvollste verfügbare Referenz, mangels einer projektweiten Frontend-Test-Konvention aber kein belegbarer "Soll"-Abgleich gegen eine Spezifikation.
