# Review: T03

**Gesamtempfehlung:** ok

## Muss (blockiert Abnahme)
(keine)

## Sollte (vor Merge erledigen, kann diskutiert werden)

- **[Lesbarkeit]** `backend/app/Http/Requests/UpdateAnamnesisTemplateRequest.php:36-46`:
  `rules()` überschreibt gezielt vier Schlüssel (`name`,
  `questions.*.id`, `questions.*.questionText`, `questions.*.questionType`),
  lässt aber den Schlüssel `questions` selbst unverändert von
  `AnamnesisTemplatePayload::rules()` (`['array', 'max:100']`, ohne
  `sometimes`) übernehmen — die alte Fassung hatte hier explizit
  `['sometimes', 'array']`. Das Verhalten ist korrekt (nicht-implizite
  Regeln wie `array`/`max` werden von Laravel ohnehin nur geprüft, wenn
  der Schlüssel im Input vorhanden ist; empirisch mit `vendor/bin/pest
  --filter AnamnesisTemplateApiTest` bestätigt: alle 38 Tests inkl. der
  Fälle ohne `questions`-Schlüssel grün), aber der Docblock
  (Zeilen 24-33) erklärt nur die vier tatsächlich überschriebenen
  Schlüssel, nicht, warum `questions` selbst trotz Wegfalls von
  `sometimes` weiterhin optional bleibt. Für die nächste Person, die das
  liest (z. B. im Vergleich zur alten Fassung über `git blame`), ist das
  ein nicht ganz offensichtlicher Punkt. Vorschlag: ein Satz im Docblock
  ergänzen, z. B. "`questions` selbst muss nicht auf `sometimes`
  gesetzt werden, da `array`/`max` ohnehin nur bei vorhandenem Schlüssel
  greifen".

## Könnte (optional, Verbesserung)

- **[Stil]** `backend/app/Support/AnamnesisTemplatePayload.php:19`:
  `mapQuestion()` ist `public static`, obwohl sie aktuell nur von
  `mapToAttributes()` (intern) und `UpdateAnamnesisTemplateRequest`
  (extern) aufgerufen wird. Das ist für den aktuellen Bedarf notwendig
  und sachlich gerechtfertigt (kein Vorschlag zur Änderung) — lediglich
  als Hinweis für künftige Erweiterungen: Sollte die Methode später noch
  an weiteren Stellen gebraucht werden, lohnt sich ein kurzer Blick, ob
  sie dann ggf. noch zusätzliche Fälle abdecken muss (z. B. Validierung
  von `id` selbst), was aktuell bewusst nicht ihre Aufgabe ist.

## Lob

- Die bewusste Abweichung vom `design.md`-Codebeispiel für
  `UpdateAnamnesisTemplateRequest::rules()` ist sachlich korrekt und gut
  belegt: Ich habe unabhängig nachvollzogen, dass eine 1:1-Übernahme von
  `AnamnesisTemplatePayload::rules()` (mit `name => required`, ohne
  `questions.*.id`-Regel, mit `questions.*.questionText/questionType =>
  required`) tatsächlich mehrere bestehende Tests gebrochen hätte, u. a.
  `it('trainer can add new questions when updating template')` (Zeile
  253, kein `name` im Payload) und mehrere weitere
  `questions`-Sync-Tests, die kein `name`-Feld senden
  (`backend/tests/Feature/AnamnesisTemplateApiTest.php:287,321,347,365`).
  Das Fehlen einer eigenen Regel für `questions.*.id` hätte das
  `id`-Feld aus `validated()` entfernt und damit
  `syncQuestions()`/die Update-per-`id`-Semantik zerstört. Die Lösung
  (gemeinsame Basis + vier gezielte Overrides) trifft die
  Architektur-Intention von `design.md` Teil A, Entscheidung 4 (DRY,
  gemeinsame Validierungsquelle) weiterhin gut: fünf der neun
  Regel-Schlüssel (`description`, `questions`, `questions.*.options`,
  `questions.*.options.*`, `questions.*.isRequired`, `questions.*.order`)
  kommen unverändert aus der Basisklasse, nur die vier für das
  Partial-Update-Verhalten wirklich unterschiedlichen Schlüssel werden
  überschrieben — das unterläuft den Zweck der gemeinsamen Klasse nicht,
  sondern setzt die im `design.md` selbst eingeräumte Freiheit
  ("Detailentscheidung bleibt `dev-php` überlassen") sinnvoll um.
