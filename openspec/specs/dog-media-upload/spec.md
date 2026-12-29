# dog-media-upload Specification

## Purpose

Diese Spezifikation beschreibt den hundebezogenen Medien-Upload: Bilder,
Videos und Dokumente, die Trainer und Admin direkt einem Hund zuordnen
können, unabhängig von einer einzelnen Trainingseinheit. Sie ergänzt
die Capability `dog-team-overview`, auf deren Übersichtsseite die
Medien angezeigt, hochgeladen, gelöscht und heruntergeladen werden
können. Der Medien-Bestand ist bewusst getrennt vom
trainingsgebundenen `TrainingAttachment`-Modell, da beide
unterschiedliche Lebensdauer und Löschberechtigungs-Semantik haben.

## Requirements
### Requirement: Trainer und Admin können Medien zu einem Hund hochladen

Admins und Trainer SHALL Bilder, Videos und Dokumente zu einem
einzelnen, existierenden Hund hochladen können. Hochgeladene Dateien
SHALL anhand ihres MIME-Typs einer der drei Kategorien Bild, Video
oder Dokument zugeordnet werden. Jede Kategorie SHALL eine eigene
maximale Dateigröße durchsetzen: Bild ≤5 MB, Video ≤512 MB ("best
effort", ohne Chunked Upload — siehe `design.md` Abschnitt
"Shared-Hosting-Strategie" für das damit bewusst in Kauf genommene
Risiko auf Hostern mit niedrigeren PHP-INI-Limits), Dokument ≤10 MB.
Nur die Dateitypen jpg, jpeg, png, gif, webp (Bild), mp4, mov,
avi (Video) sowie pdf, doc, docx (Dokument) SHALL akzeptiert werden.
Customer-Nutzer SHALL **keinen** Zugriff auf den Upload-Endpunkt
erhalten.

#### Scenario: Trainer lädt ein Bild innerhalb des Größenlimits hoch
- **GIVEN** ein authentifizierter Trainer und ein existierender Hund
- **WHEN** er `POST /api/v1/dogs/{dog}/attachments` mit einer 2 MB
  großen JPG-Datei aufruft
- **THEN** die Antwort ist HTTP 201 und enthält den neuen Anhang mit
  `fileType: "image"` und einer fertigen Anzeige-URL

#### Scenario: Trainer lädt ein Bild über dem Größenlimit hoch
- **GIVEN** ein authentifizierter Trainer und ein existierender Hund
- **WHEN** er `POST /api/v1/dogs/{dog}/attachments` mit einer 6 MB
  großen JPG-Datei aufruft
- **THEN** die Antwort ist HTTP 422 mit einer Fehlermeldung, die auf
  das Bild-Größenlimit hinweist

#### Scenario: Trainer lädt ein Video innerhalb des Größenlimits hoch
- **GIVEN** ein authentifizierter Trainer und ein existierender Hund
- **WHEN** er `POST /api/v1/dogs/{dog}/attachments` mit einer 500 MB
  großen MP4-Datei aufruft
- **THEN** die Antwort ist HTTP 201 und enthält den neuen Anhang mit
  `fileType: "video"` und einer fertigen Anzeige-URL

#### Scenario: Trainer lädt ein Video über dem Größenlimit hoch
- **GIVEN** ein authentifizierter Trainer und ein existierender Hund
- **WHEN** er `POST /api/v1/dogs/{dog}/attachments` mit einer 600 MB
  großen MP4-Datei aufruft
- **THEN** die Antwort ist HTTP 422 mit einer Fehlermeldung, die auf
  das Video-Größenlimit hinweist

#### Scenario: Trainer lädt ein Dokument über dem Größenlimit hoch
- **GIVEN** ein authentifizierter Trainer und ein existierender Hund
- **WHEN** er `POST /api/v1/dogs/{dog}/attachments` mit einer 12 MB
  großen PDF-Datei aufruft
- **THEN** die Antwort ist HTTP 422 mit einer Fehlermeldung, die auf
  das Dokument-Größenlimit hinweist

