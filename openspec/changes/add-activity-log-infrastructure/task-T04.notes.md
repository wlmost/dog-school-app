# T04 — Login/Fehlversuch-Listener + Logout-Protokollierung

## Umgesetzt

- `backend/app/Listeners/LogSuccessfulLogin.php` — `handle(Illuminate\Auth\Events\Login $event)`,
  ruft `ActivityLogRecorder::recordSecurityEvent(ActivityAction::Login, ActivityOutcome::Success, request(), (int) $event->user->getAuthIdentifier(), ...)`.
  Kein `ShouldQueue` (Decision D4). Registrierung ausschließlich über
  Laravels automatische Event-Discovery — keine `Event::listen()`-Zeile.
- `backend/app/Listeners/LogFailedLogin.php` — `handle(Illuminate\Auth\Events\Failed $event)`,
  liest **niemals** `$event->credentials['password']`. Bei unbekannter
  E-Mail (`$event->user === null`) wird `$event->credentials['email']`
  als `actor_label` verwendet.
- `backend/app/Http/Controllers/Api/AuthController.php::logout()` —
  Einzeiler nach der Token-Löschung, vor dem `return response()->json(...)`:
  `$recorder->recordSecurityEvent(ActivityAction::Logout, ActivityOutcome::Success, $request, $request->user()->id, $request->user()->email);`.
  Keine sonstige Änderung an der Methode, kein neues Event.

  **Nachtrag (Review-Befund, Commit `555d9a1`):** Ursprünglich wurde
  `ActivityLogRecorder` per Service-Locator (`app(ActivityLogRecorder::class)`)
  aufgelöst. Der Reviewer merkte zu Recht an, dass `logout()` bereits
  Methoden-Injection für `Request $request` nutzt und der restliche
  Change (Observer, Listener) konsequent Konstruktor-/Methoden-Injection
  verwendet — der Service-Locator war ein Stilbruch. Signatur geändert
  zu `logout(Request $request, ActivityLogRecorder $recorder): JsonResponse`,
  `app(ActivityLogRecorder::class)` durch `$recorder` ersetzt. Laravels
  Controller-Methodenaufruf löst zusätzliche typisierte Parameter
  unabhängig von Routen-Parametern über den Container auf — keine
  Verhaltensänderung, nur Konsistenz mit dem restlichen Code. `composer qa`
  (vollständiger Lauf, 1061 Tests) erneut grün nach der Korrektur.
- `backend/tests/Feature/Api/AuthActivityLogTest.php` — deckt
  erfolgreichen Login, fehlgeschlagenen Login (bekannte E-Mail,
  falsches Passwort), fehlgeschlagenen Login mit unbekannter E-Mail,
  Logout sowie einen expliziten Negativ-Nachweis ab, dass kein
  Klartext-Passwort in `activity_logs` landet (`changes` ist bei allen
  vier Auth-Events `null`, zusätzlich wird der Roh-JSON jeder Zeile auf
  das verwendete Klartext-Passwort geprüft).

## Entscheidungen / Abweichungen

- **`$event->user->email` durch einen `instanceof App\Models\User`-Check
  ersetzt** (statt direktem Property-Zugriff wie in `tasks.md`/`design.md`
  wörtlich abgedruckt): `Illuminate\Auth\Events\Login::$user` und
  `Illuminate\Auth\Events\Failed::$user` sind gegen
  `Illuminate\Contracts\Auth\Authenticatable` typisiert, das kein
  `email`-Property kennt. `vendor/bin/phpstan` (Level 5, Larastan)
  meldet ohne den Check `property.notFound`. Da im Projekt jeder
  Nutzer tatsächlich `App\Models\User` ist (einziges
  Authenticatable-Model, siehe `config/auth.php`), ändert der
  `instanceof`-Check das Laufzeitverhalten nicht — er macht lediglich
  den bereits garantierten Typ für die statische Analyse explizit.
  Dokumentiert hier, weil es von der wörtlichen Formulierung in
  `design.md`/`tasks.md` abweicht.
- **`LogFailedLogin`: `$event->credentials['email']` wird zusätzlich
  per `is_string(...)`-Check abgesichert** (Credentials sind ein
  generisches `array`, der Wert könnte theoretisch kein String sein),
  bevor er als `?string $actorLabelOverride` übergeben wird — rein zur
  Typsicherheit, kein Verhaltensunterschied im regulären Login-Formular
  (dort ist `email` immer ein String).
- **Logout bleibt die einzige Controller-Änderung** dieses Changes
  (siehe `design.md` Decision D2) — bewusst dokumentiert, kein neues
  Event, kein `Event::listen()`.

## QA

- `vendor/bin/pest tests/Feature/Api/AuthActivityLogTest.php` —
  5 Tests, 17 Assertions, grün.
- Regressionstests `tests/Feature/AuthenticationTest.php` (19 Tests)
  und `tests/Feature/AuthorizationTest.php` (29 Tests) — weiterhin
  grün, unverändert.
- `vendor/bin/pint --test` auf allen neuen/geänderten Dateien — grün.
- `vendor/bin/phpstan analyse` auf `LogSuccessfulLogin.php`,
  `LogFailedLogin.php`, `AuthController.php` — keine Fehler (nach der
  `instanceof`-Korrektur, siehe oben).

## Akzeptanzkriterien

- [x] Erfolgreicher/fehlgeschlagener Login sowie Logout erzeugen je
      genau einen `ActivityLog`-Eintrag mit korrektem `outcome`.
- [x] Kein Passwort (Klartext oder Hash) landet in `activity_logs`.
- [x] Bestehende Login-/Logout-Tests
      (`backend/tests/Feature/AuthenticationTest.php`,
      `backend/tests/Feature/AuthorizationTest.php`) bleiben
      unverändert grün.
- [x] `composer qa` läuft fehlerfrei (einzeln für neue/geänderte
      Dateien verifiziert; vollständiger Gesamtlauf nach T06
      dokumentiert).
