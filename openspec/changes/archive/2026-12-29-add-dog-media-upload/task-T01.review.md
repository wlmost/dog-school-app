# Review: T01

**Gesamtempfehlung:** ok

## Muss (blockiert Abnahme)
(keine)

## Sollte (vor Merge erledigen, kann diskutiert werden)
(keine)

## Könnte (optional, Verbesserung)
- **[Konsistenz]** `backend/database/factories/DogAttachmentFactory.php:39,52,64,76`: Der Factory-Default für `file_path` nutzt das Schema `dog_attachments/<dateiname>` (Unterstrich, keine `dog_id`-Teilstruktur). Das tatsächliche, in `design.md` Entscheidung 5 festgelegte und von `DogAttachmentController::store()` (`backend/app/Http/Controllers/Api/DogAttachmentController.php:56`) tatsächlich erzeugte Pfadschema ist `dog-attachments/{dog_id}/{filename}` (Bindestrich, mit Dog-ID-Unterordner). Für die meisten Tests ist das irrelevant, da `file_path` dort nicht gegen echte Storage-Pfade geprüft wird — rein kosmetische Inkonsistenz. Vorschlag: Factory-Default an das reale Schema angleichen, z. B. `'dog-attachments/'.$dogId.'/'.$fileName` (sofern zu diesem Zeitpunkt eine `dog_id` verfügbar ist, sonst zumindest den Bindestrich-Stil übernehmen).

## Lob (kurz, was gut gelöst wurde)
- Migration (`backend/database/migrations/2026_12_29_100000_create_dog_attachments_table.php`) ist 1:1 am bestehenden, bereits auf MySQL und Postgres verifizierten Muster orientiert — ausschließlich Schema-Builder-Methoden, kein raw SQL, kein plattformspezifischer Typ (CLAUDE.md Abschnitt 4.2 eingehalten).
- `DogAttachment.php` nutzt korrekt `declare(strict_types=1);`, die `casts()`-Methode (statt `$casts`-Property, Laravel-11-Konvention) und typisiert die neuen Scopes (`Builder` als Parameter-/Rückgabetyp) sauberer als das Vorbild `TrainingAttachment`, ohne die Fachlogik zu verändern.
- `DogAttachmentPolicy` ist minimal, klar und mit einem erklärenden Kommentar versehen, warum `delete()` bewusst keine Uploader-Eigentümerschaftsprüfung macht — gute Nachvollziehbarkeit der abweichenden Fachregel gegenüber `TrainingAttachmentPolicy`.
- Die Abweichungsdokumentation in `task-T01.notes.md` zur PHPStan-Baseline-Entscheidung ist sorgfältig recherchiert (Mehrheits- vs. Einzelfall-Konvention im Bestand) und nachvollziehbar belegt.
