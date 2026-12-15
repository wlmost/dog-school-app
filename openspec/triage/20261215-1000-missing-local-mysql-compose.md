# Triage: Fehlende lokale MySQL-Docker-Umgebung (`docker-compose.mysql.yml`)

**Pfad:** klein
**Geschätzter Umfang:** 1 neue Datei (`docker-compose.mysql.yml`) + kleine
Ergänzung der README/CLAUDE.md-Doku, falls Befehle angepasst werden müssen.
Kein Anwendungscode betroffen.
**Risiko:** niedrig (reine Tooling-/Infrastruktur-Ergänzung, keine Laufzeit-
Logik), aber mit **Qualitäts-Konsequenz**: Ohne diese Datei wird MySQL-
Kompatibilität lokal aktuell nur ad-hoc und manuell geprüft (siehe unten),
nicht reproduzierbar und nicht Teil des normalen Pre-Flight-Workflows.
**Klarheit:** klar — keine offenen Rückfragen an den User nötig, Architekt
kann direkt planen.

## Anforderung (Zusammenfassung)

`CLAUDE.md` schreibt in Abschnitt 3 (Umgebungs-Matrix) explizit MySQL als
DB für Demo und Produktion vor, während die lokale Docker-Entwicklungsumgebung
ausschließlich Postgres nutzt (`docker-compose.yml:43-44`,
`postgres:16-alpine`). Abschnitt 5 ("Build, Test, Lint") und Abschnitt 7.1
("Projekt-Pre-Flight") verweisen beide auf einen Befehl

```bash
docker compose -f docker-compose.yml -f docker-compose.mysql.yml up -d
docker compose exec app php artisan migrate:fresh
```

als verbindlichen Teil des Pre-Flight-Checks vor jedem `git push`/PR bei
DB-relevanten Tasks (neue Migrationen, raw SQL). **Diese Datei
`docker-compose.mysql.yml` existiert nicht im Repo** und hat laut
`git log --all -- docker-compose.mysql.yml` (keine Treffer) auch nie
existiert.

## Bestandsaufnahme im Repo (geprüfte Referenzen)

- `docker-compose.yml:43-44` — einziger DB-Service ist
  `image: postgres:16-alpine` (`dog-school-postgres`). Kein MySQL-Service
  in der lokalen Compose-Datei.
- `CLAUDE.md` Abschnitt 3, Zeile "Datenbank | PostgreSQL | **MySQL** |
  **MySQL**" — Entwicklung bewusst auf Postgres, Demo/Produktion auf MySQL.
  Die Diskrepanz zwischen lokaler DB und Produktions-DB ist also so
  gewollt (vermutlich historisch durch die lokale Docker-Umgebung
  bedingt) — nur das **Werkzeug zum lokalen Gegenprüfen** fehlt.
- `.github/workflows/ci.yml:14-45` — die CI-Matrix-Pipeline (`matrix.db:
  mysql, pgsql`) existiert bereits und startet MySQL 8.0 **und** Postgres
  16 als GitHub-Actions-Services; das ist vermutlich das Ergebnis des in
  `CLAUDE.md` Abschnitt 4.2 referenzierten Changes `add-db-matrix-ci`
  (dort erwähnt als bereits umgesetzt: "Die CI-Matrix übernimmt das nach
  dem Push noch einmal automatisch"). **CI-seitig ist MySQL-Abdeckung also
  bereits vorhanden** — die Lücke betrifft ausschließlich die lokale
  Docker-Entwicklungsumgebung.
- In der Praxis wurde die MySQL-Kompatibilität in mehreren Tasks des
  Changes `add-anamnesis-template-sharing-and-json-import` (T01, T13)
  jeweils **manuell und nicht reproduzierbar** verifiziert: ein temporärer,
  nicht committeter MySQL-8.0-Container wurde ad-hoc ins
  Docker-Netzwerk gehängt, Migrationen/Tests liefen per Env-Override
  dagegen, danach wurde der Container wieder entfernt. Funktioniert,
  aber jeder Entwickler-Agent müsste das Vorgehen jedes Mal neu
  improvisieren, statt einen dokumentierten Befehl auszuführen.

## Risikohinweise für den Architekten

- **Kein Datenverlust-Risiko:** Es handelt sich um eine additive
  Compose-Override-Datei, keine Änderung an bestehender Konfiguration.
- **Portierbarkeit:** Die neue `docker-compose.mysql.yml` sollte denselben
  `app`-PHP-Service wiederverwenden (Override-Pattern: nur den DB-Service
  und die relevanten `DB_*`-Env-Variablen austauschen), analog zum
  bestehenden `-f docker-compose.yml -f docker-compose.mysql.yml`-Aufruf,
  der in `CLAUDE.md` bereits als Zielbefehl vorgegeben ist — die Syntax ist
  also schon spezifiziert, nur die Datei fehlt.
- **MySQL-Version:** Sollte exakt `mysql:8.0` verwenden (identisch zur
  CI-Matrix, `.github/workflows/ci.yml:26`), um Abweichungen zwischen
  lokalem Test und CI zu vermeiden.
- **Kein Compat-Check-Ersatz:** Diese Task ersetzt nicht `composer
  compat-check` (PHP-Sprachversion) — reine DB-Portabilität.

## Empfohlene nächste Aktion

Kandidat für den **Trivial-Workflow** (siehe `~/.claude/WORKFLOW.md`,
"Edge Cases"): direkt `@dev-php` beauftragen, `docker-compose.mysql.yml`
anzulegen (Override-Service `mysql:8.0` + angepasste `DB_*`-Variablen für
den `app`-Service), kein voller openspec-Change nötig, da weder
Anwendungscode noch Spezifikation betroffen sind. Trotzdem: eigener
Feature-Branch (`feature/add-local-mysql-compose` o. ä.), da eine
Code-Änderung (CLAUDE.md Abschnitt 7 Edge-Case-Regel: "auch dann gilt: für
eine Code-Änderung wird ein Feature-Branch angelegt — auch trivial").
