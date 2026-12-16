# Verification: fix-trainer-invoice-settings-access

**Gesamtstatus:** ok

## Schritt 0: `openspec validate`

```
$ openspec validate fix-trainer-invoice-settings-access
Change 'fix-trainer-invoice-settings-access' is valid
$ openspec validate fix-trainer-invoice-settings-access --strict
Change 'fix-trainer-invoice-settings-access' is valid
```

Strukturell valide (auch `--strict`). Inhaltlicher Realitätsabgleich wie folgt.

## Bestätigt

- `proposal.md` Z.3-4, `design.md` Z.3-4: Trainer dürfen Rechnungen erstellen
  (`$this->user()->can('admin') || $this->user()->can('trainer')`) → bestätigt
  exakt in `backend/app/Http/Requests/StoreInvoiceRequest.php:18`.
- `proposal.md` Z.4-6, `design.md` Z.12-14: `GET/PUT /api/v1/settings` ist
  mit `Route::middleware('can:admin')` umschlossen → bestätigt in
  `backend/routes/api.php:212-215` (Kommentarzeile 211, Middleware-Block
  212-215, Routen in 213/214).
- `design.md` Z.14-17: aktive Klasse `App\Http\Controllers\SettingsController`
  (Import) → bestätigt `backend/routes/api.php:27`.
- `design.md` Z.16-17, `proposal.md` Z.6-8: `index()` ruft
  `$this->authorize('admin')` auf → bestätigt in
  `backend/app/Http/Controllers/SettingsController.php:25` (proposal.md
  nennt "23-25", tatsächlicher Aufruf ist Z.25 — Methode beginnt bei 22,
  kleine Ungenauigkeit in der Zeilenangabe, Kernaussage korrekt).
- `design.md` Z.17-20: Gate-Check ist `Gate::define('admin', fn ($user) =>
  $user->isAdmin())`, kein Policy-Aufruf → bestätigt in
  `backend/app/Providers/AppServiceProvider.php:54-56`.
- **Kernbehauptung 1 (Aufgabe 1/2):** `App\Http\Controllers\Api\SettingsController`
  und `App\Policies\SettingPolicy` sind toter Code → **bestätigt per eigenem Grep:**
  - `grep -n "SettingsController" backend/routes/*.php` liefert ausschließlich
    `use App\Http\Controllers\SettingsController;` (Z.27) und zwei Routen auf
    diese Klasse (Z.213-214) — **kein** Treffer für `Api\SettingsController`.
  - `grep -rn "SettingPolicy" backend/app/` liefert ausschließlich die eigene
    Klassendefinition `backend/app/Policies/SettingPolicy.php:10` — kein
    Aufrufer.
  - Policy-Registrierung geprüft: kein `AuthServiceProvider`/`bootstrap/app.php`-
    Eintrag für `SettingPolicy` gefunden (keine Treffer in
    `backend/app/Providers/*.php`, `backend/bootstrap/*.php`).
  - Beide Dateien existieren tatsächlich mit der von der Triage beschriebenen
    Logik: `SettingPolicy::viewAny()` prüft `$user->isAdmin()`
    (`backend/app/Policies/SettingPolicy.php:15-19`), `Api\SettingsController::index()`
    ruft `$this->authorize('viewAny', Setting::class)` auf
    (`backend/app/Http/Controllers/Api/SettingsController.php:25`).
- **Kernbehauptung 2 (Aufgabe 2):** aktive Autorisierung läuft über
  `Gate::define('admin', ...)`, nicht über Policy → **bestätigt**, siehe oben
  (`AppServiceProvider.php:54-56`). Zusätzlich bestätigt: `Gate::define('trainer', fn
  ($user) => $user->isTrainer() || $user->isAdmin())` in
  `backend/app/Providers/AppServiceProvider.php:58-60` — exakt wie in
  `design.md` Z.102-105 zitiert.
