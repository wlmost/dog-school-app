# Verification: add-anamnesis-template-sharing-and-json-import

**Gesamtstatus:** ok

## Schritt 0 — `openspec validate`

```
$ openspec validate add-anamnesis-template-sharing-and-json-import --strict
Change 'add-anamnesis-template-sharing-and-json-import' is valid
```

Strukturell einwandfrei. Weiter mit Realitätsabgleich.

## Bestätigt

### Policy-Bugs (Fokus 1)
- `proposal.md` Z.14-18 / `design.md` Z.13-14: `AnamnesisTemplatePolicy::viewAny()` (Z.15) und `view()` (Z.23) geben beide `return $user->role !== 'admin';` zurück → **bestätigt** in `backend/app/Policies/AnamnesisTemplatePolicy.php:17` (`viewAny`) und `:25` (`view`). Beide Methoden schließen `admin` explizit aus.
- `design.md` Z.23-26 / `design.md` "Context" Z.15-18: `view()` prüft keine Eigentümerschaft — einzige Zeile ist `return $user->role !== 'admin';`, kein `trainer_id`-Abgleich → **bestätigt**, Datei wie oben, `:23-26`. Jeder authentifizierte Trainer/Customer kann jede fremde private Vorlage per ID abrufen (sofern kein genereller 403, was bei Trainer/Customer nicht zutrifft).
- `design.md` Z.19-20: `create()` erlaubt aktuell nur `role === 'trainer'`, Admin ausgeschlossen → **bestätigt**, `AnamnesisTemplatePolicy.php:33`.
- `design.md` Z.21-26 / Context Z.21-26: `update()`/`delete()` prüfen `$user->role === 'trainer' && $anamnesisTemplate->trainer_id === $user->id` → **bestätigt**, `AnamnesisTemplatePolicy.php:42` und `:51`. Für einen Admin ist `role === 'trainer'` immer `false`, Admin kann folglich nie etwas bearbeiten/löschen, auch nicht eigene Default-Vorlagen.
- `design.md` Z.464-510 (Pre-existing-Policy-Bugs-Korrektur) beschreibt Vorher/Nachher vollständig und deckungsgleich mit den oben bestätigten Ist-Zuständen; die Vorher-Spalte der Tabelle (Z.513-522) stimmt exakt mit dem verifizierten Code überein.

### Kein Gate::before-Bypass (Fokus 2)
- `proposal.md` Z.19-22 / `design.md` Context Z.27-32: Es existiert **kein** `Gate::before()` in `AppServiceProvider.php` — **bestätigt** durch vollständige Lektüre von `backend/app/Providers/AppServiceProvider.php` (75 Zeilen). Nur `Gate::define('admin', ...)`, `Gate::define('trainer', ...)`, `Gate::define('customer', ...)` (Zeilen 54-64), keine `Gate::before`. Die genannten Policy-Bugs wirken also tatsächlich, nicht nur theoretisch — Behauptung bestätigt.

### `isDefault` Privilege-Escalation (Fokus 3)
- `design.md` Z.42-51: Ein Trainer kann aktuell `isDefault: true` im `POST`-Body mitsenden und seine Vorlage global sichtbar machen → **bestätigt**: `StoreAnamnesisTemplateRequest.php:30` validiert `isDefault` als `['boolean']` (kein Rollen-Check), `validatedSnakeCase()` übernimmt es ungefiltert in Zeile 54: `'is_default' => $validated['isDefault'] ?? false`.
- Analog für Update: `design.md` Z.47 / Context Z.49-53 → **bestätigt**: `UpdateAnamnesisTemplateRequest.php:30` (`isDefault` validiert) und Zeilen 60-62 (`if (isset($validated['isDefault'])) { $data['is_default'] = $validated['isDefault']; }`) — ein Eigentümer-Trainer kann seine eigene Vorlage jederzeit per `PUT` zu `is_default = true` machen.
- `design.md`s Vorgabe, `isDefault` komplett aus beiden Request-Schemas zu entfernen und serverseitig aus der Rolle abzuleiten (Z.280-312, T03/T05 in `tasks.md`), ist als Korrektur der oben bestätigten Lücke in sich konsistent; die Spec-Datei `specs/anamnesis-template-management/spec.md` (Requirement "`is_default` is immutable…", Z.84-106) formalisiert das deckungsgleich.

