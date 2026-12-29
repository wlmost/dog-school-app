# Review: T04

**Gesamtempfehlung:** ok

## Muss (blockiert Abnahme)
(keine)

## Sollte (vor Merge erledigen, kann diskutiert werden)
(keine)

## Könnte (optional, Verbesserung)
- **[Konsistenz]** `frontend/src/views/dogs/DogOverviewView.vue` (neuer `mediaError`-Inline-Banner) weicht vom in `frontend/src/views/training/TrainingLogsView.vue` etablierten Toast-Muster (`useToastStore`) für Attachment-Fehler ab. Das ist in `task-T04.notes.md` bewusst begründet (explizite Vorgabe aus `tasks.md` T04 Punkt 1, "gleiches Muster wie `loadOverview()`") und daher kein Fehler — der Vollständigkeit halber als Hinweis: Zwei unterschiedliche Fehlermeldungs-Stile für strukturell denselben Anwendungsfall (Attachment-Upload-Fehler) könnten langfristig zu Inkonsistenz in der UI führen, falls ein drittes Attachment-Feature hinzukommt. Keine Handlungsanweisung für diesen Change, nur zur Kenntnisnahme für künftige Entscheidungen.

## Lob (kurz, was gut gelöst wurde)
- Sauberes, vom initialen Seitenaufbau unabhängiges Lade-/Fehlerhandling für den Upload (`uploading`, `mediaError`) — ein fehlgeschlagener oder laufender Upload beeinflusst nicht den globalen `loading`/`error`/`forbidden`/`notFound`-Zustand der Seite.
- `extractMediaErrorMessage()` liest korrekt zuerst die typ-spezifische `errors.file[0]`-Meldung aus der 422-Antwort, bevor es auf die generische `message` zurückfällt — passend zum Backend-Fehlerformat aus T02.
- In-Memory-Aktualisierung der Liste nach Upload/Löschen (kein Full-Reload) entspricht exakt `design.md` Entscheidung 2 und ist korrekt mit der serverseitigen Sortierung (absteigend nach `uploadedAt`) konsistent, da neue Anhänge vorangestellt werden.
- `input.value = ''` unmittelbar nach dem Lesen der Datei ist eine pragmatische, korrekte Lösung für das bekannte Browser-Verhalten, dass `change` bei erneuter Auswahl derselben Datei sonst nicht feuert.
