## Kontext

Bestandscode-Referenzen (verifiziert auf `main`, 2026-12-31):

- **Kein bestehender Audit-Mechanismus:** `grep -i "activitylog|audit"`
  über `backend/composer.json`/`backend/composer.lock` ohne Treffer. Das
  einzige verwandte Artefakt, `backend/app/Models/InvoiceDeletionLog.php`
  (archivierter Change `add-invoice-cleanup-audit-log`), ist ein eng
  zugeschnittenes Einzelmodell ohne generischen Mechanismus.
- **Event/Listener-Pattern bereits etabliert**, aber nur für Mails:
  `backend/app/Events/` (`BookingCreated.php`, `InvoiceWasSent.php`,
  `InvoiceDunningTriggered.php`, `UserRegistered.php`),
  `backend/app/Listeners/` (`SendBookingConfirmationEmail.php`,
  `SendInvoiceDunningEmail.php`, `SendInvoiceEmail.php`,
  `SendWelcomeEmail.php`), alle via Laravels automatische
  Event-Discovery registriert (typed `handle()`-Parameter) — **keine**
  manuelle `Event::listen()`-Registrierung in
  `backend/app/Providers/AppServiceProvider.php:66-73`. Der dortige
  Kommentar erklärt explizit, warum: doppelte Registrierung hat früher zu
  doppeltem Mailversand geführt (`fix-duplicate-event-listener-registration`,
  siehe auch `openspec/specs/event-listener-single-registration/spec.md`).
  **Konsequenz für diesen Change:** alle neuen Listener werden
  ausschließlich über Auto-Discovery registriert, **keine**
  `Event::listen()`-Zeile wird ergänzt.
- **Login/Logout** in
  `backend/app/Http/Controllers/Api/AuthController.php:33-70` (`login()`)
  und `:75-87` (`logout()`), implementiert über `Auth::attempt()`
  (Zeile 37) und `Auth::logout()` — in `logout()` tatsächlich **nicht**
  aufgerufen; stattdessen werden die Sanctum-Tokens direkt gelöscht
  (`$request->user()->currentAccessToken()->delete()` bzw.
  `->tokens()->delete()`, Zeile 78-81). Das bedeutet: Logout erzeugt
  **kein** `Illuminate\Auth\Events\Logout`-Event, weil die
  Session-/Guard-Logout-Methode nie aufgerufen wird — reine
  Sanctum-Token-Löschung feuert dieses Event nicht. Für Login dagegen
  gilt: `config/auth.php:19` setzt den Default-Guard auf `web`
  (`SessionGuard`), und `Auth::attempt()` auf diesem Guard feuert
  intern `Attempting` → bei Erfolg `Authenticated` + `Login`, bei
  Misserfolg `Failed` — verifiziert über Laravels
  `SessionGuard::attempt()`-Implementierung (feuert diese Events
  unabhängig vom Token-Mechanismus, der erst **danach** in Zeile 54
  manuell ergänzt wird). **Konsequenz:** Login/Fehlversuch sind über
  reine Event-Listener ohne Controller-Änderung abdeckbar; Logout
  **nicht** — siehe Entscheidung D2 für den gewählten Workaround.
- **16 Controller** nutzen `$this->authorize(...)`
  (`grep -rl "authorize(" backend/app/Http/Controllers/Api/` →
  16 Treffer, u. a. `InvoiceController.php:145,184,194,206,251`), was bei
  Ablehnung eine `Illuminate\Auth\Access\AuthorizationException` wirft.
  Zusätzlich nutzen mehrere Routen `can:admin`/`can:trainer`-Middleware
  (`backend/app/Providers/AppServiceProvider.php:54-64` definiert drei
  Gates — `admin`, `trainer`, `customer` —, aber nur `admin` und
  `trainer` werden tatsächlich als Route-Middleware verwendet, z. B.
  `backend/routes/api.php:91,95,125,133,226,230,239,243,249,259`; ein
  `can:customer`-Middleware-Einsatz existiert im Code nicht,
  `grep -rn "can:customer" backend/` außerhalb von `vendor/` liefert
  keinen Treffer), die bei Ablehnung **dieselbe** Exception-Klasse wirft
  (`Illuminate\Auth\Middleware\Authorize`). Beide Pfade laufen also durch
  genau eine Exception-Klasse — ein einziger Hook deckt beide ab.
