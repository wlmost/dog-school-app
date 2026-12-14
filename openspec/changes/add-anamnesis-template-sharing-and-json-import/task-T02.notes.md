# T02: `AnamnesisTemplatePolicy` korrigieren — Notes

## Umsetzung

`backend/app/Policies/AnamnesisTemplatePolicy.php` vollständig ersetzt,
exakt nach der Vorgabe in `design.md`, Abschnitt "Pre-existing
Policy-Bugs — vollständige Korrektur":

- `viewAny(User $user): bool` → `true` für jeden authentifizierten
  Nutzer. Die Zeilenfilterung bleibt Aufgabe des Controllers
  (`AnamnesisTemplateController::index()`, unverändert gelassen — das ist
  explizit Scope von T08, siehe Teil B, Entscheidung 4).
- `view(User $user, AnamnesisTemplate $anamnesisTemplate): bool` → `true`
  wenn Admin, `is_default`, Eigentümer-Trainer, oder
  `$anamnesisTemplate->sharedWithTrainers()->where('trainer_id',
  $user->id)->exists()` — bewusst die Query-Builder-Variante statt
  `->sharedWithTrainers->contains($user)`, um kein Eager-Loading der
  kompletten Pivot-Relation zu erzwingen, wenn `view()` ohne vorheriges
  `load()` aufgerufen wird (z. B. aus `show()` vor dem `->load([...])`-
  Aufruf, oder aus `questions()`). Nutzt die in T06 bereits
  implementierte Relation (`backend/app/Models/AnamnesisTemplate.php:92`).
- `create(User $user): bool` → `$user->isAdminOrTrainer()` (existierende
  Helper-Methode, `backend/app/Models/User.php:116`, keine neue
  Rollenprüfung nötig).
- `update()`/`delete()` → Admin nur für eigene Default-Vorlagen
  (`trainer_id === null`), Trainer nur für eigene (`trainer_id ===
  $user->id`). `delete()` delegiert an `update()` (DRY, identische
  Eigentümerschaftsregel wie im Original schon für Trainer).

## Zusätzliche notwendige Korrektur außerhalb des Policy-Files

`backend/app/Models/AnamnesisTemplate.php`, Zeile 21: PHPDoc-Annotation
`@property int $trainer_id` → `@property int|null $trainer_id`
korrigiert. Grund: Die DB-Spalte ist seit jeher nullable
(`$table->foreignId('trainer_id')->nullable()...`,
`backend/database/migrations/2025_12_22_184934_create_anamnesis_templates_table.php:16`),
aber das Docblock behauptete fälschlich einen nicht-nullable `int`. Das
war bisher folgenlos, weil kein Codepfad `trainer_id === null` geprüft
hat. Larastan/PHPStan nimmt PHPDoc-Typen als bindend
(`treatPhpDocTypesAsCertain`) und meldete die neue, korrekte
`update()`-Prüfung (`$anamnesisTemplate->trainer_id === null`) als
"will always evaluate to false" — ein Fehlalarm, verursacht durch das
vorher falsche Docblock, nicht durch die neue Policy-Logik. Die
einzeilige Korrektur war nötig, um `composer stan` (Teil von `composer
qa`) grün zu bekommen, und macht das Docblock erstmals korrekt zur
tatsächlichen Schema-Realität (wichtig, weil T05 künftig aktiv
`trainer_id = null` für Admin-Default-Vorlagen setzen wird).

## Bestehende Tests angepasst (Konsequenz der Bugfixes)

`backend/tests/Feature/AnamnesisTemplateApiTest.php` enthielt mehrere
Tests, die das alte, fehlerhafte Verhalten als Soll-Zustand
festschrieben. Gemäß T02-Akzeptanzkriterium "Bestehende Tests ... bleiben
grün oder werden bewusst an das neue Soll-Verhalten angepasst" wurden
diese bewusst korrigiert (Datei liegt außerhalb der in T02 gelisteten
`Dateien`, die Anpassung ist aber direkte, im Akzeptanzkriterium
geforderte Konsequenz der Policy-Korrektur, kein Scope-Creep):

- `admin cannot list anamnesis templates` → `admin can list anamnesis
  templates` (`viewAny()` erlaubt jetzt Admin).
- `admin cannot view anamnesis template` → `admin can view any
  anamnesis template` (`view()` erlaubt jetzt Admin immer).
- `admin cannot create anamnesis template` → `admin can create
  anamnesis template` (`create()` nutzt jetzt `isAdminOrTrainer()`; die
  korrekte serverseitige Ableitung von `trainer_id`/`is_default` für
  Admin bleibt T05 vorbehalten, hier nur die Policy-Freigabe verifiziert,
  siehe T05-Akzeptanzkriterium "vorher 403 für Admin, siehe T02").
- `can view template details with questions` und `can get template
  questions ordered`: Template jetzt explizit mit `trainer_id =>
  $this->trainer->id` statt zufälligem Fremd-Trainer erzeugt — vorher
  funktionierten diese Tests nur zufällig wegen des `view()`-Bugs (jeder
  Trainer durfte jede Vorlage sehen); mit der Korrektur würde ein
  fremder, nicht freigegebener Zugriff jetzt korrekt mit 403 abgelehnt.

Alle anderen Tests der Datei (inkl. `admin cannot update template`,
`admin cannot delete template`, `trainer cannot update/delete other
trainers template`) blieben unverändert grün, da sie bereits mit
Fremd-Eigentümerschaft (`trainer_id !== null` bzw. `!== $user->id`)
arbeiten und von der Korrektur nicht betroffen sind.

