# T02 — `ActivityLogRecorder`-Service inkl. Redaktion

## Umgesetzt

- `backend/config/activitylog.php` — exakt nach `design.md` Decision
  D1: `observed_models` (leeres Array mit erklärendem Kommentar),
  `redacted_attributes` (`['password', 'remember_token']`),
  `retention_days` (`(int) env('ACTIVITY_LOG_RETENTION_DAYS', 730)`).
  Kein `declare(strict_types=1);` — analog zu allen bestehenden
  Config-Dateien (`config/invoicing.php`, `config/queue.php`, ...),
  die ebenfalls keine `declare`-Zeile führen (reine Rückgabe-Arrays,
  CLAUDE.md Abschnitt 6 verlangt `declare(strict_types=1);` nur für
  "jede neue Datei in `backend/app/`").
- `backend/app/Services/ActivityLogRecorder.php` — zwei öffentliche
  Methoden `recordModelChange(Model $model, ActivityAction $action, array $changes = []): void`
  und `recordSecurityEvent(ActivityAction $action, ActivityOutcome $outcome, ?Request $request = null, ?int $userIdOverride = null, ?string $actorLabelOverride = null): void`,
  beide über eine gemeinsame private `write()`-Methode, die den
  eigentlichen `ActivityLog::create(...)`-Aufruf in `try`/`catch
  (\Throwable)` kapselt und im Fehlerfall `Log::error(...)` aufruft,
  ohne die Exception weiterzuwerfen (Decision D4). Private
  `redact(array $attributes): array` ersetzt konfigurierte Schlüssel
  durch `'[REDACTED]'`. Private `currentRequest(): ?Request` löst die
  aktuelle Request-Instanz nur auf, wenn `app()->bound('request')`
  zutrifft (vermeidet eine `BindingResolutionException` in
  Tinker/Seedern/Konsole, wo kein `Request` gebunden ist).
- `backend/tests/Unit/Services/ActivityLogRecorderTest.php` — deckt
  ab: `recordModelChange()` mit redigiertem `password`-Feld (Test-Fixture:
  `User`, **nicht** in `observed_models` eingetragen — das Model wird
  direkt per PHP-Aufruf an den Recorder übergeben, nicht über den noch
  nicht existierenden Observer-Mechanismus aus T03);
  `recordSecurityEvent()` mit und ohne `$userIdOverride`/`$actorLabelOverride`;
  ein per `ActivityLog::creating()`-Event-Listener erzwungener
  Schreibfehler lässt `recordSecurityEvent()` nicht werfen und löst
  `Log::shouldReceive('error')` aus.

## Entscheidungen / Abweichungen

- **Erzwungener Schreibfehler im Test via `ActivityLog::creating()`-Listener**,
  nicht via Mockery-Mock auf `ActivityLog::create()`: ein statischer
  Aufruf auf einer konkreten Eloquent-Model-Klasse lässt sich mit
  Mockery nicht sauber durch eine Erwartungs-Exception ersetzen, ohne
  die komplette Facade-/Container-Bindung des Modells zu verbiegen.
  Ein `creating()`-Event-Listener, der eine `RuntimeException` wirft,
  erreicht denselben Effekt (der `INSERT` scheitert, bevor er die DB
  erreicht) auf realistischem Weg über Laravels eigenen
  Model-Event-Mechanismus. `tasks.md` nennt "z. B. per Mock/Spy" als
  Beispiel, nicht als verbindliche Vorgabe — diese Variante erfüllt
  dieselbe Akzeptanzbedingung (Methode wirft nicht, `Log::error()`
  wird aufgerufen).
- **`user_id`/`actor_label` werden über `Auth::user()` ermittelt**,
  mit `(int) $user->getAuthIdentifier()`-Cast, um dem
  `foreignId()`-Spaltentyp zu entsprechen; `$userIdOverride`/
  `$actorLabelOverride` haben in `recordSecurityEvent()` Vorrang vor
  dem authentifizierten Nutzer (deckt den Fall ab, dass ein Admin im
  Namen eines anderen Nutzers handelt — kommt in diesem Change nicht
  vor, aber die Signatur aus `tasks.md` sieht das explizit vor).

## QA

- `vendor/bin/pest tests/Unit/Services/ActivityLogRecorderTest.php` —
  4 Tests, 7 Assertions, grün.
- `vendor/bin/pint --test` auf allen neuen Dateien — grün (ein
  `phpdoc_align`-Verstoß in `ActivityLogRecorder.php` wurde durch
  `vendor/bin/pint` automatisch korrigiert).
- `vendor/bin/phpstan analyse` auf `ActivityLogRecorder.php` — keine
  Fehler.

## Akzeptanzkriterien

- [x] `recordModelChange()` persistiert einen `ActivityLog`-Eintrag mit
      korrektem `subject_type`/`subject_id` und redigierten sensiblen
      Feldern.
- [x] `recordSecurityEvent()` persistiert einen Eintrag ohne
      `subject_type`/`subject_id`, mit korrektem `outcome`.
- [x] Ein Schreibfehler im Recorder wirft keine Exception nach außen
      und löst stattdessen `Log::error()` aus.
- [x] `composer qa` läuft fehlerfrei (einzeln für neue Dateien
      verifiziert; vollständiger Gesamtlauf nach T06 dokumentiert).
