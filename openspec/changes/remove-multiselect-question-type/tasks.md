# Tasks für remove-multiselect-question-type

## 1. Backend (DB-kritisch)

### T01: Enum-Wert `multiselect` entfernen (Migration, Validierung, Doku, Tests)
- **Agent:** dev-php
- **Dateien:**
  - `backend/database/migrations/<ts>_remove_multiselect_from_anamnesis_questions_question_type.php` (neu)
  - `backend/app/Support/AnamnesisTemplatePayload.php`
  - `backend/app/Http/Requests/UpdateAnamnesisTemplateRequest.php`
  - `backend/docs/api-anamnesis.md`
  - `backend/tests/Feature/AnamnesisTemplateApiTest.php`
- **Abhängigkeiten:** keine
- **DB-kritisch:** JA — Änderung des Wertebereichs einer bestehenden
  Enum-Spalte (`anamnesis_questions.question_type`). Siehe `design.md`,
  Entscheidung 2, für die vollständige MySQL-/Postgres-/SQLite-
  Kompatibilitätsanalyse inkl. Entwurfs-Code. Die bestehende Migration
  `2025_12_22_184952_create_anamnesis_questions_table.php` wird **nicht**
  editiert (bereits deployed).
- **Beschreibung:**
  1. Neue Migration anlegen, die den Treiber-Switch aus `design.md`
     Entscheidung 2 implementiert (MySQL: `MODIFY COLUMN` ohne
     `multiselect`; Postgres: `CHECK`-Constraint neu setzen; SQLite:
     Tabellen-Neuanlage über `recreateTableSqlite()`, da die Testsuite
     laut `backend/phpunit.xml` auf SQLite läuft). `up()` ruft zuerst
     `abortIfMultiselectRowsExist()` auf (siehe `design.md`, Entscheidung
     3) und bricht mit einer aussagekräftigen Exception-Nachricht ab,
     falls entgegen der User-Annahme bereits `question_type =
     'multiselect'`-Zeilen existieren. `down()` fügt `multiselect`
     spiegelbildlich wieder zur Enum hinzu (reversibel, ohne Zeilen zu
     verändern).
  2. In `AnamnesisTemplatePayload` eine neue, **untypisierte** Konstante
     `QUESTION_TYPES` mit der Werteliste ohne `multiselect` einführen
     (kein `const string ... = ...` — Typed Class Constants sind laut
     `CLAUDE.md` Abschnitt 4.1 ein verbotenes PHP-8.3-Feature) und die
     `in:`-Regel in `rules()` darauf umstellen.
  3. `UpdateAnamnesisTemplateRequest::rules()` auf dieselbe Konstante
     umstellen statt den `in:`-String erneut auszuschreiben (siehe
     `design.md`, Entscheidung 4) — Semantik (`required_with:questions`
     statt `required`) bleibt unverändert, nur die Werteliste wird aus
     `AnamnesisTemplatePayload::QUESTION_TYPES` bezogen.
  4. `backend/docs/api-anamnesis.md:58` aktualisieren: Beispiel-Payload-
     Kommentar `"questionType":
     "text|textarea|select|multiselect|checkbox|radio|file, required"`
     auf die Werteliste ohne `multiselect` anpassen.
  5. Neuen Testfall analog zu
     `backend/tests/Feature/AnamnesisTemplateApiTest.php:742`
     (`'validates question types'`, bisher nur `'invalid-type'`)
     ergänzen: `questionType: 'multiselect'` gegen `POST
     /anamnesis-templates` **und** gegen `PUT
     /anamnesis-templates/{id}` sendet jeweils HTTP 422 mit
     `questions.0.questionType` als Validierungsfehler.
  6. Grep-Gegenprobe nach Abschluss: `grep -rn "multiselect" backend/`
     darf nur noch die neue Migration (im `down()`-Zweig, als
     historischer Enum-Wert) und ggf. Kommentare treffen, die explizit
     die Entfernung dokumentieren — keine aktiven `in:`-Regeln, kein
     Doku-Treffer mehr in `backend/docs/`.
- **Akzeptanzkriterien:**
  - [ ] `php artisan migrate` läuft fehlerfrei in der lokalen
        Postgres-Docker-Umgebung; der tatsächlich von Postgres vergebene
        CHECK-Constraint-Name wurde verifiziert (z. B. via `psql`/`\d
        anamnesis_questions`) und stimmt mit dem in der Migration
        verwendeten Namen überein, oder die Migration wurde entsprechend
        angepasst.
  - [ ] Migration läuft fehlerfrei gegen MySQL (siehe `design.md`,
        Risks — `docker-compose.mysql.yml` existiert aktuell nicht im
        Repo; Verifikation analog zum Vorgänger-Change über einen
        Ad-hoc-MySQL-8.0-Container, identische Parameter wie die
        CI-Matrix).
  - [ ] `composer test` (SQLite, Standard-Testtreiber laut
        `backend/phpunit.xml`) läuft fehlerfrei inklusive
        `php artisan migrate:fresh` vor dem Testlauf.
  - [ ] `down()` (Wiederherstellung von `multiselect` in der Enum)
        funktioniert auf allen drei Treibern.
  - [ ] Ein manuell in die Test-DB eingefügter
        `question_type = 'multiselect'`-Datensatz lässt `up()` mit einer
        Exception abbrechen, statt die Zeile stillschweigend zu
        verändern oder zu verwerfen (Nachweis des Annahme-Guards, siehe
        `design.md` Entscheidung 3).
  - [ ] `AnamnesisTemplatePayload::QUESTION_TYPES` existiert, ist
        untypisiert, und wird sowohl von `AnamnesisTemplatePayload::rules()`
        als auch von `UpdateAnamnesisTemplateRequest::rules()`
        referenziert — kein ausgeschriebener `in:`-String mehr an zwei
        Stellen.
  - [ ] Neuer Test: `POST /api/v1/anamnesis-templates` mit
        `questionType: 'multiselect'` → HTTP 422,
        `assertJsonValidationErrors(['questions.0.questionType'])`.
  - [ ] Neuer Test: `PUT /api/v1/anamnesis-templates/{id}` mit
        `questionType: 'multiselect'` → HTTP 422,
        `assertJsonValidationErrors(['questions.0.questionType'])`.
  - [ ] Bestehender Test `'validates question types'`
        (`'invalid-type'`) bleibt unverändert grün.
  - [ ] `backend/docs/api-anamnesis.md` nennt `multiselect` nicht mehr
        als gültigen `questionType`-Wert.
  - [ ] `composer qa` (lint + stan + compat-check + pest) läuft ohne
        neue Fehler durch; `composer compat-check` bestätigt insbesondere,
        dass die neue Konstante kein PHP-8.3-Typed-Class-Constant ist.
  - [ ] `task-T01.notes.md` dokumentiert den real verifizierten
        Postgres-Constraint-Namen und den Weg des MySQL-Testlaufs (analog
        zur Dokumentationspflicht aus dem Vorgänger-Change).
