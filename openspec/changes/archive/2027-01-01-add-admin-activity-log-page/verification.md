# Verification: add-admin-activity-log-page

**Gesamtstatus:** ok (nur kleinere Zeilen-Ungenauigkeiten in `design.md`, kein Blocker)

`openspec validate add-admin-activity-log-page --strict` → **valid** (strukturell ok, selbst ausgeführt).

## Bestätigt

### Redaktion passiert beim Schreiben (Kernannahme des Changes)
- `backend/app/Services/ActivityLogRecorder.php:57` — `'changes' => $this->redact($changes),` in `recordModelChange()` → **bestätigt exakt**.
- `redact()` — Methode beginnt Z.103 (`private function redact(array $attributes): array`), Schlüsselersetzung Z.105-108, Closing Brace Z.112 → **bestätigt**, design.md's Angabe ":103-112" trifft exakt zu.
- `backend/config/activitylog.php:86` (`redacted_attributes`) → **widerlegt (Detail)**: tatsächliche Zeile ist **90**, nicht 86 (`'redacted_attributes' => ['password', 'remember_token', 'bank_iban', 'bank_bic'],`). Inhalt korrekt, Zeilenangabe um 4 Zeilen daneben. Kein Blocker (betrifft nur eine Doku-Referenz, keine Code-Entscheidung).
- Konsequenz "zweite Redaktion wäre redundant" → **bestätigt**: `ActivityLog::casts()` castet `changes` als `'array'` (`backend/app/Models/ActivityLog.php:73`), die Resource soll laut T01 den Cast-Wert unverändert ausliefern — der DB-Wert ist bereits redaktiert, ein zweiter Redaktionsschritt hätte keinen fachlichen Effekt.
- `ActivityLogRecorder.php:55` (`'subject_type' => $model->getMorphClass()`) → **bestätigt exakt** (Zeile 55 im File).
- `grep -rn "morphMap" backend/app/Providers/` → kein Treffer → **bestätigt**: kein `Relation::morphMap()` konfiguriert, `subject_type` enthält vollen FQCN.

### Autorisierungs-Muster (Routen)
- `backend/routes/api.php:249-254` (Announcements-Gruppe) und `:259-262` (Invoice-Cleanup-Gruppe) → **bestätigt exakt**: Z.249 `Route::middleware('can:admin')->group(function () {`, Z.250-253 die vier Announcement-Routen, Z.256 Kommentar "Invoice Cleanup (Admin only)...", Z.259 Gruppen-Start, Z.260-261 die beiden Invoice-Cleanup-Routen. Beide Gruppen nutzen exakt das behauptete flache `/admin/...`-Muster ohne `Route::prefix('admin')`. Die vorgeschlagene neue Gruppe (Entscheidung 1) passt nahtlos als dritte Gruppe in derselben Form direkt danach ein.
- `backend/app/Providers/AppServiceProvider.php:55-57` (`Gate::define('admin', ...)`) → **bestätigt** (Z.55 `Gate::define('admin', function ($user) {`, Z.56 `return $user->isAdmin();`, Z.57 `});`).
- `backend/app/Models/User.php:92-95` (`isAdmin(): bool`) → **bestätigt exakt** (Methode beginnt Z.92).
- `backend/app/Models/User.php:124` (`getFullNameAttribute()`) → **bestätigt exakt**.
- Kein genereller "/admin/users"- oder `UserController`-Endpunkt in `api.php` → **bestätigt** (`grep` liefert keinen Treffer) — stützt Entscheidung 4 (kein generischer Nutzer-Endpunkt vorhanden, `filter-options` ist die richtige Antwort statt YAGNI-Verstoß).
- `backend/app/Http/Controllers/Api/TrainerController.php:50-59` (`options()`) → **bestätigt exakt** (Methode Z.50-59, liefert nur Trainer, keine Kunden — stützt "keine kundenumfassende Liste existiert").