- `mapQuestion()` als zusätzliche, nicht explizit geforderte
  Hilfsmethode ist eine saubere, notwendige Extraktion: Ohne sie müsste
  das camelCase→snake_case-Mapping einer einzelnen Frage entweder in
  `UpdateAnamnesisTemplateRequest` dupliziert oder ein Closure aus
  `mapToAttributes()` wiederverwendet werden, was die `trainer_id`/
  `is_default`-Unabhängigkeit der Support-Klasse nicht beeinträchtigt.
  Public ist hier korrekt, weil die Methode klassenübergreifend gebraucht
  wird.
- Verifiziert: Kein verbleibender Codepfad liest `isDefault`/`is_default`
  schreibend aus einem Request-Body. `grep -rn "isDefault\|is_default"
  backend/app --include=*.php` zeigt außerhalb der Doc-Kommentare nur
  Lesefilter in `AnamnesisTemplateController::index()` (Zeilen 37, 42,
  52-53), das `@property`/`$fillable`/Cast in `AnamnesisTemplate.php`,
  die Policy-Prüfung (`AnamnesisTemplatePolicy.php:29`) und die
  Resource-Ausgabe (`AnamnesisTemplateResource.php:25`) — alles
  Lesepfade, kein Schreibpfad aus einem Request mehr. `store()`/`update()`
  im Controller übernehmen `$request->validatedSnakeCase()` unverändert
  1:1 in `AnamnesisTemplate::create()`/`->update()`, ohne zusätzliches
  `is_default`-Handling.
- `questions.max:100`-Regel korrekt in der gemeinsamen Basis verankert
  (`AnamnesisTemplatePayload.php:36`) und wirkt dadurch automatisch auch
  auf `PUT` (keine Override auf den `questions`-Schlüssel selbst in
  `UpdateAnamnesisTemplateRequest`), exakt wie in `design.md` Teil A,
  Entscheidung 2 gefordert ("in beiden Richtungen"). Der laut
  Akzeptanzkriterium geforderte Test für `POST` mit >100 Fragen ist
  vorhanden und grün (`AnamnesisTemplateApiTest.php:166`,
  `assertJsonValidationErrors(['questions'])`).
- PHP-8.2-Konformität und Projektkonventionen bestätigt: `declare(strict_types=1)`
  in der neuen Datei, `self::mapQuestion(...)` nutzt First-Class-Callable-
  Syntax (PHP 8.1, laut `CLAUDE.md` 4.1 erlaubt), kein 8.3/8.4-Feature.
  Lokal verifiziert: `vendor/bin/pint --test`, `vendor/bin/phpstan
  analyse --memory-limit=1G` und `vendor/bin/phpcs --standard=
  .phpcs-baseline.xml` (testVersion 8.2) auf allen drei geänderten/neuen
  Dateien grün, `vendor/bin/pest --filter AnamnesisTemplateApiTest` 38/38
  grün. Stil passt zum Precedent `App\Support\DunningFeeSchedule`
  (stateless, statische Methoden, ausführlicher Klassen-Docblock mit
  Design-Begründung).

## Hinweis (kein Finding, nur Kontext)

- `backend/tests/Feature/AnamnesisTemplateApiTest.php` enthält zum
  Zeitpunkt dieses Reviews zusätzliche, **uncommittete** Testfälle
  (`git status` zeigt die Datei als `M`), die über die drei in
  `task-T03.notes.md` dokumentierten permanenten Tests hinausgehen (u. a.
  Grenzfall „genau 100 Fragen“ und „>100 Fragen auch bei `PUT`
  abgelehnt“). Das ist vermutlich die parallele Arbeit des
  Tester-Agents und kein Teil dieses Commits — wird hier nur der
  Vollständigkeit halber erwähnt, da es meine Verifikation (Pest-Lauf)
  beeinflusst hat, ist aber kein Befund zu T03 selbst.
