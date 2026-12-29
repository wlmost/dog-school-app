# Notes: T04 — Medien-Abschnitt in `DogOverviewView.vue` mit echter Upload-/Lösch-Funktionalität

## Angelegte/geänderte Dateien

- **Geändert:** `frontend/src/views/dogs/DogOverviewView.vue`:
  - Platzhalter-Abschnitt "Medien" (bisher Zeile 200-206) ersetzt durch
    einen echten Medien-Abschnitt (jetzt `DogOverviewView.vue:200-232`):
    - Datei-Auswahl: sichtbarer `<label class="cursor-pointer">`-Button
      (Stil `.btn.btn-primary`, identisch zum Profilbild-Upload-Muster in
      `DogFormModal.vue:55-65`) mit dahinter verstecktem
      `<input type="file" accept=".jpg,.jpeg,.png,.gif,.webp,.mp4,.mov,.avi,
      .pdf,.doc,.docx" class="hidden" @change="handleUpload">`. Während
      `uploading === true` wird der Button per `:disabled` auf dem Input
      und `opacity-50 pointer-events-none` auf dem Label deaktiviert,
      zeigt einen kleinen `animate-spin`-Indikator (gleiches
      Spinner-Muster wie z. B. `SettingsView.vue:12`) plus Text "Wird
      hochgeladen...".
    - Inline-Fehleranzeige (`mediaError`), gleicher Banner-Stil wie der
      bestehende Error-State von `loadOverview()`
      (`DogOverviewView.vue:9-22`, hier als eigener, kleinerer Banner nur
      im Medien-Abschnitt statt global).
    - `<AttachmentList :attachments="dog.attachments ?? []" :can-delete="true"
      view-mode="grid" @delete="handleDeleteAttachment" />` — **ohne**
      `:get-public-url`-Prop, wie von T03 vorgesehen (`AttachmentList.vue`
      bevorzugt automatisch `attachment.url`, das `DogAttachmentResource`
      liefert; siehe `task-T03.notes.md`, Abschnitt "Offene Punkte für
      T04").
  - Neuer Import `import AttachmentList, { type GenericAttachment } from
    '@/components/AttachmentList.vue'` (Named-Export ergänzt, Default
    unverändert) und `import { dogAttachmentsApi, type DogAttachment } from
    '@/api/dogAttachments'`.
  - `DogOverview`-Interface um `attachments?: DogAttachment[]` ergänzt.
  - Zwei neue, von `loading`/`error` bewusst getrennte Refs:
    `uploading` (Ladezustand nur für den Upload-Vorgang, tasks.md T04
    Punkt 2) und `mediaError` (Fehlertext nur für den Medien-Abschnitt).
  - `extractMediaErrorMessage(err: unknown): string` — liest
    `err.response.data.errors.file[0]` (typ-spezifische deutsche
    422-Meldung aus `StoreDogAttachmentRequest::withValidator()`, siehe
    `task-T02.notes.md`) bevorzugt vor `err.response.data.message`, mit
    generischem Fallback-Text. Wird für Upload- und Lösch-Fehler gleich
    genutzt (DRY), da beide Mutationen dasselbe Response-Shape
    zurückgeben können.
  - `handleUpload(event: Event)`: liest die ausgewählte Datei aus dem
    nativen `<input>`-Element, setzt den Input sofort zurück (damit
    dieselbe Datei nach einem fehlgeschlagenen Versuch erneut ausgewählt
    werden kann), ruft bei vorhandener Datei
    `dogAttachmentsApi.uploadAttachment(dog.value.id, file)` auf. Bei
    Erfolg wird das zurückgegebene Attachment **vorangestellt**
    (`[attachment, ...(dog.value.attachments ?? [])]`) — kein Reload von
    `loadOverview()` (design.md Entscheidung 2: "Frontend aktualisiert
    nach erfolgreichem Upload/Löschen lokal die Liste in-memory"). Bei
    Fehler wird `mediaError` gesetzt, die Seite bleibt vollständig
    nutzbar (kein globaler `error`/`forbidden`/`notFound`-Zustand
    betroffen).
  - `handleDeleteAttachment(attachment: GenericAttachment)`: reagiert auf
    das `@delete`-Event von `AttachmentList` (die native
    `confirm()`-Bestätigung läuft bereits intern in
    `AttachmentList.vue::deleteAttachment()`, siehe T03), ruft
    `dogAttachmentsApi.deleteAttachment(attachment.id)` auf und entfernt
    den Eintrag bei Erfolg lokal per `.filter()` aus
    `dog.value.attachments` — ebenfalls kein Full-Reload.
- **Geändert:** `frontend/src/views/dogs/DogOverviewView.test.ts`:
  - Testtitel "zeigt alle sechs inhaltlichen Abschnitte plus den
    Medien-Platzhalter" → "... plus den Medien-Abschnitt" (Text
    angepasst, Assertion auf die `h2`-Überschriften unverändert, da sich
    die Abschnittsüberschrift selbst nicht geändert hat).
  - `describe('Medien-Platzhalter', ...)` (bisheriger Test: kein
    Datei-Input, kein zusätzlicher API-Call, nur Hinweistext) komplett
    ersetzt durch `describe('Medien', ...)` mit sechs neuen Tests:
    1. Upload-Button und vorhandene Medien werden angezeigt (Fixture mit
       einem Attachment).
    2. Erfolgreicher Upload: `apiClient.post` wird mit der erwarteten
       URL/`FormData`/Multipart-Header aufgerufen, das neue Attachment
       erscheint im Text, `apiClient.get` wurde weiterhin nur **einmal**
       aufgerufen (Beleg für "kein Full-Reload").
    3. Abgelehnter Upload (gemockte 422-Antwort mit
       `errors.file[0]` = "Das Video darf maximal 512 MB groß sein."):
       Meldung erscheint im Text, die übrige Seite
       (`Halter-Stammdaten`, Datei-Input) bleibt sichtbar/nutzbar.
    4. Erfolgreiches Löschen nach Bestätigung (`confirm` via
       `vi.stubGlobal` auf `true` gestubbt): `apiClient.delete` mit der
       erwarteten URL aufgerufen, Attachment verschwindet aus dem Text,
       `apiClient.get` weiterhin nur einmal aufgerufen.
    5. Abgebrochene Löschung (`confirm` auf `false` gestubbt):
       `apiClient.delete` wird **nicht** aufgerufen, Attachment bleibt
       sichtbar.
  - Datei-Auswahl wird über die in Vue-Test-Utils übliche Technik
    simuliert: `Object.defineProperty(input.element, 'files', { value:
    [file], writable: false })` gefolgt von `input.trigger('change')`
    (Standardmuster für `<input type="file">`-Tests, kein Vorbild im
    Bestand für diesen exakten Fall gefunden, aber die einzige
    funktionierende Technik mit jsdom/happy-dom, da `files` eine
    Read-only-`FileList`-Property ist, die sich nicht per `setValue()`
    o. Ä. setzen lässt).

## Abweichungen von `tasks.md`/`design.md` (mit Begründung)

1. **Fehleranzeige als dedizierter Inline-Banner im Medien-Abschnitt**
   statt Toast (`useToastStore`), obwohl `TrainingLogsView.vue` für
   seine Trainings-Attachment-Uploads durchgängig Toasts nutzt
   (`toastStore.error(...)`/`toastStore.success(...)`). `tasks.md` T04
   Punkt 1 schreibt explizit vor: "Fehlermeldung ... dem Nutzer anzeigen
   (**gleiches Muster wie bestehende Fehlerbehandlung in
   `loadOverview()`**, `DogOverviewView.vue:312-323`)" — das ist ein
   lokaler `error`-Ref mit Inline-Banner, kein Toast. Dieser expliziten
   Vorgabe wurde Vorrang vor dem abweichenden Toast-Muster aus
   `TrainingLogsView.vue` gegeben, da `tasks.md` für genau diese Task
   das Vorbild explizit benennt. Für den Erfolgsfall ist keine
   Toast-/Banner-Anzeige vorgesehen (`tasks.md` nennt nur die
   Aktualisierung der Liste als sichtbaren Erfolgsindikator) — ebenfalls
   bewusst kein Toast ergänzt, um nicht über den beauftragten Umfang
   hinauszugehen (YAGNI).
2. **Kein `:get-public-url`-Prop an `AttachmentList`** — `tasks.md` T04
   Punkt 1 hat zwei Varianten zur Wahl gestellt und die "einfachere,
   bevorzugte" Variante (serverseitiges `url`-Feld direkt nutzen)
   ausdrücklich T03 zur Entscheidung überlassen. T03 hat sich dafür
   entschieden (`task-T03.notes.md`, Abweichung 3) — T04 übernimmt
   dieses Ergebnis unverändert, wie dort bereits für T04 vorgemerkt.
3. **`input.value = ''` sofort nach dem Lesen der Datei**, nicht erst im
   `finally`-Block des Upload-Versuchs. Begründung: Ermöglicht dem Nutzer
   sofort eine neue Auswahl (auch während ein vorheriger Upload noch
   läuft, was durch `:disabled` auf dem Input ohnehin verhindert wird) und
   stellt sicher, dass ein erneutes Auswählen **derselben** Datei nach
   einem Fehler zuverlässig ein `change`-Event auslöst (Browser feuern
   `change` sonst nicht, wenn sich der Dateiname nicht ändert). Keine
   Vorgabe dazu in `tasks.md`/`design.md`, pragmatische Standardlösung
   für dieses bekannte HTML-Input-Verhalten.

## QA-Ergebnis

- **`npx eslint` gezielt auf die beiden geänderten Dateien:** 0 Errors,
  ausschließlich bereits vor dieser Task in der Datei vorhandene
  Template-Stil-Warnings (`vue/max-attributes-per-line`,
  `vue/singleline-html-element-content-newline` u. Ä., identisches
  Muster wie im übrigen, unveränderten Template) plus zwei neue
  Warnings exakt desselben Typs, der auch im übrigen Projekt bereits an
  sehr vielen Stellen vorkommt (`vue/html-self-closing` für das neue
  `<input type="file">` und den neuen Spinner-`<span>`) — siehe z. B.
  `DogFormModal.vue`, das identische `<input type="file" .../>`-Warnings
  bereits vor dieser Task produziert. Keine neuen Error-Kategorien.
- **`npm run lint` (gesamtes Frontend):** 0 Errors, 3345 Warnings
  (vorher laut `task-T03.notes.md`: 3339 Warnings) — die 6 zusätzlichen
  Warnings entsprechen exakt den oben genannten, bereits im Bestand
  etablierten Stilmustern, keine neuen Regeln verletzt.
- **`npm run test` (Vitest):** `39 passed (39 Testdateien), 456 passed
  (456 Tests)` — Netto +4 gegenüber den 452 Tests nach T03 (1
  ersetzter Platzhalter-Test, 5 neue Medien-Tests: 452 − 1 + 5 = 456).
  Keine Regression in den übrigen 38 Testdateien.
- **`npm run build` (`vue-tsc -b && vite build`):** läuft fehlerfrei
  durch, keine TypeScript-Fehler, keine Build-Warnings.

## Status des Gesamt-Changes `add-dog-media-upload`

Mit T04 sind alle vier Tasks (T01-T04) implementiert und in `tasks.md`
vollständig abgehakt. Der Change ist damit funktional vollständig und
bereit für die nächsten Workflow-Schritte (Reviewer + Tester parallel,
danach Architekt Modus B).
