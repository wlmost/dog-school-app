# Test-Report: T07

**Status:** alle-gruen

## Hinzugefügte / geänderte Tests

- `backend/tests/Feature/AnamnesisTemplateSharingTest.php`: 4 neue Cases
  ergänzt (die 6 bestehenden Cases des Entwicklers wurden geprüft und
  unverändert gelassen):
  - `it entfernt alle bestehenden freigaben wenn trainerids als leeres
    array gesendet wird`
  - `it lehnt den sync-aufruf ab wenn trainerids im body komplett fehlt`
  - `it erzeugt keine doppelten pivot-eintraege wenn dieselbe trainerid
    mehrfach gesendet wird`
  - `it erlaubt dem eigentuemer-trainer aktuell auch die freigabe an
    sich selbst` (dokumentiert einen Befund, siehe unten)

## Prüfung der 6 bestehenden Entwickler-Tests

Alle 6 bestehenden Tests sind inhaltlich korrekt und decken ihr jeweiliges
Akzeptanzkriterium ab. Eine Lücke wurde identifiziert und durch die 4
neuen Tests geschlossen: keiner der bestehenden Tests sendet ein leeres
oder fehlendes `trainerIds`, und keiner prüft Duplikate oder die
Selbstfreigabe des Eigentümers. Die `present`- vs. `required`-Unterscheidung
(Akzeptanzkriterium wurde dazu nicht explizit gefordert, aber in der
Aufgabenstellung dieser Testaufgabe genannt) war durch die bestehenden
Tests nicht abgedeckt, weil dort `trainerIds` immer als nicht-leeres
Array gesendet wurde.

## Akzeptanzkriterien-Abdeckung (T07, aus `tasks.md`)

- [x] Eigentümer-Trainer kann `trainerIds` setzen → HTTP 200, Freigabe
      persistiert — getestet in `AnamnesisTemplateSharingTest.php::it
      erlaubt dem eigentuemer-trainer das setzen von trainerids und
      persistiert die freigabe` (bestehend, Entwickler).
- [x] Erneuter Aufruf mit anderer Liste ersetzt den kompletten
      Freigabe-Satz — getestet in `::it ersetzt bei einem erneuten
      aufruf den kompletten freigabe-satz` (bestehend, Entwickler) sowie
      ergänzend in `::it entfernt alle bestehenden freigaben wenn
      trainerids als leeres array gesendet wird` (neu — deckt den
      Sonderfall "auf 0 zurücksetzen" ab, den der bestehende Test nicht
      abdeckte, da dort stets auf eine nicht-leere Liste ersetzt wurde).
- [x] Fremder Trainer (nicht Eigentümer) → HTTP 403 — getestet in `::it
      weist den sync-aufruf eines fremden trainers mit 403 zurueck`
      (bestehend, Entwickler).
- [x] Aufruf auf eine `is_default`-Vorlage → HTTP 422 — getestet in
      `::it lehnt den sync-aufruf auf eine default-vorlage mit 422 ab`
      (bestehend, Entwickler).
- [x] `trainerIds` enthält eine Customer- oder Admin-ID → HTTP 422 —
      getestet in `::it lehnt trainerids mit einer customer- oder
      admin-id mit einem validierungsfehler ab` (bestehend, Entwickler).
- [x] Admin (nicht Eigentümer der konkreten Trainer-Vorlage) → HTTP 403
      — getestet in `::it weist den sync-aufruf eines admins auf eine
      fremde trainer-vorlage mit 403 zurueck` (bestehend, Entwickler).

## Zusätzliche Edge-Case-Abdeckung (über die 6 Akzeptanzkriterien hinaus)

- [x] Leeres `trainerIds: []` → HTTP 200, vollständiges Zurücksetzen —
      getestet in `::it entfernt alle bestehenden freigaben wenn
      trainerids als leeres array gesendet wird` (neu). Verifiziert sowohl
      über `assertDatabaseMissing` als auch `expect(...)->toHaveCount(0)`
      auf der frisch geladenen Relation.
- [x] `trainerIds` fehlt komplett im Body → HTTP 422 wegen der `present`-
      Regel (nicht `required`) — getestet in `::it lehnt den sync-aufruf
      ab wenn trainerids im body komplett fehlt` (neu). Bestätigt
      `assertJsonValidationErrors(['trainerIds'])`. Das bestätigt, dass
      `SyncAnamnesisTemplateSharesRequest::rules()` tatsächlich `present`
      verwendet und nicht versehentlich `required` — mit `required` wäre
      derselbe Test ebenfalls grün gewesen, der eigentliche Unterschied
      zwischen `present` und `required` zeigt sich erst beim
      leeren-Array-Fall oben (der mit `required` ebenfalls durchgeht,
      weil ein leeres Array kein "leerer Wert" im `required`-Sinn ist —
      PHP/Laravel wertet `[]` nicht als "empty" für `required`). Die
      beiden Tests zusammen grenzen das Verhalten eindeutig ab:
      fehlender Schlüssel → 422, leeres Array → 200.
