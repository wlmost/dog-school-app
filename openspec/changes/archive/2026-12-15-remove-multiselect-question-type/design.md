## Context

Verifizierte Codestellen (per Read/Grep selbst gelesen, Stand 2026-12-15 —
siehe auch `openspec/triage/20261215-1413-anamnesis-multiselect-unsupported.md`
für die vollständige Erst-Verifikation durch den Triage-Agenten):

- `backend/database/migrations/2025_12_22_184952_create_anamnesis_questions_table.php:14-26`
  — `Schema::create('anamnesis_questions', ...)`: `$table->id()`,
  `foreignId('template_id')->constrained('anamnesis_templates')->onDelete('cascade')`,
  `text('question_text')`, `enum('question_type', ['text', 'textarea',
  'select', 'multiselect', 'checkbox', 'radio', 'file'])` (**nicht**
  nullable, kein Default), `json('options')->nullable()`,
  `boolean('is_required')->default(false)`, `integer('order')->default(0)`,
  `timestamps()`, Indizes auf `template_id` und `order`. Diese Datei wird
  **nicht** editiert (bereits deployed).
- `backend/app/Support/AnamnesisTemplatePayload.php:37` —
  `'questions.*.questionType' => ['required', 'string',
  'in:text,textarea,select,multiselect,checkbox,radio,file']`. Wird von
  `StoreAnamnesisTemplateRequest::rules()` (`backend/app/Http/Requests/StoreAnamnesisTemplateRequest.php:27`,
  reine Delegation, kein eigener String) und von
  `AnamnesisTemplateImportParser::parse()`
  (`backend/app/Services/AnamnesisTemplateImportParser.php:54`,
  `Validator::make($decoded, AnamnesisTemplatePayload::rules())`) direkt
  verwendet — beide Call-Sites sind durch eine Änderung an dieser einen
  Stelle automatisch mit abgedeckt, kein separater Task nötig.
- `backend/app/Http/Requests/UpdateAnamnesisTemplateRequest.php:46` —
  `$rules['questions.*.questionType'] = ['required_with:questions',
  'string', 'in:text,textarea,select,multiselect,checkbox,radio,file'];`
  — eigener, dupliziert geschriebener `in:`-String (nicht über
  `AnamnesisTemplatePayload::rules()` bezogen, weil die Update-Variante
  `required_with:questions` statt `required` braucht).
- `backend/app/Models/AnamnesisQuestion.php:84-87` —
  `isMultipleChoice(): bool { return in_array($this->question_type,
  ['radio', 'checkbox', 'select']); }` — `multiselect` fehlt hier bereits
  heute; diese Methode wird durch diesen Change **nicht** geändert (sie
  ist nach Entfernen von `multiselect` aus der Enum ohnehin konsistent —
  `multiselect` kann als `question_type`-Wert gar nicht mehr vorkommen).
- `backend/database/factories/AnamnesisQuestionFactory.php:20,26` —
  `fake()->randomElement(['text', 'textarea', 'select', 'radio',
  'checkbox'])`, nutzt `multiselect` nirgends — keine Änderung nötig.
- `backend/tests/Feature/AnamnesisTemplateApiTest.php:742-759` —
  bestehender Test `'validates question types'` sendet
  `questionType: 'invalid-type'` gegen `POST` und erwartet
  `assertStatus(422)->assertJsonValidationErrors(['questions.0.questionType'])`.
  Dient als direktes Vorbild für den neuen `multiselect`-Testfall.
  `grep -rn "multiselect" backend/tests` liefert keine Treffer — keine
  bestehende Testabdeckung, die angepasst werden müsste.
- `backend/docs/api-anamnesis.md:58` — Beispiel-Payload für
  `POST /anamnesis-templates` dokumentiert
  `"questionType": "text|textarea|select|multiselect|checkbox|radio|file, required"`.
  Einzige Doku-Fundstelle (`grep -rln "multiselect" openspec/specs`
  liefert keine Treffer — der Wert ist in keinem archivierten Spec-Delta
  dokumentiert).
- `grep -rn "multiselect" frontend/src` liefert **keine Treffer** —
  bestätigt die Triage-Aussage, dass das Frontend den Wert nie
  referenziert (weder TS-Union-Type noch Kommentar). Kein Frontend-Task.