- **`backend/bootstrap/app.php:37-39`** — `withExceptions()` ist aktuell
  leer (`//`). Kein bestehender Exception-Hook, den dieser Change
  verändern müsste; reine Ergänzung.
- **Kein bestehender Cron-/Scheduler-Mechanismus für Pruning**, aber
  **ein** existierendes Scheduler-Beispiel:
  `backend/routes/console.php:22-24` —
  `Schedule::command('queue:prune-failed --hours=720')->dailyAt('03:00')->timezone('Europe/Berlin')`.
  Dieses Muster wird für den neuen Retention-Eintrag 1:1 übernommen.
- **Queue-Konfiguration:** `backend/config/queue.php:16` — Default-Treiber
  `database` (per `QUEUE_CONNECTION`-Env). Es existiert **kein**
  Scheduler-Eintrag für `queue:work --stop-when-empty` in
  `backend/routes/console.php` — gequeuete Jobs (z. B. die bestehenden
  Mail-Listener mit `ShouldQueue`) werden also nur verarbeitet, wenn der
  Hoster-Cron das irgendwo anders auslöst (außerhalb des Scopes dieses
  Changes, aber relevant für Entscheidung D4 unten).
- **Soft-Deletes**: nur zwei Models nutzen `SoftDeletes`
  (`grep -rl "use SoftDeletes" backend/app/Models/` → `Dog.php`,
  `User.php`). Für alle anderen Models ist `deleted()` bereits
  gleichbedeutend mit Hard-Delete.
- **`backend/app/Services/`** enthält bereits mehrere
  "Recorder"-Services mit Konstruktor-Injection und einer klaren
  öffentlichen Einstiegsmethode (`InvoiceDunningRecorder.php`,
  `InvoicePaymentRecorder.php`) — Namenskonvention und Stilvorbild für
  den neuen `ActivityLogRecorder`.
- **`backend/app/Models/`** enthält aktuell 27 Model-Dateien (`ls
  backend/app/Models | wc -l`; die Triage hatte mit "~25" grob
  gerundet) — keines davon wird in diesem Change beobachtet (siehe
  `proposal.md`, "Out of Scope").

## Goals / Non-Goals

**Goals:**
- Ein Model/eine Aktion soll beobachtbar werden, **ohne** pro Model
  eigenen Hook-Code schreiben zu müssen (Wartbarkeit, siehe Entscheidung
  D1).
- Fehlgeschlagene sicherheitsrelevante Aktionen (Login, Autorisierung)
  sollen genauso zuverlässig protokolliert werden wie erfolgreiche
  Schreibaktionen.
- Das Protokoll darf auf Shared Hosting nicht unbegrenzt wachsen
  (Retention).
- Kein Performance-Risiko durch unzuverlässige
  Hintergrundverarbeitung — ein Audit-Log, das bei einem
  Queue-Ausfall Einträge verliert, wäre für den Zweck
  "Angreifer-Erkennung" wertlos.

**Non-Goals:**
- Dieser Change instrumentiert **keine** Fachmodelle (siehe
  `proposal.md`, "Out of Scope" und `rollout-plan.md`).
- Dieser Change liefert **keinen** Leseendpunkt/keine UI.
- Kein vollständiger Event-Sourcing-Mechanismus, keine Wiederherstellung
  gelöschter Daten aus dem Log (nur Metadaten, kein vollständiger
  Snapshot-Mechanismus wie bei `InvoiceDeletionLog`).

## Decisions

### D1: Config-gesteuerter Observer statt Fremdpaket oder manueller Hooks pro Model/Controller

**Alternativen geprüft:**

- **Fremdpaket** (`spatie/laravel-activitylog` o. ä.): abgelehnt, analog
  zur Begründung in `add-invoice-cleanup-audit-log`/`design.md`
  Entscheidung 1 — neue Composer-Abhängigkeit, die erneut gegen die
  Shared-Hosting-/PHP-8.2-Matrix (CLAUDE.md Abschnitt 3/4.1) geprüft
  werden müsste, für einen Anwendungsfall, der mit Bordmitteln lösbar
  ist (YAGNI).
