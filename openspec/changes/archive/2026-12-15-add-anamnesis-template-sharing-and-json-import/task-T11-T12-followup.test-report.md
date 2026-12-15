# Test-Report: T11/T12 Follow-up (Review-Fix 8f51000)

**Status:** alle-gruen

## Verifikation der Notes-Behauptungen

1. **"Keine Vitest-Tests für `duplicate()` vorhanden"** (aus
   `task-T11-T12-followup.notes.md:40-44`) — eigenständig geprüft, nicht nur
   geglaubt:
   - `grep -n "duplicate" frontend/src/api/anamnesis.test.ts` → 0 Treffer vor
     dieser Änderung.
   - `grep -rln "duplicate" frontend/src` → nur Treffer in
     `frontend/src/api/anamnesis.ts` (Implementierung) und
     `frontend/src/views/anamnesis/AnamnesisView.vue` (Aufrufer); die zwei
     weiteren Treffer in `DogFormModal.vue`/`BookingFormModal.vue` betreffen
     ein unverwandtes Feature (Buchungsduplikate), nicht
     `anamnesisTemplatesApi.duplicate()`.
   - `grep -n "duplicate" frontend/src/views/anamnesis/AnamnesisView.integration.test.ts`
     → 0 Treffer, d. h. auch indirekt (über die View) war der
     `duplicate()`-Payload nicht getestet.
   - **Bestätigt:** Die Notes-Behauptung war korrekt, es gab keinen Test, der
     `isDefault` im `duplicate()`-Payload erwartet oder ausschließt.

2. **Neuer Testfall in `AnamnesisTemplateSharingModal.test.ts`** (Fehlerfall
   beim Laden der Trainerliste) auf Korrektheit geprüft:
   - Code-Pfad nachvollzogen: Bei rejectetem `apiClient.get` bleibt
     `trainers.value` leer (Initialwert), `error.value` wird gesetzt. Die
     Template-Bedingung `v-else-if="!error && selectableTrainers.length === 0"`
     ist dann `false` (wegen `!error`), wodurch der `v-else`-Zweig greift —
     eine leere Checkbox-Liste ohne sichtbaren Platzhaltertext. Die
     Fehlermeldung aus `v-if="error"` bleibt die einzige sichtbare
     Information.
   - Die Assertions (`toContain('Die Trainerliste konnte nicht geladen
     werden.')` und `not.toContain('Keine weiteren Trainer verfügbar.')`)
     prüfen exakt den im Review beanstandeten UX-Bug und dessen Fix.
   - Mock-Stil (`{ isAxiosError: true, response: {...} }`) ist konsistent mit
     bereits bestehenden Tests in derselben Datei (z. B. Zeile 162-165, 182-185).
   - **Bewertung:** Testfall ist korrekt und deckt den Fehlerfall vollständig ab.

## Hinzugefügte / geänderte Tests

- `frontend/src/api/anamnesis.test.ts`: neue `describe('anamnesisTemplatesApi.duplicate', ...)`-Gruppe
  mit 6 neuen Tests (Lücke aus Punkt 1 geschlossen):
  - lädt Vorlage und Fragen über die id
  - postet Name mit "(Kopie)"-Suffix und unveränderte Beschreibung
  - **Regressionstest:** sendet kein `isDefault`-Feld im Payload
  - vergibt Fragen eine neue, lückenlose `order` statt der ursprünglichen
  - übernimmt `questionText`/`questionType`/`isRequired`/`options` unverändert
  - löst mit der neu erstellten Vorlage auf (unwrapped aus dem data-Envelope)

Keine Produktivcode-Änderungen vorgenommen (Vorgabe eingehalten).

## Akzeptanzkriterien-Abdeckung (Follow-up-Fixes)

- [x] Fix 1 (Sharing-Modal UX-Bug): Fehlermeldung UND "keine Trainer"-Platzhalter
      dürfen nicht gleichzeitig sichtbar sein — getestet in
      `AnamnesisTemplateSharingModal.test.ts::zeigt nur die Fehlermeldung an,
      nicht zusätzlich den "Keine weiteren Trainer verfügbar"-Platzhalter`
      (bereits im Follow-up-Commit enthalten, hier verifiziert, nicht neu
      geschrieben).
- [x] Fix 2 (`duplicate()` ohne totes `isDefault`): getestet in
      `anamnesis.test.ts::anamnesisTemplatesApi.duplicate > sendet kein
      isDefault-Feld im Payload` (neu ergänzt in dieser Session).
- [x] Keine Verhaltensänderung durch Fix 2 über die reine Payload-Bereinigung
      hinaus: getestet durch die übrigen 5 neuen `duplicate()`-Tests (Name,
      Beschreibung, Fragen-Mapping, Reihenfolge, Resolve-Wert bleiben wie
      zuvor).
- [x] Build-Lauffähigkeit (Akzeptanzkriterium laut CLAUDE.md Abschnitt
      "Frontend-Tasks"): `npm run build` erfolgreich, keine TS-Fehler, keine
      neuen Warnings.

## Ausführungs-Ergebnis

### `npm run test -- --run` (Docker-Service `node`)

```
 Test Files  32 passed (32)
      Tests  398 passed (398)
   Start at  11:12:58
   Duration  5.05s
```

(392 Tests laut Notes vor dieser Session + 6 neue `duplicate()`-Tests = 398.
Keine Fehlschläge, keine übersprungenen Tests.)

### `npm run build` (Docker-Service `node`)

```
> frontend@0.0.0 build
> vue-tsc -b && vite build
...
✓ 651 modules transformed.
...
✓ built in 2.71s
```

Erfolgreich, keine TypeScript-Fehler. Einziger Hinweis ist der vorbestehende,
unveränderte Browserslist-Hinweis ("caniuse-lite is 7 months old") — kein
Build-Fehler, kein Chunk-Size-Warning-Zuwachs gegenüber vorherigen Builds.

## Fehler

Keine. Alle Tests (bestehende + neu ergänzte) laufen grün, Build läuft durch.
