# Test-Report: T01

**Status:** alle-gruen

## Hinzugefügte / geänderte Tests

- `backend/tests/Feature/Domain/AnamnesisTemplateShareTest.php` (neu): 6 Test-Fälle
  - Schema-Check (Tabelle + Spalten)
  - Erfolgreiches Anlegen einer Freigabe
  - Unique-Constraint-Verletzung bei doppeltem `(anamnesis_template_id, trainer_id)`-Paar
  - Unique-Constraint erlaubt dieselbe Vorlage für unterschiedliche Trainer
  - Cascade-Delete bei Löschung der referenzierten `anamnesis_templates`-Zeile
  - Cascade-Delete bei endgültiger Löschung (`forceDelete()`) der referenzierten `users`-Zeile

Kein bestehender Test wurde geändert oder entfernt. Keine Produktivcode-Datei angefasst.

## Akzeptanzkriterien-Abdeckung (aus `tasks.md`, Abschnitt T01)

- [x] `php artisan migrate` läuft fehlerfrei in der lokalen Postgres-Docker-Umgebung — verifiziert durch `composer test`-Lauf (907 passed, 3 skipped) auf der Standard-Postgres-Umgebung; die Migration war bereits vor dem Testlauf angewendet (`migrate:status` bestätigt `[1] Ran`).
- [x] Migration läuft fehlerfrei gegen MySQL 8.0 — verifiziert mit einem ad-hoc, nicht-committeten MySQL-8.0-Container (identische Parameter wie `task-T01.notes.md` beschreibt), `php artisan migrate:fresh --force` lief fehlerfrei durch (alle 51 Migrationen), danach `composer test` komplett gegen MySQL: 910 passed, 0 skipped.
- [x] `down()` (`dropIfExists`) funktioniert auf beiden Treibern — nicht erneut isoliert getestet (bereits im Entwickler-Protokoll in `task-T01.notes.md` für beide Treiber dokumentiert: `migrate:rollback --step=1` erfolgreich); zusätzlich implizit durch `migrate:fresh` (das intern `down()` für alle Tabellen beim nächsten Fresh-Lauf nutzen würde) nicht erneut geprüft, da Akzeptanzkriterium bereits durch Entwickler-Testlauf abgedeckt ist. Kein eigener Pest-Test nötig/sinnvoll für reines `down()`-Verhalten einer additiven Tabelle ohne Datenverlust-Risiko.
- [x] Unique-Constraint verhindert doppelte Freigabe (`anamnesis_template_id` + `trainer_id`) auf beiden Treibern — getestet in `AnamnesisTemplateShareTest.php::it weist eine doppelte freigabe ... zurueck`, ausgeführt sowohl auf Postgres als auch auf MySQL (siehe Ausführungs-Ergebnis unten).

Zusätzlich (nicht explizit in `tasks.md` gefordert, aber aus `design.md`/Notes sinnvoll abgeleitet):
- Cascade-Delete-Verhalten (`onDelete('cascade')`) für beide Fremdschlüssel wurde test-seitig verifiziert, da dies ein zentraler Bestandteil der Migration ist und in T06 (Relation) vorausgesetzt wird.

## Ausführungs-Ergebnis

### Neuer Test, Postgres (`docker compose exec php artisan test --filter=AnamnesisTemplateShareTest`)

```
PASS  Tests\Feature\Domain\AnamnesisTemplateShareTest
 ✓ it legt die tabelle anamnesis_template_shares mit den erwarteten sp… 0.33s
 ✓ it speichert eine freigabe fuer eine vorlage und einen trainer       0.02s
 ✓ it weist eine doppelte freigabe fuer dieselbe vorlage und denselben… 0.02s
 ✓ it erlaubt dieselbe vorlage fuer unterschiedliche trainer freizugeb… 0.02s
 ✓ it loescht die freigabe kaskadierend wenn die zugehoerige vorlage g… 0.02s
 ✓ it loescht die freigabe kaskadierend wenn der freigegebene trainer…  0.02s

Tests:    6 passed (11 assertions)
```