- **Manuelles Logging in jedem der 23 Controller** (z. B. ein
  `ActivityLogRecorder::record(...)`-Aufruf nach jedem
  `->save()`/`->delete()`): abgelehnt. Das widerspricht explizit
  Anforderung (a) aus dem Auftrag ("soll nicht erfordern, dass man für
  jedes neue Feature von Hand an 23 Stellen Logging-Code ergänzt") und
  ist fehleranfällig — ein neuer Controller/eine neue Methode würde das
  Protokoll stillschweigend umgehen, wenn der Entwickler den Aufruf
  vergisst (kein Fail-Safe).
- **Model-Observer-Pattern, manuell pro Model registriert**
  (`Customer::observe(ActivityLogObserver::class)` 25-mal in
  `AppServiceProvider::boot()`): funktional ausreichend, aber genau die
  im Auftrag explizit ausgeschlossene "25 einzelne Hooks von Hand"-Variante.

**Gewählt: Model-Observer-Pattern + einmalige Registrierungs-Schleife über
eine Konfigurationsliste.**

```php
// backend/config/activitylog.php
return [
    'observed_models' => [
        // Absichtlich leer in add-activity-log-infrastructure.
        // Change 2 (instrument-domain-activity-log) ergänzt hier
        // einen Klassennamen pro zu beobachtendem Model — kein
        // zusätzlicher Code nötig.
    ],
    'redacted_attributes' => ['password', 'remember_token'],
    'retention_days' => (int) env('ACTIVITY_LOG_RETENTION_DAYS', 730),
];
```

```php
// backend/app/Providers/AppServiceProvider.php, in boot()
foreach (config('activitylog.observed_models', []) as $modelClass) {
    $modelClass::observe(ActivityLogObserver::class);
}
```

Ein einziger `App\Observers\ActivityLogObserver` implementiert
`created()`, `updated()`, `deleted()`, `restored()`, `forceDeleted()`
(alle fünf bereits jetzt, nicht erst bei Bedarf nachgerüstet — siehe
Kontext zu `SoftDeletes`: `Dog`/`User` brauchen `restored()`/
`forceDeleted()`, alle anderen feuern diese Methoden nie, kosten aber
nichts zusätzlich). **Erweiterung um ein neues Model ab Change 2 ist
eine Ein-Zeilen-Änderung** in `config/activitylog.php` — kein neuer
Code, kein neuer Test-Pfad pro Model nötig (nur ein neuer Testfall, der
bestätigt, dass das Model in der Liste steht und tatsächlich Einträge
erzeugt).

Laravel löst Observer-Klassennamen (String-Form, nicht Instanz) über den
Container auf: `Illuminate\Database\Eloquent\Model::observe()` validiert
den Klassennamen intern nur über
`HasEvents::resolveObserverClassName()`
(`vendor/laravel/framework/.../Concerns/HasEvents.php:113-124`, prüft
per `class_exists()`, ruft selbst **kein** `make()` auf) und registriert
die Observer-Methoden als String-Callables (`"Klasse@methode"|`); erst
beim tatsächlichen Dispatch löst `Illuminate\Events\Dispatcher::createClassCallable()`
(`vendor/laravel/framework/.../Events/Dispatcher.php:489-503`) die
Klasse über `$this->container->make($class)` auf. Im Ergebnis läuft die
Observer-Instanziierung also durch den Container, daher kann
`ActivityLogObserver` seinen `ActivityLogRecorder` per
Konstruktor-Injection erhalten, genau wie die bestehenden
`Recorder`-Services (`InvoiceDunningRecorder`, `InvoicePaymentRecorder`)
injiziert werden.

### D2: Login/Logout/Fehlversuch über Events, nicht über Controller-Änderung — mit Ausnahme für Logout

**Login + Fehlversuch:** `backend/app/Http/Controllers/Api/AuthController.php:37`
ruft `Auth::attempt()` auf dem Default-Guard `web` (`SessionGuard`,
`config/auth.php:19`) auf. `SessionGuard::attempt()` feuert intern
`Illuminate\Auth\Events\Attempting`, bei Erfolg zusätzlich `Login`
(und `Authenticated`), bei Misserfolg `Failed` — **unabhängig** davon,
was `AuthController::login()` danach mit dem Ergebnis macht. Zwei neue
Listener genügen:

- `App\Listeners\LogSuccessfulLogin` (`handle(Illuminate\Auth\Events\Login $event)`):
  protokolliert `ActivityAction::Login`/`ActivityOutcome::Success` mit
  `user_id = $event->user->getAuthIdentifier()`.
- `App\Listeners\LogFailedLogin` (`handle(Illuminate\Auth\Events\Failed $event)`):
  protokolliert `ActivityAction::Login`/`ActivityOutcome::Failure`.
  `$event->user` ist bei unbekannter E-Mail `null` — in diesem Fall wird
  **nur** die versuchte E-Mail-Adresse aus `$event->credentials['email']`
  als `actor_label` gespeichert, **nicht** das Passwort (`$event->credentials['password']`
  wird nirgends gelesen).

**Logout:** `AuthController::logout()` (Zeile 75-87) ruft **nicht**
`Auth::logout()` auf, sondern löscht Sanctum-Access-Tokens direkt
(`currentAccessToken()->delete()`/`tokens()->delete()`). Das feuert
**kein** `Illuminate\Auth\Events\Logout`-Event — ein reiner
Listener-Ansatz würde Logouts dieser App daher **nicht** erfassen. Ein
komplett event-loser Ansatz (Controller-Änderung) würde entweder
`Auth::logout()` zusätzlich aufrufen (Verhaltensänderung an einem
produktiven Auth-Pfad, riskant für einen reinen Infrastruktur-Change)
oder das Protokollieren direkt in den Controller schreiben (widerspräche
Entscheidung D1, "kein manuelles Logging pro Controller"). **Gewählter
Mittelweg:** `App\Listeners\LogSuccessfulLogin`/`LogFailedLogin` werden
wie beschrieben rein event-basiert umgesetzt; für Logout wird
**ausnahmsweise** ein minimaler, expliziter Aufruf in
`AuthController::logout()` ergänzt (ein Einzeiler:
`app(ActivityLogRecorder::class)->recordSecurityEvent(...)` direkt nach
der Token-Löschung), **nicht** über ein neues Event, um keine zusätzliche
Komplexität (neues `Logout`-eigenes Event + Listener) für einen einzigen
Aufrufpunkt einzuführen. Diese eine Ausnahme ist in `tasks.md` (T05)
explizit vermerkt, damit Review/Test wissen, dass hier bewusst von der
sonst durchgehaltenen "keine Controller-Änderung"-Linie abgewichen wird
— **mit** Begründung, nicht stillschweigend.

### D3: Ein zentraler `report()`-Hook für `AuthorizationException` statt Middleware

`backend/bootstrap/app.php:37-39` (`withExceptions`) ist aktuell leer.
Ergänzt wird:

```php
use Illuminate\Auth\Access\AuthorizationException;
// ...
->withExceptions(function (Exceptions $exceptions) {
    $exceptions->stopIgnoring(AuthorizationException::class);

    $exceptions->report(function (AuthorizationException $e) {
        app(ActivityLogRecorder::class)->recordSecurityEvent(
            ActivityAction::AuthorizationDenied,
            ActivityOutcome::Failure,
            request(),
        );
    })->stop();
})
```

> **Korrektur nach Implementierung (T05, empirisch verifiziert — siehe
> `task-T05.notes.md`):** Die ursprüngliche Fassung dieser Entscheidung
> druckte nur den reinen `$exceptions->report(...)`-Aufruf ohne
> `stopIgnoring()`/`->stop()` ab. Das funktioniert in der Praxis
> **nicht**: `Illuminate\Foundation\Exceptions\Handler::$internalDontReport`
> enthält `AuthorizationException::class` standardmäßig
> (`vendor/laravel/framework/src/Illuminate/Foundation/Exceptions/Handler.php:143-145`).
> `Handler::report()` prüft `shouldntReport($e)` **vor** dem Aufruf
> jeglicher registrierter `reportable()`-Callbacks — für eine Klasse in
> `$internalDontReport` kehrt `report()` sofort zurück, ohne die
> `reportCallbacks`-Schleife je zu erreichen. Der reine `report()`-Hook
> wäre also wirkungslos gewesen (beim Implementieren empirisch
> bestätigt: Test schlug ohne `stopIgnoring()` nachweislich mit 0 statt
> 1 `activity_logs`-Zeilen fehl). Zwei zusätzliche Aufrufe beheben das:
> `stopIgnoring(AuthorizationException::class)` entfernt die Klasse aus
> der internen "nicht melden"-Liste, sodass `report()` die
> `reportCallbacks` tatsächlich erreicht; `->stop()` auf dem von
> `report(...)` zurückgegebenen `ReportableHandler` verhindert, dass
> nach unserem Callback **zusätzlich** der Standard-Logger
> (`storage/logs/laravel.log`) für jeden regulären 403 anspringt — ohne
> `->stop()` hätte `stopIgnoring()` sonst unerwünschtes Log-Rauschen für
> jede alltägliche Autorisierungsablehnung erzeugt. Der Reviewer hat
> diese Korrektur unabhängig gegen den Vendor-Code verifiziert
> (`task-T01-T06.review.md`), der Tester hat zusätzlich eine Gegenprobe
> durchgeführt (Entfernen von `->stop()` lässt einen dedizierten
> "kein Log-Rauschen"-Test zuverlässig fehlschlagen). Die ursprüngliche,
> hier ersetzte Codefassung war architektonisch richtig gedacht (ein
> einziger `report()`-Hook für beide 403-Quellen), aber als Laravel-11-
> Implementierungsdetail unvollständig — die Begründung unten
> ("Warum `report()` und nicht `render()`...") bleibt unverändert
> gültig, nur die konkrete API-Nutzung wurde korrigiert.

**Warum `report()` und nicht `render()` oder eine neue Middleware:**
- `report()` verändert **nicht** die HTTP-Antwort — Laravels
  Standard-Konvertierung von `AuthorizationException` zu HTTP 403 bleibt
  exakt wie heute. Reines Side-Effect-Logging, kein Risiko, bestehende
  Tests (die 403 erwarten) zu brechen.
- Eine neue, global registrierte Middleware müsste entweder **vor** dem
  Controller sitzen (kann die Exception dann gar nicht sehen, die ja erst
  *während* `$this->authorize()` geworfen wird) oder als
  `terminate()`-Middleware nach der Response laufen und dort erneut
  prüfen, ob eine 403-Antwort vorliegt — deutlich umständlicher als ein
  einziger, von Laravel dafür vorgesehener Exception-Hook.
- **Ein** Hook deckt beide bestehenden 403-Quellen ab (16
  `$this->authorize()`-Aufrufstellen **und** die
  `can:admin`/`can:trainer`-Middleware-Gruppen), weil
  beide dieselbe Exception-Klasse werfen (siehe Kontext oben) — keine
  Notwendigkeit, 16 Controller einzeln anzufassen.
- Bewusst **nicht** erfasst: `AuthenticationException` (HTTP 401, fehlender/ungültiger
  Token). Die User-Entscheidung nennt explizit "403 wegen fehlender
  Berechtigung" (ein eingeloggter Nutzer versucht etwas, das er nicht
  darf) — ein 401 bedeutet meist nur einen abgelaufenen Token und ist für
  die Angreifer-Erkennung weniger aussagekräftig; eine Ausweitung wäre
  zusätzliches Rauschen (YAGNI für V1, kann bei Bedarf in einem späteren
  Change leicht ergänzt werden — gleiches Hook-Pattern, andere
  Exception-Klasse).