#### Scenario: Upload eines nicht erlaubten Dateityps wird abgelehnt
- **GIVEN** ein authentifizierter Trainer und ein existierender Hund
- **WHEN** er `POST /api/v1/dogs/{dog}/attachments` mit einer
  `.exe`-Datei aufruft
- **THEN** die Antwort ist HTTP 422

#### Scenario: Customer kann keine Medien hochladen
- **GIVEN** ein authentifizierter Customer, auch wenn er Halter des
  angefragten Hundes ist
- **WHEN** er `POST /api/v1/dogs/{dog}/attachments` aufruft
- **THEN** die Antwort ist HTTP 403

### Requirement: Alle Trainer und Admins können jeden Medien-Anhang eines Hundes löschen

Admins und Trainer SHALL jeden Medien-Anhang eines Hundes löschen
können, unabhängig davon, wer ihn ursprünglich hochgeladen hat (keine
Uploader-Eigentümerschaftsprüfung). Beim Löschen SHALL sowohl der
Datenbank-Eintrag als auch die zugehörige gespeicherte Datei entfernt
werden. Customer-Nutzer SHALL diesen Endpunkt nicht aufrufen können.

#### Scenario: Ein Trainer löscht einen von einem anderen Trainer hochgeladenen Anhang
- **GIVEN** ein Medien-Anhang, der von Trainer A hochgeladen wurde
- **WHEN** Trainer B `DELETE /api/v1/dog-attachments/{id}` aufruft
- **THEN** die Antwort ist HTTP 204, der Anhang ist aus der Datenbank
  entfernt und die zugehörige Datei ist aus dem Storage entfernt

#### Scenario: Customer kann keinen Medien-Anhang löschen
- **GIVEN** ein authentifizierter Customer
- **WHEN** er `DELETE /api/v1/dog-attachments/{id}` für einen Anhang
  seines eigenen Hundes aufruft
- **THEN** die Antwort ist HTTP 403

### Requirement: Medien-Anhänge können heruntergeladen und über die Team-Übersicht angezeigt werden

Admins und Trainer SHALL jeden Medien-Anhang eines Hundes über einen
Download-Endpunkt abrufen können. Die bestehende Team-Übersicht
(`GET /api/v1/dogs/{dog}/overview`) SHALL zusätzlich alle
Medien-Anhänge des Hundes enthalten, absteigend sortiert nach
Upload-Zeitpunkt.

#### Scenario: Trainer lädt einen Anhang herunter
- **GIVEN** ein authentifizierter Trainer und ein existierender
  Medien-Anhang
- **WHEN** er `GET /api/v1/dog-attachments/{id}/download` aufruft
- **THEN** die Antwort ist HTTP 200 und liefert die gespeicherte Datei

#### Scenario: Customer kann einen Anhang nicht herunterladen
- **GIVEN** ein authentifizierter Customer
- **WHEN** er `GET /api/v1/dog-attachments/{id}/download` aufruft
- **THEN** die Antwort ist HTTP 403

#### Scenario: Die Team-Übersicht enthält vorhandene Medien-Anhänge
- **GIVEN** ein Hund mit drei Medien-Anhängen, hochgeladen zu
  unterschiedlichen Zeitpunkten
- **WHEN** ein Admin oder Trainer `GET /api/v1/dogs/{dog}/overview`
  aufruft
- **THEN** die Antwort enthält alle drei Anhänge unter `dog.attachments`,
  absteigend sortiert nach Upload-Zeitpunkt

#### Scenario: Die Team-Übersichtsseite bietet eine funktionsfähige Upload- und Löschoberfläche
- **GIVEN** ein Admin oder Trainer öffnet die Team-Übersichtsseite
  eines Hundes
- **WHEN** die Seite vollständig geladen ist
- **THEN** der Medien-Abschnitt zeigt vorhandene Medien (Bilder/Videos
  als Vorschau, Dokumente als Icon), bietet einen Datei-Auswahl-Button
  für den Upload und eine Löschmöglichkeit je Anhang, ohne die gesamte
  Seite neu laden zu müssen