## Verifikation der T02-Akzeptanzkriterien

Alle acht funktionalen Akzeptanzkriterien aus `tasks.md` wurden über
echte HTTP-Feature-Tests verifiziert:

1. **Admin: `GET /anamnesis-templates` → 200** — abgedeckt durch den
   angepassten Test `admin can list anamnesis templates`
   (`AnamnesisTemplateApiTest.php`).
2. **Admin: `GET /anamnesis-templates/{id}` → 200** — abgedeckt durch
   `admin can view any anamnesis template`.
3. **Admin: `PUT`/`DELETE` auf eigene Default-Vorlage → 200/204** —
   verifiziert über einen temporären Pest-Testlauf (`tests/Feature/
   _T02VerificationTest.php`, nach erfolgreicher Verifikation wieder
   gelöscht, da T13 die dauerhaften Policy-/Sharing-Tests anlegt):
   `admin can update own default template`, `admin can delete own
   default template` — beide grün (Template mit `trainer_id => null,
   is_default => true`).
4. **Admin: `PUT`/`DELETE` auf fremde Trainer-Vorlage → 403** —
   bestehender Test `admin cannot update template` (unverändert grün,
   `trainer_id` zeigt auf einen Trainer) sowie temporär verifiziert
   (`admin cannot update a foreign trainer template`); `admin cannot
   delete template` bestehend unverändert grün.
5. **Trainer A ohne Freigabe auf private Vorlage von Trainer B → 403**
   — temporär verifiziert (`trainer without share cannot view foreign
   private template`), grün.
6. **Trainer A mit Freigabe → 200** — temporär verifiziert (`trainer
   with share can view foreign private template`, via
   `$template->sharedWithTrainers()->attach(...)`), grün.
7. **Customer: private Trainer-Vorlage → 403, Default-Vorlage → 200** —
   temporär verifiziert (`customer cannot view private trainer
   template`, `customer can view default template`), beide grün.
8. **Trainer mit Freigabe darf nicht `PUT`/`DELETE` → 403** — temporär
   verifiziert (`shared trainer cannot update the foreign template via
   share`, `shared trainer cannot delete the foreign template via
   share`), beide grün.

Der temporäre Verifikations-Testlauf
(`vendor/bin/pest tests/Feature/_T02VerificationTest.php`) ergab 9/9
grün (10 Assertions), danach Datei gelöscht — sie war nie Teil des
Commits/Diffs (siehe `git status` nach Löschung: keine Spur, Datei war
untracked). Die dauerhafte Testabdeckung für genau diese Szenarien ist
laut `tasks.md` explizit Aufgabe von **T13**
(`AnamnesisTemplateAuthorizationTest.php`), nicht von T02 — dort sollten
diese Szenarien in persistenter Form nachgebildet werden.

## `index()`/`show()`/`update()`/`destroy()`-Kompatibilität geprüft

Der Controller ruft an allen vier Stellen nur `$this->authorize(...)`
auf und enthält keine eigene Kopie der alten (fehlerhaften)
Rollenprüfung — die rollenbasierte Zusatzfilterung in `index()`
(`backend/app/Http/Controllers/AnamnesisTemplateController.php:34-49`)
ist orthogonal zur Policy und bewusst unverändert gelassen (Scope von
T08). Kein Codepfad im Controller war von der Policy-Korrektur negativ
betroffen; die volle `composer qa`-Suite (lint, stan, compat-check,
pest) bestätigt das mit 912 grünen Tests (3 vorbestehende, unabhängige
Concurrency-Skips, siehe unten).

## QA-Lauf (Docker, `docker compose exec php composer qa`)

- `pint --test` (lint): grün.
- `phpstan analyse` (stan): grün nach der Docblock-Korrektur in
  `AnamnesisTemplate.php` (siehe oben).
- `phpcs --standard=.phpcs-baseline.xml` (compat-check): grün, keine
  PHP-8.3+-Konstrukte im Diff.
- `pest` (test): 912 passed, 3 skipped (WARN-Skips für
  `InvoiceDunningRecorderConcurrencyTest` /
  `InvoicePaymentRecorderConcurrencyTest` — vorbestehend, benötigen eine
  echte MVCC-DB statt SQLite, unabhängig von diesem Change).

## Offene Punkte / an nachfolgende Tasks

- Die eigentliche Sichtbarkeit freigegebener Vorlagen in der
  `index()`-Liste (Listen-Query-Erweiterung um `sharedWithTrainers`) ist
  **nicht** Teil von T02 und bewusst nicht angefasst — das ist T08.
  Entsprechend ist das T08-Akzeptanzkriterium "Trainer B sieht eine ihm
  freigegebene Vorlage ... in der Liste" durch T02 **nicht** abgedeckt
  und muss in T08 verifiziert werden.
- Die serverseitige Ableitung von `trainer_id`/`is_default` beim
  Admin-`store()` (aktuell setzt `StoreAnamnesisTemplateRequest::
  validatedSnakeCase()` weiterhin `trainer_id = $this->user()->id` auch
  für Admin, statt `null`) ist Aufgabe von T05
  (`createTemplateWithQuestions()`). T02 hat den `create()`-Policy-Zugriff
  für Admin bereits freigeschaltet (siehe angepasster Test oben); das
  korrekte Datenmodell-Ergebnis für Admin-erstellte Vorlagen ist erst ab
  T05 vollständig geprüft.
- Permanente, dauerhafte Testabdeckung für alle T02-Szenarien (Freigabe,
  Customer/Trainer-Zugriff) ist Aufgabe von T13.