- `backend/phpunit.xml` — `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`
  für die Testsuite (`composer test`/`pest`). Die neue Migration muss
  also zusätzlich zu MySQL/Postgres auch auf SQLite laufen, da genau
  dieser Treiber bei jedem Testlauf verwendet wird.
- Precedents für Enum-Wertebereichs-Änderungen mit Treiber-Switch
  (bereits im Repo vorhanden, alle für das **Hinzufügen** eines Werts —
  dieser Change ist der erste **Entfernungs**-Fall):
  - `backend/database/migrations/2026_01_03_144125_add_open_group_to_course_type_enum.php`
    — einfachster Fall: `mysql` → `MODIFY COLUMN ... ENUM(...)`,
    `pgsql` → `DROP CONSTRAINT IF EXISTS` + `ADD CONSTRAINT ... CHECK
    (... IN (...))`, kein SQLite-Zweig (Kommentar: "SQLite: ENUM ist als
    VARCHAR gespeichert, keine Constraint-Änderung nötig" — dieser Fall
    hatte aber keine SQLite-CHECK-Constraint auf der betroffenen Spalte
    zu beachten).
  - `backend/database/migrations/2026_08_12_130001_add_reminded_status_to_invoices_table.php`
    und `backend/database/migrations/2026_05_04_110001_add_cancellation_requested_status_to_bookings_table.php`
    — vollständigster Präzedenzfall inkl. SQLite-Zweig: SQLite kennt
    kein `ALTER COLUMN`, daher Tabellen-Neuanlage über eine private
    `recreateTableSqlite()`-Methode (neue Tabelle mit Ziel-Enum anlegen,
    Daten per `INSERT INTO ... SELECT * FROM ...` kopieren, alte Tabelle
    droppen, neue umbenennen, Indizes manuell neu anlegen — Reihenfolge
    der Spalten in `SELECT *` muss exakt der `Schema::create()`-Spalten-
    reihenfolge entsprechen). `down()` spiegelt `up()`, inklusive einem
    `UPDATE`, das zuvor auf den neuen Wert gesetzte Zeilen vor dem
    Zurückbauen auf einen alten Wert zurücksetzt (bei einer
    Werte-**Hinzufügung** nötig, bei dieser Werte-**Entfernung** in
    `down()` nicht — siehe Entscheidung 2 unten).

## Goals / Non-Goals

**Goals:**
- `multiselect` ist nach diesem Change in der DB-Enum, in beiden
  Server-seitigen Validierungen und in der API-Dokumentation nicht mehr
  als gültiger `questionType` vorhanden.
- Die Migration läuft fehlerfrei und reversibel (`down()`) auf allen drei
  im Projekt genutzten Treibern: MySQL (Demo/Produktion), PostgreSQL
  (lokale Docker-Entwicklung) und SQLite (Testsuite).
- Die im User-Entscheid getroffene Annahme "keine Bestandsdaten mit
  `multiselect`" wird zur Migrationslaufzeit aktiv geprüft, nicht nur
  dokumentiert — ein Fehlschlag der Annahme führt zu einem harten
  Migrationsabbruch, nicht zu stillem Datenverlust.

**Non-Goals:**
- Keine Implementierung von `multiselect` als eigenständiger Fragetyp
  (explizite User-Entscheidung, siehe `proposal.md`/Triage).
- Keine Änderung an `checkbox`-Verhalten, `AnamnesisQuestion::isMultipleChoice()`
  oder irgendeinem Frontend-Code — es gibt nichts zu entfernen (siehe
  Context, Grep-Ergebnis).
- Keine Datenmigration/-bereinigung von Bestandszeilen — die Vorab-Prüfung
  in der Migration ersetzt eine Bereinigungslogik, weil laut User-Vorgabe
  keine solchen Zeilen existieren sollen (wird zur Laufzeit verifiziert,
  nicht vorausgesetzt).

## Decisions

### Entscheidung 1 — Neue Migration statt Edit der bestehenden Datei

