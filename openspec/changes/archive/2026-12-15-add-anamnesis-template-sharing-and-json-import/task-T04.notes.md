# T04 — `AnamnesisTemplateImportException` + `AnamnesisTemplateImportParser`

## Umsetzung

- `backend/app/Exceptions/AnamnesisTemplateImportException.php` (neu):
  `extends \RuntimeException`, keine eigenen Properties/Konstruktor —
  anders als der Präzedenzfall `InvoiceOverpaymentException` (der
  strukturierte Kontext-Properties trägt) genügt hier die reine
  Fehlermeldung, da der Controller (T05) sie 1:1 als HTTP-422-Body
  ausgibt und kein struktureller Kontext (ID, Beträge o. Ä.) existiert.
- `backend/app/Services/AnamnesisTemplateImportParser.php` (neu):
  `parse(UploadedFile $file): array`
  1. `json_decode($file->get(), true, 512, JSON_THROW_ON_ERROR)` in
     try/catch gegen `\JsonException` → bei Fehlschlag
     `AnamnesisTemplateImportException('Die Datei enthält kein gültiges
     JSON.')`. **Kein** `Storage::put()`/`move()` — ausschließlich
     `UploadedFile::get()` in den Speicher gelesen (Shared-Hosting-
     Restriktion, `CLAUDE.md` Abschnitt 3/4.3).
  2. `is_array($decoded)`-Check gegen reine JSON-Skalare (String, Zahl,
     Bool, `null` auf oberster Ebene) → eigene Exception-Message ("muss
     ein Objekt mit Vorlagendaten enthalten").
  3. `Validator::make($decoded, AnamnesisTemplatePayload::rules())`
     (aus T03) → bei `fails()` Exception mit
     `'Ungültige Vorlagendaten: '.$validator->errors()->first()`.
  4. Erfolg: `AnamnesisTemplatePayload::mapToAttributes($validator->validated())`
     (aus T03) — identisches snake_case-Ergebnis wie die bestehende
     `store()`-Pipeline.
- Kein `json_validate()`-Aufruf im Diff (PHP 8.3+, laut `CLAUDE.md`
  Abschnitt 4.1 verboten) — `composer compat-check` bestätigt dies
  (`[OK] No errors`, siehe unten).
- `backend/tests/Unit/Services/AnamnesisTemplateImportParserTest.php`
  (neu): 7 Pest-Tests, `uses(TestCase::class)` (Präzedenzfall
  `tests/Unit/Support/DunningFeeScheduleTest.php` — `Validator`-Facade
  braucht den gebooteten Container), `group('unit', 'anamnesis')`.
  Testet: ungültiges JSON-Syntax, reiner JSON-Skalar statt Objekt,
  JSON-Array ohne `name`-Feld, fehlendes `name`-Feld in einem
  objektartigen Payload, Frage ohne Pflichtfeld `questionText`,
  vollständiger Erfolgsfall mit zwei Fragen (inkl. `options`,
  `isRequired`-Default, `order`-Default), Erfolgsfall ohne `questions`
  (leeres Array im Ergebnis). Dateien werden über
  `UploadedFile::fake()->createWithContent(...)` mit echtem JSON-Inhalt
  erzeugt (nicht `UploadedFile::fake()->create()`, das nur Zufallsinhalt
  liefert und für JSON-Parsing-Tests ungeeignet wäre).

## Abweichungen von `design.md`

Keine. Die Implementierung folgt `design.md` Teil A, Entscheidung 5,
nahezu wörtlich (dort bereits als vollständiger Code-Entwurf enthalten).

## Entscheidungen / Unklarheiten

- `AnamnesisTemplateImportException` bekommt bewusst **keinen**
  strukturierten Konstruktor (anders als `InvoiceOverpaymentException`
  mit `invoiceId`/`attemptedAmount`/`remainingBalance`), da hier kein
  wiederverwendbarer Kontext existiert, der über die Freitext-Message
  hinausgeht — der Controller (T05) fängt die Exception ausschließlich,
  um `$e->getMessage()` als 422-Body auszugeben. `extends
  \RuntimeException` ohne Override ist also die vollständige
  Präzedenzfall-Anwendung für diesen einfacheren Fall.
- Die `is_array($decoded)`-Prüfung behandelt sowohl reine JSON-Skalare
  (`"text"`, `42`, `true`, `null`) als auch numerisch indizierte Arrays
  (`["a","b","c"]`) nicht identisch: Skalare scheitern an
  `is_array()` direkt (eigene Message "muss ein Objekt enthalten"),
  numerisch indizierte Arrays bestehen den `is_array()`-Check, scheitern
  aber an der `Validator`-Regel `name` → `required` (generische Message
  "Ungültige Vorlagendaten: ..."). Beides ist laut `design.md` korrektes
  Verhalten (der Entwurf unterscheidet nicht zwischen diesen beiden
  Fällen); beide Pfade sind im Unit-Test separat abgedeckt.

## Verifikation der Akzeptanzkriterien

- [x] Ungültiges JSON (Syntaxfehler) → `AnamnesisTemplateImportException`
      mit Nachricht "kein gültiges JSON" — Test: "es wirft eine
      import-exception wenn die datei kein gültiges json enthält".
- [x] Valides JSON, aber falsches Schema (`name` fehlt) →
      `AnamnesisTemplateImportException` mit Validierungs-Detail —
      Tests: "... wenn das schema nicht passt" und "... json ein array
      ohne name-feld ist" (deckt sowohl objektartiges als auch
      indiziertes JSON ohne `name` ab).
- [x] Valides JSON im bekannten Schema → liefert Array mit `name`,
      `description`, `questions` im snake_case-Format, identisch zur
      bestehenden `store()`-Pipeline — Tests: "... liefert die
      gemappten attribute ..." (vollständiger Fall mit zwei Fragen,
      Werte per `expect(...)->toBe([...])` exakt geprüft) und "...
      liefert eine leere questions-liste ..." (Minimalfall ohne
      `questions`-Schlüssel im Input).
- [x] Kein Aufruf von `json_validate()` im Diff — verifiziert per
      `grep` (nur im PHPDoc-Kommentar als Negativ-Referenz erwähnt, kein
      Funktionsaufruf) und durch `composer compat-check` (`[OK] No
      errors`, Teil des grünen `composer qa`-Laufs unten).
- [x] Unit-Test deckt beide Fehlerfälle und den Erfolgsfall ab — 7 Tests,
      alle grün (s. u.).

## QA-Lauf (Docker-Umgebung, `backend/`)

```
docker compose exec php composer qa
```

Ergebnis: `lint` (Pint) grün, `stan` (Larastan) `[OK] No errors`,
`compat-check` (PHPCompatibility gegen PHP 8.2) `[OK] No errors`,
`test` (Pest) **935 passed, 3 skipped** (2926 assertions). Die 3
übersprungenen Tests sind unveränderte, vorbestehende
Concurrency-Tests, die laut eigenem Kommentar eine echte MVCC-Datenbank
benötigen (`task-T02.notes.md` eines anderen Change) — unabhängig von
T04.

Zusätzlich isoliert: `docker compose exec php vendor/bin/pest
tests/Unit/Services/AnamnesisTemplateImportParserTest.php` → 7/7 grün.

## Für T05 relevant (Abhängigkeit)

`AnamnesisTemplateImportParser::parse(UploadedFile $file): array` wirft
`AnamnesisTemplateImportException`, die T05 im `import()`-Controller-
Endpunkt fangen und als HTTP 422 mit `$e->getMessage()` beantworten
muss (siehe `design.md` Teil A, Entscheidung 5, letzter Absatz).
