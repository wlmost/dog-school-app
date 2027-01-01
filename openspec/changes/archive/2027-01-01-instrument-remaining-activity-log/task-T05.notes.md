# Task T05 — Instrumentierungs-Tests: DogAttachment, TrainingAttachment

## Umgesetzt

Zwei neue Feature-Test-Dateien unter `backend/tests/Feature/Domain/ActivityLog/`:

- `DogAttachmentActivityLogTest.php`
- `TrainingAttachmentActivityLogTest.php`

Beide Dateien folgen exakt dem in T03/T04 etablierten Muster
(`AnnouncementActivityLogTest.php` / `TrainingLogActivityLogTest.php`):

- `uses(RefreshDatabase::class)` + `uses()->group('domain', '<feature>')`
  (zweite Group je Model in Kebab-Case-Singular: `dog-attachment`,
  `training-attachment`).
- Je drei Standard-Tests pro Model (`create`/`update`/`delete`), kein
  `restore`/`forceDelete`-Fall, da keines der beiden Models
  `SoftDeletes` nutzt (per `grep -rl "use SoftDeletes"
  backend/app/Models/DogAttachment.php backend/app/Models/TrainingAttachment.php`
  bestätigt — keine Treffer).
- Assertions filtern nach `subject_type` + `subject_id` (zusätzlich
  `action` beim Update-/Delete-Fall), analog zum T03/T04-Vorbild.
- Update-Test prüft je Model zusätzlich, dass `changes` nur das
  tatsächlich geänderte Feld enthält (`not->toHaveKey('uploaded_at')`
  als unverändertes Vergleichsfeld): geändert wird jeweils `file_name`.

Beide bestehenden Factories (`DogAttachmentFactory`,
`TrainingAttachmentFactory`) existierten bereits vollständig
(`file_type`/`file_path`/`file_name`/`uploaded_at` + Beziehungs-FK über
`Dog::factory()` bzw. `TrainingLog::factory()`) und decken alle
benötigten Fälle über `create([...])`-Overrides ab — keine neuen
Factory-States nötig.

## Zusätzlicher Nachweis: Nur Metadaten, kein Dateiinhalt im `changes`-Feld

Vierter Test je Datei (`'speichert nur die datei-metadaten und nicht
den dateiinhalt im changes-feld wenn ein …-attachment angelegt wird'`):
verifiziert explizit, dass der `created`-Log-Eintrag ausschließlich die
Metadaten-Spalten enthält.

- `App\Observers\ActivityLogObserver::created()`
  (`backend/app/Observers/ActivityLogObserver.php:31-34`) übergibt beim
  `created`-Event `$model->getAttributes()` — das sind exakt die
  Spalten des Models (`id`, FK-Spalte, `file_type`, `file_path`,
  `file_name`, `uploaded_at`, `created_at`, `updated_at`). Weder
  `DogAttachment` noch `TrainingAttachment` besitzen eine Spalte für
  den tatsächlichen Dateiinhalt (verifiziert gegen
  `backend/app/Models/DogAttachment.php:39-45` und
  `backend/app/Models/TrainingAttachment.php:36-42` — `$fillable`
  enthält in beiden Fällen nur die fünf Metadatenfelder plus
  implizite `id`/Timestamps).
- Der Test prüft zusätzlich per `array_keys($entry->changes)` +
  `toEqualCanonicalizing(...)` die exakte Menge der erwarteten
  Metadaten-Schlüssel und explizit `not->toHaveKey('file_content')` /
  `not->toHaveKey('content')` als Negativ-Beweis — auch wenn kein
  solches Attribut je existiert hat, macht das den beabsichtigten
  Befund (keine Binärdaten im Audit-Log) für künftige Leser des Tests
  ausdrücklich sichtbar, statt implizit aus der Abwesenheit zu
  schließen.
- Laut Aufgabenstellung (`tasks.md` T05) ist dies ein reiner
  Nachweis-Testfall — keine neue Implementierung war nötig oder
  vorgenommen worden.

## Entscheidungen / Annahmen

- Geändertes Feld im Update-Test bewusst `file_name` (statt
  `file_path` oder `file_type`) gewählt — neutral, löst keine
  Scope-/Geschäftslogik aus (`scopeImages`/`scopeVideos`/
  `scopeDocuments` filtern über `file_type`, nicht über `file_name`).
- Für den Metadaten-Nachweis-Test wurden `file_path`/`file_name` in
  `create([...])` explizit auf einen deterministischen, lesbaren Wert
  überschrieben (statt Faker-Zufallswerte), damit die
  `toHaveKey('file_path', '…')`-Assertion einen konkreten,
  nachvollziehbaren String prüft statt eines beliebigen Faker-Strings.

## Abweichungen vom Vorbild

Keine strukturelle Abweichung. Einzige inhaltliche Erweiterung ist der
vierte, in T05 explizit geforderte Metadaten-Nachweis-Test pro Datei,
der in T03 keine Entsprechung hat (dort war kein Model mit
Datei-Attachment-Charakter betroffen). Analog zum Redaktions-Nachweis
aus T04, nur mit umgekehrter Fragestellung (was landet *nicht* im
Log, statt was landet unredigiert im Log).

## QA-Lauf

`docker compose exec php composer qa` — vollständig grün (Exit-Code 0):

- Pint: `PASS`
- PHPStan: `[OK] No errors`
- PHPCS compat-check: keine Ausgabe = keine Verstöße
- Pest: `3 skipped, 1132 passed (3550 assertions)` — die 3 `skipped`
  sind die bereits bekannten, von dieser Task unabhängigen
  MVCC-Concurrency-Tests (`WARN`, siehe
  `InvoiceDunningRecorderConcurrencyTest`/
  `InvoicePaymentRecorderConcurrencyTest`), die unter SQLite bewusst
  übersprungen werden. Keine bestehenden Tests gebrochen (1124 → 1132
  passed, +8 neue Tests aus dieser Task: 4 `DogAttachment` + 4
  `TrainingAttachment`). Beide neuen Dateien sind im Lauf als
  `PASS Tests\Feature\Domain\ActivityLog\DogAttachmentActivityLogTest`
  und `PASS Tests\Feature\Domain\ActivityLog\TrainingAttachmentActivityLogTest`
  sichtbar.

## Akzeptanzkriterien

- [x] Für beide Models: `create`/`update`/`delete` abgedeckt.
- [x] `composer qa` läuft fehlerfrei.
