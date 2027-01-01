## MODIFIED Requirements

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
  `design.md` dieses Changes für die Begründung — der bestehende,
  namensbasierte Redaktionsmechanismus kann das generische
  `key`/`value`-Schema von `Setting` nicht sicher abdecken)
