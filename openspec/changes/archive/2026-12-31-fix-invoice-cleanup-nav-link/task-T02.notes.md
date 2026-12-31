# T02 — Vitest-Test für den neuen Navigationseintrag ergänzen

## Status
Implementiert. Alle Akzeptanzkriterien in `tasks.md` T02 abgehakt.

## Was wurde umgesetzt

### Geänderte Dateien

- `frontend/src/layouts/DefaultLayout.test.ts`:
  - `mockAuth()` parametrisiert: neue Signatur
    `mockAuth(role: 'admin' | 'trainer' | 'customer' = 'admin'): void`.
    Der Default-Parameter hält alle drei bestehenden parameterlosen
    Aufrufe (in `beforeEach`) unverändert funktionsfähig — wie in
    `verification.md` vorab geprüft.
  - Neuer `describe`-Block "Navigationseintrag Rechnungs-Bereinigung" mit
    drei Tests, jeweils über eine lokale Hilfsfunktion
    `findCleanupEntry(wrapper)`, die `(wrapper.vm as any).navigation`
    nach dem Eintrag mit `name: 'Rechnungs-Bereinigung'` durchsucht
    (Zugriffsmuster analog zum bestehenden `backgroundStyle`-Zugriff,
    Zeile 75):
    1. Rolle `admin`: Eintrag ist vorhanden, `to` ist exakt
       `{ name: 'InvoiceCleanup' }`.
    2. Rolle `trainer`: Eintrag ist NICHT vorhanden.
    3. Rolle `customer`: Eintrag ist NICHT vorhanden.
  - Jeder neue Test ruft `mockTheme(false)` vor `mockAuth(role)` und
    `mountLayout()` auf, da `backgroundStyle` beim Mount ebenfalls
    ausgewertet wird und `mockTheme` sonst `undefined` liefern würde
    (bestehendes Muster aus den Theme-Tests übernommen).

Bestehende Tests (Zeile 70-104, "Seitenhintergrund reagiert auf den
Theme-Zustand") unverändert und weiterhin grün.

## Tests / Checks — Ergebnisse

- `npx vitest run src/layouts/DefaultLayout.test.ts`: **6 von 6 Tests
  grün** (3 bestehende + 3 neue).
- `npm run test -- --run` (volle Suite): **473 von 473 Tests grün** in
  41 Testdateien — keine Regression durch die `mockAuth`-Signaturänderung
  in anderen Testdateien (die Funktion ist lokal in
  `DefaultLayout.test.ts` definiert, keine geteilte Nutzung).
- `npx eslint src/layouts/DefaultLayout.test.ts`: 0 Fehler, nur
  `@typescript-eslint/no-explicit-any`-Warnungen, die bereits vor dieser
  Task in der Datei vorhanden waren (Mock-Rückgabewerte via `as any`,
  konsistentes Projektmuster in Testdateien) — keine neuen Warnungs-Typen.
- `npm run build`: erfolgreich (siehe `task-T01.notes.md`, Build betrifft
  Testdatei ohnehin nicht, da Vitest-Dateien vom Produktions-Build
  ausgeschlossen sind).

## Abweichungen von der Task-Beschreibung

- `tasks.md` beschreibt die Zugriffsweise als
  `(wrapper.vm as any).navigation`; umgesetzt wurde das identisch, nur
  gekapselt in einer kleinen Hilfsfunktion `findCleanupEntry`, um
  Duplikation über die drei Testfälle zu vermeiden (DRY) — funktional
  keine Abweichung vom vorgegebenen Muster.
- Jeder neue Test ruft zusätzlich `mockTheme(false)` auf, was in
  `tasks.md` nicht explizit erwähnt ist. Notwendig, weil `backgroundStyle`
  beim Mounten ausgewertet wird und ohne vorherigen `mockTheme`-Aufruf
  `themeStore.isDark` `undefined` wäre (kein Fehler, aber unsauberer
  Testzustand) — rein defensive Ergänzung, keine inhaltliche Abweichung
  von den Akzeptanzkriterien.