`backend/database/migrations/2025_12_22_184952_create_anamnesis_questions_table.php`
ist bereits in Demo/Produktion deployed (Migrationsdatum 2025-12-22,
deutlich vor dem aktuellen Stand) — ein nachträgliches Editieren würde auf
Umgebungen, die die Migration bereits ausgeführt haben, ignoriert, auf
frischen Installationen aber ein anderes Schema erzeugen als auf
bestehenden. Stattdessen: eine neue Migration
`backend/database/migrations/<ts>_remove_multiselect_from_anamnesis_questions_question_type.php`,
die den Enum-Wertebereich der bereits existierenden Spalte ändert.
`<ts>` wird von `dev-php` beim Implementieren auf den tatsächlichen
Erstellungszeitpunkt gesetzt (Laravel-Konvention `YYYY_MM_DD_HHMMSS`,
muss nach `2026_12_14_100000_create_anamnesis_template_shares_table.php`
liegen, der aktuell letzten Migration im Verzeichnis).

### Entscheidung 2 — Treiber-Switch (DB-kritisch, MySQL-/Postgres-/SQLite-Kompatibilität)

Analog zu den drei Context-Precedents, aber für eine **Entfernung** statt
Hinzufügung eines Enum-Werts:

```php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OLD_TYPES = ['text', 'textarea', 'select', 'multiselect', 'checkbox', 'radio', 'file'];
    private const NEW_TYPES = ['text', 'textarea', 'select', 'checkbox', 'radio', 'file'];

    public function up(): void
    {
        $this->abortIfMultiselectRowsExist();

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $this->recreateTableSqlite(self::NEW_TYPES);

            return;
        }

        if ($driver === 'pgsql') {
            $prefix = DB::getTablePrefix();
            DB::statement("ALTER TABLE \"{$prefix}anamnesis_questions\" DROP CONSTRAINT IF EXISTS {$prefix}anamnesis_questions_question_type_check");
            DB::statement("ALTER TABLE \"{$prefix}anamnesis_questions\" ADD CONSTRAINT {$prefix}anamnesis_questions_question_type_check CHECK (question_type IN ('text','textarea','select','checkbox','radio','file'))");

            return;
        }

        // MySQL / MariaDB
        $prefix = DB::getTablePrefix();
        DB::statement(
            "ALTER TABLE `{$prefix}anamnesis_questions` MODIFY COLUMN question_type
             ENUM('text','textarea','select','checkbox','radio','file') NOT NULL"
        );
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $this->recreateTableSqlite(self::OLD_TYPES);

            return;
        }

        if ($driver === 'pgsql') {
            $prefix = DB::getTablePrefix();
            DB::statement("ALTER TABLE \"{$prefix}anamnesis_questions\" DROP CONSTRAINT IF EXISTS {$prefix}anamnesis_questions_question_type_check");
            DB::statement("ALTER TABLE \"{$prefix}anamnesis_questions\" ADD CONSTRAINT {$prefix}anamnesis_questions_question_type_check CHECK (question_type IN ('text','textarea','select','multiselect','checkbox','radio','file'))");

            return;
        }

        // MySQL / MariaDB
        $prefix = DB::getTablePrefix();
        DB::statement(
            "ALTER TABLE `{$prefix}anamnesis_questions` MODIFY COLUMN question_type
             ENUM('text','textarea','select','multiselect','checkbox','radio','file') NOT NULL"
        );
    }

    /**
     * Guard against the User-bestätigte Annahme being wrong: abort the
     * migration instead of truncating/rejecting rows silently if any
     * `multiselect` row exists on the target database.
     */
    private function abortIfMultiselectRowsExist(): void
    {
        $count = DB::table('anamnesis_questions')->where('question_type', 'multiselect')->count();

        if ($count > 0) {
            throw new \RuntimeException(
                "Migration aborted: {$count} anamnesis_questions row(s) still use question_type='multiselect'. ".
                'The removal of this enum value assumes no such rows exist (see proposal.md). '.
                'Resolve these rows manually (e.g. convert to checkbox) before re-running this migration.'
            );
        }
    }

    /**
     * SQLite does not support ALTER COLUMN / CHECK constraint changes on
     * an existing enum-backed VARCHAR column — recreate the table instead.
     *
     * @param  list<string>  $questionTypes
     */
    private function recreateTableSqlite(array $questionTypes): void
    {
        DB::statement('PRAGMA foreign_keys = OFF');

        $prefix = DB::getTablePrefix();

        Schema::create('anamnesis_questions_new', function (Blueprint $table) use ($questionTypes) {
            $table->id();
            $table->foreignId('template_id')->constrained('anamnesis_templates')->onDelete('cascade');
            $table->text('question_text');
            $table->enum('question_type', $questionTypes);
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->integer('order')->default(0);
            $table->timestamps();
        });

        DB::statement("INSERT INTO \"{$prefix}anamnesis_questions_new\" SELECT * FROM \"{$prefix}anamnesis_questions\"");

        Schema::drop('anamnesis_questions');
        Schema::rename('anamnesis_questions_new', 'anamnesis_questions');

        Schema::table('anamnesis_questions', function (Blueprint $table) {
            $table->index('template_id');
            $table->index('order');
        });

        DB::statement('PRAGMA foreign_keys = ON');
    }
};
```