### Migration / Index-Risiko
- `backend/database/migrations/2026_12_31_100000_create_activity_logs_table.php` → **bestätigt**: Schema exakt wie in `design.md`/`proposal.md` beschrieben (`id`, `user_id` nullable `constrained('users')->nullOnDelete()`, `actor_label`, `action`, `outcome`, `nullableMorphs('subject')`, `json('changes')` nullable, `ip_address` (45), `user_agent`, `route`, Timestamps).
- Explizite Indizes: **nur** `$table->index('action')`, `$table->index('outcome')`, `$table->index('created_at')` — **bestätigt, kein expliziter Index auf `user_id`**. Die vom Architekten behauptete Lücke ("nur `foreignId()->constrained()`, kein `->index()`") ist korrekt: `user_id` hat ausschließlich den impliziten FK-Index, den MySQL/InnoDB automatisch anlegt, PostgreSQL dagegen nicht automatisch für eine reine FK-Spalte anlegt. Das als offenes Risiko benannte Verhalten ist damit sachlich zutreffend und nicht beschönigt.
- `App\Models\ActivityLog` Felder/Casts gegen Response-Shape-Annahme in `design.md`/`tasks.md`: `$fillable` (Z.53-63: `user_id`, `actor_label`, `action`, `outcome`, `subject_type`, `subject_id`, `changes`, `ip_address`, `user_agent`, `route`), `casts()` (Z.71-78: `changes → array`, `action → ActivityAction::class`, `outcome → ActivityOutcome::class`) → **bestätigt, Felder decken das in T01 angenommene Response-Shape vollständig ab** (keine fehlenden/zusätzlichen Spalten). `user(): BelongsTo` tatsächlich Z.86-89 (design.md nennt ":82-88", **Zeilenangabe um ~4 Zeilen daneben**), `subject(): MorphTo` tatsächlich Z.95-98 (design.md nennt ":92-95", **ebenfalls ~3 Zeilen daneben**). Auch die übergeordnete Sammelangabe ":48-80" für `$fillable`+`casts()` ist etwas zu weit gefasst (tatsächlich 53-78) — alle drei sind reine Zeilen-Ungenauigkeiten, der inhaltliche Befund (Felder/Relationen existieren wie angenommen) ist in jedem Fall korrekt.

### Präzedenzfall Nav-Link-Fix
- `openspec/changes/archive/2026-12-31-fix-invoice-cleanup-nav-link` → **bestätigt, Verzeichnis existiert**. Die Analogie ist plausibel: Der archivierte Change lieferte exakt den fehlenden Sidebar-Eintrag für die Rechnungs-Bereinigungsseite nach, der im ursprünglichen Audit-Log-Change (`2026-12-30-add-invoice-cleanup-audit-log`) vergessen worden war. Der Architekt zieht daraus die Lehre, den Navigationseintrag explizit als Teil von T03 zu listen (Tasks.md T03, Schritt 5) statt ihn optional zu lassen — das ist in `tasks.md` auch tatsächlich so umgesetzt (kein separater Folge-Task, kein "optional"-Vermerk).

