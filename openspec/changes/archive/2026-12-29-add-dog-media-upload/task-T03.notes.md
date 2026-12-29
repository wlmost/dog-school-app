# Notes: T03 — `AttachmentList.vue` verallgemeinern und `dogAttachments.ts`-API-Modul

## Angelegte/geänderte Dateien

- **Neu:** `frontend/src/api/dogAttachments.ts` — Struktur analog zu
  `frontend/src/api/trainingAttachments.ts:1-85`. Interface `DogAttachment`
  (`id`, `dogId`, `fileType`, `filePath`, `fileName`, `uploadedAt`, `url`,
  `downloadUrl`, `createdAt`, `updatedAt` — exakt das von
  `DogAttachmentResource` aus T02 gelieferte camelCase-Shape, siehe
  `task-T02.notes.md`). Klasse `DogAttachmentsApi`:
  - `uploadAttachment(dogId: number, file: File): Promise<DogAttachment>` —
    POST `/api/v1/dogs/${dogId}/attachments` als `FormData` mit Feldname
    `file` (kein `trainingLogId`-Äquivalent nötig, die Dog-ID steckt in der
    Route).
  - `deleteAttachment(id: number): Promise<void>` — DELETE
    `/api/v1/dog-attachments/${id}`.
  - `getDownloadUrl(id: number): string` — baut die URL aus
    `apiClient.defaults.baseURL` zusammen, führt **keinen** `fetch` aus
    (Route liefert die Datei direkt aus, siehe `task-T02.notes.md`).
  - **Bewusst kein `getPublicUrl`** (siehe tasks.md T03 Punkt 1 und
    `design.md` Entscheidung 5) — die fertige Anzeige-URL kommt bereits als
    `url`-Feld vom Backend.
  - Singleton-Export `dogAttachmentsApi`, Stil identisch zum
    `trainingAttachmentsApi`-Singleton.
- **Neu:** `frontend/src/api/dogAttachments.test.ts` — Vitest, mockt
  `@/api/client` (Vorbild: `frontend/src/api/settings.test.ts`). Prüft:
  POST-URL/Multipart-Header, Feldname `file` in der `FormData`, Rückgabe des
  `data.data`-Objekts, DELETE-Aufruf mit korrekter URL,
  `getDownloadUrl()`-Zusammenbau. 6 Tests, alle grün.
