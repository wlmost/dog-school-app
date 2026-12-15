## Context

Verifizierte Codestellen (per Read/Grep gelesen, Stand 2026-12-14):

- `backend/app/Models/AnamnesisTemplate.php:39-44` — `$fillable =
  ['trainer_id', 'name', 'description', 'is_default']`; Relations
  `trainer()` (`BelongsTo`), `questions()` (`HasMany`), `responses()`
  (`HasMany`). Keine Sharing-Relation vorhanden.
- `backend/database/migrations/2025_12_22_184934_create_anamnesis_templates_table.php:16`
  — `trainer_id` ist bereits `nullable()->constrained('users')`. Die
  Admin-Vorlage (`trainer_id = null`) ist also schema-seitig **bereits**
  unterstützt, keine Migration für diesen Teil nötig.
- `backend/app/Policies/AnamnesisTemplatePolicy.php:15-18` — `viewAny()`:
  `return $user->role !== 'admin';` (Admin ausgeschlossen).
- `backend/app/Policies/AnamnesisTemplatePolicy.php:23-26` — `view()`:
  identisch `return $user->role !== 'admin';` — **keine**
  Eigentümerschafts- oder Default-Prüfung. Jeder Trainer/Customer darf
  jede fremde Vorlage per ID abrufen.
- `backend/app/Policies/AnamnesisTemplatePolicy.php:31-34` — `create()`:
  `return $user->role === 'trainer';` (Admin ausgeschlossen).
- `backend/app/Policies/AnamnesisTemplatePolicy.php:39-52` —
  `update()`/`delete()`: `return $user->role === 'trainer' &&
  $anamnesisTemplate->trainer_id === $user->id;` — ein Admin kann damit
  **niemals** eine von ihm selbst angelegte Standard-Vorlage
  bearbeiten/löschen, da `role === 'trainer'` bei Admin immer `false`
  ist.
- `backend/app/Providers/AppServiceProvider.php:53-64` — `Gate::define()`
  für `admin`/`trainer`/`customer` (benannte Gates, genutzt in
  `routes/api.php` via `can:admin`/`can:trainer`). **Kein**
  `Gate::before()` — also kein globaler Admin-Bypass für
  Model-Policies. Die oben genannten Policy-Bugs wirken somit
  tatsächlich, nicht nur theoretisch.
- `backend/routes/api.php:78` — `Route::prefix('v1')->middleware('auth:sanctum')->group(...)`
  umschließt alle Anamnese-Routen; keine zusätzliche
  Rollen-Middleware auf `anamnesis-templates` (Zeilen 152-153) — die
  gesamte Autorisierung läuft über die Policy im Controller.
- `backend/app/Http/Controllers/AnamnesisTemplateController.php:26-67`
  (`index()`) — rollenbasierte Query-Filterung: Trainer sieht
  `is_default=true` oder eigene (`trainer_id = user.id`); Customer sieht
  nur `is_default=true`; Admin sieht alles (kein Filter). Diese
  Row-Level-Filterung existiert unabhängig von der (kaputten)
  `viewAny()`-Policy.
- `backend/app/Http/Controllers/AnamnesisTemplateController.php:72-98`
  (`store()`) — nutzt `StoreAnamnesisTemplateRequest::validatedSnakeCase()`,
  die `trainer_id` **immer** auf `$this->user()->id` setzt (Zeile 51) und
  `is_default` **ungefiltert** aus dem Client-Payload übernimmt (Zeile
  54: `$validated['isDefault'] ?? false`). Für einen Admin-Aufruf würde
  das `trainer_id` fälschlich auf die Admin-User-ID statt `null` setzen.
- `backend/app/Http/Requests/UpdateAnamnesisTemplateRequest.php:60-62` —
  `isDefault` kann per `PUT` jederzeit vom Aufrufer (der laut `update()`-
  Policy bereits Eigentümer sein muss) geändert werden — ein Trainer
  könnte seine eigene Vorlage nachträglich zu `is_default = true`
  machen und damit global sichtbar schalten.
- `backend/app/Http/Requests/StoreAnamnesisTemplateRequest.php:27-39` —
  Validierungsregeln (`name`, `description`, `isDefault`,
  `questions.*...`), kein Limit auf die Anzahl der Fragen.