### Frontend-Vorbilder
- `frontend/src/router/index.ts:134-136` (`InvoiceCleanup`-Route: `name`/`component`/`meta`) → **bestätigt exakt**. Router-Guard `if (to.meta.requiresAdmin && !authStore.isAdmin)` → **bestätigt** bei Z.200.
- `frontend/src/layouts/DefaultLayout.vue:233-238` (Navigationseintrag "Rechnungs-Bereinigung") → tatsächliche Zeilen sind **235-240** (Objekt-Start Z.235, `name` Z.236, `to` Z.237, `icon` Z.238, `roles` Z.239, Closing Z.240) — design.md's Angabe liegt **~2 Zeilen daneben**, trifft aber noch den `icon`/`roles`-Bereich. Inhalt (Eintrag, `roles: ['admin']`, Position vor "Einstellungen") korrekt.
- `frontend/src/views/invoices/InvoicesView.vue:6-13` (hart codierte Status-Optionen) → **bestätigt exakt** (Z.6 `<select ...>` bis Z.13 letzte `<option>`).
- `frontend/src/views/invoices/InvoicesView.vue:204` (`usePagination()`-Destructuring) und `:215-220` (Params-Aufbau mit Filter) → **bestätigt exakt**, beide Zeilenangaben treffen zu.
- `frontend/src/views/invoices/InvoicesView.vue:244` (`onFilterChange()`) → **bestätigt exakt**.
- `frontend/src/views/invoices/InvoiceCleanupView.vue:1-80` → **bestätigt**: enthält Loading-State, Load-Error-State mit "Erneut laden"-Retry-Button, leere Liste mit Hinweistext "Keine zum Löschen geeigneten Rechnungen gefunden." — alle drei von `tasks.md` T03 referenzierten UI-Zustände sind tatsächlich in dieser Datei vorhanden, nicht nur behauptet.
- `ShieldCheckIcon` aus `@heroicons/vue/24/outline` → **bestätigt**: `frontend/node_modules/@heroicons/vue/24/outline/ShieldCheckIcon.js` existiert, und `grep` bestätigt, dass es in `DefaultLayout.vue` aktuell **nicht** importiert ist (0 Treffer) — Architekt behauptet korrekt "vorhanden, noch nicht importiert".
- `backend/app/Http/Controllers/Api/TrainingSessionController.php` Filter-Muster: `$request->has(...)`-Einzelfilter tatsächlich Z.35-58 (design.md/tasks.md nennen ":33-53") — **Zeilenbereich um ca. 2-5 Zeilen daneben**, das Muster selbst (camelCase-Query-Parameter, einzeln optionale `has()`-Checks) ist aber exakt wie behauptet vorhanden.
- Pagination-Muster in weiteren Controllern: `DogController.php:94`, `CustomerCreditController.php:60`, `InvoiceController.php:136,383` → **alle exakt bestätigt**. `DogRegistrationRequestController.php:62-66` → tatsächlich Z.64-65 (`orderBy`, `paginate`), design.md's Bereich ":62-66" ist minimal weiter gefasst als nötig, aber korrekt.
- Bestehende API-Test-Mock-Konvention (`vi.mock('@/api/client', ...)` mit `get`/`delete` als `vi.fn()`) → **bestätigt** in `frontend/src/api/invoiceCleanup.test.ts:9-14`, passendes Vorbild für T02.
- `DefaultLayout.test.ts` enthält bereits eine `describe('Navigationseintrag Rechnungs-Bereinigung', ...)`-Gruppe mit expliziten Rollen-Sichtbarkeits-Tests (admin sichtbar, trainer/customer nicht sichtbar, Position in der Liste) → **bestätigt**, konkretes, kopierbares Testmuster für T03 vorhanden (nicht nur pauschal behauptet).

### Enums/Config
- `ActivityAction` (8 Werte: `created`, `updated`, `deleted`, `restored`, `force_deleted`, `login`, `logout`, `authorization_denied`) → **bestätigt exakt**, alle 8 Werte vorhanden.
- `ActivityOutcome` (`success`, `failure`) → **bestätigt exakt**.
- `backend/config/activitylog.php:49-75` (`observed_models`, 25 Einträge) → **bestätigt exakt**: Array beginnt Z.49, endet Z.75, 25 Klassen gezählt (11 + 14, wie in `design.md` dokumentiert).
- `retention_days` Standardwert 730 → **bestätigt** (`Z.103`: `env('ACTIVITY_LOG_RETENTION_DAYS', 730)`).

## Tasks.md — Aufteilung/Abhängigkeiten