**Kompatibilitäts-Begründung (`CLAUDE.md` Abschnitt 4.2):** kein
`$table->jsonb()`, kein Postgres-`RETURNING`/`ON CONFLICT`, keine
MySQL-Backticks in Postgres-Zweigen (dort Doppel-Anführungszeichen für
Identifier) — der Treiber-Switch über `DB::getDriverName()` entspricht
exakt dem bereits dreifach im Repo etablierten Muster. Der genaue
Postgres-Constraint-Name (`{prefix}anamnesis_questions_question_type_check`)
folgt Laravels Standard-Namenskonvention für CHECK-Constraints aus
`enum()`-Spalten (`{table}_{column}_check`), analog zu den drei
Precedents — **muss von `dev-php` real gegen eine lokale
Postgres-Instanz verifiziert werden** (`php artisan migrate` +
Introspektion des tatsächlichen Constraint-Namens, z. B. via
`\d anamnesis_questions` in `psql`), falls Laravel/Doctrine einen
abweichenden Namen vergeben haben sollte. Der Code-Block oben ist ein
**Entwurf**, keine verifizierte Tatsache — siehe Halluzinations-Schutz-
Pflicht für `dev-php`.

Der obige Code ist eine **Entwurfs-Vorlage** für `dev-php`, keine
copy-paste-fertige Lösung — insbesondere der `abortIfMultiselectRowsExist()`-
Guard und die exakten Constraint-/Tabellennamen sind vor dem Commit real
gegen alle drei Treiber zu verifizieren (siehe Akzeptanzkriterien in
`tasks.md`/T01).

### Entscheidung 3 — Keine Daten-Migration, aber eine Laufzeit-Absicherung statt stiller Annahme

Der User hat ausgeschlossen, dass Bestandsdaten mit
`question_type = 'multiselect'` existieren. Diese Aussage ist **nicht aus
dem Code heraus beweisbar** (nur per DB-Abfrage beim jeweiligen Hoster zu
verifizieren, siehe Triage, Abschnitt "Risikohinweise"). Statt die Annahme
stillschweigend vorauszusetzen (z. B. durch eine Migration, die
`multiselect`-Zeilen kommentarlos auf einen anderen Wert umschreibt oder
— schlimmer — durch MySQL stillschweigend auf einen leeren String
trunkieren lässt), prüft `abortIfMultiselectRowsExist()` die Annahme aktiv
und bricht mit einer klaren Fehlermeldung ab, falls sie nicht zutrifft.
Das verschiebt das Risiko von "unbemerkter Datenverlust in Produktion" zu
"sichtbarer Migrationsfehler, der vor dem Deployment eine manuelle
Entscheidung erzwingt" — konsistent mit der Anforderung aus dem Auftrag,
die Annahme zu dokumentieren statt vorauszusetzen.

### Entscheidung 4 — Gemeinsame Werteliste statt zweier String-Duplikate (DRY, im Scope)

`AnamnesisTemplatePayload` bekommt eine neue, **untypisierte** Konstante
(bewusst kein `const string QUESTION_TYPES = ...` — Typed Class Constants
sind laut `CLAUDE.md` Abschnitt 4.1 ein PHP-8.3-Feature und im
Anwendungscode verboten, der Mindest-Ziel ist PHP 8.2):

```php
class AnamnesisTemplatePayload
{
    public const QUESTION_TYPES = 'text,textarea,select,checkbox,radio,file';

    public static function rules(): array
    {
        return [
            // ...
            'questions.*.questionType' => ['required', 'string', 'in:'.self::QUESTION_TYPES],
            // ...
        ];
    }
}
```