### D4: Synchrones Schreiben, kein `ShouldQueue` — abweichend vom Mail-Listener-Muster

Die bestehenden Mail-Listener (`SendWelcomeEmail`, `SendBookingConfirmationEmail`,
...) implementieren `ShouldQueue` und laufen über den `database`-Queue-Treiber
(`config/queue.php:16`). Für `ActivityLogObserver` und alle neuen
Auth-/Autorisierungs-Listener wird das **bewusst nicht** übernommen:

- **Kein Scheduler-Eintrag für `queue:work --stop-when-empty` existiert
  aktuell** (siehe Kontext oben) — gequeuete Jobs werden also nur
  verarbeitet, wenn irgendein externer Cron-Mechanismus das auslöst.
  Für Mails ist eine Verzögerung von einigen Minuten tolerierbar; für
  ein **Sicherheits**-Protokoll, dessen Zweck explizit
  "Angreifer-Erkennung" ist, wäre ein Eintrag, der erst Minuten später
  (oder bei einem fehlgeschlagenen Queue-Lauf: nie) geschrieben wird,
  für den Zweck untauglich — ein Admin, der unmittelbar nach einem
  Vorfall nachschaut, dürfte den Eintrag sonst noch nicht sehen.
- **Performance-Kosten sind gering:** jede beobachtete Aktion erzeugt
  genau einen zusätzlichen `INSERT` in eine schlanke, indizierte Tabelle
  (siehe Schema unten) — bei den Schreibraten einer Hundeschul-Verwaltung
  (kein Hochlast-System) vernachlässigbar gegenüber der bereits
  bestehenden Hauptoperation (Rechnung anlegen, Kunde speichern, ...).
