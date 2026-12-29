# Review: T03

**Gesamtempfehlung:** ok

## Muss (blockiert Abnahme)
(keine)

## Sollte (vor Merge erledigen, kann diskutiert werden)
(keine)

## Könnte (optional, Verbesserung)
(keine)

## Lob (kurz, was gut gelöst wurde)
- Die Verallgemeinerung von `AttachmentList.vue` (`frontend/src/components/AttachmentList.vue`) ist minimal-invasiv und strukturell sauber: `GenericAttachment` enthält exakt die tatsächlich genutzten Felder, `getPublicUrl` wird zur optionalen Prop mit unverändertem Default — der bestehende Aufrufer in `DogOverviewView.vue:171-178` (Training-Log-Anhänge) funktioniert ohne Anpassung weiter.
- `resolveUrl(attachment)` (`AttachmentList.vue`) löst die in `design.md`/`tasks.md` offen gelassene Detailfrage ("bevorzugt `attachment.url`, falls vorhanden") sauber und einfach, ohne dass aufrufende Views eine eigene Lookup-Funktion bauen müssen — das vereinfacht T04 spürbar.
- Die zweite, in den Vorarbeiten nicht erwähnte Call-Site in `frontend/src/views/training/TrainingLogsView.vue` wurde selbstständig per Grep gefunden und korrekt (rein auf Typebene, keine Verhaltensänderung) angepasst, inklusive Dokumentation dieser Abweichung in `task-T03.notes.md` — verhindert einen sonst erst beim Build auffallenden Fehler.
- `export interface GenericAttachment` folgt einem bereits im Repo etablierten Muster (`CourseRecurrenceForm.vue`), keine unnötige neue Typdatei (YAGNI).
