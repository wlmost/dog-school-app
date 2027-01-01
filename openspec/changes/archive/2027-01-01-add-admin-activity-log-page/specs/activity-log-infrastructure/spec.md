## ADDED Requirements

### Requirement: Nur Admins können das Aktivitätsprotokoll einsehen

Ausschließlich Nutzer mit der Rolle Admin SHALL Zugriff auf die
Lese-Endpunkte des Aktivitätsprotokolls (`GET /admin/activity-logs`,
`GET /admin/activity-logs/filter-options`) und die zugehörige
Admin-Seite haben. Trainer und Kunden SHALL HTTP 403 erhalten.

#### Scenario: Admin ruft die Protokoll-Liste ab
- **GIVEN** ein authentifizierter Admin
- **WHEN** er `GET /api/v1/admin/activity-logs` aufruft
- **THEN** antwortet das Backend mit HTTP 200 und einer paginierten
  Liste von Protokolleinträgen

#### Scenario: Trainer oder Kunde haben keinen Zugriff
- **GIVEN** ein authentifizierter Trainer oder Kunde
- **WHEN** er `GET /api/v1/admin/activity-logs` oder
  `GET /api/v1/admin/activity-logs/filter-options` aufruft
- **THEN** antwortet das Backend mit HTTP 403
- **AND** dieser Zugriffsversuch erzeugt selbst einen neuen
  `ActivityLog`-Eintrag mit `action = authorization_denied` (bestehendes
  Verhalten des zentralen 403-Hooks, unverändert durch diesen Change)

### Requirement: Das Aktivitätsprotokoll ist paginiert und nach Nutzer, Aktion, Zeitraum, Subjekt-Typ und Erfolg/Fehlschlag filterbar

`GET /admin/activity-logs` SHALL die Ergebnisse absteigend nach
Erstellungszeitpunkt sortiert und paginiert liefern. Die Liste SHALL
sich unabhängig voneinander nach Nutzer (`userId`), Aktion (`action`),
Erfolg/Fehlschlag (`outcome`), Subjekt-Typ (`subjectType`) und
Zeitraum (`dateFrom`/`dateTo`) filtern lassen. Jeder Filter-Parameter
SHALL optional sein; ohne Filter SHALL die vollständige, paginierte
Liste geliefert werden. `GET /admin/activity-logs/filter-options`
SHALL ausschließlich Nutzer und Subjekt-Typen liefern, die tatsächlich
in mindestens einem Protokolleintrag vorkommen.

#### Scenario: Liste ohne Filter ist paginiert und neueste zuerst
- **GIVEN** mehr als 15 Protokolleinträge existieren
- **WHEN** ein Admin `GET /api/v1/admin/activity-logs` ohne weitere
  Parameter aufruft
- **THEN** enthält die Antwort höchstens `perPage` (Standard 15)
  Einträge, sortiert absteigend nach Erstellungszeitpunkt, sowie
  Pagination-Metadaten (aktuelle Seite, letzte Seite, Gesamtanzahl)

#### Scenario: Filter nach Nutzer liefert nur dessen Einträge
- **GIVEN** Protokolleinträge mehrerer unterschiedlicher Nutzer
- **WHEN** ein Admin `GET /api/v1/admin/activity-logs?userId=<id>`
  aufruft
- **THEN** enthält die Antwort ausschließlich Einträge mit
  `user_id = <id>`

#### Scenario: Filter nach Aktion und Erfolg/Fehlschlag kombiniert
- **GIVEN** sowohl erfolgreiche als auch fehlgeschlagene
  Login-Einträge existieren
- **WHEN** ein Admin `GET /api/v1/admin/activity-logs?action=login&outcome=failure`
  aufruft
- **THEN** enthält die Antwort ausschließlich Einträge mit
  `action = login` und `outcome = failure`

#### Scenario: Filter nach Zeitraum
- **GIVEN** Protokolleinträge aus unterschiedlichen Tagen
- **WHEN** ein Admin `GET /api/v1/admin/activity-logs?dateFrom=<datum>&dateTo=<datum>`
  aufruft
- **THEN** enthält die Antwort ausschließlich Einträge, deren
  Erstellungszeitpunkt innerhalb des angegebenen Zeitraums liegt

#### Scenario: Filter nach Subjekt-Typ
- **GIVEN** Protokolleinträge zu mehreren unterschiedlichen
  Model-Typen (z. B. `Customer` und `Invoice`)
- **WHEN** ein Admin `GET /api/v1/admin/activity-logs?subjectType=App%5CModels%5CCustomer`
  aufruft
- **THEN** enthält die Antwort ausschließlich Einträge mit
  `subject_type = App\Models\Customer`

#### Scenario: Filter-Optionen enthalten nur tatsächlich vorkommende Werte
- **GIVEN** im Protokoll kommen bisher nur die Subjekt-Typen
  `Customer` und `Invoice` vor (von den 25 grundsätzlich beobachteten
  Models)
- **WHEN** ein Admin `GET /api/v1/admin/activity-logs/filter-options`
  aufruft
- **THEN** enthält die Antwort ausschließlich `Customer` und `Invoice`
  als `subjectTypes`-Optionen, keine der übrigen 23 beobachteten,
  aber bisher ungenutzten Model-Klassen