- **Konsequenz:** `ActivityLogObserver` und die neuen Listener
  implementieren **kein** `ShouldQueue`. Ein Fehler beim Schreiben des
  Log-Eintrags darf trotzdem **nicht** die eigentliche Aktion zum
  Scheitern bringen (ein Admin, der eine Rechnung anlegt, soll nicht an
  einem Logging-Bug scheitern) — `ActivityLogRecorder` fängt eigene
  Schreibfehler via `try`/`catch` ab und meldet sie über die normale
  `Log`-Facade (`Log::error(...)`), statt die Exception
  weiterzuwerfen. Dieser Trade-off (Log-Eintrag kann im seltenen
  Fehlerfall verloren gehen, aber die eigentliche Fachoperation bleibt
  unberührt) wird unter "Risiken / Trade-offs" dokumentiert.

### D5: Schema von `activity_logs`

```php
Schema::create('activity_logs', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
    $table->string('actor_label')->nullable();
    $table->string('action');
    $table->string('outcome');
    $table->nullableMorphs('subject');
    $table->json('changes')->nullable();
    $table->string('ip_address', 45)->nullable();
    $table->string('user_agent')->nullable();
    $table->string('route')->nullable();
    $table->timestamps();

    $table->index('action');
    $table->index('outcome');
    $table->index('created_at');
});
```