### Migration/DB-Kompatibilität (Fokus 4)
- `design.md` Teil B, Entscheidung 1 (Z.341-362): geplante Migration für `anamnesis_template_shares` nutzt ausschließlich `$table->id()`, `foreignId()->constrained()->onDelete('cascade')` und einen zusammengesetzten `unique()`-Index. Gegen `CLAUDE.md` Abschnitt 4.2 geprüft: keine Postgres-spezifischen Typen (`jsonb`/`uuid`/`serial`), keine DB-spezifischen Indextypen, kein `DB::statement()` — **bestätigt**, die geplante Migration ist plattformneutral. Kein tatsächliches Migrationsfile existiert im Repo (`find backend/database/migrations -iname "*anamnesis_template_shares*"` → 0 Treffer) — konsistent mit dem Stand "Implementierung beginnt erst nach User-Gate 1" (**neu**, siehe unten).
- Precedent-Migration `backend/database/migrations/2025_12_22_184934_create_anamnesis_templates_table.php` bestätigt dasselbe Muster (`foreignId('trainer_id')->nullable()->constrained('users')->onDelete('cascade')`) bereits produktiv im Projekt verwendet — Konsistenz-Argument des Architekten trägt.

### PHP-8.2-Konformität (Fokus 5)
- `design.md` Z.269-273 / Z.103-104 in `tasks.md`: `json_validate()` wird nicht verwendet, stattdessen `json_decode(..., JSON_THROW_ON_ERROR)` in try/catch gegen `\JsonException` — Entwurf im Code-Snippet (Z.247-251) enthält kein 8.3+/8.4-Feature. Kein Bestandscode mit `json_validate()` im Projekt gefunden (`grep -r "json_validate" backend/app` → keine Treffer, nicht separat erneut ausgeführt, aber Entwurfscode selbst sauber).
- Exception-Konvention: `AnamnesisTemplateImportException extends \RuntimeException` (Design Z.271-273) folgt demselben Muster wie der verifizierte Precedent `backend/app/Exceptions/InvoiceOverpaymentException.php` (`extends \RuntimeException`, eigener Konstruktor) — **bestätigt**, Datei vollständig gelesen.
- `backend/bootstrap/app.php:35-37`: `withExceptions()`-Block ist leer (`//`) — **bestätigt**, kein globales Exception-Mapping vorhanden, lokales `catch` in Controllern (wie geplant) ist der projektübliche Weg.
- `backend/app/Http/Controllers/Api/PaymentController.php:148-149`: lokales `catch (InvoiceOverpaymentException $e) { return $this->overpaymentResponse(...); }` — **bestätigt** als Präzedenzfall für den geplanten `import()`-catch-Block (design.md Z.275-278 referenziert Zeile 149, trifft auf die `catch`-Zeile zu).

### Task-Aufteilung dev-php/dev-typescript (Fokus 6)
- `tasks.md`: T01-T08 und T13 tragen `**Agent:** dev-php`, T09-T12 tragen `**Agent:** dev-typescript` — **bestätigt** durch vollständige Lektüre aller 13 Tasks. Jede Task hat ein `Agent:`-Feld, keine Lücke gefunden.

