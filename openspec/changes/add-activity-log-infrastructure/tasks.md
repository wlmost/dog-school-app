# Tasks für add-activity-log-infrastructure

> Alle Tasks sind Backend-only (`dev-php`). Siehe `design.md` für die
> vollständige Architektur-Begründung (Entscheidungen D1-D7) und
> `rollout-plan.md` für die Einordnung dieses Changes im Gesamt-Rollout.

## T01: Migration, Enums, Model und Factory für `ActivityLog`
- **Agent:** dev-php
- **Dateien:** `backend/database/migrations/<timestamp>_create_activity_logs_table.php`
  (neu), `backend/app/Enums/ActivityAction.php` (neu),
  `backend/app/Enums/ActivityOutcome.php` (neu),
  `backend/app/Models/ActivityLog.php` (neu),
  `backend/database/factories/ActivityLogFactory.php` (neu),
  `backend/tests/Unit/Models/ActivityLogTest.php` (neu)
- **Abhängigkeiten:** keine
- **DB-kritisch:** JA — neue Migration. MUSS MySQL- **und**
  Postgres-kompatibel sein (CLAUDE.md Abschnitt 4.2). Exaktes Schema in
  `design.md` Entscheidung D5.
- **Beschreibung:**
  1. Enums `ActivityAction` (`created`, `updated`, `deleted`,
     `restored`, `force_deleted`, `login`, `logout`,
     `authorization_denied`) und `ActivityOutcome` (`success`,
     `failure`) exakt nach `design.md` Entscheidung D7 — Backed-String-Enums.
  2. Migration `activity_logs` exakt nach dem Schema aus `design.md`
     Entscheidung D5: `id`, `user_id`
     (`foreignId()->nullable()->constrained('users')->nullOnDelete()`),
     `actor_label` (`string`, nullable), `action` (`string`), `outcome`
     (`string`), `nullableMorphs('subject')`, `changes` (`json`,
     nullable), `ip_address` (`string(45)`, nullable), `user_agent`
     (`string`, nullable), `route` (`string`, nullable),
     `timestamps()`. Indizes auf `action`, `outcome`, `created_at`
     (zusätzlich zum automatischen Index aus `nullableMorphs()`).
  3. Model `App\Models\ActivityLog`: `declare(strict_types=1);`,
     `use Prunable;` (siehe `design.md` Entscheidung D6) mit
     `prunable(): Builder` (`where('created_at', '<=',
     now()->subDays((int) config('activitylog.retention_days')))`),
     `$fillable` (alle Spalten außer `id`/Timestamps), `casts()`
     (`changes` → `array`, `action` → `ActivityAction::class`,
     `outcome` → `ActivityOutcome::class`), `belongsTo(User::class)`
     als `user()`, `morphTo()` als `subject()`.
  4. Factory `ActivityLogFactory`: plausible Werte für alle Spalten,
     States `forAction(ActivityAction $action)` und `failed()` (setzt
     `outcome` auf `Failure`), analog zum Factory-States-Gebot aus
     `TESTING.md`.
  5. Unit-Test `ActivityLogTest`: `changes`-Cast liefert Array, `action`/
     `outcome`-Casts liefern die Enum-Instanzen (nicht nur den
     String-Wert), `user()`-Relation funktioniert, Löschen des
     referenzierten `User` setzt `user_id` auf `null` statt die
     `ActivityLog`-Zeile zu löschen (`nullOnDelete()`-Nachweis).
- **Akzeptanzkriterien:**
  - [x] `php artisan migrate` (lokal) und die CI-Matrix (MySQL **und**
        Postgres) laufen die neue Migration ohne Fehler durch.
  - [x] `ActivityLog::factory()->create()` persistiert und liest
        `changes` korrekt als Array; `action`/`outcome` liefern die
        erwarteten Enum-Instanzen zurück.
  - [x] `composer qa` (lint, stan, compat-check, pest) läuft fehlerfrei.