- **`user_id` nullable + `nullOnDelete()`**: analog zu
  `InvoiceDeletionLog.deleted_by_user_id` — ein Log-Eintrag bleibt
  lesbar, wenn der handelnde User-Account später gelöscht wird; `null`
  zusätzlich für nicht zuordenbare Fehlversuche (z. B. Login mit
  unbekannter E-Mail).
- **`actor_label`**: menschenlesbare Kennung zum Zeitpunkt der Aktion
  (z. B. E-Mail-Adresse), unabhängig von `user_id` persistiert — bleibt
  auch dann aussagekräftig, wenn `user_id` später `null` wird
  (`nullOnDelete()`) oder nie gesetzt war (unbekannte Login-E-Mail).
- **`action`/`outcome` als `string`, nicht als DB-`enum`**: DB-`enum`-Typen
  unterscheiden sich zwischen MySQL und Postgres strukturell (CLAUDE.md
  Abschnitt 4.2 nennt zwar nicht explizit `enum`, aber Laravels
  `$table->enum()` erzeugt auf MySQL einen nativen `ENUM`-Typ, auf
  Postgres dagegen einen `CHECK`-Constraint mit anderem
  Änderungsverhalten bei neuen Werten — ein neuer `ActivityAction`-Fall
  würde auf Postgres eine Migration zur Constraint-Anpassung erzwingen,
  auf MySQL nicht; das wäre eine unnötige Plattform-Asymmetrie).
  Stattdessen: PHP-seitig typsicher über die neuen Backed-String-Enums
  `App\Enums\ActivityAction`/`App\Enums\ActivityOutcome` (erlaubt ab PHP
  8.1/8.2, siehe CLAUDE.md Abschnitt 4.1 "Erlaubt"), DB-seitig ein
  einfacher, portabler `string`.