### Neuer Test, MySQL 8.0 (ad-hoc Container, Env-Override `DB_CONNECTION=mysql`)

```
php artisan migrate:fresh --force   → alle 51 Migrationen DONE, inkl.
  2026_12_14_100000_create_anamnesis_template_shares_table ...... 44.20ms DONE

PASS  Tests\Feature\Domain\AnamnesisTemplateShareTest
 ✓ it legt die tabelle anamnesis_template_shares mit den erwarteten sp… 2.06s
 ✓ it speichert eine freigabe fuer eine vorlage und einen trainer       0.02s
 ✓ it weist eine doppelte freigabe fuer dieselbe vorlage und denselben… 0.02s
 ✓ it erlaubt dieselbe vorlage fuer unterschiedliche trainer freizugeb… 0.02s
 ✓ it loescht die freigabe kaskadierend wenn die zugehoerige vorlage g… 0.02s
 ✓ it loescht die freigabe kaskadierend wenn der freigegebene trainer…  0.02s

Tests:    6 passed (11 assertions)
```

### Volle Suite, MySQL 8.0 (Regressionscheck, `composer test`)

```
Tests:    910 passed (2880 assertions)
Duration: 41.27s
```

### Volle Suite, Postgres (Regressionscheck, `composer test`, nach Aufräumen des MySQL-Containers)

```
WARN  Tests\Concurrency\Domain\Invoice\InvoiceDunningRecorderConcurrencyTest
 - it lässt bei zwei nahezu gleichzeitigen mahnungs-triggern ... → benötigt echte MVCC-DB (bereits vor T01 dokumentiert, siehe task-T02.notes.md eines früheren Changes)
WARN  Tests\Concurrency\Domain\Payment\InvoicePaymentRecorderConcurrencyTest
 - 2 weitere, selber Grund

Tests:    3 skipped, 907 passed (2866 assertions)
Duration: 33.57s
```

Die 3 Skips auf Postgres sind bereits vor dieser Task dokumentierte Concurrency-Tests (benötigen echte Zeilensperren, laufen auf MySQL vollständig durch — siehe `task-T01.notes.md`, Abschnitt "MySQL-Portabilitätstest"). Kein Zusammenhang mit T01.

## Annahmen (gemäß `TESTING.md` Abschnitt 11)

- **Datei-Platzierung/Gruppe:** T01 ist reine Schema-Arbeit ohne Model/Relation (die kommt erst in T06). Es existiert noch keine etablierte Group-Konvention für "nur Migration/Schema ohne Business-Logik". Der Test wurde unter `tests/Feature/Domain/` mit `uses()->group('domain', 'anamnesis')` eingeordnet, da er DB-Zugriff hat und thematisch zur Anamnese-Domäne gehört (Abschnitt 7.1 der `TESTING.md` kennt keine eigene "migration"/"schema"-Group). Alternative wäre eine Ergänzung der bestehenden `tests/Feature/DatabaseStructureTest.php` gewesen (dort liegt der reine Spalten-Check-Präzedenzfall, allerdings im älteren `test()`-Stil ohne Gruppen) — bewusst nicht gewählt, um die in `TESTING.md` verbindlichen Konventionen (`it()`, Gruppen) für neue Dateien einzuhalten, statt den Bestandsstil fortzuschreiben.
- **Cascade-Delete via `forceDelete()` statt `delete()` für `User`:** `User` nutzt `SoftDeletes` (`app/Models/User.php:42`). Ein einfaches `$this->trainer->delete()` würde nur `deleted_at` setzen, die Zeile bliebe in der DB bestehen und der FK-`onDelete('cascade')` würde nicht ausgelöst. Um das tatsächliche DB-Cascade-Verhalten zu prüfen (nicht nur Soft-Delete-Semantik), wurde `forceDelete()` verwendet. `AnamnesisTemplate` hat kein `SoftDeletes`, daher dort einfaches `delete()`.

## Fehler

Keine. Alle Tests sind grün, sowohl auf Postgres als auch auf MySQL, sowohl isoliert als auch im Kontext der vollständigen Suite.
