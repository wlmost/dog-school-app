## Purpose

Diese Spezifikation beschreibt die aggregierte "Mensch-Hund-Team"-Übersichtsseite,
die Trainer und Admin für einen einzelnen Hund aufrufen können, um
Halter-Stammdaten, Hunde-Stammdaten, Anamnesen, Buchungen (geplante
Trainings), Trainingsdokumentation (durchgeführte Trainings), Kurse
und hundebezogene Medien (Bilder, Videos, Dokumente) auf einen Blick
zu sehen, statt mehrere getrennte Ansichten öffnen zu müssen. Sie
ersetzt das frühere, auf Basis-Stammdaten beschränkte
`CustomerDetailModal.vue` und ist ausschließlich für den internen
Trainer-/Admin-Bereich zugänglich, nicht für Customer-Nutzer.

## Requirements

### Requirement: Trainer und Admin können die aggregierte Team-Übersicht eines Hundes abrufen

Admins und Trainer SHALL über eine authentifizierte, nur-lesende Route
eine aggregierte Übersicht zu einem einzelnen Hund abrufen können, die
Halter-Stammdaten, Hunde-Stammdaten, Anamnesen, Buchungen (geplante
Trainings), Trainingsdokumentation (durchgeführte Trainings) und die
Liste der Kurse umfasst, über die der Hund mindestens eine Buchung hat.
Customer-Nutzer SHALL **keinen** Zugriff auf diese Route erhalten, auch
nicht für ihren eigenen Hund.

#### Scenario: Admin ruft die Team-Übersicht eines Hundes ab
- **GIVEN** ein authentifizierter Admin und ein existierender Hund mit
  Halter, Anamnesen, Buchungen, Trainingsdokumentation und Kursen
- **WHEN** er `GET /api/v1/dogs/{dog}/overview` aufruft
- **THEN** die Antwort ist HTTP 200 und enthält den Hund (inkl.
  verschachteltem Halter), die Anamnesen, die Buchungen, die
  Trainingsdokumentation und die abgeleitete Kursliste

#### Scenario: Trainer ruft die Team-Übersicht eines nicht zugeordneten Hundes ab
- **GIVEN** ein authentifizierter Trainer und ein Hund, dessen Halter
  keinem oder einem anderen Trainer zugeordnet ist
- **WHEN** er `GET /api/v1/dogs/{dog}/overview` aufruft
- **THEN** die Antwort ist HTTP 200 (keine Trainer-Zuordnungsprüfung,
  konsistent zu den bestehenden Einzelhund-Detailrouten)

#### Scenario: Customer wird auch für den eigenen Hund abgelehnt
- **GIVEN** ein authentifizierter Customer, der Halter des angefragten
  Hundes ist
- **WHEN** er `GET /api/v1/dogs/{dog}/overview` aufruft
- **THEN** die Antwort ist HTTP 403

#### Scenario: Nicht authentifizierter Zugriff wird abgelehnt
- **GIVEN** kein authentifizierter Nutzer (kein gültiges Token)
- **WHEN** `GET /api/v1/dogs/{dog}/overview` aufgerufen wird
- **THEN** die Antwort ist HTTP 401

#### Scenario: Hund ohne Anamnesen, Buchungen oder Trainingsdokumentation
- **GIVEN** ein Hund, für den keine Anamnesen, Buchungen oder
  Trainingslog-Einträge existieren
- **WHEN** ein Admin oder Trainer `GET /api/v1/dogs/{dog}/overview`
  aufruft
- **THEN** die Antwort ist HTTP 200 mit leeren Listen für die
  jeweiligen Felder, kein Fehler

### Requirement: Die Kursliste wird dedupliziert aus den Buchungen des Hundes abgeleitet

Die Team-Übersicht SHALL für jeden Kurs, über den der Hund mindestens
eine Buchung hat, genau einen Eintrag in der Kursliste enthalten,
unabhängig davon, wie viele einzelne Buchungen oder Trainingssitzungen
zu diesem Kurs existieren.

#### Scenario: Mehrere Buchungen desselben Kurses erzeugen nur einen Kurs-Eintrag
- **GIVEN** ein Hund mit drei Buchungen für drei verschiedene
  Trainingssitzungen desselben Kurses
- **WHEN** ein Admin oder Trainer `GET /api/v1/dogs/{dog}/overview`
  aufruft
- **THEN** die Kursliste der Antwort enthält diesen Kurs genau einmal

### Requirement: Die Übersichtsseite ersetzt das bisherige Kunden-Detail-Modal

Die bestehende Kundenverwaltung SHALL beim Auswählen eines Kunden oder
Hundes nicht länger das bisherige, auf Basisdaten beschränkte
Detail-Modal öffnen, sondern zur neuen, aggregierten Team-Übersichtsseite
navigieren. Die Seite SHALL ausschließlich für Admin und Trainer
erreichbar sein.

#### Scenario: Auswahl eines Hundes mit genau einem Hund navigiert direkt zur Team-Übersicht
- **GIVEN** ein Trainer in der Kundenliste wählt einen Kunden mit genau
  einem Hund aus
- **WHEN** der Klick ausgeführt wird
- **THEN** das System navigiert direkt zur Team-Übersichtsseite dieses
  Hundes, ohne ein Modal zu öffnen

#### Scenario: Auswahl eines Kunden mit mehreren Hunden führt zu einer Auswahl
- **GIVEN** ein Trainer in der Kundenliste wählt einen Kunden mit
  mehreren Hunden aus
- **WHEN** der Klick ausgeführt wird
- **THEN** das System navigiert zu einer auf diesen Kunden gefilterten
  Hundeliste, aus der ein konkreter Hund für die Team-Übersicht gewählt
  werden kann

#### Scenario: Auswahl eines Hundes in der Hundeliste navigiert zur Team-Übersicht
- **GIVEN** ein Trainer in der Hundeliste wählt einen Hund aus
- **WHEN** der Klick ausgeführt wird
- **THEN** das System navigiert zur Team-Übersichtsseite dieses Hundes

#### Scenario: Customer erreicht die Übersichtsseite nicht
- **GIVEN** ein authentifizierter Customer
- **WHEN** er versucht, die Route der Team-Übersichtsseite direkt
  aufzurufen
- **THEN** das System verweigert den Zugriff und leitet ihn zu seinem
  Dashboard um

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