## T02: `ActivityLogRecorder`-Service inkl. Redaktion
- **Agent:** dev-php
- **Dateien:** `backend/app/Services/ActivityLogRecorder.php` (neu),
  `backend/config/activitylog.php` (neu),
  `backend/tests/Unit/Services/ActivityLogRecorderTest.php` (neu)
- **Abhängigkeiten:** T01
- **DB-kritisch:** NEIN.
- **Beschreibung:**
  1. `config/activitylog.php` exakt nach `design.md` Entscheidung D1:
     `observed_models` (leeres Array), `redacted_attributes`
     (`['password', 'remember_token']`), `retention_days`
     (`(int) env('ACTIVITY_LOG_RETENTION_DAYS', 730)`).
  2. `App\Services\ActivityLogRecorder` (Stil-Vorbild:
     `InvoiceDunningRecorder`/`InvoicePaymentRecorder`,
     `backend/app/Services/InvoiceDunningRecorder.php`), zwei
     öffentliche Methoden:
     - `recordModelChange(Model $model, ActivityAction $action, array $changes = []): void`
       — ermittelt `user_id`/`actor_label` über `Auth::user()`,
       `subject_type`/`subject_id` über `$model->getMorphClass()`/`getKey()`,
       `ip_address`/`user_agent`/`route` über `request()` (falls im
       aktuellen Kontext verfügbar — z. B. in Tinker/Seedern nicht,
       dann `null`), `outcome` immer `Success` (nur erfolgreiche
       Model-Events erreichen diese Methode). `$changes` wird vor dem
       Schreiben über die private `redact()`-Methode gefiltert (siehe
       Punkt 4).
     - `recordSecurityEvent(ActivityAction $action, ActivityOutcome $outcome, ?Request $request = null, ?int $userIdOverride = null, ?string $actorLabelOverride = null): void`
       — für Login/Logout/Fehlversuch/403, bei denen kein Eloquent-Model
       beteiligt ist. `$userIdOverride`/`$actorLabelOverride` erlauben
       den Login-Fehlversuch-Fall (kein authentifizierter Nutzer
       vorhanden, aber eine versuchte E-Mail bekannt).
  3. Beide Methoden kapseln den eigentlichen `ActivityLog::create(...)`-Aufruf
     in `try`/`catch` (`\Throwable`) und loggen einen Fehlschlag über
     `Log::error('Activity-Log-Eintrag konnte nicht geschrieben werden', [...])`,
     werfen aber **nichts** weiter (siehe `design.md` Entscheidung D4 —
     ein Logging-Fehler darf die eigentliche Fachoperation nicht zum
     Scheitern bringen).
  4. `redact(array $attributes): array`: ersetzt jeden Schlüssel aus
     `config('activitylog.redacted_attributes')`, der in `$attributes`
     vorkommt, durch den String `'[REDACTED]'` (Schlüssel bleibt
     sichtbar — es ist nachvollziehbar, *dass* sich z. B. das Passwort
     geändert hat, aber nicht *wie*).
  5. Tests: `recordModelChange()` schreibt einen korrekten
     `ActivityLog`-Eintrag inkl. redigiertem `password`-Feld (Test-Model:
     ein `User`-Fixture reicht, **ohne** `User` dauerhaft in
     `observed_models` einzutragen — das ist nicht Teil dieses Changes);
     `recordSecurityEvent()` mit/ohne `$userIdOverride`; ein
     erzwungener Schreibfehler (z. B. per Mock/Spy auf
     `ActivityLog::create()`, das eine Exception wirft) lässt die Methode
     **nicht** werfen und schreibt stattdessen einen Log-Eintrag über
     `Log::shouldReceive('error')`.
- **Akzeptanzkriterien:**
  - [x] `recordModelChange()` persistiert einen `ActivityLog`-Eintrag mit
        korrektem `subject_type`/`subject_id` und redigierten sensiblen
        Feldern.
  - [x] `recordSecurityEvent()` persistiert einen Eintrag ohne
        `subject_type`/`subject_id`, mit korrektem `outcome`.
  - [x] Ein Schreibfehler im Recorder wirft keine Exception nach außen
        und löst stattdessen `Log::error()` aus.
  - [x] `composer qa` läuft fehlerfrei.

