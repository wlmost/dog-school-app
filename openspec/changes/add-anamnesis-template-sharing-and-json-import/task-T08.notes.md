# T08 — Sichtbarkeitserweiterung in `index()` + `AnamnesisTemplateResource`

## Umsetzung

- **Controller — `index()`** (`backend/app/Http/Controllers/AnamnesisTemplateController.php:41-48`):
  der bestehende Trainer-Filter
  `$q->where('is_default', true)->orWhere('trainer_id', $user->id)`
  bekommt einen dritten Zweig
  `->orWhereHas('sharedWithTrainers', fn ($sq) => $sq->where('users.id', $user->id))`
  — exakt wie in `design.md` Teil B, Entscheidung 4 vorgegeben. Die
  Relation selbst wird in `index()` **nicht** eager-geladen (kein
  `with(['sharedWithTrainers'])`), nur für die `WHERE`-Bedingung
  genutzt — das vermeidet den N+1-Fall, den Entscheidung 5 explizit
  ausschließt.
- **Controller — `show()`** (`AnamnesisTemplateController.php:155`):
  `load([...])`-Aufruf um `'sharedWithTrainers'` erweitert (zusätzlich
  zu `trainer`, `questions`, `responses`, die bereits vorher geladen
  wurden). Damit kann die Resource das neue Feld füllen.
- **`AnamnesisTemplateResource`** (`backend/app/Http/Resources/AnamnesisTemplateResource.php`):
  neues bedingtes Feld
  ```php
  'sharedWithTrainerIds' => $this->when(
      $this->relationLoaded('sharedWithTrainers')
          && ($request->user()->isAdmin() || $request->user()->id === $this->trainer_id),
      fn () => $this->sharedWithTrainers->pluck('id')->values()
  ),
  ```
  — Wortlaut 1:1 aus `design.md` Teil B, Entscheidung 5 übernommen.
  `when()` sorgt dafür, dass der Schlüssel im JSON komplett fehlt (nicht
  nur `null`), wenn die Bedingung falsch ist — das ist der Mechanismus,
  den die Akzeptanzkriterien für Nicht-Eigentümer verlangen
  (`assertJsonMissingPath`, nicht `assertJsonPath(..., null)`).
  Die Bedingung prüft zusätzlich `relationLoaded('sharedWithTrainers')`,
  damit das Feld in `index()`-Listen (wo die Relation bewusst nicht
  geladen wird) für niemanden erscheint — auch nicht für den
  Eigentümer-Trainer oder Admin. Das ist ein bewusster Trade-off
  zugunsten von Entscheidung 5 (kein zusätzlicher Lese-Endpunkt, `show()`
  ist die einzige Quelle für den Freigabe-Status).
- `syncShares()` (aus T07) lädt bereits `['trainer', 'sharedWithTrainers']`
  und profitiert daher automatisch vom neuen Feld, ohne selbst angefasst
  werden zu müssen.

## Tests

Erweiterung der bestehenden `backend/tests/Feature/AnamnesisTemplateSharingTest.php`
(gleiche Datei wie T07, da fachlich dieselbe Domäne — "Sharing" —
betroffen ist) um sechs neue Testfälle, je einer pro Akzeptanzkriterium
aus `tasks.md`/T08 (plus ein Zusatztest für den Admin-Fall):

1. Trainer B sieht eine ihm freigegebene Vorlage von Trainer A in der
   Liste (`pluck('id')->toContain(...)`).
2. Trainer C (ohne Freigabe) sieht dieselbe Vorlage nicht in der Liste
   (`->not->toContain(...)`).
3. `GET /anamnesis-templates/{id}` für den Eigentümer-Trainer A enthält
   `sharedWithTrainerIds` mit beiden freigegebenen Trainer-IDs (B und C).
4. Zusatztest: Admin erhält für eine `is_default`-Vorlage ebenfalls
   `sharedWithTrainerIds` (hier `[]`, da Default-Vorlagen laut Non-Goals
   gar nicht freigebbar sind) — verifiziert, dass die Admin-Bedingung im
   `when()` unabhängig von `trainer_id === $user->id` greift.
5. `GET /anamnesis-templates/{id}` für Trainer B (freigegeben, aber nicht
   Eigentümer) enthält **kein** `sharedWithTrainerIds`-Feld — geprüft mit
   `assertJsonMissingPath('data.sharedWithTrainerIds')`, nicht nur
   `assertJsonPath(..., null)`, wie im Akzeptanzkriterium gefordert.