- dev-php/dev-typescript-Aufteilung: T01 = `dev-php` (Backend-Endpunkte), T02/T03 = `dev-typescript` (API-Modul, View+Route+Nav) → **nachvollziehbar und konsistent mit CLAUDE.md Abschnitt 2/7.2** (Backend unter `backend/app/...`/`routes/api.php` → `dev-php`; alles unter `frontend/src/...` → `dev-typescript`).
- Abhängigkeitskette: T01 "keine" → T02 "T01 (benötigt reale Response-Form aus `task-T01.notes.md`)" → T03 "T02" → **im Dokument explizit und korrekt verkettet**, keine zirkuläre oder widersprüchliche Abhängigkeit. Der einleitende Hinweis in `tasks.md` Z.4-7 ("T02 und T03 dürfen erst starten, nachdem T01 abgeschlossen ist") ist mit den Einzel-Abhängigkeitsfeldern konsistent (T03 hängt transitiv über T02 von T01 ab, nicht direkt — das ist kein Widerspruch).
- Präzedenzfall `2026-12-30-add-invoice-cleanup-audit-log` T03/T04 → **bestätigt**: Das archivierte `tasks.md` dieses Changes hat exakt dieselbe Struktur (T01 "keine", T02 "T01", T03 "T02 (benötigt reale Response-Form ...)", T04 "T03") — die Analogie ist nicht nur behauptet, sondern strukturell deckungsgleich nachvollzogen.

## Nicht auffindbar / nicht geprüft
- Keine Punkte identifiziert, die nicht auffindbar wären — alle Tatsachenbehauptungen ließen sich im Repo verifizieren (bestätigt oder mit kleiner Zeilenabweichung bestätigt).

## Zusammenfassung

**Gesamtstatus: ok.** Alle Kernbehauptungen des Architekten sind sachlich korrekt: Redaktion erfolgt beim Schreiben (nicht beim Lesen), das Admin-Gate-Muster existiert exakt wie beschrieben und ist 1:1 übertragbar, die Migration hat tatsächlich keinen expliziten Index auf `user_id` (das offene Risiko ist real, nicht übertrieben oder beschönigt), das Model-Schema deckt das angenommene Response-Shape ab, der Präzedenzfall-Change existiert und die daraus gezogene Lehre (Nav-Eintrag explizit Teil von T03) ist im Tasks-Dokument auch tatsächlich umgesetzt, die referenzierten Frontend-Muster (Router, Sidebar, `InvoicesView.vue`, `InvoiceCleanupView.vue`, Test-Mocking-Konvention, `DefaultLayout.test.ts`-Rollen-Tests) sind konkret und nicht nur pauschal benannt, und `openspec validate --strict` läuft fehlerfrei durch.

**Gefundene Abweichungen (alle Zeilen-Ungenauigkeiten, kein inhaltlicher Fehler, kein Blocker):**
1. `backend/config/activitylog.php:86` → tatsächlich Zeile 90.
2. `ActivityLog.php` Relationen: `user()` tatsächlich Z.86-89 (design.md: 82-88), `subject()` tatsächlich Z.95-98 (design.md: 92-95); Sammelangabe ":48-80" für `$fillable`/`casts()` leicht zu weit gefasst (tatsächlich 53-78).
3. `DefaultLayout.vue` Navigationseintrag "Rechnungs-Bereinigung" tatsächlich Z.235-240 (design.md: 233-238).
4. `TrainingSessionController.php` Filter-Block tatsächlich Z.35-58 (design.md/tasks.md: 33-53).
5. `DogRegistrationRequestController.php` Pagination tatsächlich Z.64-65 (design.md: 62-66, nur unwesentlich weiter gefasst).

Keine dieser Abweichungen betrifft eine architektonische Entscheidung oder ein Sicherheits-/DB-Risiko — sie sind reine Zeilenzahl-Ungenauigkeiten bei korrektem Inhalt.

**Empfehlung:** Bereit für User-Gate 1. Keine Nacharbeit am Architekten zwingend erforderlich; optional könnten die fünf genannten Zeilenangaben bei Gelegenheit korrigiert werden, ist aber kein Freigabe-Hindernis.