## T03: `ActivityLogObserver` + Registrierungs-Mechanismus
- **Agent:** dev-php
- **Dateien:** `backend/app/Observers/ActivityLogObserver.php` (neu),
  `backend/app/Providers/AppServiceProvider.php`,
  `backend/tests/Feature/ActivityLogObserverTest.php` (neu)
- **Abhängigkeiten:** T02
- **DB-kritisch:** NEIN.
- **Beschreibung:**
  1. `App\Observers\ActivityLogObserver` mit Konstruktor-Injection von
     `ActivityLogRecorder` (siehe `design.md` Entscheidung D1 — Laravel
     löst Observer-Klassennamen über den Container auf, Injection
     funktioniert identisch zu den bestehenden `Recorder`-Services).
     Methoden: `created(Model $model)`, `updated(Model $model)`,
     `deleted(Model $model)`, `restored(Model $model)`,
     `forceDeleted(Model $model)`. `created()` übergibt
     `$model->getAttributes()` als `$changes`, `updated()` übergibt
     `$model->getChanges()`, die übrigen drei übergeben ein leeres
     Array (kein `$changes`-Inhalt nötig, siehe `design.md` D5).
  2. In `AppServiceProvider::boot()` (nach den bestehenden
     `Gate::define(...)`-Aufrufen, vor dem Kommentar zu
     Event-Discovery) die Registrierungs-Schleife aus `design.md`
     Entscheidung D1 ergänzen (`foreach (config('activitylog.observed_models', [])
     as $modelClass) { $modelClass::observe(ActivityLogObserver::class); }`).
     **Keine** Änderung an den bestehenden `Gate::define`-Zeilen oder dem
     Event-Discovery-Kommentar.
  3. Test: Da `observed_models` in diesem Change leer bleibt
     (Out-of-Scope laut `proposal.md`), registriert der Test den
     Observer **innerhalb des Tests selbst** temporär auf einem
     bestehenden, für den Test unkritischen Model (Vorschlag:
     `App\Models\Setting`, da schreibarm und unkritisch für den
     Test-Ablauf — `SettingPolicy` existiert zwar und regelt den
     regulären API-Zugriff admin-only, das ist für diesen rein auf
     Eloquent-Events gerichteten Observer-Test aber ohne Belang, da der
     Test das Model direkt erstellt/ändert/löscht, ohne über einen
     autorisierten Controller-Endpunkt zu gehen)
     via `Setting::observe(ActivityLogObserver::class)` in
     `beforeEach()`/innerhalb des Testfalls — **nicht** über
     `config/activitylog.php`, um die Produktionskonfiguration dieses
     Changes nicht zu verändern. Deckt ab: `created`/`updated`/`deleted`
     erzeugen je einen `ActivityLog`-Eintrag mit korrektem `action`-Wert;
     ein nicht-beobachtetes Model (z. B. `Course`, ohne temporäre
     Observer-Registrierung) erzeugt **keinen** Eintrag beim Anlegen.
- **Akzeptanzkriterien:**
  - [x] Ein Model, das (testweise) über `ActivityLogObserver`
        beobachtet wird, erzeugt bei `create`/`update`/`delete` je einen
        korrekten `ActivityLog`-Eintrag.
  - [x] Ein nicht beobachtetes Model erzeugt keinen Eintrag.
  - [x] `config('activitylog.observed_models')` ist nach diesem Task
        weiterhin ein leeres Array (keine versehentliche
        Fachmodell-Instrumentierung in diesem Change).
  - [x] `composer qa` läuft fehlerfrei.

## T04: Login/Fehlversuch-Listener + Logout-Protokollierung
- **Agent:** dev-php
- **Dateien:** `backend/app/Listeners/LogSuccessfulLogin.php` (neu),
  `backend/app/Listeners/LogFailedLogin.php` (neu),
  `backend/app/Http/Controllers/Api/AuthController.php`,
  `backend/tests/Feature/Api/AuthActivityLogTest.php` (neu)
