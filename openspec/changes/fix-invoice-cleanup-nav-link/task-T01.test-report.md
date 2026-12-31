# Test-Report: T01 + T02

**Status:** alle-gruen

> Kombinierter Report für T01 (Sidebar-Eintrag) und T02 (Vitest-Tests), da
> beide Tasks dieselbe Datei (`frontend/src/layouts/DefaultLayout.test.ts`)
> und dieselben Akzeptanzkriterien betreffen. T01 selbst hat keinen
> eigenständigen Testumfang (reine Template-/Script-Änderung in
> `DefaultLayout.vue`), seine Akzeptanzkriterien werden über die
> T02-Tests sowie `npm run lint`/`npm run build` abgedeckt.

## Hinzugefügte / geänderte Tests

- `frontend/src/layouts/DefaultLayout.test.ts`:
  - Neue Hilfsfunktion `mockAuthWithoutUser()` ergänzt (neben der bereits
    vom Dev-Agenten parametrisierten `mockAuth(role)`), um den Fall
    "kein eingeloggter User" abzubilden (`user: null`, analog zum
    tatsächlichen Typ `User | null` in `frontend/src/stores/auth.ts:35`).
  - 2 neue Tests im bestehenden `describe`-Block "Navigationseintrag
    Rechnungs-Bereinigung":
    1. `'steht direkt nach "Rechnungen" und vor "Einstellungen" in der
       Navigationsliste'` — prüft die **Position/Reihenfolge** des neuen
       Eintrags explizit per Index-Vergleich, nicht nur dessen Existenz.
    2. `'ist auch ohne eingeloggten User in der Liste enthalten (Sidebar-
       Sichtbarkeit ist kein Security-Mechanismus)'` — dokumentiert das
       tatsächliche Verhalten der bestehenden Filterlogik
       `!user.value || item.roles.includes(user.value.role)`
       (`DefaultLayout.vue:267`) für den Edge-Case "kein User".
  - Die vom Dev-Agenten in T02 geschriebenen 3 Tests (admin sichtbar,
    trainer/customer nicht sichtbar) sowie die bestehenden 3
    Theme-Tests bleiben unverändert.
  - Datei umfasst jetzt 8 Tests in 2 `describe`-Blöcken (vorher 6).

## Kritische Prüfung der Dev-Abdeckung (Auftrag des Koordinators)

- **Alle drei Rollenfälle (admin/trainer/customer) abgedeckt?** Ja — vom
  Dev-Agenten bereits korrekt umgesetzt (`DefaultLayout.test.ts:143-177`
  nach meiner Erweiterung, ursprünglich Zeile 116-143 im T02-Stand).
- **Lücke "kein eingeloggter User"?** Ja, Lücke bestätigt und geschlossen
  (siehe neuer Test oben). **Wichtiger Befund dabei:** Die bestehende
  Filterlogik zeigt den neuen admin-only Eintrag (und alle anderen
  rollenbeschränkten Einträge) auch an, wenn `user.value === null` ist,
  weil `!user.value` die Bedingung kurzschließt. Das ist **kein durch T01
  eingeführter Bug** — die Logik existierte unverändert bereits vorher
  für alle anderen Einträge (`Trainer`, `Einstellungen`, `Ankündigungen`
  etc.) und wurde von T01 nur um einen weiteren Eintrag ergänzt, der
  diesem bestehenden Muster folgt. `design.md` (Abschnitt "Risiko")
  begründet das explizit: Sidebar-Sichtbarkeit ist UX, keine
  Security-Grenze — die eigentliche Zugriffskontrolle läuft über den
  Router-Guard (`requiresAdmin`) und die Backend-Policy (`can:admin`).
  Daher **kein Produktivcode-Fix nötig**, aber als Regressionstest jetzt
  dokumentiert, damit ein künftiger Review das Verhalten nicht versehentlich
  als neuen Bug fehlinterpretiert.