6. N+1-Test: `DB::enableQueryLog()`/`DB::getQueryLog()` rund um zwei
   `index()`-Aufrufe für denselben Trainer — einmal mit einer
   freigegebenen Vorlage, einmal mit fünf (vier zusätzliche, jeweils per
   `attach()` freigegeben). Die Query-Anzahl muss identisch sein.
   **Wichtiger Implementierungs-Stolperstein:** Beim ersten Entwurf wurde
   das Query-Log zwischen den beiden Requests nur geflusht, aber nicht
   deaktiviert — dadurch wurden die Factory-`create()`/`attach()`-Aufrufe
   für die Fixture-Erweiterung selbst mitgezählt (11 statt 3 Queries,
   Differenz exakt 2 Queries × 4 neue Vorlagen = Insert + Pivot-Insert
   pro Vorlage). Kein Bug im Anwendungscode — Test korrigiert, indem
   `DB::disableQueryLog()` vor dem Fixture-Aufbau und
   `DB::enableQueryLog()` erst unmittelbar vor dem zweiten Request
   aufgerufen wird. Nach der Korrektur: Query-Anzahl für 1 und für 5
   freigegebene Vorlagen identisch (bestätigt kein N+1 durch den neuen
   `orWhereHas()`-Zweig).

Alle 16 Tests in der Datei (10 aus T07, 6 aus T08) grün.

## Annahmen

- Die Resource-Bedingung verlangt zusätzlich `relationLoaded(...)` statt
  nur die Rollen-/Eigentümerschafts-Prüfung — ohne diese Zeile würde das
  Feld für Eigentümer/Admin auch in `index()`-Antworten auftauchen
  (dort aber immer leer/mit falschem Wert, da die Relation nicht
  geladen ist und Laravel bei Zugriff auf eine nicht geladene
  `BelongsToMany`-Relation automatisch nachladen würde — genau das, was
  N+1 verursachen würde). Das ist konsistent mit `design.md`
  ("Geladen wird die Relation nur in `show()` ... **nicht** in
  `index()`") und wurde durch den N+1-Test verifiziert.
- Für den Admin-Zusatztest wurde eine `is_default`-Vorlage mit
  `trainer_id = null` verwendet (Precedent aus T02/T07-Tests), weil
  Default-Vorlagen laut Non-Goals nicht freigebbar sind — das Feld ist
  dort erwartungsgemäß eine leere Liste, nicht fehlend, da die
  Admin-Bedingung im `when()` unabhängig vom Freigabe-Inhalt greift.

## Abgleich mit Abhängigkeiten

- T06 (`sharedWithTrainers`-Relation) wurde unverändert wiederverwendet.
- T07 (`syncShares()`) musste nicht angefasst werden — die dort bereits
  vorausschauend geladene Relation (siehe `task-T07.notes.md`, Abschnitt
  "Warum kein `sharedWithTrainerIds`-Feld...") füllt das neue Feld
  automatisch.
- `AnamnesisTemplatePolicy::view()` (aus T02) musste nicht angefasst
  werden — die Policy enthält den `sharedWithTrainers`-Zweig bereits
  (siehe `AnamnesisTemplatePolicy.php:37-38`), T08 betraf laut
  `tasks.md` nur `index()` und die Resource.

## QA

```
docker compose exec php composer qa
```

Ergebnis: `pint` (345 Dateien, PASS), `phpstan` (0 Fehler), `phpcs`
(`.phpcs-baseline.xml`, 0 Verstöße), `pest` (968 passed, 3 skipped — die
drei Skips sind vorbestehende Concurrency-Tests, die eine echte
MVCC-Datenbank benötigen, siehe `task-T02.notes.md` eines früheren
Changes, unabhängig von T08). Exit-Code des Gesamtlaufs: 0.

## Keine Anpassung nötig an

- `backend/app/Models/AnamnesisTemplate.php` (Relation bereits aus T06
  vorhanden).
- `backend/app/Policies/AnamnesisTemplatePolicy.php` (Sichtbarkeits-
  Erweiterung bereits aus T02 vorhanden).
- `routes/api.php` (keine neue Route in T08).

## Nachtrag (Review-Korrektur)

Der Reviewer (`task-T08.review.md`) bemängelte zu Recht eine Antwortformat-
Inkonsistenz: `store()`/`import()`/`update()` luden `sharedWithTrainers`
nicht, wodurch `sharedWithTrainerIds` in deren Responses für niemanden
erschien — auch nicht für den Eigentümer-Trainer, der es laut
`AnamnesisTemplateResource` eigentlich sehen dürfte. Nur `show()` und
`syncShares()` luden die Relation. Fix: `load([..., 'sharedWithTrainers'])`
in `store()`, `import()` und `update()` ergänzt, analog zu `show()`/
`syncShares()`. Verifiziert mit `composer qa` — weiterhin 972 passed, 3
skipped, keine Regressionen.
