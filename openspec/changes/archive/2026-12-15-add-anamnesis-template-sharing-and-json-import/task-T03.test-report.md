# Test-Report: T03

**Status:** alle-gruen

## Hinzugefügte / geänderte Tests

Datei: `backend/tests/Feature/AnamnesisTemplateApiTest.php` (bestehende Datei,
bereits mit 3 vom Entwickler ergänzten permanenten Tests gemäß
`task-T03.notes.md`). Ergänzt um 6 weitere Fälle, um Rollen- und
Grenzwert-Lücken in der Abdeckung der Akzeptanzkriterien zu schließen:

- `it akzeptiert genau 100 fragen beim erstellen einer vorlage` — Grenzwert
  genau 100 (Off-by-one-Gegenprobe zu "> 100 → 422").
- `it lehnt auch beim aktualisieren einer vorlage mehr als 100 fragen ab` —
  verifiziert, dass `UpdateAnamnesisTemplateRequest::rules()` die
  `max:100`-Basisregel aus `AnamnesisTemplatePayload::rules()` unverändert
  übernimmt (PUT, nicht nur POST).
- `it setzt is_default beim admin-erstellten template nicht auf true wenn
  isDefault im create-payload gesetzt ist` — AC1 zusätzlich für die
  Admin-Rolle (Entwickler-Test deckte nur Trainer ab).
- `it ändert is_default nicht wenn ein admin isDefault im update-payload auf
  eine eigene default-vorlage setzt` — AC2 zusätzlich für die Admin-Rolle
  (Entwickler-Test deckte nur den Trainer-Eigentümer-Fall ab).
- `it aktualisiert nur die beschreibung wenn name und questions im
  update-payload fehlen` — gezielter Test der in `task-T03.notes.md`
  dokumentierten Abweichung (Update-Rules überschreiben 4 Schlüssel statt
  1:1-Übernahme): reiner Partial-Update-Fall mit nur einem einzigen Feld,
  `name` bleibt unverändert, bestehende Fragen bleiben unangetastet.

Alle 6 neuen Tests verwenden `it(...)` mit deutscher Verb-Beschreibung
gemäß `TESTING.md` Abschnitt 2.1 (neue Tests), nutzen die vorhandenen
Rollen-Fixtures aus `beforeEach()` und folgen der Assertion-Domain-Trennung
aus Abschnitt 5 (`assertCreated()`/`assertOk()`/`assertStatus()` für HTTP,
`assertDatabaseHas()` für DB-Zustand, `expect()` für Model-Werte).

Keine bestehenden Tests wurden verändert, entfernt oder als `skip`
markiert.

## Akzeptanzkriterien-Abdeckung

- [x] Kriterium 1 (`POST` mit `isDefault: true` als Trainer → `is_default`
      bleibt `false`) — getestet in
      `AnamnesisTemplateApiTest.php::isDefault in the create payload does
      not set is_default on the new template` (Entwickler-Test) **plus**
      `::it setzt is_default beim admin-erstellten template nicht auf true
      wenn isDefault im create-payload gesetzt ist` (neu, Admin-Rolle).
- [x] Kriterium 2 (`PUT` mit `isDefault: true` als Eigentümer-Trainer →
      `is_default` ändert sich nicht) — getestet in
      `::isDefault in the update payload does not change is_default on the
      template` (Entwickler-Test) **plus**
      `::it ändert is_default nicht wenn ein admin isDefault im
      update-payload auf eine eigene default-vorlage setzt` (neu,
      Admin-Rolle, `trainer_id = null`).
- [x] Kriterium 3 (`questions` mit > 100 Einträgen → HTTP 422) — getestet
      in `::creating a template with more than 100 questions is rejected`
      (Entwickler-Test, 101 Einträge) **plus** Grenzwert-Gegenprobe
      `::it akzeptiert genau 100 fragen beim erstellen einer vorlage` (neu,
      genau 100 → 201) **plus** `::it lehnt auch beim aktualisieren einer
      vorlage mehr als 100 fragen ab` (neu, PUT-Pfad, da dieselbe Basisregel
      aus `AnamnesisTemplatePayload::rules()` dort ebenfalls greift).
- [x] Kriterium 4 (bestehende `questions`-Sync-Tests bleiben grün) — alle
      10 vorbestehenden Sync-Tests (Create mit Fragen, Add/Modify/Remove
      per `id`, fremde `id` abgelehnt, Fragen mit Antworten bleiben
      erhalten, realistischer Roundtrip-Test) liefen unverändert grün, s.
      Ausführungs-Ergebnis unten. Zusätzlich neu abgesichert:
      `::it aktualisiert nur die beschreibung wenn name und questions im
      update-payload fehlen` für den reinen Partial-Update-Fall (nur
      `description`, ohne `name`/`questions`), der zuvor nicht isoliert
      getestet war — relevant wegen der in `task-T03.notes.md`
      dokumentierten Abweichung bei den Update-Validierungsregeln.
