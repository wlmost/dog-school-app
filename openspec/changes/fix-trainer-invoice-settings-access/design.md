## Context

Trainer dürfen laut `backend/app/Http/Requests/StoreInvoiceRequest.php:18`
(`$this->user()->can('admin') || $this->user()->can('trainer')`) und
`frontend/src/views/invoices/InvoicesView.vue:16` (`v-if="!authStore.isCustomer"`)
Rechnungen erstellen, bearbeiten und einsehen. Beim Öffnen des
Rechnungs-Formulars (`InvoiceFormModal.vue:216-239`) und der
Rechnungs-Detailansicht (`InvoiceDetailModal.vue:295-316`) wird zusätzlich
`GET /api/v1/settings` aufgerufen, um `company_small_business` für die
Mehrwertsteuer-Vorschau zu lesen.

`GET /api/v1/settings` ist jedoch exklusiv admin-gated:
`backend/routes/api.php:212-214` umschließt die Route mit
`Route::middleware('can:admin')`. Die tatsächlich geroutete Klasse ist
`App\Http\Controllers\SettingsController` (Import `backend/routes/api.php:27`),
deren `index()`-Methode zusätzlich `$this->authorize('admin')`
(`backend/app/Http/Controllers/SettingsController.php:23-25`) aufruft — das
ist ein Gate-Ability-Check gegen
`Gate::define('admin', fn ($user) => $user->isAdmin())`
(`backend/app/Providers/AppServiceProvider.php:54-56`), **keine**
Model-Policy. Für einen Trainer liefert das einen HTTP-403, den der
`catch`-Block in beiden Vue-Komponenten verschluckt (nur `console.error`,
`isSmallBusiness.value = false` als Fallback) — exakt das vom User
gemeldete und am 2026-12-16 bestätigte Symptom.

**Korrektur gegenüber der Triage-Datei
(`openspec/triage/20261216-1200-trainer-invoice-smallbusiness-settings.md`):**
Die Triage verortete die Autorisierung in `backend/app/Policies/SettingPolicy.php:15-19`
und `backend/app/Http/Controllers/Api/SettingsController.php:25`. Beide
Dateien existieren tatsächlich und enthalten exakt die dort beschriebene
Logik (`viewAny()` prüft `$user->isAdmin()`, Controller ruft
`$this->authorize('viewAny', Setting::class)` auf) — **aber** diese
`Api\SettingsController`-Klasse ist in keiner Route verdrahtet (geprüft per
`grep -rn "SettingsController" backend/routes/*.php` — einziger Treffer ist
`use App\Http\Controllers\SettingsController` ohne `Api`-Namespace,
`backend/routes/api.php:27,213-214`). `SettingPolicy` hat laut
`grep -rn "SettingPolicy" backend/app/` keinen Aufrufer außerhalb der
eigenen Klassendefinition. Beide sind toter Code mit zufällig identischer
Admin-only-Semantik zur echten, live geroutete Klasse. Die
Lösung in diesem Change setzt daher an der tatsächlich aktiven Route/Klasse
an (`backend/routes/api.php:212-214`,
`App\Http\Controllers\SettingsController`), nicht an `SettingPolicy`.

Response-Shape-Gegenprobe: `App\Http\Controllers\SettingsController::index()`
liefert über `SettingsResource::collection(...)->collection->groupBy('group')`
(Zeile 30) pro Gruppe ein Array von `{key, value, type, description, group}`
(`backend/app/Http/Resources/SettingsResource.php:43-49`) — das passt zum
TypeScript-Vertrag `Setting[]` (`frontend/src/api/settings.ts:3-9`) und zum
Parsing in `InvoiceFormModal.vue:219-224`. Reproduziert mit echten
Illuminate-Collection-Klassen (nicht nur gelesen): wegen der doppelten
`groupBy('group')`-Verschachtelung (einmal in
`Setting::all()->groupBy('group')`, Zeile 27, dann erneut nach `flatten()`)
beginnen die Integer-Keys innerhalb jeder Gruppe nach dem erneuten `groupBy`
zufällig immer bei 0, wodurch `json_encode` korrekt ein JSON-Array statt
eines Objekts erzeugt. Es besteht also **kein** zusätzlicher
Shape-Bug in der aktiven Klasse (anders als in der toten
`Api\SettingsController::index()`, die mit `mapWithKeys()` tatsächlich ein
flaches `{key: value}`-Objekt statt eines Arrays erzeugen würde — aber
dieser Pfad läuft nie).

## Goals / Non-Goals

