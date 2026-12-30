## MODIFIED Requirements

### Requirement: Rechnung ist ab Status "Offen" inhaltlich unveränderlich

Eine Rechnung, die nicht mehr im Status `draft` ist, SHALL nicht mehr über
die allgemeine Bearbeiten- oder Löschen-Funktion verändert werden können.
Änderungen sind nur noch über dedizierte Statusübergänge möglich. Das
Löschen einer Entwurfsrechnung (Status `draft`) SHALL sowohl Admins als
auch Trainern erlaubt sein; Kunden SHALL dies in keinem Status erlaubt
sein.

#### Scenario: Bearbeiten einer offenen Rechnung wird verweigert
- **GIVEN** eine Rechnung im Status `sent`
- **WHEN** ein Admin oder Trainer versucht, Felder der Rechnung über die
  Bearbeiten-Funktion zu ändern
- **THEN** die Anfrage wird mit HTTP 403 abgelehnt

#### Scenario: Löschen einer offenen Rechnung wird verweigert
- **GIVEN** eine Rechnung im Status `sent` oder `paid`
- **WHEN** ein Admin oder Trainer versucht, die Rechnung zu löschen
- **THEN** die Anfrage wird mit HTTP 403 abgelehnt

#### Scenario: Entwurf kann frei bearbeitet und gelöscht werden
- **GIVEN** eine Rechnung im Status `draft`
- **WHEN** ein Admin oder Trainer die Rechnung bearbeitet oder löscht
- **THEN** die Änderung bzw. Löschung wird ausgeführt