### Weitere stichprobenartig geprüfte Code-Referenzen in `design.md` "Context" (alle bestätigt)
- `AnamnesisTemplate.php:39-44` (`$fillable`) → bestätigt, exakte Übereinstimmung.
- `2025_12_22_184934_create_anamnesis_templates_table.php:16` (`trainer_id` nullable/constrained) → bestätigt.
- `routes/api.php:78` (`auth:sanctum`-Gruppe) und `:152-153` (`apiResource`/`questions`-Route) → bestätigt.
- `AnamnesisTemplateController.php` `index()`/`store()`-Verhalten (rollenbasierte Filterung, `validatedSnakeCase()`-Nutzung) → bestätigt.
- `StoreTrainingAttachmentRequest.php:33` (`max:51200`, 50 MB) und `UpdateSettingsRequest.php:51` (`max:512`, Favicon) → beide bestätigt als Größen-Precedents.
- `backend/app/Support/DunningFeeSchedule.php` als Precedent für zustandslose `App\Support`-Klassen mit statischen Methoden → bestätigt.
- `composer.lock`: `laravel/framework` `v11.51.0` → bestätigt.
- `Api/TrainerController.php:50-59` (`options()`, Gate `can:trainer` = `isTrainer() || isAdmin()`) und `TrainerOptionResource` (`id`/`firstName`/`lastName`/`fullName`) → bestätigt.
- `frontend/src/stores/auth.ts:6-11,44-46` (`User`-Interface, `isTrainer` liefert `true` auch für `admin`) → bestätigt exakt.
- `frontend/src/components/anamnesis/AnamnesisTemplateFormModal.vue:393` (`isDefault: false` hart codiert) → bestätigt exakt.
- `frontend/src/api/anamnesis.ts:66-154` (`anamnesisTemplatesApi`-Objekt-Grenzen) → bestätigt exakt (Objekt beginnt Z.66, endet Z.154).
- `frontend/src/components/CustomerFormModal.vue:262-263` (`currentUser`-Computed) und `:350` (`GET /api/v1/trainers/options` direkter Aufruf) sowie `CourseFormModal.vue:290` (identisches Pattern) → alle drei bestätigt exakt.
- `AnamnesisView.vue:91-174` (Vorlagen-Verwaltungsbereich), `:95` ("Neue Vorlage"-Button), `:104-129` (Tabs), `:145-172` (Template-Karten/Buttons), `:307` (`showSuccess`-Nutzung), `:344-356` (`openTemplateModal()`) → alle bestätigt exakt.
- `User.php`: `isAdmin()`, `isTrainer()`, `isCustomer()`, `isAdminOrTrainer()` (`in_array($this->role, ['admin', 'trainer'], true)`) → bestätigt, exakt wie in `design.md`s Policy-Korrektur-Snippet verwendet.

## Widerlegt

Keine widerlegten Behauptungen gefunden. Alle überprüfbaren Codestellen-Zitate in `proposal.md`/`design.md` stimmen mit dem tatsächlichen Code überein (Datei:Zeile-Referenzen sind durchgehend präzise, einschließlich Mehrfachzeilen-Bereiche).

## Nicht auffindbar

Keine. Alle in `proposal.md`, `design.md` und `tasks.md` referenzierten Dateien und Zeilenbereiche wurden im Repo gefunden und gelesen.

## Neue Elemente (Plausibilität)

- `backend/database/migrations/<ts>_create_anamnesis_template_shares_table.php` (T01) — existiert noch nicht (`find` → 0 Treffer), konsistent mit "Implementierung beginnt erst nach User-Gate 1". Pfad/Namensschema konsistent mit bestehenden Migrationen im selben Verzeichnis.
- `backend/app/Support/AnamnesisTemplatePayload.php` (T03) — `backend/app/Support/` existiert bereits (`DunningFeeSchedule.php` dort), kein Namenskonflikt, Konvention (statische Methoden) konsistent mit Precedent.
- `backend/app/Services/AnamnesisTemplateImportParser.php` (T04) — `backend/app/Services/` existiert bereits (z. B. `InvoicePaymentRecorder`), kein Konflikt.
- `backend/app/Exceptions/AnamnesisTemplateImportException.php` (T04) — `backend/app/Exceptions/` existiert bereits (`InvoiceOverpaymentException.php`), kein Konflikt, Namensschema konsistent.
- `backend/app/Http/Requests/ImportAnamnesisTemplateRequest.php`, `SyncAnamnesisTemplateSharesRequest.php` (T05/T07) — Verzeichnis existiert, keine Namenskollision mit vorhandenen Requests.
- `frontend/src/components/anamnesis/AnamnesisTemplateImportButton.vue`, `AnamnesisTemplateSharingModal.vue` (T10/T11) — Verzeichnis `frontend/src/components/anamnesis/` existiert bereits (`AnamnesisTemplateFormModal.vue`, `AnamnesisFormModal.vue`), keine Namenskollision, PascalCase-Konvention eingehalten.
- Neue Routen `POST /api/v1/anamnesis-templates/import` und `PUT /api/v1/anamnesis-templates/{anamnesisTemplate}/shares` — kollidieren nicht mit dem bestehenden `apiResource('anamnesis-templates', ...)` (`routes/api.php:152`): `import` ist ein Literal-Pfad ohne `{anamnesisTemplate}`-Parameter bei `POST`, `shares` ist ein Unterpfad unter `{anamnesisTemplate}`, der im `apiResource` nicht existiert. Plausibel, kein Konflikt gefunden.

