# T06 — `AnamnesisTemplate::sharedWithTrainers()`-Relation

## Ergebnis

Datei: `backend/app/Models/AnamnesisTemplate.php`

Neue Relation exakt wie in `design.md`, Teil B, Entscheidung 2,
vorgegeben:

```php
public function sharedWithTrainers(): BelongsToMany
{
    return $this->belongsToMany(
        User::class,
        'anamnesis_template_shares',
        'anamnesis_template_id',
        'trainer_id'
    )->withTimestamps();
}
```

Spaltenbelegung gegen die T01-Migration verifiziert
(`backend/database/migrations/2026_12_14_100000_create_anamnesis_template_shares_table.php`):
Pivot-Tabelle `anamnesis_template_shares`, Fremdschlüssel
`anamnesis_template_id` (lokaler Schlüssel von `AnamnesisTemplate`) und
`trainer_id` (Fremdschlüssel auf `users.id`) — passt 1:1 zu
`belongsToMany(User::class, 'anamnesis_template_shares',
'anamnesis_template_id', 'trainer_id')`.

Kein eigenes Pivot-Model angelegt (YAGNI, wie vorgegeben) — die
Pivot-Tabelle hat außer den beiden Fremdschlüsseln und Timestamps keine
eigenen Attribute.

Zusätzlich ergänzt (nicht explizit in der Task-Beschreibung gefordert,
aber Projektkonvention, siehe bestehende `@property-read`-Blöcke für
`trainer`/`questions`/`responses` in derselben Datei):
- `use Illuminate\Database\Eloquent\Relations\BelongsToMany;`-Import
- `@property-read Collection<int, User> $sharedWithTrainers` im
  Klassen-PHPDoc
- Kurzer Methoden-Kommentar, der den fachlichen Charakter der Relation
  festhält (Lesezugriff, nicht Bearbeitungsrecht — Vorgriff auf
  `design.md` Teil B, Goals, damit das bei T07/T08 nicht erneut
  hergeleitet werden muss).

## Akzeptanzkriterien — Verifikation

- `$template->sharedWithTrainers` liefert die freigegebenen
  `User`-Instanzen: durch die Standard-`belongsToMany()`-Mechanik von
  Eloquent gegeben (Pivot-Tabellen-Join über die beiden angegebenen
  Fremdschlüsselspalten); kein manueller Test in dieser Task nötig, da
  kein eigener Testauftrag in T06 vorgesehen ist — die vollständige
  Feature-Test-Abdeckung (inkl. `sync()`/`attach()`/`detach()`) ist laut
  `tasks.md` T13 zugeordnet (Abhängigkeit T02/T05/T07/T08, nicht T06
  direkt). Die Pest-Gesamtsuite (907 passed, 3 skipped — unverändert
  gegenüber vor T06) bestätigt, dass die neue Relation keine
  bestehenden Tests bricht.
- `sync()`/`attach()`/`detach()` funktionieren wie erwartet: ergibt sich
  aus dem Standard-`BelongsToMany`-Rückgabetyp, keine Custom-Pivot-Klasse,
  keine Einschränkung der Builder-Methoden. Dedizierter Unit-/Feature-Test
  folgt in T07/T13 (dort wird die Relation über den Sync-Endpunkt
  tatsächlich ausgeübt).

## QA-Lauf

`docker compose exec php composer qa` (Docker-Umgebung lief bereits,
`docker compose ps` zeigte alle Services als `Up`/`healthy`):

- Pint/Lint: keine Verstöße.
- Larastan/PHPStan (`phpstan.neon`, 215/215 Dateien): `[OK] No errors`.
- `composer compat-check` (PHPCompatibility, `testVersion 8.2`): keine
  Treffer im Diff — die Änderung nutzt ausschließlich seit PHP 8.1
  verfügbare Sprachmittel (Standard-Methodenaufruf, Typed Return, kein
  8.3/8.4-Feature).
- Pest-Gesamtsuite: **907 passed, 3 skipped** (die 3 Skips sind
  bekannte, vorbestehende Concurrency-Tests, die eine echte MVCC-DB
  brauchen, siehe `task-T01.notes.md`/`task-T02.notes.md` früherer
  Changes — unverändert durch T06).
- Exit-Code `composer qa`: `0`.

Kein zusätzlicher MySQL-Portabilitätslauf durchgeführt — diese Task
ändert ausschließlich Eloquent-Modellcode (keine neue Migration, keine
SQL-Query), die zugrundeliegende Tabellenstruktur wurde bereits in T01
gegen MySQL **und** Postgres verifiziert (siehe `task-T01.notes.md`).

## Abweichungen von der Vorgabe

Keine. Die Relation wurde 1:1 wie in `design.md`, Teil B,
Entscheidung 2, spezifiziert implementiert.

## Offene Punkte

Keine, die T06 selbst betreffen. (Siehe `task-T01.notes.md` für die
projektweite Tooling-Lücke `docker-compose.mysql.yml` — nicht Teil
dieser Task.)

## Nachtrag (Review-Korrektur)

Der Reviewer (`task-T06.review.md`) hat zu Recht bemängelt, dass `tasks.md`
T13 nur Testabdeckung für T02/T05/T07/T08 zusagt, **nicht** für T06 — die
Deferral-Begründung oben war damit zum Zeitpunkt dieses Commits unzutreffend,
und `attach()`/`detach()` wären ohne Nacharbeit nie dediziert getestet
worden (T07 nutzt nur `sync()`). Der parallel laufende Tester hat die Lücke
noch in derselben Review-Runde geschlossen: 5 neue Pest-Tests in
`backend/tests/Feature/Domain/AnamnesisTemplateShareTest.php` decken
`sharedWithTrainers`, `attach()`, `detach()`, `sync()` und
`withTimestamps()` ab (siehe `task-T06.test-report.md`). Die beiden
Akzeptanzkriterien-Checkboxen in `tasks.md` sind damit jetzt korrekt
erfüllt, nicht nur formal abgehakt.
