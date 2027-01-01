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

#### Scenario: `Customer`, `Dog`, `Course`, `CourseRun`, `Booking`, `Invoice`, `InvoiceItem`, `Payment`, `InvoiceDunning`, `User` und `Vaccination` sind ab diesem Change beobachtet
- **GIVEN** der Change `instrument-core-activity-log` ist umgesetzt
- **WHEN** `config('activitylog.observed_models')` ausgelesen wird
- **THEN** enthält die Liste genau die Klassennamen dieser 11 Models
- **AND** jedes dieser Models erzeugt bei `created`/`updated`/`deleted`
  einen `ActivityLog`-Eintrag

#### Scenario: Restliche Fachmodelle sind weiterhin nicht beobachtet
- **GIVEN** der Change `instrument-core-activity-log` ist umgesetzt,
  `instrument-remaining-activity-log` noch nicht
- **WHEN** `config('activitylog.observed_models')` ausgelesen wird
- **THEN** sind die in `instrument-remaining-activity-log` priorisierten
  Models (u. a. `Announcement`, `PricingItem`, `CreditPackage`,
  `CustomerCredit`, `TrainingSession`, `TrainingLog`, `DogAttachment`,
  `TrainingAttachment`, `DogRegistrationRequest`, `DogDeletionRequest`,
  die vier Anamnesis-Models) noch **nicht** in der Liste enthalten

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
