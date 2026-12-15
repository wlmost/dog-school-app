# Review: T11

**Gesamtempfehlung:** ok

## Muss (blockiert Abnahme)

Keine.

## Sollte (vor Merge erledigen, kann diskutiert werden)

- **[Lesbarkeit/UX]** `frontend/src/components/anamnesis/AnamnesisTemplateSharingModal.vue:19-21` und `:35-37`:
  Die Fehlermeldung (`v-if="error"`) und der "Keine weiteren Trainer verfügbar"-Platzhalter
  (`v-else-if="selectableTrainers.length === 0"`) sind unabhängige Bedingungen. Schlägt
  `loadTrainers()` fehl (Zeile 144f.: `error.value = extractErrorMessage(...)`), bleibt
  `trainers.value` leer (`[]`) und `loadingTrainers.value` wird in `finally` auf `false`
  gesetzt (Zeile 147) — dadurch werden **beide** Meldungen gleichzeitig angezeigt: "Die
  Trainerliste konnte nicht geladen werden." UND "Keine weiteren Trainer verfügbar.". Letztere
  suggeriert fälschlich, es gäbe tatsächlich keine Trainer, statt dass das Laden fehlschlug.
  Vorschlag: `v-else-if="selectableTrainers.length === 0 && !error"` ergänzen, oder den
  Platzhalter nur zeigen, wenn kein Fehler vorliegt.

- **[DRY]** `frontend/src/components/anamnesis/AnamnesisTemplateSharingModal.vue:123-133`:
  Die Vorbefüllungslogik `newTemplate?.sharedWithTrainerIds ? [...newTemplate.sharedWithTrainerIds] : []`
  bzw. `props.template?.sharedWithTrainerIds ? [...props.template.sharedWithTrainerIds] : []`
  ist in den beiden `watch`-Handlern (Zeile 123-125 und 127-133) praktisch identisch
  dupliziert. Im Precedent `CustomerFormModal.vue:312-329` übernimmt ausschließlich der
  `watch(() => props.customer, ...)`-Handler die Formular-Vorbefüllung; `watch(() =>
  props.isOpen, ...)` (Zeile 293-303 dort) kümmert sich nur um Laden/Reset, nicht erneut um
  dieselbe Vorbefüllung. Vorschlag: eine kleine Funktion `prefillSelection(template)`
  extrahieren und aus beiden Watchern aufrufen, um Drift bei künftigen Änderungen zu
  vermeiden (z. B. falls `sharedWithTrainerIds` künftig anders normalisiert werden muss).

## Könnte (optional, Verbesserung)

- Keine weiteren Punkte.

## Lob (kurz, was gut gelöst wurde)

- `frontend/src/components/anamnesis/AnamnesisTemplateSharingModal.vue:97`: `template?: AnamnesisTemplate | null`
  ist sauber typisiert — im Gegensatz zum Precedent `AnamnesisTemplateFormModal.vue:251`
  (`template?: any`) wird hier kein `any` verwendet, was Tippfehler bei
  `sharedWithTrainerIds` früh im Compiler abgefangen hätte.
- Die bewusste Entscheidung, im Fehlerfall **kein** `emit('close')` auszulösen (Zeile 160-164),
  ist exakt wie im Akzeptanzkriterium gefordert umgesetzt und durch einen expliziten Testfall
  (`AnamnesisTemplateSharingModal.test.ts:147-165`) abgesichert.
- Gute Nachvollziehbarkeit durch `task-T11.notes.md`: Precedent-Referenzen (Datei:Zeile) für
  jede Design-Entscheidung sind konkret und beim Nachprüfen zutreffend (z. B.
  `CustomerFormModal.vue:350`-Precedent für `apiClient.get('/api/v1/trainers/options')`
  stimmt mit `frontend/src/components/CustomerFormModal.vue:349-350` überein).
- Konsistente Fehlerbehandlung via `axios.isAxiosError<{ message?: string }>(err)`, identisch
  zum Muster in `AnamnesisTemplateImportButton.vue:70-75`.