- `backend/app/Http/Requests/StoreTrainingAttachmentRequest.php:33` —
  Präzedenzfall für Datei-Größenlimits im Projekt: `'max:51200'` (50 MB,
  KB-Einheit bei `'file'`-Regel).
- `backend/app/Http/Controllers/Api/TrainerController.php:50-59` —
  `options()`: bereits vorhandener, reduzierter Trainer-Endpunkt
  (`GET /api/v1/trainers/options`, Gate `can:trainer` =
  `isTrainer() || isAdmin()`, siehe `AppServiceProvider.php:58-60`),
  liefert `TrainerOptionResource` (`id`, `firstName`, `lastName`,
  `fullName`). Wird für die Freigabe-UI wiederverwendet, kein neuer
  Backend-Endpunkt für die Trainer-Auswahl nötig.
- `backend/app/Exceptions/InvoiceOverpaymentException.php` — Präzedenzfall
  für projekt-eigene Exception-Klassen (`extends \RuntimeException`,
  fachlicher Konstruktor, von einem Controller/Service per `catch`
  abgefangen statt global registriert — `backend/bootstrap/app.php:35-37`
  hat einen leeren `withExceptions()`-Block, kein globales Mapping).
- `backend/app/Support/DunningFeeSchedule.php` — Präzedenzfall für
  zustandslose Hilfklassen unter `App\Support` mit rein statischen
  Methoden (statt Trait), projektüblich direkt als `Klasse::methode()`
  aufgerufen.
- `backend/composer.lock` (`laravel/framework` `v11.51.0`) —
  `bootstrap/app.php`-Stil (Laravel 11), keine `config/app.php`-Provider-
  Liste.
- `frontend/src/views/anamnesis/AnamnesisView.vue:91-174` — Vorlagen-
  Verwaltungsbereich mit "Neue Vorlage"-Button (Zeile 95) und
  Template-Karten (Zeilen 145-172); Tabs "Eigene Vorlagen"/"Standard-
  Vorlagen" filtern rein clientseitig nach `isDefault`.
- `frontend/src/components/anamnesis/AnamnesisTemplateFormModal.vue:393`
  — sendet beim Erstellen hart codiert `isDefault: false`.
- `frontend/src/api/anamnesis.ts:66-154` — `anamnesisTemplatesApi` ohne
  Upload-/Freigabe-Funktionen.
- `frontend/src/stores/auth.ts:6-11,44-46` — `User`-Interface mit
  `role: 'admin' | 'trainer' | 'customer'`, `isAdmin`/`isTrainer`-Computed
  (Achtung: `isTrainer` liefert dort `true` auch für `admin` — reines
  Frontend-UI-Flag, nicht zu verwechseln mit Backend-`User::isTrainer()`,
  die strikt `role === 'trainer'` prüft).
- `frontend/src/components/CustomerFormModal.vue:350`,
  `CourseFormModal.vue:290` — Präzedenzfall: `GET /api/v1/trainers/options`
  wird direkt per `apiClient.get(...)` in der jeweiligen Komponente
  aufgerufen, kein zentraler `trainers.ts`-API-Client existiert bisher.

## Teil A — JSON-Upload für Anamnesevorlagen

### Goals
- Admin und Trainer können eine Anamnesevorlage als JSON-Datei hochladen,
  ohne dass die Datei dauerhaft im Dateisystem landet (Shared-Hosting-
  Restriktion, `CLAUDE.md` Abschnitt 3/4.3).
- Der Upload nutzt exakt das bestehende `store()`-Schema (keine neue
  Datenstruktur, keine Schema-Versionierung).
- Admin-Uploads: `trainer_id = null`, `is_default = true` (automatisch).
  Trainer-Uploads: `trainer_id = <eigene ID>`, `is_default = false`
  (automatisch, Vorlage ist zunächst privat).

### Non-Goals
- Kein Upload im Ausfüll-Formular (`AnamnesisFormModal.vue`) — nur in der
  Vorlagen-Verwaltung, siehe Triage-Klärung.