- **Aufgabe 3 (sechs rechnungsrelevante Keys):** Die in `design.md`/`spec.md`
  gelisteten sechs Keys (`company_small_business`,
  `company_bank_account_holder`, `company_bank_name`, `company_bank_iban`,
  `company_bank_bic`, `company_payment_term_weeks`) **stimmen exakt** mit den
  tatsächlich in `backend/resources/views/pdf/invoice.blade.php:121-126`
  gelesenen Settings überein (`\App\Models\Setting::get(...)` für genau diese
  sechs Keys, keine weiteren). Kein Key fehlt, keiner ist zu viel.
- `design.md` Z.108-109: `company_small_business` auch gelesen in
  `StoreInvoiceRequest.php:67` und `InvoiceController.php:150` → beide exakt
  bestätigt (`$isSmallBusiness = Setting::get('company_small_business', false);`
  an genau diesen Zeilen).
- `proposal.md` Z.18-23: PDF/Request/Controller lesen `Setting::get()` direkt
  übers Eloquent-Model ohne Policy-Check → bestätigt, `Setting::get()`
  (`backend/app/Models/Setting.php:62-73`) enthält keinerlei Autorisierungs-
  oder Route-Abhängigkeit.
- `design.md` Z.44-49 (Response-Shape-Gegenprobe): `SettingsResource::toArray()`
  liefert `{key, value, type, description, group}` → bestätigt exakt in
  `backend/app/Http/Resources/SettingsResource.php:43-49`; TS-Interface
  `Setting` mit `{key, value, type, description, group}` → bestätigt in
  `frontend/src/api/settings.ts:3-9`.
- **Aufgabe 4:** `tasks.md` T02 deckt **beide** betroffenen Komponenten ab
  (`InvoiceFormModal.vue` Z.216-239 **und** `InvoiceDetailModal.vue`
  Z.295-316) → bestätigt per Read beider Dateien: identisches Bug-Pattern an
  exakt diesen Zeilen (`GET /api/v1/settings`, `allSettings.find(...)`,
  stiller `catch`-Fallback auf `isSmallBusiness.value = false`,
  `console.error`).
- `design.md` Z.155-157 (teilweise, siehe "Widerlegt"): `InvoiceFormModal.vue`
  importiert `handleApiError`/`showSuccess` aus `errorHandler.ts` tatsächlich
  an Zeile 158 → bestätigt exakt.
- `design.md` Z.115-120: Vorbild-Pattern `/trainers/options` mit `can:trainer`
  → bestätigt in `backend/routes/api.php:199-204` samt Kommentar zur
  Registrierungsreihenfolge (Wildcard-Kollisionsvermeidung). Zugehörige Spec
  `openspec/specs/trainer-authorization/spec.md:85` (Requirement-Überschrift
  "Reduced-data trainer-options endpoint...") → bestätigt exakt an der
  zitierten Zeile.
- `design.md` Z.127-130: `TrainerOptionResource` nutzt camelCase-Keys
  (`id`, `firstName`, `lastName`, `fullName`) → bestätigt in
  `backend/app/Http/Resources/TrainerOptionResource.php:29-34`.
- `design.md` Z.144-146: `Setting::getByGroup('company')` existiert,
  aktuell ungenutzt (kein anderer Aufrufer außer dem neuen Code),
  `Cache::remember` → bestätigt in `backend/app/Models/Setting.php:103-115`.
- `design.md` Z.36-38: `TrainerController::options()` ruft keinen
  zusätzlichen `$this->authorize(...)`-Aufruf → bestätigt, Methode
  (`backend/app/Http/Controllers/Api/TrainerController.php:50-59`) enthält
  keinen `authorize`-Call.
- **Aufgabe 5 (DB/Migration):** `design.md` Z.186-192 behauptet "keine
  Migration, keine DB-Schema-Änderung" → bestätigt: `tasks.md` enthält keine
  Migration-Task, nur Route/Controller/Vue-Änderungen; `Setting::getByGroup()`
  nutzt reines Eloquent (`static::where('group', $group)->get()`,
  plattformneutral). **Nicht zutreffend** im Sinne von Abschnitt 4.2
  CLAUDE.md — kein raw SQL, keine Migration in diesem Change.