**Goals:**
- Trainer sehen im Rechnungs-Formular und in der Rechnungs-Detailansicht
  dieselbe Kleinunternehmerregelung-Anzeige wie Admins, ohne vollen
  Settings-Zugriff zu bekommen.
- Fehlschläge beim Laden der Einstellungen sind für den Nutzer sichtbar
  (kein stiller Fallback mehr).
- Der bestehende admin-only Vollzugriff auf `/api/v1/settings`
  (E-Mail-Vorlagen, Logo-Upload, Allgemein-Einstellungen) bleibt
  unverändert geschützt.

**Non-Goals:**
- Keine Bereinigung des toten Codes (`Api\SettingsController`,
  `SettingPolicy`) — siehe "Beobachtung: toter Code" unten. Wird nicht in
  diesem Change entfernt, um den Fix minimal und fokussiert zu halten
  (YAGNI/KISS); empfohlen als separater Folge-Triage-Eintrag.
- Keine Änderung an der Rechnungsberechnung selbst (bereits korrekt, siehe
  `proposal.md`).
- Keine Migration, kein neues DB-Feld.

## Decisions

### Entscheidung: Option B (schlanker, rollenneutraler Read-Endpoint) statt Option A

**Option A** (aus der Triage: `SettingPolicy::viewAny()` + Route-Middleware
so erweitern, dass Trainer `GET /api/v1/settings` lesen dürfen) entfällt in
der ursprünglich vorgeschlagenen Form bereits deshalb, weil `SettingPolicy`
gar nicht im aktiven Code-Pfad liegt (siehe "Context" oben) — eine Änderung
dort hätte **keine Wirkung**. Die äquivalente, tatsächlich wirksame Variante
von Option A wäre, `backend/routes/api.php:212` von
`Route::middleware('can:admin')` auf eine Bedingung zu ändern, die auch
Trainer durchlässt (z. B. eigene `can:admin-or-trainer-read`-Gate nur für
GET). Das würde aber bedeuten, dass Trainer über denselben Endpoint auch
`email_from_name`, `email_booking_message`, `email_invoice_message` usw.
lesen können (alle Felder aus `backend/app/Http/Requests/UpdateSettingsRequest.php`
bzw. der `company`/`email`/`general`-Gruppen in
`SettingsController::index()`) — unnötige Exposition von
E-Mail-Vorlagen-Inhalten gegenüber der Trainer-Rolle, die dafür keinen
fachlichen Bedarf hat.

**Option B** (gewählt): Neue Route `GET /api/v1/settings/invoice-relevant`,
gated mit `can:trainer` (schließt laut
`Gate::define('trainer', fn ($user) => $user->isTrainer() || $user->isAdmin())`,
`backend/app/Providers/AppServiceProvider.php:58-60`, Admin automatisch mit
ein). Liefert ausschließlich die sechs Settings, die serverseitig bereits
ohne Rollen-Check für Rechnungslogik/PDF gelesen werden
(`company_small_business`: `StoreInvoiceRequest.php:67`,
`InvoiceController.php:150`, `invoice.blade.php:121`;
`company_bank_account_holder/_name/_iban/_bic`,
`company_payment_term_weeks`: `invoice.blade.php:122-126`). Least Privilege:
Trainer bekommen exakt die Daten, die sie für eine korrekte
Rechnungs-Vorschau brauchen, nicht mehr.

