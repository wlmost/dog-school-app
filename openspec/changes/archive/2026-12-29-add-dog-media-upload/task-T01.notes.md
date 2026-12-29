# Notes: T01 — Migration, Model, Factory und Policy für `DogAttachment`

## Angelegte/geänderte Dateien

- **Neu:** `backend/database/migrations/2026_12_29_100000_create_dog_attachments_table.php`
  — 1:1 am Vorbild `2025_12_22_185053_create_training_attachments_table.php`
  orientiert: `id()`, `foreignId('dog_id')->constrained()->onDelete('cascade')`,
  `enum('file_type', ['image','video','document'])`, `string('file_path')`,
  `string('file_name')`, `dateTime('uploaded_at')`, `timestamps()`, Indizes auf
  `dog_id` und `file_type`. Ausschließlich Schema-Builder-Methoden, kein
  `DB::raw()`/`whereRaw()`, kein plattformspezifischer Typ (CLAUDE.md
  Abschnitt 4.2).
- **Neu:** `backend/app/Models/DogAttachment.php` — `declare(strict_types=1);`,
  `$fillable` (`dog_id`, `file_type`, `file_path`, `file_name`, `uploaded_at`),
  `casts()`-Methode (Laravel 11-Stil, nicht `$casts`-Property) für
  `uploaded_at`/`created_at`/`updated_at` als `datetime`, `belongsTo(Dog::class)`
  via `dog(): BelongsTo`, Helper `isImage()`/`isVideo()`/`isDocument()`, Scopes
  `scopeImages()`/`scopeVideos()`/`scopeDocuments()` (mit `Builder`-Typisierung
  an Parameter und Rückgabewert — eine kleine Verbesserung gegenüber dem
  untypisierten Vorbild `TrainingAttachment::scopeImages()` etc., ohne die
  Fachlogik zu ändern).
- **Geändert:** `backend/app/Models/Dog.php`
  - Docblock (`@property-read`) um `Collection<int, DogAttachment> $attachments`
    ergänzt (Zeile 45).
  - Neue Relation `attachments(): HasMany` direkt nach `trainingLogs()`
    ergänzt (Zeilen 136-142).
- **Neu:** `backend/database/factories/DogAttachmentFactory.php` — Struktur
  analog zu `TrainingAttachmentFactory.php`, States `image()`/`video()`/
  `document()`. **Abweichung vom wörtlichen Vorbild:** Die `@var
  class-string<Model>`-PHPDoc-Annotation über `$model` wurde **nicht**
  übernommen (siehe "Abweichungen" unten).