- **Abhängigkeiten:** T02
- **DB-kritisch:** NEIN.
- **Beschreibung:** Siehe `design.md` Entscheidung D2 für die
  vollständige Begründung, insbesondere warum Logout eine bewusste
  Ausnahme von "keine Controller-Änderung" ist.
  1. `App\Listeners\LogSuccessfulLogin::handle(Illuminate\Auth\Events\Login $event)`:
     ruft `recordSecurityEvent(ActivityAction::Login, ActivityOutcome::Success, request(), $event->user->getAuthIdentifier(), $event->user->email)`.
     **Kein** `ShouldQueue` (siehe `design.md` Entscheidung D4). Wird
     automatisch über Event-Discovery registriert — **keine**
     `Event::listen()`-Zeile in `AppServiceProvider` ergänzen (siehe
     Kontext in `design.md`, Kommentar zu doppelter Registrierung).
  2. `App\Listeners\LogFailedLogin::handle(Illuminate\Auth\Events\Failed $event)`:
     ruft `recordSecurityEvent(ActivityAction::Login, ActivityOutcome::Failure, request(), $event->user?->getAuthIdentifier(), $event->user?->email ?? ($event->credentials['email'] ?? null))`.
     **Niemals** `$event->credentials['password']` lesen oder
     weitergeben.
  3. In `AuthController::logout()` (Zeile 75-87) nach der
     Token-Löschung, vor dem `return response()->json(...)`, einen
     Einzeiler ergänzen:
     `app(ActivityLogRecorder::class)->recordSecurityEvent(ActivityAction::Logout, ActivityOutcome::Success, $request, $request->user()->id, $request->user()->email);`
     Kein neues Event, keine sonstige Änderung an der Methode.
  4. Tests: Erfolgreicher Login erzeugt genau einen `ActivityLog`-Eintrag
     (`action = login`, `outcome = success`, korrekter `user_id`);
     fehlgeschlagener Login (falsches Passwort) erzeugt genau einen
     Eintrag (`outcome = failure`, `user_id = null` oder korrekt, je nach
     ob die E-Mail existiert); fehlgeschlagener Login mit unbekannter
     E-Mail erzeugt einen Eintrag mit `actor_label` = versuchte E-Mail,
     `user_id = null`; Logout erzeugt genau einen Eintrag
     (`action = logout`, `outcome = success`). Kein Test darf ein
     Passwort (auch nicht gehasht) im `changes`-Feld oder sonst wo in
     der `activity_logs`-Zeile finden.
- **Akzeptanzkriterien:**
  - [x] Erfolgreicher/fehlgeschlagener Login sowie Logout erzeugen je
        genau einen `ActivityLog`-Eintrag mit korrektem `outcome`.
  - [x] Kein Passwort (Klartext oder Hash) landet in `activity_logs`.
  - [x] Bestehende Login-/Logout-Tests
        (`backend/tests/Feature/AuthenticationTest.php`,
        `backend/tests/Feature/AuthorizationTest.php`) bleiben
        unverändert grün.
  - [x] `composer qa` läuft fehlerfrei.

## T05: Zentraler 403-Hook für `AuthorizationException`
- **Agent:** dev-php
- **Dateien:** `backend/bootstrap/app.php`,
  `backend/tests/Feature/Api/AuthorizationActivityLogTest.php` (neu)