`UpdateAnamnesisTemplateRequest::rules()` referenziert dieselbe Konstante
statt den String erneut auszuschreiben:

```php
$rules['questions.*.questionType'] = ['required_with:questions', 'string', 'in:'.AnamnesisTemplatePayload::QUESTION_TYPES];
```

Diese Konsolidierung bleibt **im Scope** dieses Changes, weil beide
Dateien ohnehin editiert werden müssen, um `multiselect` zu entfernen —
sie fügt keine zusätzliche Datei und keinen zusätzlichen Task hinzu,
sondern vermeidet, dass künftig wieder zwei Stellen synchron gehalten
werden müssen (der ursprüngliche Bug — `multiselect` in der Enum, aber
nie implementiert — wäre mit einer einzigen Quelle für gültige Werte
leichter als Inkonsistenz aufgefallen).

## Risks / Trade-offs

- **DB-kritisch (Haupt-Risiko):** Eine Enum-Wert-Entfernung ist
  destruktiver als die bisher im Repo vorhandenen Precedents (die alle
  Werte **hinzufügen**, niemals entfernen). Mitigiert durch den
  Laufzeit-Guard (Entscheidung 3) und die Pflicht, die Migration real
  gegen MySQL, Postgres **und** SQLite zu testen (siehe `tasks.md`,
  Akzeptanzkriterien T01). Hinweis aus dem Vorgänger-Change
  (`add-anamnesis-template-sharing-and-json-import`, `task-T01.notes.md`):
  `docker-compose.mysql.yml` existiert trotz Referenz in `CLAUDE.md`
  Abschnitt 7.1 nicht im Repo (offene Triage
  `openspec/triage/20261215-...-missing-local-mysql-compose...` o. Ä.,
  bereits dokumentiert) — `dev-php` muss den MySQL-Lauf wie beim
  Vorgänger-Change über einen Ad-hoc-Container durchführen, nicht über
  das in `CLAUDE.md` genannte (aktuell fehlende) Compose-File.
- **Postgres-Constraint-Name unsicher:** Der angenommene Name
  `{prefix}anamnesis_questions_question_type_check` basiert auf der
  Namenskonvention der drei Context-Precedents, ist aber für **diese**
  Tabelle nicht selbst aus dem Code verifiziert (die Spalte wurde nie
  zuvor per `DB::statement()` angefasst). `dev-php` muss den tatsächlichen
  Namen vor dem Commit gegen eine echte Postgres-Instanz prüfen.
- **Reversibilität:** `down()` fügt `multiselect` wieder zur Enum hinzu,
  ohne jegliche Zeilen zu verändern (es gab und gibt laut Annahme keine).
  Ein `git revert` dieses Changes plus `php artisan migrate:rollback`
  stellt den ursprünglichen Zustand exakt wieder her.
- **Kein Frontend-Risiko:** Bestätigt durch Grep — keine Code-Stelle im
  Frontend muss angepasst werden.

## Migration Plan

1. Neue Migration ausrollen — läuft auf einer frischen Installation wie
   auf einer bestehenden (Guard greift nur, falls tatsächlich
   `multiselect`-Zeilen existieren; in beiden Fällen ohne solche Zeilen
   ist die Migration ein No-Op außer der Schema-Änderung).
2. Backend-Validierungsänderungen deployen (abwärtskompatibel für jeden
   Client außer einem, der aktiv `questionType: "multiselect"` sendet —
   siehe `proposal.md`, "Breaking Change").
3. Kein Frontend-Deploy nötig.
4. Rollback: `php artisan migrate:rollback` für diese eine Migration
   stellt `multiselect` als gültigen Enum-Wert wieder her; die
   Validierungsänderungen sind per `git revert` rückziehbar.

## Open Questions

Keine — der User hat beide in der Triage gestellten Rückfragen
(Lösungsrichtung, Bestandsdaten-Annahme) bereits beantwortet. Verbleibende
technische Unsicherheiten (exakter Postgres-Constraint-Name, MySQL-Test
ohne `docker-compose.mysql.yml`) sind keine offenen Produktentscheidungen,
sondern Implementierungs-Verifikationspunkte für `dev-php` (siehe Risks
und `tasks.md`-Akzeptanzkriterien).
