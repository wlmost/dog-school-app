## MODIFIED Requirements

### Requirement: Die Übersichtsseite reserviert einen Medien-Platzhalter ohne Upload-Funktionalität

Die Team-Übersichtsseite SHALL einen sichtbaren Abschnitt für Medien
(Bilder, Videos, Dokumente) zu diesem Hund enthalten. Dieser Abschnitt
SHALL vorhandene Medien-Anhänge anzeigen und Upload- sowie
Lösch-Funktionalität für Medien bereitstellen (siehe Capability
`dog-media-upload` für die vollständigen Anforderungen an Upload,
Löschen und Download). Dieser Abschnitt ersetzt den bisherigen reinen
Hinweistext-Platzhalter.

#### Scenario: Medien-Abschnitt zeigt vorhandene Medien und Upload-Möglichkeit
- **GIVEN** ein Admin oder Trainer öffnet die Team-Übersichtsseite
  eines Hundes
- **WHEN** die Seite vollständig geladen ist
- **THEN** der Medien-Abschnitt zeigt vorhandene Medien-Anhänge des
  Hundes (falls vorhanden) sowie einen Datei-Auswahl-Button zum
  Hochladen weiterer Medien

#### Scenario: Medien-Abschnitt bei einem Hund ohne Medien
- **GIVEN** ein Admin oder Trainer öffnet die Team-Übersichtsseite
  eines Hundes ohne vorhandene Medien-Anhänge
- **WHEN** die Seite vollständig geladen ist
- **THEN** der Medien-Abschnitt zeigt einen Leer-Zustand sowie den
  Datei-Auswahl-Button zum Hochladen, keinen Fehler