- **Lücke "Reihenfolge/Position relativ zu anderen Einträgen"?** Ja, Lücke
  bestätigt und geschlossen. Die Dev-Tests prüften nur Existenz/Abwesenheit
  des Eintrags, nicht seine Position — obwohl genau das ein explizites
  Akzeptanzkriterium in `tasks.md` T01 ist ("Der neue Eintrag steht direkt
  nach 'Rechnungen' und vor 'Einstellungen'"). Neuer Test schließt diese
  Lücke per Index-Vergleich.
- **`mockAuth(role)`-Signatur rückwärtskompatibel?** Ja, verifiziert:
  - Statisch: Default-Parameter `role: ... = 'admin'` erlaubt weiterhin
    `mockAuth()` ohne Argument (3 bestehende Aufrufe im Theme-`describe`-
    Block sowie im globalen `beforeEach`, Zeile 61-64).
  - Dynamisch: volle Suite (`npm run test -- --run`) lief grün mit 475/475
    Tests, keine Regression in anderen Testdateien (die Funktion ist
    lokal in `DefaultLayout.test.ts` definiert und wird nirgendwo sonst
    importiert — verifiziert per Scope-Betrachtung der Datei, kein Export).

## Akzeptanzkriterien-Abdeckung

### T01
- [x] Admin sieht neuen Eintrag "Rechnungs-Bereinigung", der zu
      `InvoiceCleanup` navigiert — getestet in
      `DefaultLayout.test.ts::ist für die Rolle admin sichtbar und
      verlinkt auf InvoiceCleanup`
- [x] Trainer/Kunde sehen den Eintrag NICHT — getestet in
      `DefaultLayout.test.ts::ist für die Rolle trainer NICHT sichtbar`
      und `::ist für die Rolle customer NICHT sichtbar`
- [x] Eintrag steht direkt nach "Rechnungen" und vor "Einstellungen" —
      getestet in `DefaultLayout.test.ts::steht direkt nach "Rechnungen"
      und vor "Einstellungen" in der Navigationsliste` (neu ergänzt,
      vorher nicht abgedeckt)
- [x] `TrashIcon` korrekt importiert und gerendert — indirekt über
      `npm run build` (vue-tsc-Typecheck wäre bei fehlerhaftem Import
      fehlgeschlagen) sowie visuell über den Soll-Code in
      `task-T01.notes.md`; kein dediziertes DOM-Icon-Rendering-Assert,
      da das Projekt dafür kein Muster hat (Icons sind in diesem Projekt
      funktionale Komponenten ohne stabilen Test-Hook wie `data-testid`)
      — siehe "Nicht testbar" unten.
- [x] Keine Änderung an Router/`InvoicesView.vue`/Backend — verifiziert
      per `git diff` (nur `DefaultLayout.vue` und `DefaultLayout.test.ts`
      geändert).
- [x] `npm run lint`, `npm run build` ohne neue Fehler/Warnings — verifiziert,
      siehe Ausführungs-Ergebnis unten.

### T02
- [x] Neuer `describe`-Block mit mindestens drei Tests — erfüllt, jetzt
      fünf Tests in diesem Block.
- [x] Admin-Test — vorhanden.
- [x] Trainer-Test — vorhanden.
- [x] Customer-Test — vorhanden.
- [x] Bestehende Theme-Tests unverändert grün — verifiziert (3/3 weiterhin
      grün, keine Änderung an diesem `describe`-Block).
- [x] `npm run test` grün, `npm run lint`/`npm run build` ohne neue
      Fehler/Warnings — verifiziert.

## Nicht testbar / bewusst ausgelassen

- **`TrashIcon` wird visuell gerendert (kein Platzhalter-Icon):** Das
  Projekt hat kein etabliertes Muster, um per Vitest/happy-dom zu
  verifizieren, *welche* Heroicon-Komponente konkret gerendert wurde
  (Icons sind anonyme Funktionskomponenten ohne Name-Attribut im DOM-
  Output). Ein Test auf `wrapper.findComponent(TrashIcon).exists()`
  wäre möglich, ist aber in keiner bestehenden Testdatei dieses Projekts
  für andere Icons (`UserIcon`, `Cog6ToothIcon` etc.) vorhanden — kein
  Präzedenzfall, den ich laut Tester-Rolle ohne Rücksprache als neues
  Muster für die ganze Codebasis etablieren sollte. Stattdessen verlässt
  sich dieser Report auf den TypeScript-Compiler (`vue-tsc` via
  `npm run build`), der bei einem fehlerhaften/fehlenden Import
  fehlschlagen würde, plus manuelle Diff-Prüfung des Imports
  (`DefaultLayout.vue:127`).

## Ausführungs-Ergebnis

```
$ npx vitest run src/layouts/DefaultLayout.test.ts
 RUN  v4.1.6 .../frontend
 Test Files  1 passed (1)
      Tests  8 passed (8)
   Duration  372ms

$ npm run test -- --run   (volle Suite)
 Test Files  41 passed (41)
      Tests  475 passed (475)
   Duration  2.92s

$ npx eslint src/layouts/DefaultLayout.test.ts
  9 warnings (ausschließlich @typescript-eslint/no-explicit-any auf
  Mock-Rückgabewerten `as any` — bereits vor dieser Erweiterung
  vorhandenes, konsistentes Projektmuster in dieser Datei), 0 Fehler.

$ npm run lint   (volle Suite, 0 Fehler, 3391 Warnungen projektweit)
  Keine neuen Warnungen an den von T01 geänderten Zeilen in
  DefaultLayout.vue (Import-Zeile 127, Navigation-Entry 236-240) —
  verifiziert per gezieltem grep auf den DefaultLayout.vue-Abschnitt
  des Lint-Outputs.

$ npm run build
  ✓ 655 modules transformed., inkl. vue-tsc-Typecheck ohne Fehler.
  DefaultLayout-DNRCmVwV.js (12.99 kB) im Output enthalten.
```

## Fehler

Keine.