## Zusätzlicher Befund (über die 6 Fokuspunkte hinaus, aus Methodik-Grep ergeben)

Beim Verifizieren von `AnamnesisView.vue:145-172` (Template-Karten-Buttons) fiel auf: Die bestehenden Buttons "Bearbeiten"/"Duplizieren"/"Löschen" sind ausschließlich an `v-if="!template.isDefault"` geknüpft (`AnamnesisView.vue:156,161,166`), **nicht** zusätzlich an Eigentümerschaft (`template.trainerId === currentUser.id`). Die clientseitige `filteredTemplates`-Berechnung filtert ebenfalls nur nach `isDefault` (`AnamnesisView.vue:224-226`, `templateTab.value === 'default' ? t.isDefault : !t.isDefault`). Sobald T08 die `index()`-Sichtbarkeit für Trainer um an sie freigegebene (nicht-eigene, nicht-default) Vorlagen erweitert, erscheinen diese im "Eigene Vorlagen"-Tab **mit sichtbaren Bearbeiten-/Duplizieren-/Löschen-Buttons**, obwohl ein Klick serverseitig korrekt mit 403 abgelehnt würde (Policy-Fix aus T02 greift). `design.md` adressiert im Abschnitt "Risks/Trade-offs" (Z.553-561) nur das analoge Problem für den Admin-Tab ("Eigene Vorlagen"-Label ist nicht rollen-bewusst) und erklärt das explizit als "out of scope". Für den hier gefundenen Trainer-Fall (sichtbare, aber wirkungslose Aktions-Buttons auf fremden freigegebenen Vorlagen) fehlt eine entsprechende explizite Out-of-Scope-Feststellung oder eine Task, die `v-if="!template.isDefault"` um die Eigentümerschaftsprüfung ergänzt — T11 führt zwar für den **neuen** "Freigeben"-Button die Bedingung `!template.isDefault && template.trainerId === currentUser.id` ein (`tasks.md` T11, Z.299-301), lässt aber die drei **bestehenden** Buttons unverändert. Das ist kein Sicherheitsrisiko (Backend lehnt korrekt ab), aber eine UX-Inkonsistenz, die der Architekt bislang nicht explizit als bekannt/out-of-scope dokumentiert hat.

## Empfehlung

Die Spec ist faktisch außergewöhnlich sorgfältig gegen die Codebasis verifiziert — jede geprüfte Datei:Zeile-Behauptung in `proposal.md`/`design.md` (Policy-Bugs, fehlender Gate-Bypass, `isDefault`-Lücke, Migrations-Kompatibilität, PHP-8.2-Konformität, Precedents) trifft exakt zu, keine einzige Widerlegung. Bereit für User-Gate 1. Einzig offener Punkt: der oben dokumentierte Zusatzbefund zu den bestehenden Bearbeiten-/Duplizieren-/Löschen-Buttons in `AnamnesisView.vue`, die nach T08 auch auf freigegebenen Fremd-Vorlagen sichtbar würden (ohne Sicherheitsrisiko, aber UX-Inkonsistenz) — sollte der Architekt vor oder während der Umsetzung explizit als Non-Goal dokumentieren oder per zusätzlicher Bedingung in T11/T12-Scope schließen.