- **Geändert:** `frontend/src/components/AttachmentList.vue`:
  - Neues, exportiertes `export interface GenericAttachment` (im
    `<script setup>`-Block, analog zum bereits im Repo etablierten Muster
    in `CourseRecurrenceForm.vue:4`, type-only export, keine
    Laufzeit-Auswirkung) mit den tatsächlich genutzten Feldern (`id`,
    `fileType`, `filePath`, `fileName`, `uploadedAt`, `downloadUrl`) plus
    einem **neuen, optionalen** Feld `url?: string`.
  - Prop-Typ `attachments: TrainingAttachment[]` → `attachments:
    GenericAttachment[]`.
  - Neue, optionale Prop `getPublicUrl?: (filePath: string) => string`,
    Default `(filePath) => trainingAttachmentsApi.getPublicUrl(filePath)`
    (Funktion direkt als Default, nicht als Factory — korrektes
    `withDefaults`-Verhalten für Function-Props in Vue 3.5, verifiziert
    gegen `vue-tsc -b`).
  - Neue Hilfsfunktion `resolveUrl(attachment)`:
    `attachment.url ?? props.getPublicUrl(attachment.filePath)` — löst die
    in `tasks.md` T04 Punkt 1 offen gelassene Detailentscheidung
    ("AttachmentList.vue in T03 so erweitern, dass sie bei vorhandenem
    `url`-Feld … dieses direkt nutzt") **im Sinne der dort als "einfacher,
    bevorzugt" markierten Variante**: `AttachmentList.vue` selbst
    bevorzugt `attachment.url`, fällt nur ohne dieses Feld auf
    `getPublicUrl(filePath)` zurück. T04 kann deshalb
    `:attachments="dog.attachments"` direkt übergeben, ohne eine eigene
    `get-public-url`-Funktion zu bauen, die über `filePath` nachschlägt.
  - `viewAttachment()`/Template (`<img>`/`<video>` `:src`) nutzen jetzt
    `resolveUrl(attachment)` statt des vormals fest importierten
    `trainingAttachmentsApi.getPublicUrl(attachment.filePath)`.
  - Emits-Typen (`delete`, `view`) von `TrainingAttachment` auf
    `GenericAttachment` umgestellt.
  - Import von `type TrainingAttachment` entfernt (nicht mehr benötigt);
    Import von `trainingAttachmentsApi` bleibt (für den Default-Wert der
    neuen Prop).
- **Neu:** `frontend/src/components/AttachmentList.test.ts` — Vitest +
  `@vue/test-utils` (Vorbild: `PaginationControls.test.ts`). 6 Tests:
  Rendering eines reinen `GenericAttachment[]`-Arrays ohne
  `trainingLogId`-Feld (strukturtyp-Test), Nutzung einer übergebenen
  `getPublicUrl`-Prop statt des Defaults beim Klick auf "Anzeigen" (inkl.
  `window.open`-Stub via `vi.stubGlobal`), Vorrang von `attachment.url` vor
  `getPublicUrl` im `<img>`-`src`, Fallback auf `getPublicUrl` ohne
  `url`-Feld, Bestätigungs-/Ablehnungspfad von `deleteAttachment()` über
  `vi.stubGlobal('confirm', …)` (Vorbild:
  `frontend/src/views/AnnouncementsView.test.ts:314`).
- **Geändert:** `frontend/src/views/training/TrainingLogsView.vue` — **nicht
  in `tasks.md`/`design.md` als zu ändernde Datei gelistet**, aber beim
  Build (`vue-tsc -b`) als zweiter, bislang unberücksichtigter Call-Site von
  `AttachmentList.vue` identifiziert (zusätzlich zu
  `DogOverviewView.vue:171-178`, der einzigen im Kontext/Design
  dokumentierten Verwendung). Fix: `handleDelete`/`handleView`-Parametertyp
  von `TrainingAttachment` auf `GenericAttachment` umgestellt (importiert
  aus `@/components/AttachmentList.vue`) — beide Funktionen nutzen ohnehin
  nur `attachment.id` bzw. loggen das Objekt, keine
  Verhaltensänderung. `TrainingAttachment`-Import bleibt (weiterhin für
  `attachments = ref<TrainingAttachment[]>([])` benötigt).

## Abweichungen von `tasks.md`/`design.md` (mit Begründung)

1. **Zusätzliche Anpassung in `TrainingLogsView.vue`**, obwohl weder
   `tasks.md` T03 noch `design.md` diese Datei in der Dateiliste nennen.
   Grund: `design.md` (Kontext-Abschnitt "Frontend: bestehende
   Komponenten") beschreibt nur `DogOverviewView.vue:171-178` als
   bestehenden Aufrufer von `AttachmentList`, verifiziert aber nicht
   vollständig alle Call-Sites im Repo. `grep -rn "AttachmentList"
   frontend/src/**` zeigt einen zweiten, in den Vorarbeiten nicht erwähnten
   Aufrufer (`TrainingLogsView.vue:42-49`), dessen `@delete`/`@view`-Handler
   explizit auf `TrainingAttachment` typisiert waren. Ohne diese Anpassung
   hätte `vue-tsc -b` (Teil von `npm run build`, Akzeptanzkriterium
   "`npm run build` läuft ohne Warnings durch") mit zwei `TS2322`-Fehlern
   fehlgeschlagen — die Anforderung "bestehende Call-Sites im Code suchen
   und anpassen, falls sich die Prop-Signatur ändert — nicht kaputt
   machen" im Auftrag deckt genau diesen Fall ab. Die Änderung ist rein auf
   Typ-Ebene (Parametertyp verbreitert von `TrainingAttachment` auf die
   schmalere `GenericAttachment`), keine Verhaltensänderung: Beide Handler
   lesen nur `attachment.id` bzw. loggen das komplette (zur Laufzeit
   unveränderte) Objekt.
2. **`GenericAttachment` wird aus der `.vue`-Datei exportiert** statt in
   einer separaten `frontend/src/types/attachment.ts`. `design.md`
   Entscheidung 3 hat diese Detailentscheidung ausdrücklich T03
   überlassen. Begründung für den gewählten Weg: Das Repo kennt dieses
   Muster bereits (`CourseRecurrenceForm.vue:4`, `export interface
   RecurrenceRule`), zusätzliche Datei für einen einzigen, eng an die
   Komponente gebundenen Typ wäre YAGNI.
3. **`AttachmentList.vue` bevorzugt `attachment.url` selbst** (statt dass
   T04 in `DogOverviewView.vue` eine eigene `get-public-url`-Lookup-Funktion
   bauen muss). `tasks.md` T04 Punkt 1 hat diese Detailentscheidung
   ausdrücklich "bei T03/dev-typescript" verortet und die serverseitige
   Variante als "einfacher, bevorzugt" markiert — dafür entschieden.
   Konsequenz für T04: `:get-public-url` muss dort **nicht** gesetzt werden,
   wenn `dog.attachments` bereits ein `url`-Feld pro Eintrag mitbringt
   (das T02 liefert); der Default-Fallback bleibt nur für
   `TrainingAttachment`-Fälle relevant, die kein `url`-Feld haben.

## QA-Ergebnis

- **`npm run lint`:** 0 Errors (projektweit 3339 bereits bestehende
  Warnings, ausschließlich in unberührten Template-Stilregeln wie
  `vue/max-attributes-per-line` — identisch zum Stand vor dieser Task,
  keine neuen Warnings in den geänderten/neuen Dateien). Gezielter Lauf
  `npx eslint src/components/AttachmentList.vue
  src/components/AttachmentList.test.ts src/api/dogAttachments.ts
  src/api/dogAttachments.test.ts`: 58 Warnings, 0 Errors — alle 58
  Warnings liegen ausschließlich im unveränderten Template-Markup von
  `AttachmentList.vue` (vorbestehender Stil, z. B.
  `vue/max-attributes-per-line`), keine davon in den beiden neu
  angelegten Zeilen (`:src="resolveUrl(attachment)"`) oder in den neuen
  Dateien.
- **`npm run test` (Vitest):** `39 passed (39 Testdateien), 452 passed
  (452 Tests)` — inkl. der 6 neuen Tests in `AttachmentList.test.ts` und
  der 6 neuen Tests in `dogAttachments.test.ts`, keine Regression in den
  33 bestehenden Testdateien (u. a. keine Regression durch die
  `TrainingLogsView.vue`-Typanpassung, da dort keine Tests existieren, die
  diese Funktionssignaturen prüfen — Build-Check deckt die Typkorrektheit
  ab).
- **`npm run build`:** `vue-tsc -b && vite build` läuft fehlerfrei durch,
  keine TypeScript-Fehler, keine Build-Warnings.

## Offene Punkte für T04

- `DogOverviewView.vue` kann `<AttachmentList :attachments="dog.attachments
  ?? []" :can-delete="true" view-mode="grid" @delete="handleDelete" />`
  **ohne** `:get-public-url`-Prop verwenden — `DogAttachment.url` (von T02
  geliefert) wird von `AttachmentList.vue` automatisch bevorzugt (siehe
  Abweichung 3 oben). Das vereinfacht die in `tasks.md` T04 Punkt 1
  skizzierte Variante B.
- `dogAttachmentsApi` (aus `@/api/dogAttachments`) stellt `uploadAttachment`,
  `deleteAttachment`, `getDownloadUrl` bereit — kein `getPublicUrl` mehr
  nötig/vorhanden (siehe oben).
- Fehlerbehandlung bei Upload-422: Backend liefert `errors.file` (Array von
  Strings), bereits in `task-T02.notes.md` bestätigt — T04 kann
  `err.response.data.errors.file[0]` direkt nutzen, analog zum in
  `tasks.md` T04 Punkt 1 vorgesehenen Muster.
- Bei einer eventuellen dritten `AttachmentList`-Verwendung künftig:
  `GenericAttachment` ist aus `@/components/AttachmentList.vue` zu
  importieren (type-only export), kein separates Typmodul vorhanden.
- Keine weiteren Blocker aus T03-Sicht erkennbar.