- **Aufgabe 6 (PHP-Kompatibilität):** `design.md`/`tasks.md` enthalten keine
  tatsächlichen PHP-Codeschnipsel, nur ein JSON-Beispiel
  (`design.md` Z.131-142) und Prosa-Beschreibungen der geplanten Methode.
  Grep auf verbotene 8.3/8.4-Konstrukte (`public private(set)`,
  `#[\Override]`, `#[\Deprecated]`, `json_validate`,
  `getBytesFromString`) in `design.md` und `tasks.md` ergab **keine Treffer**
  — kein Verstoß auffindbar, da kein Code vorhanden ist, der dagegen
  verstoßen könnte.
- `design.md` Z.60-62 / `tasks.md` T01: existierender Test-Ordner
  `backend/tests/Feature/Api/` enthält bereits `SettingsBankDetailsApiTest.php`
  und `SettingsValidationTest.php` — die neue Datei
  `SettingsInvoiceRelevantApiTest.php` folgt demselben Namens-/Pfadmuster,
  kein Konflikt (neu, siehe unten).
- `tasks.md` T02: Hinweis "`InvoiceDetailModal.test.ts` (neu/erweitern, falls
  noch nicht vorhanden — Datei vor Arbeitsbeginn prüfen)" → bestätigt korrekt
  gehedged: Datei existiert bereits (`frontend/src/components/InvoiceDetailModal.test.ts`
  gefunden), "erweitern" ist also der zutreffende Fall.
- `backend/composer.lock`: `laravel/framework` Version `v11.51.0` →
  relevant für Cast-Syntax (`casts(): array` statt `$casts`), passt zur in
  `Setting.php:48-54` tatsächlich verwendeten Methoden-Syntax.

## Widerlegt

