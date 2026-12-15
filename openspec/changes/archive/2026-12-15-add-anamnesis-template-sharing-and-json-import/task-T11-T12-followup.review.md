# Review: T11-T12-followup

**Gesamtempfehlung:** ok

## Muss (blockiert Abnahme)

Keine.

## Sollte (vor Merge erledigen, kann diskutiert werden)

- **[Korrektheit/UX]** `frontend/src/components/anamnesis/AnamnesisTemplateSharingModal.vue:35,139-149`:
  Die neue Bedingung `v-else-if="!error && selectableTrainers.length === 0"` löst den in
  `task-T11.review.md` beschriebenen Fall korrekt (erster `loadTrainers()`-Aufruf schlägt
  fehl, `trainers.value` ist noch `[]` aus der Initialisierung), deckt aber nicht den Fall ab,
  dass die Komponente bereits einmal erfolgreich geladen hat und ein *späterer* `loadTrainers()`-
  Aufruf fehlschlägt: `trainers` (Zeile 111) und damit `selectableTrainers` werden im `catch`-
  Zweig von `loadTrainers()` (Zeile 144-146) nicht zurückgesetzt. Da
  `AnamnesisView.vue:213-218` die Modal-Komponente dauerhaft mountet (nur das `isOpen`-Prop
  wechselt, kein `v-if`/Remount), bleibt bei einem erneuten Öffnen mit fehlgeschlagenem Laden
  die *alte* Trainerliste aus dem vorherigen erfolgreichen Aufruf bestehen. In diesem Fall
  greift die neue Bedingung nicht (da `selectableTrainers.length > 0`), es wird in den
  `v-else`-Zweig (Zeile 39-53) gesprungen und die veraltete Checkbox-Liste **zusammen mit**
  der Fehlermeldung "Die Trainerliste konnte nicht geladen werden." angezeigt — exakt die Art
  von widersprüchlicher Anzeige, die der Fix eigentlich beheben sollte, nur mit vertauschten
  Rollen (nicht der leere Platzhalter, sondern eine stale Liste neben der Fehlermeldung). Die
  Behauptung in `task-T11-T12-followup.notes.md:10` ("Bei einem Ladefehler bleibt
  `selectableTrainers` leer") trifft damit nicht generell zu, sondern nur beim allerersten
  Ladeversuch. Vorschlag: in `loadTrainers()` vor dem `try` bzw. im `catch`-Zweig
  `trainers.value = []` setzen, damit nach einem Fehler nie eine veraltete Liste neben der
  Fehlermeldung sichtbar ist.

## Könnte (optional, Verbesserung)

Keine weiteren Punkte.

## Lob (kurz, was gut gelöst wurde)

- `frontend/src/components/anamnesis/AnamnesisTemplateSharingModal.vue:35`: Die gewählte,
  minimale Änderung (`!error &&` ergänzt) behebt den im ursprünglichen `task-T11.review.md`
  konkret beschriebenen und am häufigsten auftretenden Fall (erster Ladeversuch schlägt fehl)
  exakt wie dort vorgeschlagen, ohne unnötige Umbauten am restlichen Template.
- `frontend/src/api/anamnesis.ts:157-167`: Die Entfernung von `isDefault: false` aus dem
  `duplicate()`-Payload ist vollständig — `newTemplate` ist ein inline erzeugtes Literal ohne
  Typzwang gegen `createTemplate()`s Parametertyp, es gibt keine weitere Stelle, die das Feld
  für diesen Aufruf erwartet (verifiziert per `grep -n "duplicate" frontend/src/api/anamnesis.ts
  frontend/src/views/anamnesis/AnamnesisView.vue`: einziger Aufrufer ist
  `AnamnesisView.vue:430`, der nur die `id` übergibt). Die Begründung aus `task-T12.review.md`
  (Backend ignoriert `isDefault` beim Anlegen, siehe
  `backend/app/Support/AnamnesisTemplatePayload.php:16,24`) bleibt für diesen zweiten
  Aufrufer identisch gültig.
- Beide Fixes sind klar auf die in den vorherigen Reviews dokumentierten Befunde
  zurückgeführt (`task-T11-T12-followup.notes.md`), mit korrekten Datei:Zeile-Referenzen.