Exaktes Vorbild für dieses Muster bereits im Code vorhanden:
`backend/routes/api.php:199-204` (`GET /api/v1/trainers/options`, ebenfalls
`can:trainer`, mit Kommentar zur Registrierungsreihenfolge) und die
zugehörige Spec `openspec/specs/trainer-authorization/spec.md:85-112`
("Reduced-data trainer-options endpoint accessible to Admin and Trainer
roles"). Dieser Change überträgt dasselbe Muster auf Settings.

### Entscheidung: Response-Shape des neuen Endpoints

Statt das bestehende, geschachtelte `Setting[]`-pro-Gruppe-Format
nachzubilden (das für einen Lesezugriff auf genau sechs feste Keys
unnötig indirekt wäre — Frontend müsste weiterhin per `find()` nach
`key` suchen, was den aktuellen Bug mitverursacht hat), liefert der neue
Endpoint ein flaches, explizites Objekt mit camelCase-Keys (Projektkonvention
für JSON-Responses, siehe z. B. `TrainerOptionResource`):

```json
{
  "data": {
    "companySmallBusiness": true,
    "companyBankAccountHolder": "Hundeschule Beispiel",
    "companyBankName": "Musterbank",
    "companyBankIban": "DE89370400440532013000",
    "companyBankBic": "COBADEFFXXX",
    "companyPaymentTermWeeks": 2
  }
}
```

Implementierung über die bereits vorhandene, aktuell ungenutzte
`Setting::getByGroup('company')` (`backend/app/Models/Setting.php:103-115`,
liefert bereits `['key' => castValue, ...]`, inkl. `Cache::remember`) —
der Controller filtert daraus die sechs Whitelist-Keys und mappt sie auf
camelCase. Das ist einfacher und direkter als `SettingsResource` (die liefert
`{key, value, type, description, group}` pro Setting — für sechs feste,
dem Aufrufer namentlich bekannte Keys unnötiger Overhead) und macht die bisher
tote `getByGroup()`-Methode produktiv (DRY).

### Entscheidung: Sichtbare Fehlermeldung statt stillem Fallback

`InvoiceFormModal.vue` und `InvoiceDetailModal.vue` nutzen bereits
`frontend/src/utils/errorHandler.ts` (`handleApiError`, `showSuccess` —
importiert in `InvoiceFormModal.vue:158`) für andere Fehlerfälle im selben
File. `loadSettings()` wird auf dasselbe Muster umgestellt
(`handleApiError(err)` statt `console.error`), damit ein erneuter
Autorisierungs- oder Netzwerkfehler nicht wieder lautlos zu einer falschen
MwSt-Anzeige führt, sondern für den Nutzer sichtbar ist.

## Risks / Trade-offs

- **[Risiko]** Zwei Vue-Komponenten (`InvoiceFormModal.vue`,
  `InvoiceDetailModal.vue`) enthalten identischen `loadSettings()`-Code und
  müssen beide angepasst werden → **Mitigation:** Beide Stellen sind in
  `tasks.md` als eine zusammenhängende Task mit vollständiger Dateiliste
  erfasst, nicht nur die im Bug-Report genannte `InvoiceFormModal.vue`;
  ein echtes Extrahieren in ein gemeinsames Composable (`useInvoiceSettings`)
  wäre DRY-technisch sauberer, wird aber als Non-Goal behandelt, um den Fix
  minimal zu halten (YAGNI) — optionale Empfehlung für einen separaten
  Refactoring-Change.
- **[Risiko]** Toter Code (`Api\SettingsController`, `SettingPolicy`) bleibt
  bestehen und könnte bei einer künftigen Änderung versehentlich für aktiv
  gehalten werden → **Mitigation:** explizit in `proposal.md` und hier
  dokumentiert; Empfehlung an den User, einen Aufräum-Triage-Eintrag
  anzulegen.
- **[Trade-off]** Der neue Endpoint dupliziert die Liste "welche Settings
  sind rechnungsrelevant" gegenüber `invoice.blade.php:121-126` als
  Whitelist im PHP-Controller → bewusst in Kauf genommen, da beide Stellen
  bereits heute unabhängig voneinander dieselben Setting-Keys hartkodiert
  referenzieren (keine zentrale Konstante existiert); Einführung einer
  gemeinsamen Konstante wäre Scope-Creep für diesen Fix.

## DB-/Migrations-Bezug (CLAUDE.md Abschnitt "Projektspezifische Workflow-Regeln")

Keine Migration, keine DB-Schema-Änderung, kein raw SQL. `Setting::getByGroup()`
nutzt bereits bestehendes Eloquent (`static::where('group', $group)->get()`,
`backend/app/Models/Setting.php:106`) — plattformneutral, läuft unverändert
auf MySQL (Demo/Produktion) und Postgres (lokale Entwicklung). Damit
unkritisch bezüglich DB-Portabilität.

## Beobachtung: toter Code (nicht Teil dieses Changes)

- `backend/app/Http/Controllers/Api/SettingsController.php` — keine Route
  verweist darauf.
- `backend/app/Policies/SettingPolicy.php` — kein Aufrufer gefunden
  (`grep -rn "SettingPolicy" backend/app/` liefert nur die
  Klassendefinition selbst).

Beide enthalten aktuell korrekte, aber wirkungslose Admin-only-Logik. Da sie
nicht Teil des zu fixenden Bugs sind und ihre Entfernung das Risiko dieses
fokussierten Fixes unnötig erhöhen würde, werden sie unverändert gelassen.
Empfehlung an den User: separaten Triage-Eintrag für "toten Settings-Code
entfernen" anlegen (vgl. bereits bestehendes Muster für andere
Aufräum-Befunde in `openspec/triage/`).

## Open Questions

Keine — Codebasis wurde für beide Lösungsoptionen sowie die
Response-Shape-Frage direkt geprüft (siehe Zitate oben), keine Rückfrage an
den User nötig.