- `design.md` Z.155-157 (im Kontext "Beide Dateien importieren bereits
  `frontend/src/utils/errorHandler.ts` ... für andere Fehlerfälle im selben
  File"): **Nur `InvoiceFormModal.vue` importiert `handleApiError`/
  `showSuccess`** (Zeile 158, Verwendung Z.300/303/309). `InvoiceDetailModal.vue`
  importiert `errorHandler.ts` **nicht** — vollständige Import-Liste der Datei
  (`grep -n "^import" frontend/src/components/InvoiceDetailModal.vue`,
  Zeilen 209-212) enthält `vue`, `@headlessui/vue`, `@/api/client`,
  `@/stores/auth`, aber kein `@/utils/errorHandler`; `grep` auf
  `toast|Toast|error` in derselben Datei liefert nur den bisherigen
  `console.error`-Aufruf (Z.313). T02 muss für `InvoiceDetailModal.vue`
  also den Import **neu hinzufügen**, nicht nur "dasselbe Muster" wie in
  `InvoiceFormModal.vue` wiederverwenden — der Task-Beschreibungstext in
  `tasks.md` T02 ("Beide Dateien importieren bereits ... dasselbe Muster für
  `loadSettings()`-Fehler verwenden") übernimmt diese ungenaue Prämisse aus
  `design.md` 1:1. Praktische Auswirkung gering (reine Umsetzungsdetail-
  Korrektur für den dev-typescript-Agenten), aber die Behauptung "beide
  Dateien" ist für `InvoiceDetailModal.vue` falsch.
- `design.md` Z.94-98 (Begründung für Option A als unerwünscht): nennt als
  Beispiel-Felder, die bei Option A zusätzlich exponiert würden,
  `email_from_name, email_booking_message, email_invoice_message usw. ...
  aus backend/app/Http/Requests/UpdateSettingsRequest.php`. Geprüft per
  `grep -n "'email_" backend/app/Http/Requests/UpdateSettingsRequest.php`:
  nur `email_from_address`, `email_from_name`, `email_driver` sind dort
  vorhanden. `email_booking_message` und `email_invoice_message` existieren
  **nicht** in `UpdateSettingsRequest.php` — sie existieren ausschließlich im
  toten Code `backend/app/Http/Controllers/Api/SettingsController.php:64,66,170,172`.
  Zusätzlich zeigt `backend/database/seeders/SettingsSeeder.php:38-45`: die
  aktive `email`-Gruppe enthält tatsächlich **SMTP-Zugangsdaten**
  (`smtp_host`, `smtp_username`, `smtp_password`, `smtp_encryption`), die in
  `design.md`s Aufzählung gar nicht erwähnt werden und bei Option A ein
  deutlich gravierenderes Expositionsrisiko wären als "E-Mail-Vorlagen".
  Die Kernaussage (Option A würde zusätzliche, für Trainer nicht nötige
  Daten exponieren) bleibt richtig, aber die konkret zitierten Beispiel-Felder
  sind faktisch falsch zugeordnet. Da Option B (der gewählte Ansatz) nur
  `Setting::getByGroup('company')` liest und die `email`-Gruppe gar nicht
  berührt, hat diese Ungenauigkeit **keine Auswirkung auf die Korrektheit
  der Implementierung**, nur auf die Qualität der Begründung im `design.md`.

## Nicht auffindbar

- Keine. Alle konkreten, prüfbaren Behauptungen in `proposal.md`, `design.md`
  und `tasks.md` konnten anhand existierender Dateien verifiziert werden
  (bestätigt oder widerlegt).

## Neue Elemente (Plausibilität)

- `tasks.md` T01: neue Route `GET /api/v1/settings/invoice-relevant` in
  `backend/routes/api.php` (~Zeile 211-215) — Pfad ist konsistent mit dem
  bestehenden Muster `GET /api/v1/trainers/options` (Zeile 199-204, ebenfalls
  `can:trainer`); keine Kollision, da `/settings` keine `{id}`-Wildcard-Route
  hat (geprüft: nur `GET`/`PUT /settings` ohne Parameter in Zeile 213-214).
- `tasks.md` T01: neue Methode `SettingsController::invoiceRelevant()` in
  `backend/app/Http/Controllers/SettingsController.php` — Klasse existiert,
  Methode noch nicht vorhanden (geprüft: `index()`/`update()`/
  `determineTypeAndGroup()` sind die einzigen Methoden, Zeilen 23-108), kein
  Namenskonflikt.
- `tasks.md` T01: neue Testdatei
  `backend/tests/Feature/Api/SettingsInvoiceRelevantApiTest.php` — Verzeichnis
  existiert, Datei existiert noch nicht (geprüft per `find`), Namensmuster
  konsistent mit vorhandenen `SettingsBankDetailsApiTest.php`,
  `SettingsValidationTest.php` im selben Ordner.
- `tasks.md` T02: neue/erweiterte Testdateien
  `InvoiceFormModal.test.ts` (existiert noch nicht, geprüft per `find`) und
  `InvoiceDetailModal.test.ts` (existiert bereits) — beide Fälle korrekt in
  `tasks.md` gehedged ("neu, falls noch nicht vorhanden" bzw.
  "neu/erweitern").
- `specs/invoice-relevant-settings-access/spec.md`: neue Capability
  `invoice-relevant-settings-access` — geprüft per `ls openspec/specs/`:
  existiert noch nicht unter den aktuell archivierten Capabilities, kein
  Namenskonflikt. Analoges, bereits existierendes Muster
  `openspec/specs/trainer-authorization/spec.md` (Requirement "Reduced-data
  trainer-options endpoint...", Zeile 85) bestätigt, dass dieses
  Spec-Pattern im Projekt bereits etabliert ist.

## Empfehlung

Spec ist verlässlich genug, um fortzufahren. Die beiden "Widerlegt"-Punkte
sind Detail-Ungenauigkeiten in der Begründung (design.md), die die
Kernentscheidung (Option B, sechs Keys, Gate `can:trainer`) nicht
entkräften und keine Korrektur der gewählten Lösung erfordern. Eine Sache
sollte der Architekt vor oder während T02 klarstellen: `tasks.md` sollte für
`InvoiceDetailModal.vue` explizit vermerken, dass der `errorHandler.ts`-Import
dort neu hinzugefügt werden muss (nicht "bereits vorhanden wie in
`InvoiceFormModal.vue`") — rein redaktionell, kein Blocker für User-Gate 1.