- [ ] Kriterium 5 (kein verbleibender Codepfad liest `isDefault`/
      `is_default` direkt aus einem Request-Body) — **nicht per
      automatisiertem Test verifizierbar**, weil es sich um die Abwesenheit
      eines Codepfads handelt, nicht um beobachtbares Laufzeitverhalten.
      Indirekt abgesichert durch die Verhaltenstests zu AC1/AC2 (wenn ein
      solcher Codepfad existierte, würden diese Tests fehlschlagen) sowie
      durch das in `task-T03.notes.md` dokumentierte `grep`-Ergebnis und
      das grüne `composer stan` (statische Analyse, kein Testfall). Das
      Kriterium ist laut Task-Beschreibung ausdrücklich für Review/`stan`
      vorgesehen ("Kein verbleibender Codepfad liest … (`composer
      stan`/Review bestätigt)"), nicht für den Tester-Agenten.

## Ausführungs-Ergebnis

### Gezielter Lauf: `AnamnesisTemplateApiTest`

```
docker compose exec -T php php artisan test --filter=AnamnesisTemplateApiTest

   PASS  Tests\Feature\AnamnesisTemplateApiTest
  ✓ can list anamnesis templates
  ✓ it listed templates report the correct questions count per template
  ✓ admin can list anamnesis templates
  ✓ can filter templates by trainer
  ✓ can filter default templates
  ✓ can search templates by name
  ✓ trainer can create template without questions
  ✓ trainer can create template with questions
  ✓ isDefault in the create payload does not set is_default on the new…
  ✓ creating a template with more than 100 questions is rejected
  ✓ it akzeptiert genau 100 fragen beim erstellen einer vorlage
  ✓ it lehnt auch beim aktualisieren einer vorlage mehr als 100 fragen…
  ✓ it setzt is_default beim admin-erstellten template nicht auf true w…
  ✓ customer cannot create template
  ✓ can view template details with questions
  ✓ admin can view any anamnesis template
  ✓ trainer can update own template
  ✓ it trainer can add new questions when updating template
  ✓ it trainer can modify existing question via id when updating templa…
  ✓ it trainer can remove a question by omitting it from the update pay…
  ✓ it removing a question with existing answers from the update payloa…
  ✓ it update rejects a question id belonging to a different template
  ✓ it updating template without the questions key leaves existing ques…
  ✓ it aktualisiert nur die beschreibung wenn name und questions im upd…
  ✓ it synchronisiert erstellte, geänderte und gelöschte fragen in eine…
  ✓ isDefault in the update payload does not change is_default on the t…
  ✓ it ändert is_default nicht wenn ein admin isDefault im update-paylo…
  ✓ trainer cannot update another trainers template
  ✓ admin cannot update template
  ✓ trainer can delete own template
  ✓ trainer cannot delete other trainers template
  ✓ admin cannot delete template
  ✓ cannot delete template with responses
  ✓ customer cannot delete template
  ✓ admin can create anamnesis template
  ✓ can get template questions ordered
  ✓ validates required fields when creating template
  ✓ validates question types

  Tests:    38 passed (145 assertions)
  Duration: 1.87s
```

### Volle Suite: `composer qa` (lint + stan + compat-check + pest, in Docker)

```
docker compose exec -T php composer qa

Pint (lint):      PASS, 338 Dateien
PHPStan (stan):   [OK] No errors
phpcs (compat-check, PHP-8.2-Baseline): kein Output = keine Verstöße, Exit-Code 0
Pest (test):      Tests:    3 skipped, 928 passed (2914 assertions)
                  Duration: 33.62s

Gesamt-Exit-Code von `composer qa`: 0
```

Die 3 `skipped`-Tests sind vorbestehende, DB-unabhängige
Concurrency-Tests (`InvoiceDunningRecorderConcurrencyTest`,
`InvoicePaymentRecorderConcurrencyTest`), die laut Testkommentar eine
echte MVCC-Datenbank benötigen und auf SQLite bewusst übersprungen werden
— unverändert durch T03, nicht Teil dieser Task.

## Fehler

Keine. Alle Tests (bestehend + neu) liefen grün, `composer qa` terminierte
mit Exit-Code 0.