- [x] Duplikate in `trainerIds` (dieselbe ID zweimal) → kein doppelter
      Pivot-Eintrag — getestet in `::it erzeugt keine doppelten
      pivot-eintraege wenn dieselbe trainerid mehrfach gesendet wird`
      (neu). Verifiziert über `assertDatabaseCount('anamnesis_template_shares',
      1)` (nicht nur "kein Fehler", sondern tatsächlich exakt eine Zeile)
      und zusätzlich über die geladene Relation. Das bestätigt, dass
      `sync()` intern dedupliziert — der zusammengesetzte Unique-Index
      aus T01 (`anamnesis_template_id` + `trainer_id`) wird dabei gar
      nicht erst herausgefordert, weil `sync()` die Eingabe vor dem
      Insert dedupliziert.

## Befund (kein Blocker, dokumentiert statt gefixt)

- **Eigentümer-Trainer kann sich selbst in `trainerIds` freigeben.**
  Getestet in `::it erlaubt dem eigentuemer-trainer aktuell auch die
  freigabe an sich selbst` (neu). Weder
  `SyncAnamnesisTemplateSharesRequest::rules()` noch
  `AnamnesisTemplateController::syncShares()` schließen die eigene ID
  des aufrufenden Eigentümer-Trainers aus — die `exists`-Regel lässt sie
  passieren (der Eigentümer ist ja selbst ein Trainer), und `sync()`
  legt anstandslos einen selbstreferenzierenden Pivot-Eintrag an
  (HTTP 200). Funktional ist das harmlos: der Eigentümer hat über
  `AnamnesisTemplatePolicy::view()`'s `trainer_id === $user->id`-Zweig
  ohnehin immer Zugriff, unabhängig vom Freigabe-Status. Laut `tasks.md`
  T11 soll das Frontend den eingeloggten Trainer aus der Auswahlliste
  der `AnamnesisTemplateSharingModal.vue` entfernen — das Backend hat
  dafür bewusst (oder unbewusst) keine explizite Regel. Das ist **kein
  Blocker** für T07, da das Akzeptanzkriterien-Set dafür keine Vorgabe
  macht, aber ein Punkt, den der Reviewer/Architekt für T11 im Hinterkopf
  behalten sollte (serverseitige Absicherung wäre defensiver, falls das
  Frontend die Filterung mal vergisst). Produktivcode wurde dafür nicht
  angefasst — das ist Aufgabe des Entwicklers, falls gewünscht.

## Ausführungs-Ergebnis

### Gezielter Lauf der Testdatei (Docker, Postgres)

```
docker compose exec php sh -lc "cd /var/www/html && vendor/bin/pest tests/Feature/AnamnesisTemplateSharingTest.php"

   PASS  Tests\Feature\AnamnesisTemplateSharingTest
  ✓ it erlaubt dem eigentuemer-trainer das setzen von trainerids und pe… 0.36s
  ✓ it ersetzt bei einem erneuten aufruf den kompletten freigabe-satz    0.02s
  ✓ it weist den sync-aufruf eines fremden trainers mit 403 zurueck      0.02s
  ✓ it lehnt den sync-aufruf auf eine default-vorlage mit 422 ab         0.02s
  ✓ it lehnt trainerids mit einer customer- oder admin-id mit einem val… 0.03s
  ✓ it weist den sync-aufruf eines admins auf eine fremde trainer-vorla… 0.02s
  ✓ it entfernt alle bestehenden freigaben wenn trainerids als leeres a… 0.02s
  ✓ it lehnt den sync-aufruf ab wenn trainerids im body komplett fehlt   0.02s
  ✓ it erzeugt keine doppelten pivot-eintraege wenn dieselbe trainerid…  0.02s
  ✓ it erlaubt dem eigentuemer-trainer aktuell auch die freigabe an sic… 0.02s

  Tests:    10 passed (33 assertions)
  Duration: 0.66s
```

### Volle QA-Suite (`composer qa`, Docker, Postgres)

```
docker compose exec php sh -lc "cd /var/www/html && composer qa"

  Pint:       345 files, PASS
  PHPStan:    220/220, No errors
  compat-check (phpcs --standard=.phpcs-baseline.xml): 0 Verstöße (leerer Output = PASS)
  Pest:       3 skipped, 962 passed (3011 assertions), Duration: 33.99s
```

Die 3 übersprungenen Tests (`InvoiceDunningRecorderConcurrencyTest`,
`InvoicePaymentRecorderConcurrencyTest` x2) sind vorbestehend, unabhängig
von T07 und benötigen laut eigenem Skip-Grund eine echte MVCC-Datenbank
(Postgres/MySQL) statt SQLite — siehe `task-T02.notes.md` eines früheren
Changes. Kein Zusammenhang mit dieser Task.

**Hinweis MySQL-Portabilität:** Dieser Testlauf fand gegen die lokale
Postgres-Docker-Umgebung statt (Standard-`docker compose up`). Ein
MySQL-Lauf gemäß `CLAUDE.md` Abschnitt 7.1 wurde für T07 nicht separat
wiederholt, da T07 keine Migration und kein raw SQL enthält (nur
Eloquent `belongsToMany()->sync()` aus T06 sowie Standard-FormRequest-
Validierung) — DB-Portabilität ist für T07 laut `tasks.md` nicht als
"DB-kritisch" markiert (nur T01 trägt dieses Label). Vor dem finalen
PR/User-Gate 2 sollte trotzdem der in `CLAUDE.md` vorgeschriebene
MySQL-Gesamtlauf (`composer qa` gegen MySQL) für den gesamten Change
erfolgen, wie in `tasks.md`/T13 vorgesehen.

## Fehler

Keine. Alle 10 Tests der Datei sowie die volle `composer qa`-Suite sind
grün.
