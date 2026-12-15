# T11 — `AnamnesisTemplateSharingModal.vue`

## Umgesetzte Dateien

- `frontend/src/components/anamnesis/AnamnesisTemplateSharingModal.vue` (neu)
- `frontend/src/components/anamnesis/AnamnesisTemplateSharingModal.test.ts` (neu)
- `frontend/src/views/anamnesis/AnamnesisView.vue` (geändert)

## Entscheidungen / Umsetzung

- **Struktur/Props** der neuen Modal-Komponente folgen 1:1 dem Muster von
  `AnamnesisTemplateFormModal.vue` (Props `isOpen: boolean`,
  `template?: AnamnesisTemplate | null`; Emits `close`/`saved`; lokaler
  `error: string | null`-State, der im Fehlerfall angezeigt wird, ohne
  `close` zu emittieren).
- **Trainer-Liste laden:** `apiClient.get('/api/v1/trainers/options')`
  direkt in der Komponente aufgerufen — identisches Precedent wie
  `CustomerFormModal.vue:350` / `CourseFormModal.vue:290`. Kein
  zentraler `trainers.ts`-API-Client angelegt (YAGNI, wie in `tasks.md`
  vorgegeben).
- **Aktueller Nutzer ausgeschlossen:** `useAuthStore()` +
  `computed(() => authStore.user)` (Precedent `CustomerFormModal.vue:262-263`),
  `selectableTrainers`-Computed filtert `trainer.id !== currentUser.value?.id`
  heraus.
- **Vorbefüllung:** `watch(() => props.template, ...)` (mit `immediate: true`)
  setzt `selectedTrainerIds` aus `template.sharedWithTrainerIds`; zusätzlich
  setzt `watch(() => props.isOpen, ...)` beim Öffnen dieselbe Vorbefüllung
  erneut und triggert `loadTrainers()` — analog zu
  `CustomerFormModal.vue`s `watch(() => props.isOpen, ...)`-Handler (ohne
  `immediate`, siehe Testhinweis unten).
- **Lieferung der aktuellen Freigaben:** Die eigentliche
  `GET /anamnesis-templates/{id}`-Abfrage (um frische
  `sharedWithTrainerIds` zu erhalten, da `index()` dieses Feld laut T08
  nicht liefert) passiert **in `AnamnesisView.vue`** in der neuen Funktion
  `openSharingModal()`, exakt analog zum bestehenden `openTemplateModal()`
  (`AnamnesisView.vue:373-385`). Das Modal selbst erhält das bereits
  vollständige `AnamnesisTemplate`-Objekt per Prop (Design-Entscheidung 5
  in `design.md` Teil B: "Die Freigabe-Verwaltungs-UI im Frontend ruft vor
  dem Öffnen des Freigabe-Dialogs `GET /api/v1/anamnesis-templates/{id}`
  auf").
- **Speichern:** `anamnesisTemplatesApi.syncShares(template.id,
  selectedTrainerIds.value)` (aus T09, unverändert). Erfolg → `emit('saved')`;
  `AnamnesisView.vue`s `handleSharingSaved()` lädt die Templateliste neu,
  zeigt eine Erfolgsmeldung (`showSuccess`) und schließt das Modal
  (`closeSharingModal()`).
- **Fehlerbehandlung:** `axios.isAxiosError<{ message?: string }>(err)` —
  identisches Muster wie in `AnamnesisTemplateImportButton.vue`. Die
  Backend-Nachricht (z. B. 422 "Standard-Vorlagen können nicht gezielt
  freigegeben werden." oder 403) wird im Modal selbst angezeigt (lokaler
  `error`-Banner), **kein** `emit('close')` im Catch-Zweig — das Modal
  bleibt offen, bis der Nutzer aktiv "Abbrechen" klickt oder erfolgreich
  speichert.
- **"Freigeben"-Button** in `AnamnesisView.vue`s Template-Karten-Liste
  ergänzt, direkt neben dem bestehenden "Löschen"-Button. Sichtbarkeits-
  bedingung exakt wie in `tasks.md` gefordert:
  `!template.isDefault && template.trainerId === currentUser?.id`. Dafür
  wurde `useAuthStore()`/`currentUser`-Computed neu in `AnamnesisView.vue`
  eingeführt (vorher nicht vorhanden).

## Abweichungen von der Tasks-Beschreibung

- Die in `tasks.md` genannte Zeilenangabe "Zeilen 145-172" für die
  Template-Karten-Liste war durch T09/T10 bereits verschoben (aktuell
  Zeilen 148-176 vor dieser Task); der neue Button wurde an der
  inhaltlich korrekten Stelle (innerhalb derselben Karten-Button-Leiste)
  ergänzt, keine funktionale Abweichung.

## Test-Hinweis (wichtig für Reviewer/Tester)

- Die Komponente lädt die Trainerliste über einen
  `watch(() => props.isOpen, ...)`-Handler **ohne** `immediate: true`
  (identisches Verhalten wie `CustomerFormModal.vue`). Ein `mount(...,
  { props: { isOpen: true, ... } })` triggert diesen Watcher **nicht**,
  da Vue-Watcher nur auf *Änderungen* reagieren, nicht auf den initialen
  Wert. Der Vitest-Testfall verwendet daher das etablierte Precedent-Muster
  aus `CustomerFormModal.test.ts` (`mount` mit `isOpen: false`, danach
  `await wrapper.setProps({ isOpen: true })`).

## QA-Ergebnisse (Docker-Service `node`)

- `npm run lint` — 0 Fehler (nur vorbestehende, repo-weite Stil-Warnings,
  identisch zum Muster der Nachbarkomponenten wie
  `AnamnesisTemplateFormModal.vue`/`AnamnesisTemplateImportButton.vue`;
  keine neuen Fehler durch diese Task).
- `npm run test` (volle Suite) — 31 Testdateien, 384 Tests, alle grün
  (inkl. 9 neuer Tests in `AnamnesisTemplateSharingModal.test.ts`).
- `npm run build` — `vue-tsc -b && vite build` läuft fehlerfrei und ohne
  Warnings durch.

## Offene Punkte für Reviewer/Tester

- Keine. Alle 5 Akzeptanzkriterien aus `tasks.md` T11 sind durch die
  Implementierung und die begleitenden Vitest-Tests abgedeckt.
