## Purpose

This specification defines how the anamnesis response edit form prefills previously saved answers when a trainer edits an existing (e.g. "Ausstehend") anamnesis response, ensuring the form never relies on the incomplete object coming from a list view.

## Requirements

### Requirement: Bearbeiten-Formular zeigt bestehende Antworten an

Das Anamnese-Bearbeiten-Formular (`AnamnesisFormModal.vue`) SHALL beim
Öffnen im Bearbeiten-Modus die vollständige, zuvor gespeicherte
Anamnese-Antwort inklusive aller Einzelantworten frisch nachladen, statt
sich auf ein unvollständiges, aus einer Listenansicht stammendes Objekt
zu verlassen.

#### Scenario: Öffnen einer ausstehenden Anamnese zum Bearbeiten zeigt bisherige Antworten

- **GIVEN** eine Anamnese-Antwort im Status "Ausstehend" mit bereits
  gespeicherten Antworten zu mindestens einer Frage
- **WHEN** ein Trainer auf "Bearbeiten" klickt und das Formular öffnet
- **THEN** lädt das Formular die vollständige Antwort serverseitig neu
  (inklusive `answers`)
- **AND** zeigt die zuvor gespeicherten Antworten in den jeweiligen
  Formularfeldern an (Text-, Textarea-, Radio-, Select- und
  Checkbox-Fragen)

#### Scenario: Listenansicht liefert unvollständige Antwortdaten

- **GIVEN** die Liste der Anamnese-Antworten (Listenansicht) enthält kein
  befülltes `answers`-Feld für eine Antwort
- **WHEN** diese Antwort zum Bearbeiten geöffnet wird
- **THEN** verlässt sich das Formular NICHT auf das unvollständige
  Listen-Objekt
- **AND** lädt stattdessen die Antwort per ID frisch nach, bevor Felder
  befüllt werden

#### Scenario: Fehler beim Nachladen wird sichtbar gemacht

- **GIVEN** das Nachladen der vollständigen Antwort schlägt fehl (z. B.
  Netzwerkfehler)
- **WHEN** das Formular im Bearbeiten-Modus geöffnet wird
- **THEN** wird eine Fehlermeldung im Formular angezeigt
- **AND** die Anwendung stürzt nicht ab

#### Scenario: Erstellen-Modus bleibt unverändert

- **GIVEN** das Formular wird ohne bestehende Anamnese-Antwort geöffnet
  (Erstellen-Modus)
- **WHEN** das Formular angezeigt wird
- **THEN** wird kein Nachladeversuch einer bestehenden Antwort
  unternommen
- **AND** das Formular verhält sich wie vor diesem Change
