# T05 — Zentraler 403-Hook für `AuthorizationException`

## Umgesetzt

- `backend/bootstrap/app.php` — `withExceptions(function (Exceptions $exceptions) { ... })`
  ergänzt um einen `report()`-Callback für
  `Illuminate\Auth\Access\AuthorizationException`, der
  `app(ActivityLogRecorder::class)->recordSecurityEvent(ActivityAction::AuthorizationDenied, ActivityOutcome::Failure, request())`
  aufruft. Kein Controller wurde angefasst, keine
  `can:admin`/`can:trainer`-Route-Middleware-Definition wurde
  verändert.
- `backend/tests/Feature/Api/AuthorizationActivityLogTest.php` — deckt
  beide 403-Quellen ab: `can:admin`-Middleware (`GET /api/v1/admin/announcements`
  als Trainer) und explizites `$this->authorize(...)`
  (`InvoiceController::destroy()` als Customer gegen eine fremde
  `draft`-Rechnung). Zusätzlich ein Regressionstest, dass die
  HTTP-403-Antwort selbst unverändert bleibt
  (`assertStatus(403)->assertJsonStructure(['message'])`).

## Entscheidungen / Abweichungen (wichtig — reale Verhaltenskorrektur
gegenüber `design.md`)

**`design.md` Decision D3 beschreibt nur `$exceptions->report(...)`,
das reicht in der Praxis NICHT aus.** Beim Implementieren und
empirischen Testen (nicht nur Code-Lektüre) hat sich gezeigt:
`Illuminate\Foundation\Exceptions\Handler::$internalDontReport`
enthält `AuthorizationException::class` standardmäßig
(`vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/Handler.php:143-145`).
`Handler::report()` prüft `shouldntReport($e)` **vor** dem Aufruf
jeglicher registrierter `reportable()`-Callbacks
(`Handler.php:335-344`) — für eine Exception-Klasse in
`$internalDontReport` kehrt `report()` sofort zurück, **ohne** die
`reportCallbacks`-Schleife je zu erreichen. Das bedeutet: ein reiner
`$exceptions->report(function (AuthorizationException $e) { ... })`-Aufruf,
wie in `design.md` abgedruckt, würde **nie** ausgeführt — der Hook
wäre wirkungslos, obwohl `verification.md` die Existenz von
`withExceptions()`/`report()` korrekt bestätigt hat (die Prüfung ging
nicht auf diese Default-Unterdrückung ein).

**Korrektur (zwei zusätzliche Aufrufe, beide auf der von Laravel 11
dafür vorgesehenen `Exceptions`-Konfigurationsklasse):**

```php
$exceptions->stopIgnoring(AuthorizationException::class);

$exceptions->report(function (AuthorizationException $e) {
    app(ActivityLogRecorder::class)->recordSecurityEvent(
        ActivityAction::AuthorizationDenied,
        ActivityOutcome::Failure,
        request(),
    );
})->stop();
```

- `stopIgnoring(AuthorizationException::class)` (`Illuminate\Foundation\Configuration\Exceptions::stopIgnoring()`,
  `vendor/laravel/framework/src/Illuminate/Foundation/Configuration/Exceptions.php:198-204`)
  entfernt die Klasse aus der internen "nicht melden"-Liste, sodass
  `report()` tatsächlich bis zu den `reportCallbacks` durchläuft.
- `->stop()` auf dem von `$exceptions->report(...)` zurückgegebenen
  `ReportableHandler` (`ReportableHandler.php:67-72`) sorgt dafür, dass
  der Callback-Aufruf wie ein `return false;` behandelt wird
  (`Handler::reportThrowable()`, `Handler.php:358-367`): Nach unserem
  Audit-Log-Eintrag wird **nicht** zusätzlich der Standard-Logger
  (`storage/logs/laravel.log`) aufgerufen. Ohne `->stop()` hätte
  `stopIgnoring()` jeden regulären 403 zusätzlich in den normalen
  Log-Kanal geschrieben — eine Verhaltensänderung, die nicht verlangt
  war und unnötiges Rauschen erzeugt hätte (vgl. `design.md`
  Risiken-Abschnitt zu YAGNI/Rauschen).
- **Empirisch verifiziert**, nicht nur aus dem Vendor-Code
  abgeleitet: Ohne `stopIgnoring()` erzeugte
  `AuthorizationActivityLogTest` tatsächlich **keine**
  `activity_logs`-Zeile (`assertDatabaseCount('activity_logs', 1)`
  schlug mit `0` fehl) — nach Ergänzen von `stopIgnoring()`/`->stop()`
  sind alle drei Tests grün. Die vollständige Suite
  (1054 Tests, 3 vorbestehende Concurrency-`WARN`-Skips) läuft
  anschließend unverändert grün durch — kein Hinweis auf eine durch
  `stopIgnoring()` ausgelöste Regression (z. B. zusätzliches Logging,
  das einen anderen Test stört).
- Diese Abweichung sollte dem Architekten bei der Abnahme (Schritt 11)
  explizit vorgelegt werden, da sie über den in `design.md`
  dokumentierten Code hinausgeht — inhaltlich erfüllt sie aber exakt
  die in `design.md`/`tasks.md` beschriebene Absicht ("ein Hook,
  Antwort bleibt unverändert, kein Controller angefasst").

## QA

- `vendor/bin/pest tests/Feature/Api/AuthorizationActivityLogTest.php`
  — 3 Tests, 9 Assertions, grün.
- Vollständiger `vendor/bin/pest`-Lauf (gesamtes Projekt, 1054 Tests,
  3326 Assertions) — grün (3 vorbestehende, nicht hiermit
  zusammenhängende Concurrency-Skips, siehe deren eigene Notes).
  Explizit durchgeführt wegen des globalen Charakters der Änderung
  (`bootstrap/app.php` betrifft jede Exception-Behandlung der App).
- `vendor/bin/pint --test` — grün.
- `vendor/bin/phpstan analyse` auf `bootstrap/app.php` — keine Fehler.

## Akzeptanzkriterien

- [x] Jede 403-Antwort durch `AuthorizationException` (Middleware- und
      `$this->authorize()`-Pfad) erzeugt genau einen
      `ActivityLog`-Eintrag.
- [x] Die HTTP-403-Antwort selbst ist byte-identisch zum bisherigen
      Verhalten.
- [x] Bestehende Tests, die 403 erwarten, bleiben unverändert grün
      (vollständiger Suite-Lauf, nicht nur Stichprobe, siehe QA oben).
- [x] `composer qa` läuft fehlerfrei (einzeln für geänderte Dateien
      verifiziert; vollständiger Gesamtlauf nach T06 dokumentiert).