- Keine Aufbewahrung der Original-Upload-Datei (weder als Storage-Datei
  noch als DB-Spalte) — nur der geparste Inhalt wird persistiert.
- Kein neues JSON-Schema/Mapping-Format — 1:1 das bestehende
  `name`/`description`/`questions[]`-Format von
  `StoreAnamnesisTemplateRequest`.

### Entscheidung 1 — Route und Request-Fluss

Neuer Endpunkt `POST /api/v1/anamnesis-templates/import`
(Multipart-Form-Data, Feld `file`). Kollidiert nicht mit
`Route::apiResource('anamnesis-templates', ...)`, da `POST` dort exakt
auf den Pfad `/anamnesis-templates` matcht (kein `{anamnesisTemplate}`-
Parameter bei `POST`) — anders als der bereits bekannte
`/trainers/options`-vs-`{trainer}`-Fall (der nur bei `GET` mit
Wildcard-Parameter auftritt). Die Reihenfolge der Routendeklaration ist
hier also unkritisch; der Import-Eintrag wird trotzdem direkt neben dem
bestehenden `apiResource`-Eintrag platziert (Lesbarkeit).

```php
// backend/app/Http/Requests/ImportAnamnesisTemplateRequest.php
class ImportAnamnesisTemplateRequest extends FormRequest
{
    public function authorize(): bool { return true; } // Policy-Check im Controller, wie bei StoreAnamnesisTemplateRequest

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:1024'], // 1 MB — siehe Entscheidung 2
        ];
    }
}
```

Bewusst **kein** `mimes:json`: Browser/Clients senden für `.json`-Dateien
uneinheitliche MIME-Types (`application/json`, `text/plain`,
`application/octet-stream`), eine `mimes`-Regel würde valide Uploads
fälschlich ablehnen. Stattdessen entscheidet der tatsächliche
JSON-Parse-Versuch (`json_decode` + Schema-Validierung) über Gültigkeit —
das ist ohnehin die einzige verlässliche Prüfung.

### Entscheidung 2 — Größen-/Mengenlimits (Default, da vom User nicht vorgegeben)

- Datei-Größe: **max. 1024 KB (1 MB)**. Begründung: Anamnesevorlagen sind
  reiner Text (Name, Beschreibung, Fragen/Optionen) — 1 MB ist für
  mehrere hundert Fragen großzügig bemessen und liegt deutlich unter dem
  bestehenden Precedent für binäre Uploads
  (`StoreTrainingAttachmentRequest.php:33`, 50 MB) sowie dem Favicon-
  Upload (`UpdateSettingsRequest.php:51`, 512 KB).
- Fragenanzahl: **max. 100 Fragen pro Vorlage** (`'questions' => ['array',
  'max:100']`). Dieses Limit wird **in beiden Richtungen** ergänzt —
  sowohl im Import-Pfad als auch im bestehenden
  `POST`/`PUT /api/v1/anamnesis-templates` (siehe Entscheidung 4,
  gemeinsame Regelquelle), da aktuell keine Obergrenze existiert
  (unabhängig vom Transportweg ein potenzielles DoS-/Datenmüll-Risiko).
  100 ist großzügig für jeden plausiblen Anamnesebogen und orientiert
  sich an keinem bestehenden Wert, da keiner existierte — reine
  Sanity-Grenze, kein fachliches Limit.

Falls der User im Rahmen des Skeptiker-/User-Gate-1-Reviews andere Werte
wünscht, sind beide Konstanten zentral in
`App\Support\AnamnesisTemplatePayload` (Fragenlimit) bzw.
`ImportAnamnesisTemplateRequest::rules()` (Dateigröße) angepasst.

### Entscheidung 3 — Keine persistente Datei-Ablage

