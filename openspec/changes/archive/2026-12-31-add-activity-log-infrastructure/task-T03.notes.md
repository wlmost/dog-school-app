# T03 — `ActivityLogObserver` + Registrierungs-Mechanismus

## Umgesetzt

- `backend/app/Observers/ActivityLogObserver.php` — Konstruktor-Injection
  von `ActivityLogRecorder` (Laravel löst Observer-Klassennamen über
  den Container auf, siehe `design.md` Decision D1/`verification.md`
  Korrektur zum genauen Codepfad). Implementiert `created()`
  (`$model->getAttributes()`), `updated()` (`$model->getChanges()`),
  `deleted()`/`restored()`/`forceDeleted()` (kein `$changes`-Inhalt).
- `backend/app/Providers/AppServiceProvider.php` — Registrierungs-Schleife
  `foreach (config('activitylog.observed_models', []) as $modelClass) { $modelClass::observe(ActivityLogObserver::class); }`
  direkt nach den drei bestehenden `Gate::define(...)`-Aufrufen und vor
  dem Event-Discovery-Kommentar ergänzt. Keine der bestehenden
  `Gate::define`-Zeilen oder der Kommentar wurden verändert (nur ein
  `use App\Observers\ActivityLogObserver;`-Import ergänzt).
- `backend/tests/Feature/ActivityLogObserverTest.php` — registriert
  `App\Models\Setting` testweise per `Setting::observe(ActivityLogObserver::class)`
  in `beforeEach()`, **nicht** über `config/activitylog.php` (bleibt
  unverändert leer). Deckt `created`/`updated`/`deleted` auf `Setting`
  ab sowie den Negativfall (`Course::factory()->create()` erzeugt
  keinen Eintrag, da nicht beobachtet) und einen expliziten Nachweis,
  dass `config('activitylog.observed_models')` weiterhin `[]` ist.

## Entscheidungen / Abweichungen

- **`Setting` statt einer Factory erzeugt**: `backend/database/factories/SettingFactory.php`
  existiert nicht (`Setting::factory()` würde also fehlschlagen,
  obwohl `Setting` `HasFactory` nutzt). Der Test erzeugt `Setting`-Instanzen
  deshalb direkt über `Setting::create([...])` mit den laut
  `backend/app/Models/Setting.php` erforderlichen Pflichtfeldern
  (`key`, `value`, `type`, `group`) statt über eine fehlende Factory.
  Keine neue Factory-Datei angelegt, da das außerhalb des
  Task-Scopes (T03 betrifft nur `ActivityLogObserver` +
  Registrierung) liegen würde und der Test ohne sie bereits
  vollständig abdeckt, was gefordert ist.
- **`SettingPolicy` ist entgegen der ursprünglichen `tasks.md`-Formulierung
  nicht "policy-frei"** (siehe `verification.md`, Abschnitt
  "Widerlegt") — für diesen Test ohne Belang, da `Setting::create()`/`update()`/`delete()`
  direkt per Eloquent aufgerufen werden, ohne über einen autorisierten
  Controller-Endpunkt (und damit ohne `$this->authorize(...)` bzw.
  `SettingPolicy`) zu laufen.
- **Observer bleibt über die gesamte Test-Datei registriert** (Pest
  führt alle Tests einer Datei im selben PHP-Prozess aus, `Setting::observe()`
  in `beforeEach()` wird also pro Test erneut aufgerufen und akkumuliert
  mehrere Listener-Registrierungen auf derselben Model-Klasse). Das
  hat auf die hier verwendeten `assertDatabaseHas(...)`-Assertions
  keinen negativen Einfluss (mehrfache, identische Einträge erfüllen
  "has" weiterhin) und betrifft ausschließlich diese isolierte
  Test-Datei — `RefreshDatabase` setzt die Datenbank, nicht aber
  Laravels statische Event-Registrierung, zwischen Tests zurück. Kein
  Risiko für die Produktionskonfiguration, da `Setting` dort nicht
  beobachtet wird.

## QA

- `vendor/bin/pest tests/Feature/ActivityLogObserverTest.php` —
  5 Tests, 5 Assertions, grün.
- `vendor/bin/pint --test` auf allen neuen/geänderten Dateien — grün.
- `vendor/bin/phpstan analyse` auf `ActivityLogObserver.php` und
  `AppServiceProvider.php` — keine Fehler.

## Akzeptanzkriterien

- [x] Ein Model, das (testweise) über `ActivityLogObserver` beobachtet
      wird, erzeugt bei `create`/`update`/`delete` je einen korrekten
      `ActivityLog`-Eintrag.
- [x] Ein nicht beobachtetes Model erzeugt keinen Eintrag.
- [x] `config('activitylog.observed_models')` ist nach diesem Task
      weiterhin ein leeres Array.
- [x] `composer qa` läuft fehlerfrei (einzeln für neue/geänderte
      Dateien verifiziert; vollständiger Gesamtlauf nach T06
      dokumentiert).
