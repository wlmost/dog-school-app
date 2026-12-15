# T12: Totes `isDefault`-Feld aus `AnamnesisTemplateFormModal.vue` entfernen

## Änderungen

- `frontend/src/components/anamnesis/AnamnesisTemplateFormModal.vue`:
  In `save()` das hart codierte `isDefault: false` aus dem Payload-Objekt
  entfernt (war Zeile 393). Der Payload für `createTemplate()`/
  `updateTemplate()` enthält jetzt nur noch `name`, `description`,
  `questions`.
- `frontend/src/api/anamnesis.ts`: Scope-Erweiterung gegenüber der
  Task-Beschreibung (die nur die `.vue`-Datei nennt), aber notwendig für
  ein grünes `npm run build`: Das Feld `isDefault: boolean` wurde aus dem
  Parametertyp von `anamnesisTemplatesApi.createTemplate(data: {...})`
  entfernt. Begründung:
  - `createTemplate()` wird **ausschließlich** von
    `AnamnesisTemplateFormModal.vue` aufgerufen (verifiziert per
    `grep -rn "createTemplate" frontend/src`). Ohne diese Anpassung wäre
    das entfernte `isDefault: false` im Payload ein TypeScript-Fehler
    (fehlendes Pflichtfeld), da der Parametertyp `isDefault: boolean`
    (nicht optional) verlangte.
  - Backend (T03) ignoriert `isDefault`/`is_default` aus dem Request-Body
    ohnehin vollständig (`AnamnesisTemplatePayload::rules()` kennt das
    Feld nicht mehr) — das Entfernen ist rein aufräumend, keine
    Verhaltensänderung.
  - `anamnesisTemplatesApi.duplicate()` (Zeile ~161) setzt `isDefault:
    false` weiterhin, ruft aber `apiClient.post()` direkt auf (nicht
    `createTemplate()`) und ist von dieser Änderung nicht betroffen —
    bewusst unverändert gelassen, da außerhalb des Task-Scopes und ohne
    Build-Relevanz.

## Tests

- Keine vorhandene Komponenten-Testdatei für
  `AnamnesisTemplateFormModal.vue` (`find ... -iname
  "*AnamnesisTemplateFormModal*"` liefert nur die `.vue`-Datei selbst).
  Keine Tests zu diesem Payload, die angepasst werden mussten/konnten.
- `frontend/src/api/anamnesis.test.ts` enthält keine Tests zu
  `createTemplate()`/`updateTemplate()`, daher keine Anpassung nötig.

## QA (Docker, Service `node`)

- `npm run lint`: 0 Fehler, 88 Warnungen in den beiden berührten Dateien
  (`AnamnesisTemplateFormModal.vue`, `anamnesis.ts`) — alle bereits vor
  dieser Änderung vorhanden (Attribute-Reihenfolge, `no-explicit-any` in
  Alt-Code etc.), keine neu eingeführten Warnungen durch diesen Diff.
  Projektweit ebenfalls 0 Fehler (3277 Warnungen, Bestandscode,
  unverändert durch diesen Diff — bewusst nicht mit `--fix`
  angefasst, siehe Projekt-Policy zu großen mechanischen Reformats).
- `npx vitest run` (komplette Suite): 31 Testdateien, 389 Tests, alle
  grün.
- `npm run build` (`vue-tsc -b && vite build`): läuft fehlerfrei durch,
  keine TypeScript-Fehler, keine Build-Warnungen.

## Offene Punkte / Risiken

- Keine. Die Änderung ist rein additiv aufräumend und ohne
  Laufzeitverhalten-Änderung (Backend ignorierte das Feld bereits seit
  T03).