Der Controller liest den Dateiinhalt ausschließlich in den Speicher
(`UploadedFile::get()`), niemals `Storage::put()`/`move()`. Nach dem
Request-Zyklus existiert keine Spur der Originaldatei — konsistent mit
der Shared-Hosting-Restriktion (`CLAUDE.md` Abschnitt 3: "Dateisystem:
Eingeschränkt" auf Demo/Produktion) und der User-Vorgabe, keine
Rohdaten-Spalte anzulegen.

### Entscheidung 4 — Gemeinsame Validierungs-/Mapping-Quelle (DRY)

Die Validierungsregeln und das camelCase→snake_case-Mapping sind aktuell
**nur** in `StoreAnamnesisTemplateRequest` dupliziert vorstellbar. Um das
zu vermeiden, wird die Logik in eine neue, zustandslose Klasse
ausgelagert — Präzedenzfall `App\Support\DunningFeeSchedule`:

```php
// backend/app/Support/AnamnesisTemplatePayload.php
class AnamnesisTemplatePayload
{
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'questions' => ['array', 'max:100'],
            'questions.*.questionText' => ['required', 'string'],
            'questions.*.questionType' => ['required', 'string', 'in:text,textarea,select,multiselect,checkbox,radio,file'],
            'questions.*.options' => ['nullable', 'array'],
            'questions.*.options.*' => ['string'],
            'questions.*.isRequired' => ['boolean'],
            'questions.*.order' => ['integer', 'min:0'],
        ];
        // Kein 'isDefault' mehr — siehe Entscheidung "Serverseitige Herkunft von is_default" unten.
    }

    public static function mapToAttributes(array $validated): array
    {
        return [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'questions' => isset($validated['questions']) ? array_map(
                static fn (array $q): array => [
                    'question_text' => $q['questionText'],
                    'question_type' => $q['questionType'],
                    'options' => $q['options'] ?? null,
                    'is_required' => $q['isRequired'] ?? false,
                    'order' => $q['order'] ?? 0,
                ],
                $validated['questions']
            ) : [],
        ];
    }
}
```

`StoreAnamnesisTemplateRequest::rules()` delegiert an
`AnamnesisTemplatePayload::rules()`; `validatedSnakeCase()` delegiert an
`AnamnesisTemplatePayload::mapToAttributes($this->validated())` (oder
wird ersatzlos durch einen direkten Controller-Aufruf von
`mapToAttributes($request->validated())` ersetzt — Detailentscheidung
bleibt `dev-php` überlassen, Akzeptanzkriterium ist ausschließlich: keine
doppelte Regel-/Mapping-Definition mehr im Code).

### Entscheidung 5 — Parser als Service, eigene Exception-Klasse

```php
// backend/app/Services/AnamnesisTemplateImportParser.php
class AnamnesisTemplateImportParser
{
    public function parse(UploadedFile $file): array
    {
        try {
            $decoded = json_decode($file->get(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new AnamnesisTemplateImportException('Die Datei enthält kein gültiges JSON.');
        }

        if (! is_array($decoded)) {
            throw new AnamnesisTemplateImportException('Die JSON-Datei muss ein Objekt mit Vorlagendaten enthalten.');
        }

        $validator = Validator::make($decoded, AnamnesisTemplatePayload::rules());
        if ($validator->fails()) {
            throw new AnamnesisTemplateImportException(
                'Ungültige Vorlagendaten: '.$validator->errors()->first()
            );
        }

        return AnamnesisTemplatePayload::mapToAttributes($validator->validated());
    }
}
```

`json_validate()` (PHP 8.3+) ist **verboten** laut `CLAUDE.md` Abschnitt
4.1 — stattdessen `json_decode()` mit `JSON_THROW_ON_ERROR` in
try/catch, wie oben umgesetzt. `AnamnesisTemplateImportException extends
\RuntimeException` (Präzedenzfall `InvoiceOverpaymentException`) statt
generischem `\Exception` (`CLAUDE.md` Abschnitt 6).

Der Controller fängt `AnamnesisTemplateImportException` und antwortet mit
HTTP 422 und der Exception-Message — kein globales Exception-Mapping in
`bootstrap/app.php` nötig (Precedent: `PaymentController.php:149`, lokales
`catch`).

### Entscheidung 6 — Serverseitige Herkunft von `trainer_id`/`is_default` (gilt für Store UND Import)

Sowohl `store()` als auch `import()` rufen eine gemeinsame private
Controller-Methode auf, die `trainer_id`/`is_default` **ausschließlich**
aus der Rolle des authentifizierten Nutzers ableitet — niemals aus dem
Request-Body:

```php
private function createTemplateWithQuestions(array $data, User $user): AnamnesisTemplate
{
    $data['trainer_id'] = $user->isAdmin() ? null : $user->id;
    $data['is_default'] = $user->isAdmin();

    $questions = $data['questions'] ?? [];
    unset($data['questions']);

    return DB::transaction(function () use ($data, $questions) {
        $template = AnamnesisTemplate::create($data);
        foreach ($questions as $questionData) {
            $template->questions()->create($questionData);
        }
        return $template;
    });
}
```

Das `isDefault`-Feld wird komplett aus `StoreAnamnesisTemplateRequest`
und `UpdateAnamnesisTemplateRequest` entfernt (nicht mehr validiert, also
auch nicht mehr `validated()`-Teil) — `is_default` ist nach Erstellung
**unveränderlich** und ausschließlich zur Erstellungszeit rollenbasiert
gesetzt. Das schließt zwei vorbestehende Lücken (siehe "Context" oben):
ein Trainer kann sich nicht mehr selbst zu `is_default = true`
heraufstufen, weder beim Erstellen noch nachträglich per `update()`.

> **Für Skeptiker/Reviewer besonders zu prüfen:** Dies ist eine
> sicherheitsrelevante Änderung am Autorisierungs-/Datenintegritäts-
> verhalten eines bestehenden Endpunkts (`store()`/`update()`), nicht nur
> am neuen Import-Endpunkt. Der Reviewer MUSS verifizieren, dass kein
> Codepfad mehr `$request->input('isDefault')` o. Ä. direkt liest.

## Teil B — Freigabe-Modell (DB-kritisch)

### Goals
- Ein Trainer kann eine eigene, nicht-default Vorlage gezielt für
  ausgewählte andere Trainer freigeben (kein globaler "für alle"-
  Schalter).
- Gilt einheitlich für alle Trainer-Vorlagen, unabhängig davon, ob sie
  manuell erstellt oder per JSON importiert wurden.
- Freigabe gewährt **Lesezugriff**, nicht Bearbeitungs-/Löschrecht — das
  bleibt exklusiv beim Ersteller (bzw. bei Admin für seine eigenen
  Default-Vorlagen).

### Non-Goals
- Kein globaler "für alle Trainer sichtbar"-Schalter (explizit durch User
  ausgeschlossen).
- Keine Freigabe von Standard-Vorlagen (`is_default = true`) — die sind
  bereits global sichtbar, eine Freigabe wäre wirkungslos; der
  Sync-Endpunkt lehnt das mit HTTP 422 ab.
- Keine Benachrichtigung der Empfänger-Trainer über eine neue Freigabe
  (kein E-Mail-/Notification-Flow) — out of scope für diesen Change.

### Entscheidung 1 — Migration (DB-kritisch, MySQL/Postgres-Kompatibilität bestätigt)

```php
Schema::create('anamnesis_template_shares', function (Blueprint $table) {
    $table->id();
    $table->foreignId('anamnesis_template_id')->constrained()->onDelete('cascade');
    $table->foreignId('trainer_id')->constrained('users')->onDelete('cascade');
    $table->timestamps();

    // Expliziter, kurzer Index-Name: Laravels Auto-Name für dieses
    // Spaltenpaar überschreitet MySQLs 64-Zeichen-Identifier-Limit
    // (auf Postgres, das dieses Limit nicht kennt, wäre der Auto-Name
    // unauffällig durchgelaufen — bei der T01-Implementierung real
    // gegen MySQL 8.0 verifiziert, siehe task-T01.notes.md).
    $table->unique(
        ['anamnesis_template_id', 'trainer_id'],
        'anamnesis_template_shares_template_trainer_unique'
    );
});
```

**Kompatibilitäts-Check gegen `CLAUDE.md` Abschnitt 4.2:** ausschließlich
`$table->id()`/`foreignId()->constrained()` (plattformneutral gemappt:
BIGINT UNSIGNED AUTO_INCREMENT / BIGSERIAL) und ein zusammengesetzter
`unique()`-Index — keine Postgres-spezifischen Typen (`jsonb`, `uuid`,
`serial`), keine DB-spezifischen Index-Typen (`GIN`/`GIST`), kein
`DB::statement()`. Mit explizitem Index-Namen (statt Laravels Auto-Name)
ist die Migration MySQL- **und** Postgres-kompatibel; bei der T01-
Implementierung real gegen beide Treiber verifiziert (`php artisan
migrate:fresh` + Unique-Constraint-Test), siehe `tasks.md`/T01 und
`task-T01.notes.md`. **Hinweis:** `docker-compose.mysql.yml` existiert
aktuell nicht im Repo trotz Referenz in `CLAUDE.md` Abschnitt 7.1 — der
MySQL-Lauf erfolgte über einen Ad-hoc-Container; ein eigener Change zum
Nachrüsten dieses Compose-Files wird empfohlen (nicht Teil dieses
Changes).

### Entscheidung 2 — Relation statt eigenes Pivot-Modell

```php
// AnamnesisTemplate
public function sharedWithTrainers(): BelongsToMany
{
    return $this->belongsToMany(User::class, 'anamnesis_template_shares', 'anamnesis_template_id', 'trainer_id')
        ->withTimestamps();
}
```

Kein eigenständiges `AnamnesisTemplateShare`-Model nötig (YAGNI) — die
Pivot-Tabelle hat außer den beiden Fremdschlüsseln und Timestamps keine
eigenen Attribute, `belongsToMany()` genügt vollständig für `sync()`,
`attach()`, `where()`-Filterung über `whereHas()`.

### Entscheidung 3 — Ein Sync-Endpunkt statt Attach/Detach-Paar

`PUT /api/v1/anamnesis-templates/{anamnesisTemplate}/shares` mit Body
`{ trainerIds: number[] }`, implementiert über
`$anamnesisTemplate->sharedWithTrainers()->sync($trainerIds)`. Ersetzt
den kompletten Freigabe-Satz pro Aufruf — passt zur geplanten UI
(Mehrfachauswahl-Liste, "Speichern" übernimmt den gesamten aktuellen
Auswahlzustand) und vermeidet zwei zusätzliche Endpunkte
(`POST attach` / `DELETE detach`) für denselben fachlichen Vorgang
(KISS). Keine Rückmeldung bei No-Op (eigene ID in der Liste wäre
wirkungslos, da der Ersteller ohnehin immer Zugriff hat) — bewusst nicht
serverseitig gefiltert, um die Logik einfach zu halten.

```php
// SyncAnamnesisTemplateSharesRequest
public function rules(): array
{
    return [
        'trainerIds' => ['present', 'array'],
        'trainerIds.*' => ['integer', Rule::exists('users', 'id')->where('role', 'trainer')],
    ];
}
```

Controller:

```php
public function syncShares(SyncAnamnesisTemplateSharesRequest $request, AnamnesisTemplate $anamnesisTemplate): JsonResponse
{
    $this->authorize('update', $anamnesisTemplate);
    abort_if($anamnesisTemplate->is_default, 422, 'Standard-Vorlagen können nicht gezielt freigegeben werden.');

    $anamnesisTemplate->sharedWithTrainers()->sync($request->validated()['trainerIds']);
    $anamnesisTemplate->load('sharedWithTrainers');

    return (new AnamnesisTemplateResource($anamnesisTemplate))->response();
}
```

Autorisierung reicht die bestehende `update`-Ability durch (kein neues
Policy-Ability nötig, YAGNI) — "darf freigeben" und "darf bearbeiten"
haben in diesem Projekt identische Eigentümerschaftsregeln.

### Entscheidung 4 — Sichtbarkeitserweiterung in `index()`/`view()`

`index()`-Filter für Trainer erweitert sich um einen dritten
`orWhere`-Zweig:

```php
if ($user->isTrainer()) {
    $query->where(function ($q) use ($user) {
        $q->where('is_default', true)
            ->orWhere('trainer_id', $user->id)
            ->orWhereHas('sharedWithTrainers', fn ($sq) => $sq->where('users.id', $user->id));
    });
}
```

`AnamnesisTemplatePolicy::view()` bekommt dieselbe dritte Bedingung (siehe
"Pre-existing Policy-Bugs" unten) — ohne diese Erweiterung an **beiden**
Stellen (Listen-Query UND Einzel-Policy) wäre ein per ID direkt
aufgerufener, freigegebener Datensatz zwar in der Liste sichtbar, aber
`GET /anamnesis-templates/{id}` würde ihn ablehnen (oder umgekehrt).

### Entscheidung 5 — `sharedWithTrainerIds` nur für den Eigentümer sichtbar, kein zusätzlicher GET-Endpunkt

`AnamnesisTemplateResource` bekommt ein zusätzliches, bedingtes Feld:

```php
'sharedWithTrainerIds' => $this->when(
    $this->relationLoaded('sharedWithTrainers')
        && ($request->user()->isAdmin() || $request->user()->id === $this->trainer_id),
    fn () => $this->sharedWithTrainers->pluck('id')->values()
),
```

Geladen wird die Relation nur in `show()` (`->load([..., 'sharedWithTrainers'])`)
und in der `syncShares()`-Antwort — **nicht** in `index()`, um N+1-Queries
in der Listen-Ansicht zu vermeiden (dort wird die Information aktuell
nicht benötigt, YAGNI). Die Freigabe-Verwaltungs-UI im Frontend ruft vor
dem Öffnen des Freigabe-Dialogs `GET /api/v1/anamnesis-templates/{id}`
auf (existierendes Pattern, siehe `AnamnesisView.vue:344-356`,
`openTemplateModal()`), wodurch kein zusätzlicher Backend-Endpunkt für
"aktuelle Freigaben abrufen" nötig ist (YAGNI).

## Pre-existing Policy-Bugs — vollständige Korrektur

Die folgenden Korrekturen sind **Voraussetzung**, nicht nur Begleiteffekt,
für Teil A und Teil B (siehe "Why" in `proposal.md`):

```php
class AnamnesisTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return true; // jede Rolle darf den Endpunkt aufrufen; Zeilenfilterung passiert im Controller (index())
    }

    public function view(User $user, AnamnesisTemplate $anamnesisTemplate): bool
    {
        if ($user->isAdmin() || $anamnesisTemplate->is_default) {
            return true;
        }

        if ($user->isTrainer() && $anamnesisTemplate->trainer_id === $user->id) {
            return true;
        }

        return $user->isTrainer()
            && $anamnesisTemplate->sharedWithTrainers()->where('trainer_id', $user->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->isAdminOrTrainer();
    }

    public function update(User $user, AnamnesisTemplate $anamnesisTemplate): bool
    {
        if ($user->isAdmin()) {
            return $anamnesisTemplate->trainer_id === null; // nur eigene (Default-)Vorlagen des Admins
        }

        return $user->isTrainer() && $anamnesisTemplate->trainer_id === $user->id;
    }

    public function delete(User $user, AnamnesisTemplate $anamnesisTemplate): bool
    {
        return $this->update($user, $anamnesisTemplate); // identische Eigentümerschaftsregel
    }
}
```

Auswirkung pro Rolle (vorher → nachher):

| Fall | Vorher | Nachher |
|---|---|---|
| Admin: Liste/Einzelansicht | 403 (Bug) | 200 |
| Admin: eigene Default-Vorlage bearbeiten/löschen | 403 (Bug, `role==='trainer'` schlägt fehl) | 200 |
| Trainer A: fremde private Vorlage von Trainer B per ID abrufen | 200 (Sicherheitslücke) | 403, außer freigegeben |
| Trainer A: an ihn freigegebene Vorlage von Trainer B abrufen | 200 (zufällig, da Bug alles erlaubte) | 200 (jetzt korrekt über Freigabe, nicht über den Bug) |
| Customer: fremde private Trainer-Vorlage per ID abrufen | 200 (Sicherheitslücke) | 403 |
| Trainer: eigene Vorlage per `isDefault` selbst global schalten | möglich (Bug) | nicht mehr möglich (Feld entfernt) |

> **Für Skeptiker besonders zu prüfen:** Die Korrektur von `view()` ist
> die sicherheitskritischste Einzeländerung dieses Changes — sie entzieht
> allen Trainern und Customers rückwirkend Zugriff auf fremde private
> Vorlagen, auf die heute (Bug) zugegriffen werden kann. Das ist
> **beabsichtigt und Teil des Proposals**, aber der Reviewer sollte
> bestätigen, dass kein bestehender Frontend-Code-Pfad sich auf das
> bisherige (fehlerhafte) Verhalten verlässt (laut Repo-Verifikation:
> `AnamnesisFormModal.vue`/`AnamnesisView.vue` laden Vorlagen nur über
> `index()`, nicht per Direkt-ID eines fremden Trainers — kein bekannter
> Frontend-Flow nutzt den Bug aktiv aus).

## Risks / Trade-offs

- **Sicherheitsrelevante Policy-Änderung** (Hauptrisiko): mitigiert durch
  explizite Vorher/Nachher-Tabelle oben, dedizierte Testfälle pro Rolle
  und Sichtbarkeitskombination (siehe `tasks.md`), und expliziten
  Reviewer-Fokus.
- **Kleiner Breaking Change am API-Contract:** `isDefault` wird aus
  Request-Bodies entfernt. Mitigiert dadurch, dass Laravel nicht
  deklarierte Felder stillschweigend ignoriert (kein 422 für Alt-Clients)
  und das einzige bekannte Frontend bereits `isDefault: false` sendet.
- **DB-Migration (Teil B):** Risiko einer MySQL-/Postgres-Inkompatibilität
  gering, da ausschließlich Standard-Laravel-FK-Konstrukte verwendet
  werden (siehe Entscheidung 1) — trotzdem verpflichtender
  Doppel-Test gegen beide Treiber vor Abschluss (`tasks.md`, T01).
- **Sync-Endpunkt erlaubt Selbstfreigabe (No-Op):** Ein Trainer könnte
  seine eigene ID in `trainerIds` senden — wirkungslos, da er ohnehin
  Eigentümer ist. Bewusst nicht serverseitig gefiltert (KISS), kein
  Sicherheitsrisiko.
- **Admin-Sicht auf "Eigene Vorlagen"-Tab (Frontend, `AnamnesisView.vue`):**
  Nach der Policy-Korrektur sieht ein Admin über `index()` **alle**
  Vorlagen, inklusive fremder Trainer-Vorlagen. Die bestehenden,
  rein clientseitigen Tab-Label "Eigene Vorlagen"/"Standard-Vorlagen"
  (`AnamnesisView.vue:104-129`) sind nicht rollen-bewusst und würden für
  einen Admin im "Eigene Vorlagen"-Tab fremde Trainer-Vorlagen anzeigen.
  **Explizit out of scope** für diesen Change (keine User-Vorgabe dazu);
  empfohlen als eigener Folge-Triage-Eintrag, falls das UX-Problem
  relevant wird.

## Migration Plan

1. Migration `anamnesis_template_shares` ausrollen (additiv, keine
   Datenmigration bestehender Zeilen nötig — neue Tabelle startet leer).
2. Policy-/Request-/Controller-Änderungen deployen (Backend ist
   abwärtskompatibel für alle Clients außer dem entfernten
   `isDefault`-Feld, siehe Risks).
3. Frontend-Deploy (neue Buttons/Modals) kann zeitlich nach dem Backend
   erfolgen, ohne dass der bestehende Trainer-Flow bricht (Policy-Fix
   betrifft nur zuvor fehlerhaft erlaubte Zugriffe, nicht den
   Standard-Flow).
4. Kein Rollback-Sonderfall nötig — Migration ist rein additiv
   (`down()`: `dropIfExists`), Policy-Änderungen sind über `git revert`
   rückziehbar ohne Datenverlust.

## Open Questions

- Soll ein Freigabe-Empfänger-Trainer benachrichtigt werden (E-Mail/UI-
  Hinweis), wenn ihm eine Vorlage freigegeben wird? Aktuell: Non-Goal,
  nicht gefordert. Falls gewünscht: eigener Folge-Change.
- Sollen Dateigröße (1 MB) und Fragenlimit (100) im Skeptiker-/User-Gate-
  1-Review bestätigt werden, oder gibt es konkretere Vorgaben? Aktuell
  Architekten-Default gemäß Triage-Auftrag.
