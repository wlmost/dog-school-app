# activity-log-infrastructure Specification

## Purpose
TBD - created by archiving change add-activity-log-infrastructure. Update Purpose after archive.
## Requirements
### Requirement: Beobachtete Model-Schreibaktionen werden protokolliert

Jedes Eloquent-Model, das über `config('activitylog.observed_models')` dem `App\Observers\ActivityLogObserver` zugeordnet ist, SHALL bei `created`, `updated`, `deleted`, `restored` und `forceDeleted` genau einen `App\Models\ActivityLog`-Eintrag mit `outcome = success` und dem jeweils passenden `action`-Wert erzeugen. Ein Model, das in dieser Liste nicht eingetragen ist, SHALL keinen Eintrag erzeugen.

#### Scenario: Beobachtetes Model erzeugt beim Anlegen einen Log-Eintrag
- **GIVEN** ein Eloquent-Model ist (testweise) über
  `ActivityLogObserver` registriert
- **WHEN** eine neue Instanz dieses Models erstellt wird
- **THEN** existiert genau ein neuer `ActivityLog`-Eintrag mit
  `action = created`, `outcome = success`, passendem `subject_type`/
  `subject_id`

#### Scenario: Nicht beobachtetes Model erzeugt keinen Log-Eintrag
- **GIVEN** ein Eloquent-Model ist nicht in
  `config('activitylog.observed_models')` eingetragen
- **WHEN** eine neue Instanz dieses Models erstellt, geändert oder
  gelöscht wird
- **THEN** wird kein `ActivityLog`-Eintrag für dieses Model erzeugt

#### Scenario: `Customer`, `Dog`, `Course`, `CourseRun`, `Booking`, `Invoice`, `InvoiceItem`, `Payment`, `InvoiceDunning`, `User` und `Vaccination` sind ab diesem Change beobachtet
- **GIVEN** der Change `instrument-core-activity-log` ist umgesetzt
- **WHEN** `config('activitylog.observed_models')` ausgelesen wird
- **THEN** enthält die Liste genau die Klassennamen dieser 11 Models
- **AND** jedes dieser Models erzeugt bei `created`/`updated`/`deleted`
  einen `ActivityLog`-Eintrag

#### Scenario: Die verbleibenden 14 Fachmodelle sind ab diesem Change ebenfalls beobachtet
- **GIVEN** der Change `instrument-remaining-activity-log` ist
  umgesetzt
- **WHEN** `config('activitylog.observed_models')` ausgelesen wird
- **THEN** enthält die Liste zusätzlich zu den 11 Models aus
  `instrument-core-activity-log` die Klassennamen von `Announcement`,
  `PricingItem`, `CreditPackage`, `CustomerCredit`, `TrainingSession`,
  `TrainingLog`, `DogAttachment`, `TrainingAttachment`,
  `DogRegistrationRequest`, `DogDeletionRequest`, `AnamnesisAnswer`,
  `AnamnesisQuestion`, `AnamnesisResponse` und `AnamnesisTemplate`
- **AND** jedes dieser Models erzeugt bei `created`/`updated`/`deleted`
  einen `ActivityLog`-Eintrag

#### Scenario: `Setting` bleibt bewusst unbeobachtet
- **GIVEN** der Change `instrument-remaining-activity-log` ist
  umgesetzt
- **WHEN** ein `Setting`-Datensatz angelegt, geändert oder gelöscht
  wird
- **THEN** wird kein `ActivityLog`-Eintrag erzeugt
- **AND** `App\Models\Setting` ist nicht in
  `config('activitylog.observed_models')` enthalten (siehe
  `design.md` des Changes `instrument-remaining-activity-log` für die
  Begründung — der bestehende, namensbasierte Redaktionsmechanismus
  kann das generische `key`/`value`-Schema von `Setting` nicht sicher
  abdecken)

### Requirement: Login, Logout und fehlgeschlagene Login-Versuche werden protokolliert

Jeder erfolgreiche Login, jeder fehlgeschlagene Login-Versuch und jeder Logout SHALL genau einen `ActivityLog`-Eintrag erzeugen, ohne dass dafür Klartext- oder gehashte Passwörter gespeichert werden.

#### Scenario: Erfolgreicher Login wird protokolliert
- **GIVEN** ein gültiger Nutzer mit korrekten Zugangsdaten
- **WHEN** `POST /api/v1/login` erfolgreich ausgeführt wird
- **THEN** existiert genau ein `ActivityLog`-Eintrag mit
  `action = login`, `outcome = success`, korrektem `user_id`

#### Scenario: Fehlgeschlagener Login mit falschem Passwort wird protokolliert
- **GIVEN** ein existierender Nutzer
- **WHEN** `POST /api/v1/login` mit falschem Passwort aufgerufen wird
- **THEN** existiert genau ein `ActivityLog`-Eintrag mit
  `action = login`, `outcome = failure`
- **AND** der Eintrag enthält an keiner Stelle das verwendete Passwort
  (weder Klartext noch Hash)

#### Scenario: Fehlgeschlagener Login mit unbekannter E-Mail wird protokolliert
- **GIVEN** keine Benutzer-E-Mail entspricht der angegebenen Adresse
- **WHEN** `POST /api/v1/login` mit dieser E-Mail aufgerufen wird
- **THEN** existiert genau ein `ActivityLog`-Eintrag mit
  `action = login`, `outcome = failure`, `user_id = null` und
  `actor_label` gleich der versuchten E-Mail-Adresse

#### Scenario: Logout wird protokolliert
- **GIVEN** ein angemeldeter Nutzer
- **WHEN** `POST /api/v1/logout` aufgerufen wird
- **THEN** existiert genau ein `ActivityLog`-Eintrag mit
  `action = logout`, `outcome = success`, korrektem `user_id`