- **Neu:** `backend/app/Policies/DogAttachmentPolicy.php` — `create()` und
  `delete()` jeweils `$user->isAdminOrTrainer()`, **bewusst ohne**
  Uploader-Eigentümerschaftsprüfung in `delete()` (User-Entscheidung "alle
  Trainer dürfen löschen", siehe `design.md` Entscheidung 1/4). Keine
  explizite Policy-Registrierung nötig (kein `AuthServiceProvider.php` im
  Repo, Laravel-Konventionserkennung greift wie bei `DogPolicy`/
  `TrainingAttachmentPolicy`).
- **Geändert:** `backend/phpstan-baseline.neon` — ein neuer Eintrag für
  `App\Models\DogAttachment::$fillable` (siehe "Abweichungen" unten),
  alphabetisch zwischen `Dog` und `DogRegistrationRequest` eingefügt,
  identisches Format zu allen anderen Model-`$fillable`-Baseline-Einträgen.

## Abweichungen von `tasks.md`/`design.md` (mit Begründung)

1. **`DogAttachmentFactory::$model` ohne `@var class-string<Model>`-PHPDoc,
   abweichend vom wörtlichen Vorbild `TrainingAttachmentFactory`.**
   `TrainingAttachmentFactory.php` hat genau diese Annotation, die aber bei
   `larastan`/PHPStan (Level 5) den Fehler `property.phpDocType` auslöst
   (`class-string<Model>` ist nicht kovariant mit dem generischen
   `class-string<App\Models\X>` der geerbten `Factory<X>`-Klasse) —
   bestätigt durch `composer stan`, siehe unten. Ein Blick auf die
   **restlichen** ~25 Factories im Projekt (`DogFactory`, `BookingFactory`
   etc.) zeigt: **keine** davon nutzt diese Annotation — `grep -l "@var
   class-string<Model>" database/factories/*.php` findet nur
   `DogAttachmentFactory.php` (vor der Korrektur) und
   `TrainingAttachmentFactory.php` als einzige zwei Treffer im gesamten
   Repo. `TrainingAttachmentFactory` ist also die Ausnahme, nicht die
   Regel, und ihr PHPStan-Fehler ist bereits separat in
   `phpstan-baseline.neon:754` baselined. Statt diese seltene,
   fehlerträchtige Ausnahme zu kopieren und erneut zu baselinen, folgt
   `DogAttachmentFactory` der **dominanten** Projektkonvention (keine
   `@var`-Annotation über `$model`) — sauberer, DRY, und PHPStan-fehlerfrei
   ohne Baseline-Eintrag. Fachlich identisch, keine Verhaltensänderung.
2. **`phpstan-baseline.neon` um einen Eintrag für
   `DogAttachment::$fillable` erweitert**, obwohl `tasks.md` diese Datei
   nicht in der Dateiliste von T01 nennt. Grund: Das Model-`$fillable`
   mit `@var array<int, string>`-PHPDoc (Projektkonvention, in **22 von
   25** bestehenden Models identisch verwendet, u. a. `Dog`,
   `TrainingAttachment`, `TrainingLog`) löst denselben
   `property.phpDocType`-Fehler aus wie oben, aber hier ist die Annotation
   die **dominante**, nicht die seltene Konvention — alle 22 betroffenen
   Bestandsmodelle haben dafür einen Baseline-Eintrag. Analog ergänzt
   wurde deshalb **nicht** die PHPDoc entfernt (das wäre inkonsistent zu
   22 anderen Models und würde echten Dokumentationswert verlieren,
   CLAUDE.md Abschnitt 5 "PHPDoc nur wo Mehrwert" — hier ist er vorhanden,
   siehe Vorbild), sondern der Baseline-Eintrag 1:1 im bestehenden Format
   ergänzt (alphabetisch korrekt zwischen `Dog` und
   `DogRegistrationRequest` platziert). Ohne diese Ergänzung wäre
   `composer stan` (Teil von `composer qa`) rot gewesen.
3. **Migrations-Dateiname:** `tasks.md` gibt `<timestamp>` als Platzhalter
   vor. Gewählt: `2026_12_29_100000` (heutiges Datum, nach der zuletzt im
   Repo vorhandenen Migration `2026_12_15_143000_...` einsortiert, keine
   Kollision).
4. **Keine zusätzliche Model-/Policy-Testdatei angelegt.** `tasks.md`
   listet für T01 ausschließlich die Dateien Migration, Model,
   `Dog.php`-Relation, Factory, Policy — **keine** Testdatei (anders als
   T02, das explizit `DogAttachmentApiTest.php` listet). Die
   Akzeptanzkriterien von T01 ("liefert alle Datensätze", "erlauben
   Admin/Trainer, verweigern Customer") wurden stattdessen durch einen
   nicht committeten `php artisan tinker`-Lauf in einer DB-Transaktion
   (anschließend `rollBack()`) gegen die echte Postgres-Dev-DB verifiziert
   (siehe "QA-Ergebnis" unten) — konsistent mit der expliziten Vorgabe,
   keine Tests über T01 hinaus zu schreiben.

## QA-Ergebnis

- **Migration gegen Postgres (lokale Dev-DB):**
  `docker compose exec php php artisan migrate --path=database/migrations/2026_12_29_100000_create_dog_attachments_table.php`
  → `DONE` (33 ms), keine Fehler.
- **Migration gegen MySQL (Wegwerf-Container, da
  `docker-compose.mysql.yml` laut `openspec/triage/20261215-1000-missing-local-mysql-compose.md`
  im Repo fehlt):** `mysql:8.0`-Container im selben Docker-Netzwerk
  gestartet, `php artisan migrate:fresh --force` mit
  `DB_CONNECTION=mysql` gegen diese DB ausgeführt — **alle** 53
  Migrationen des Projekts (inkl. der neuen `dog_attachments`-Migration)
  liefen fehlerfrei durch. Container danach gestoppt (`--rm`,
  selbstlöschend), die Postgres-Dev-DB war davon nicht betroffen
  (separat per `migrate:status` verifiziert: weiterhin auf Postgres, alle
  Migrationen inkl. der neuen `[3] Ran`).
- **`composer qa` (lint/Pint, stan/Larastan, compat-check/PHPCS,
  test/Pest) in der Docker-Umgebung:** **grün, Exit Code 0.**
  Pest: `1004 passed, 3 skipped` (die 3 Skips sind vorbestehende,
  dokumentierte Concurrency-Tests, die eine echte MVCC-DB statt SQLite
  brauchen — unabhängig von T01, siehe deren eigene Skip-Begründung).
  PHPStan: `[OK] No errors` nach Hinzufügen des Baseline-Eintrags (siehe
  Abweichung 2).
- **Manuelle Verifikation der Akzeptanzkriterien** (Tinker, in
  Transaktion, danach `rollBack()`, nichts persistiert):
  - `Dog::attachments()->count()` nach Anlage zweier Attachments über die
    Factory → `2` (korrekt).
  - `$attachment->dog->is($dog)` → `true` (Relation funktioniert in beide
    Richtungen).
  - `DogAttachmentPolicy::create()`: Admin `true`, Trainer `true`,
    Customer `false`.
  - `DogAttachmentPolicy::delete()`: Admin `true`, **ein anderer Trainer
    als der (fiktive) Uploader** `true` (keine Eigentümerschaftsprüfung,
    wie gefordert), Customer `false`.

## Offene Punkte für T02

- T02 benötigt `DogAttachment`, `DogAttachmentPolicy` und
  `DogAttachmentFactory` — alle drei sind vorhanden und funktionsfähig.
- Die Skeptiker-`verification.md` weist für T02 (nicht T01) auf eine
  falsche Zeilenangabe hin: `tasks.md` T02 Punkt 7 nennt
  `DogController.php:288-297` für den `$dog->load([...])`-Aufruf in
  `overview()`; tatsächlich liegt dieser bei `DogController.php:281-292`
  (Zeilen 288-297 liegen größtenteils bereits im anschließenden
  Kommentarblock zur N+1-Problematik). Das betrifft ausschließlich T02
  und wurde hier nur zur Weitergabe dokumentiert, nicht korrigiert (keine
  Spec-Änderung durch `dev-php`).
- Keine weiteren Blocker aus T01-Sicht erkennbar.