- **Abhängigkeiten:** T02
- **DB-kritisch:** NEIN.
- **Beschreibung:** Siehe `design.md` Entscheidung D3.
  1. In `backend/bootstrap/app.php`, `withExceptions(function (Exceptions $exceptions) { ... })`
     (aktuell leer, Zeile 37-39) den `report()`-Callback aus
     `design.md` Entscheidung D3 ergänzen. `request()` innerhalb des
     Callbacks nutzen, um `ip_address`/`user_agent`/`route` sowie
     (falls vorhanden) den angemeldeten Nutzer zu ermitteln.
  2. **Keine** Änderung an einem der 16 Controller, die
     `$this->authorize(...)` aufrufen, und **keine** Änderung an den
     bestehenden `can:admin`/`can:trainer`-Routen-Gruppen.
  3. Tests: Ein Request, der durch eine bestehende
     `can:admin`-Middleware-Gruppe (z. B. `GET /api/v1/admin/announcements`
     als Trainer/Customer) mit 403 abgelehnt wird, erzeugt genau einen
     `ActivityLog`-Eintrag (`action = authorization_denied`,
     `outcome = failure`, korrekter `user_id`, `route` enthält den
     angefragten Pfad). Ein Request, der durch ein explizites
     `$this->authorize(...)` (z. B. `InvoiceController::destroy()` für
     einen Nicht-Admin) mit 403 abgelehnt wird, erzeugt ebenfalls genau
     einen Eintrag. Die HTTP-Antwort bleibt in beiden Fällen
     unverändert 403 mit der bisherigen Fehlerstruktur (Regressionstest
     gegen bestehende 403-Erwartungen in anderen Feature-Tests).
- **Akzeptanzkriterien:**
  - [x] Jede 403-Antwort durch `AuthorizationException` (Middleware- und
        `$this->authorize()`-Pfad) erzeugt genau einen `ActivityLog`-Eintrag.
  - [x] Die HTTP-403-Antwort selbst ist byte-identisch zum bisherigen
        Verhalten (kein verändertes Error-Response-Format).
  - [x] Bestehende Tests, die 403 erwarten (`grep -rl "assertForbidden\|status(403)"
        backend/tests/`), bleiben unverändert grün.
  - [x] `composer qa` läuft fehlerfrei.

## T06: Retention — `Prunable`-Trait + Scheduler-Eintrag
- **Agent:** dev-php
- **Dateien:** `backend/app/Models/ActivityLog.php`,
  `backend/routes/console.php`,
  `backend/tests/Feature/ActivityLogPruningTest.php` (neu)
- **Abhängigkeiten:** T01
- **DB-kritisch:** NEIN (keine neue Migration, nur Lösch-Query auf
  bestehender Tabelle).
- **Beschreibung:** Siehe `design.md` Entscheidung D6.
  1. `prunable()`-Methode auf `ActivityLog` ergänzen (falls nicht schon
     in T01 final umgesetzt — T01 legt die Methode bereits an;
     dieser Task verifiziert/testet sie end-to-end mit `model:prune`).
  2. Neuer Scheduler-Eintrag in `backend/routes/console.php`, direkt
     nach dem bestehenden `queue:prune-failed`-Eintrag (Zeile 22-24):
     `Schedule::command('model:prune --model="App\\Models\\ActivityLog"')->dailyAt('03:15')->timezone('Europe/Berlin');`
  3. Test: `ActivityLog`-Einträge älter als `retention_days` werden
     durch `Artisan::call('model:prune', ['--model' => 'App\\Models\\ActivityLog'])`
     entfernt, jüngere Einträge bleiben erhalten. Grenzfall: ein Eintrag
     exakt auf der Grenze (`created_at === now()->subDays(retention_days)`)
     wird gemäß der `<=`-Bedingung aus `prunable()` entfernt — Test
     deckt diesen Grenzfall explizit ab.
- **Akzeptanzkriterien:**
  - [ ] `model:prune --model="App\Models\ActivityLog"` entfernt nur
        Einträge älter als `config('activitylog.retention_days')`.
  - [ ] Der neue Scheduler-Eintrag ist `schedule:run`-kompatibel (kein
        Daemon, keine `exec`/`shell_exec`-Annahme, CLAUDE.md Abschnitt
        4.3) — Nachweis: `php artisan schedule:list` zeigt den neuen
        Eintrag.
  - [ ] Der bestehende `queue:prune-failed`-Eintrag bleibt unverändert.
  - [ ] `composer qa` läuft fehlerfrei.
