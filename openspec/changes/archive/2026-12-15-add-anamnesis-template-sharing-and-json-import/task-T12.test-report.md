# Test-Report: T12

**Status:** alle-gruen

## Verifikation der Notes-Angaben

Unabhängig nachvollzogen (nicht nur aus `task-T12.notes.md` übernommen):

- `find frontend/src -iname "*.test.ts" -o -iname "*.spec.ts"` liefert 29
  Dateien, keine davon für `AnamnesisTemplateFormModal.vue` — bestätigt,
  dass vor diesem Task-Report keine Komponenten-Testdatei existierte.
- `grep -n "createTemplate\|updateTemplate\|isDefault" frontend/src/api/anamnesis.test.ts`
  zeigt: `anamnesis.test.ts` hat keinen einzigen Test für
  `createTemplate()`/`updateTemplate()`. Die drei `isDefault`-Treffer
  (Zeilen 19, 108, 126) gehören zu Mock-Objekten vom Typ
  `AnamnesisTemplate` (Response-Modell, z. B. für `importFromFile`/
  `syncShares`-Tests) — nicht zum Request-Payload von `createTemplate()`.
  Das `isDefault`-Feld dieses Response-Typs ist vom Diff unberührt und
  bleibt zu Recht bestehen (Backend liefert es weiterhin im Response-Body
  als reines Attribut, z. B. für den "Standard"-Badge in
  `AnamnesisView.vue`).
- `grep -rn "isDefault" frontend/src/api/anamnesis.ts` bestätigt zusätzlich:
  `createTemplate()`'s Parametertyp (Zeile 105–115) enthält nach dem Diff
  korrekt kein `isDefault` mehr. `duplicate()` (Zeile 160) ruft weiterhin
  `apiClient.post()` direkt auf und setzt dort unverändert
  `isDefault: false` — das ist, wie in den Notes beschrieben, außerhalb
  des T12-Scopes (kein Build-/Typfehler, da `apiClient.post()` keinen
  strikten Payload-Typ erzwingt) und wurde bewusst nicht angefasst.
- Damit ist die Kernaussage der Notes korrekt: Es gab keine Testlücke im
  Sinne von "ein bestehender Test erwartet das entfernte Feld und schlägt
  jetzt fehl" — aber es gab eine echte Regressionslücke: **kein Test
  verhinderte, dass `isDefault` zukünftig wieder in den Payload
  einschleicht.** Diese Lücke wurde geschlossen (siehe unten).

## Hinzugefügte / geänderte Tests

- `frontend/src/components/anamnesis/AnamnesisTemplateFormModal.test.ts`
  (neu, 2 Tests): Regressionstest, der `anamnesisTemplatesApi.createTemplate`
  und `anamnesisTemplatesApi.updateTemplate` mockt und für beide Modi
  (Erstellen/Bearbeiten) explizit prüft, dass der übergebene Payload genau
  die Keys `description`, `name`, `questions` enthält und **kein**
  `isDefault`-Feld.

## Akzeptanzkriterien-Abdeckung

(aus `tasks.md`, T12)

- [x] `save()`-Payload enthält kein `isDefault`-Feld mehr — getestet in
      `AnamnesisTemplateFormModal.test.ts::ruft createTemplate ohne
      isDefault-Feld im Payload auf` und `::ruft updateTemplate ohne
      isDefault-Feld im Payload auf`.
- [x] Bestehende Vitest-Tests für diese Komponente (falls vorhanden)
      bleiben grün bzw. werden entsprechend angepasst — es gab keine
      bestehende Testdatei (siehe Verifikation oben); volle Suite bleibt
      grün (391/391).
- [x] `npm run build` läuft ohne Warnings — eigenständig in Docker
      (Service `node`) verifiziert, siehe Ausführungs-Ergebnis.

## Ausführungs-Ergebnis

```
# Neuer Testfile isoliert
docker compose exec node npx vitest run src/components/anamnesis/AnamnesisTemplateFormModal.test.ts
 ✓ src/components/anamnesis/AnamnesisTemplateFormModal.test.ts (2 tests) 19ms
 Test Files  1 passed (1)
      Tests  2 passed (2)

# Volle Suite
docker compose exec node npm run test
 Test Files  32 passed (32)
      Tests  391 passed (391)
 Duration  4.74s
(389 bestehende Tests + 2 neue = 391; stimmt mit den Notes überein, wurde
 aber eigenständig durch echten Lauf bestätigt, nicht nur übernommen.)

# Build
docker compose exec node npm run build
> vue-tsc -b && vite build
✓ 651 modules transformed.
✓ built in 2.43s
(keine TypeScript-Fehler, keine Build-Warnings — einzige Ausgabe ist der
 projektweit vorbestehende browserslist-Hinweis, keine vite-/tsc-Warnung)

# Lint (vollständig, zum Abgleich mit Notes-Angabe "3277 Warnungen")
docker compose exec node npm run lint
✖ 3279 problems (0 errors, 3279 warnings)
(0 Fehler bestätigt; 3279 statt 3277 Warnungen, da der neue Testfile zwei
 `as any`-Stellen enthält — exakt dasselbe etablierte Pattern wie z. B.
 `CustomerFormModal.test.ts:` `{ user } as any`. Keine neuen Fehler, keine
 Abweichung vom Bestandsmuster.)
```

## Fehler

Keine. Alle Tests grün, Build fehlerfrei, keine neuen Lint-Fehler.