### Requirement: Autorisierungsverweigerungen (HTTP 403) werden protokolliert

Jede vom Backend mit HTTP 403 beantwortete Anfrage, die durch eine `Illuminate\Auth\Access\AuthorizationException` ausgelöst wird (sowohl über `$this->authorize(...)` in einem Controller als auch über `can:admin`/`can:trainer`-Route-Middleware), SHALL genau einen `ActivityLog`-Eintrag mit `action = authorization_denied`, `outcome = failure` erzeugen, ohne die bestehende HTTP-Antwort zu verändern.

#### Scenario: Durch Route-Middleware abgelehnte Anfrage wird protokolliert
- **GIVEN** ein angemeldeter Nutzer ohne die erforderliche Rolle
- **WHEN** er eine Route innerhalb einer `can:admin`-Middleware-Gruppe
  aufruft
- **THEN** antwortet das Backend unverändert mit HTTP 403
- **AND** es existiert genau ein `ActivityLog`-Eintrag mit
  `action = authorization_denied`, `outcome = failure`, korrektem
  `user_id` und `route`

#### Scenario: Durch `$this->authorize()` abgelehnte Anfrage wird protokolliert
- **GIVEN** ein angemeldeter Nutzer ohne die laut Policy erforderliche
  Berechtigung für eine konkrete Ressource
- **WHEN** ein Controller `$this->authorize(...)` für diese Ressource
  aufruft und die Policy ablehnt
- **THEN** antwortet das Backend unverändert mit HTTP 403
- **AND** es existiert genau ein `ActivityLog`-Eintrag mit
  `action = authorization_denied`, `outcome = failure`

### Requirement: Sensible Attribute werden vor dem Speichern redigiert

Bevor ein `ActivityLog`-Eintrag mit einem `changes`-Inhalt gespeichert wird, SHALL jeder in `config('activitylog.redacted_attributes')` gelistete Schlüssel durch den Platzhalter `'[REDACTED]'` ersetzt werden; der Schlüssel selbst bleibt im gespeicherten Inhalt sichtbar.

#### Scenario: Passwort-Feld wird redigiert
- **GIVEN** ein beobachtetes Model mit einem `password`-Attribut
- **WHEN** ein `ActivityLog`-Eintrag mit `changes`-Inhalt für dieses
  Model geschrieben wird
- **THEN** enthält der gespeicherte `changes`-Wert für den Schlüssel
  `password` den Platzhalter `'[REDACTED]'`, nicht den tatsächlichen
  Passwort-Hash

#### Scenario: SEPA-Bankdaten eines Kunden werden redigiert
- **GIVEN** ein `Customer`-Datensatz mit `bank_iban`/`bank_bic`
- **WHEN** diese Felder geändert werden und ein `ActivityLog`-Eintrag
  dafür geschrieben wird
- **THEN** enthält der gespeicherte `changes`-Wert für `bank_iban` und
  `bank_bic` jeweils `'[REDACTED]'`
- **AND** `bank_account_holder` bleibt im selben Eintrag unredigiert
  sichtbar

#### Scenario: Rollenänderung eines Nutzers bleibt unredigiert sichtbar
- **GIVEN** ein `User`-Datensatz, dessen `role`-Spalte geändert wird
- **WHEN** der zugehörige `ActivityLog`-Eintrag geschrieben wird
- **THEN** enthält der gespeicherte `changes`-Wert für `role` den
  tatsächlichen neuen Rollenwert, nicht `'[REDACTED]'`

### Requirement: Protokoll-Einträge werden nach Ablauf der Aufbewahrungsfrist entfernt

`ActivityLog`-Einträge, deren `created_at` älter ist als `config('activitylog.retention_days')` Tage, SHALL automatisch über einen per `schedule:run`-kompatiblen Cron-Eintrag ausgelösten Prune-Lauf entfernt werden, ohne dass dafür ein dauerhaft laufender Hintergrundprozess (Daemon) erforderlich ist.

#### Scenario: Abgelaufene Einträge werden entfernt
- **GIVEN** ein `ActivityLog`-Eintrag mit `created_at` älter als
  `config('activitylog.retention_days')` Tage
- **WHEN** der Prune-Lauf (`model:prune --model="App\Models\ActivityLog"`)
  ausgeführt wird
- **THEN** existiert dieser Eintrag danach nicht mehr

#### Scenario: Aktuelle Einträge bleiben erhalten
- **GIVEN** ein `ActivityLog`-Eintrag mit `created_at` innerhalb der
  Aufbewahrungsfrist
- **WHEN** der Prune-Lauf ausgeführt wird
- **THEN** existiert dieser Eintrag danach unverändert weiter

### Requirement: Ein fehlgeschlagener Protokollierungs-Versuch bricht die Fachoperation nicht ab

Wenn das Schreiben eines `ActivityLog`-Eintrags selbst fehlschlägt (z. B. DB-Fehler), SHALL die auslösende Fachoperation (Model-Schreibvorgang, Login, Logout, Autorisierungsprüfung) davon unberührt bleiben und ihr reguläres Ergebnis liefern; der Fehlschlag SHALL stattdessen über den Standard-Log-Kanal der Anwendung gemeldet werden.

#### Scenario: Schreibfehler im Recorder bricht die Fachoperation nicht ab
- **GIVEN** das Schreiben eines `ActivityLog`-Eintrags schlägt fehl
  (z. B. simulierter DB-Fehler)
- **WHEN** eine beobachtete Fachoperation ausgeführt wird
- **THEN** wird die Fachoperation dennoch erfolgreich abgeschlossen
- **AND** der Fehlschlag wird über die Standard-`Log`-Facade gemeldet