- **`nullableMorphs('subject')`**: Laravels Standard-Helfer für
  polymorphe Referenzen (`subject_type`, `subject_id`, inkl. Index) —
  rein über den Schema-Builder, keine Rohdatentypen, kein
  `DB::raw()`. Analog zur Begründung bei `InvoiceDeletionLog.invoice_id`
  **bewusst ohne** `constrained()`: Ein gelöschtes Subjekt (z. B. ein
  per Hard-Delete entferntes Model) soll im Log nachvollziehbar bleiben,
  nicht durch einen Fremdschlüssel verhindert oder genullt werden.
  Nicht-Model-Aktionen (Login/Logout/403) lassen `subject_type`/
  `subject_id` einfach `null`.
- **`changes` als `json`**: Laravel mappt das zu `JSON` auf MySQL, zu
  `JSONB` auf Postgres (CLAUDE.md Abschnitt 4.2, "Empfohlen in
  Migrations") — Inhalt wird ausschließlich in PHP gebaut/gelesen über
  `casts()`, nie über DB-JSON-Operatoren abgefragt. Enthält bei
  `created`/`updated` die (redigierten) Attribut-/Änderungswerte, bleibt
  bei `deleted`/`restored`/`forceDeleted`/Login/Logout/403 `null`.
- **`ip_address` als `string(45)`**: 45 Zeichen fasst auch die längste
  IPv6-Darstellung (Standard-Praxis, kein DB-spezifischer `inet`-Typ,
  der wie `UUID`/`JSONB` nicht plattformneutral wäre).
- **Kein separates `logged_at`-Feld** (anders als
  `InvoiceDeletionLog.deleted_at`): Bei `ActivityLog` fällt der
  fachliche Zeitpunkt der Aktion exakt mit dem Zeitpunkt des
  `INSERT`-Vorgangs zusammen (synchrones Schreiben, Entscheidung D4) —
  `created_at` ist bereits eindeutig der Aktionszeitpunkt, ein
  zusätzliches Feld wäre YAGNI.

### D6: Retention über `Prunable`-Trait statt eigenem Artisan-Command

Laravel liefert mit `Illuminate\Database\Eloquent\Prunable` und dem
eingebauten `model:prune`-Artisan-Command bereits einen Mechanismus für
genau diesen Anwendungsfall — chunk-weises Löschen (Standard-Chunkgröße
1000), um keine einzelne, lang laufende `DELETE`-Anweisung gegen die
MySQL-Instanz des Shared-Hosting-Anbieters abzusetzen. Ein eigener
Artisan-Command (wie ursprünglich von der Triage als Idee skizziert)
wäre reine Code-Duplikation eines bereits vorhandenen Framework-Features
(DRY).

```php
// backend/app/Models/ActivityLog.php
use Illuminate\Database\Eloquent\Prunable;

class ActivityLog extends Model
{
    use Prunable;

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<=', now()->subDays((int) config('activitylog.retention_days')));
    }
}
```

```php
// backend/routes/console.php, nach dem bestehenden queue:prune-failed-Eintrag
Schedule::command('model:prune --model="App\\Models\\ActivityLog"')
    ->dailyAt('03:15')
    ->timezone('Europe/Berlin');
```

`--model`-Flag bewusst explizit gesetzt (statt des parameterlosen
`model:prune`, das alle im Projekt vorhandenen `Prunable`-Models
automatisch entdeckt) — damit zukünftige, unrelated `Prunable`-Models
nicht unbeabsichtigt über denselben Scheduler-Eintrag mitgeprunt werden,
analog zur expliziten Parametrisierung des bestehenden
`queue:prune-failed --hours=720`-Eintrags.

### D7: Neue Enums `ActivityAction`/`ActivityOutcome`

```php
// backend/app/Enums/ActivityAction.php
enum ActivityAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case Restored = 'restored';
    case ForceDeleted = 'force_deleted';
    case Login = 'login';
    case Logout = 'logout';
    case AuthorizationDenied = 'authorization_denied';
}

// backend/app/Enums/ActivityOutcome.php
enum ActivityOutcome: string
{
    case Success = 'success';
    case Failure = 'failure';
}
```

Reine String-Backed-Enums (PHP 8.1+, erlaubt laut CLAUDE.md Abschnitt
4.1) — kein 8.3/8.4-Feature (keine Typed Class Constants, kein
`#[\Override]`, keine Property Hooks).

## DB-Portabilität (CLAUDE.md Abschnitt 4.2/7 — DB-kritische Task)

- Ausschließlich Laravel-Schema-Builder-Methoden (`$table->id()`,
  `$table->foreignId()->nullable()->constrained()->nullOnDelete()`,
  `$table->string()`, `$table->json()`, `$table->nullableMorphs()`,
  `$table->timestamps()`, `$table->index()`) — kein `DB::raw()`, kein
  `whereRaw()`, kein Postgres-/MySQL-spezifischer Typ oder Operator.
- Kein DB-`enum()`-Typ (siehe Entscheidung D5, Begründung).
- `$table->json('changes')`: MySQL → `JSON`, Postgres → `JSONB`,
  Inhalt ausschließlich über Eloquent-`casts()` gelesen/geschrieben.
- Die bestehende CI-Matrix (`.github/workflows/ci.yml`, `matrix.db:
  [mysql, postgres]`) prüft die neue Migration automatisch auf beiden
  Datenbanken.

## Risiken / Trade-offs

- **Ausnahme von der "keine Controller-Änderung"-Linie für Logout**
  (Entscheidung D2): ein einzeiliger expliziter Aufruf in
  `AuthController::logout()`, weil dieser Pfad kein natives Laravel-Event
  feuert. Dokumentiert, nicht versteckt — Review sollte diesen einen
  Punkt explizit prüfen.
- **Log-Eintrag kann im Fehlerfall verloren gehen** (Entscheidung D4):
  bewusster Trade-off zugunsten der Verfügbarkeit der eigentlichen
  Fachoperation. Ein Fehlschlag beim Schreiben des Audit-Eintrags selbst
  wird nur in den normalen Log-Kanal geschrieben (`Log::error()`), nicht
  erneut in `activity_logs` (sonst Gefahr einer Endlosschleife bei
  dauerhaft fehlerhafter Konfiguration).
- **Datenschutz:** `ip_address`, `actor_label` (häufig eine
  E-Mail-Adresse) und ggf. redigierte `changes`-Werte sind
  personenbezogene Daten. Die Retention (Entscheidung D6, Standard 730
  Tage) begrenzt die Aufbewahrungsdauer; eine vollständige
  DSGVO-Bewertung (Auskunftsrecht, Löschung auf Anfrage eines
  Betroffenen vor Ablauf der Retention) ist **nicht** Teil dieses
  Changes und sollte vor Produktiv-Einsatz der Folge-Changes separat
  geprüft werden (Hinweis an den User, kein technischer Blocker für
  diesen Infrastruktur-Change).
- **Leere `observed_models`-Liste bedeutet, dass dieser Change für sich
  allein noch keinen Nutzen für "Kunde anlegen", "Hund anlegen" usw.
  stiftet** — erst Change 2 liefert den eigentlichen fachlichen Mehrwert.
  Das ist eine bewusste Zerlegungs-Entscheidung (siehe
  `rollout-plan.md`), kein Versehen.
- **`ActivityLogObserver::created()` protokolliert aktuell alle
  Attribute des neuen Models** (minus redigierte Felder) — bei sehr
  breiten Models (viele Spalten) kann das zu größeren `changes`-JSON-Werten
  führen. Für die in Change 2 priorisierten Models (siehe
  `rollout-plan.md`) ist das unkritisch; sollte sich das bei einem
  einzelnen Model als zu groß erweisen, kann `redacted_attributes` oder
  eine Modell-spezifische Attribut-Allowlist in Change 2 nachgezogen
  werden, ohne den Mechanismus selbst zu ändern.

## Migrationspfad

Rein additiv: neue Tabelle, neues Model, neuer Service, neuer Observer
(ohne Registrierung — leere Liste), neue Listener, neuer Exception-Hook,
neuer Scheduler-Eintrag, neue Config-Datei. Keine Änderung an
bestehenden Tabellen. Einzige Bestandscode-Änderungen: `backend/app/Providers/AppServiceProvider.php`
(Registrierungs-Schleife ergänzen), `backend/bootstrap/app.php`
(Exception-Hook ergänzen), `backend/routes/console.php`
(Scheduler-Eintrag ergänzen), `backend/app/Http/Controllers/Api/AuthController.php::logout()`
(ein Einzeiler, siehe Entscheidung D2) — alle vier Änderungen sind
additiv und ändern kein bestehendes Verhalten.
