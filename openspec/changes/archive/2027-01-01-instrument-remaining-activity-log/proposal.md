## Why

`instrument-core-activity-log` deckt die 11 im Auftrag explizit
genannten bzw. sicherheitsrelevanten Models ab. Der restliche
Model-Bestand (laut `rollout-plan.md`, Tier 3 "Übrige Fachmodelle",
siehe `openspec/changes/archive/2026-12-31-add-activity-log-infrastructure/rollout-plan.md`)
bleibt bis zu diesem Change unprotokolliert: Ankündigungen,
Preislisten, Guthaben-Pakete, Trainingseinheiten/-protokolle,
Datei-Anhänge, Registrierungs-/Löschanfragen für Hunde sowie die
Anamnese-Vorlagen/-Antworten. Für ein vollständiges
"alle schreibenden Aktionen im gesamten System" (bindende
User-Entscheidung 2 aus dem Rollout-Plan) muss auch dieser Teil
instrumentiert werden.

Dieser Change ist Teil 2 von 2 der Domänen-Instrumentierung und bewusst
als eigener, niedrigerer-Risiko-Change von `instrument-core-activity-log`
getrennt (siehe `rollout-plan.md`, "Je nach Umfang ggf. in 2
Sub-Changes... das entscheidet der Architekt"): geringere
Business-Kritikalität pro Model, kein einziges Model mit zusätzlichem
Redaktionsbedarf (im Gegensatz zu `Customer`/`User` im Schwester-Change),
damit unabhängig und risikoarm lieferbar, ohne auf den
höher-priorisierten Change zu warten oder ihn künstlich aufzublähen.

## What Changes

- `backend/config/activitylog.php`: `observed_models` wird um 14
  weitere Klassennamen ergänzt: `Announcement`, `PricingItem`,
  `CreditPackage`, `CustomerCredit`, `TrainingSession`, `TrainingLog`,
  `DogAttachment`, `TrainingAttachment`, `DogRegistrationRequest`,
  `DogDeletionRequest`, `AnamnesisAnswer`, `AnamnesisQuestion`,
  `AnamnesisResponse`, `AnamnesisTemplate`.
- Keine Änderung an `redacted_attributes` — keines der 14 Models hat
  laut Verifikation in `design.md` ein Feld, das über die bestehende
  Liste hinaus redigiert werden müsste.
- Eine fehlende Test-Factory wird ergänzt:
  `backend/database/factories/DogDeletionRequestFactory.php` (existiert
  aktuell nicht, obwohl `DogDeletionRequest` `HasFactory` einbindet —
  siehe `design.md`).
- Je Model ein neuer Feature-Test, analog zum Schwester-Change.
- **Bewusst ausgeschlossen:** `Setting` — siehe `design.md`, Abschnitt
  "Bewusst ausgeschlossen: `Setting`". `InvoiceDeletionLog` bleibt wie
  im Rollout-Plan begründet ebenfalls ausgeschlossen (eigenes
  Audit-Log, kein normales Fachmodell).

## Capabilities

### New Capabilities
(keine)

### Modified Capabilities
- `activity-log-infrastructure`: Das Requirement "Beobachtete
  Model-Schreibaktionen werden protokolliert" wird um Szenarien für
  die jetzt beobachteten 14 weiteren Models erweitert; nach diesem
  Change ist `observed_models` vollständig (Change 2
  aus dem Rollout-Plan ist damit vollständig umgesetzt, modulo
  `Setting`).

## Impact

- **Geänderte Dateien:** `backend/config/activitylog.php`.
- **Neue Dateien:** `backend/database/factories/DogDeletionRequestFactory.php`,
  14 neue Feature-Test-Dateien unter
  `backend/tests/Feature/Domain/ActivityLog/` (siehe `tasks.md`).
- **Keine neue Migration.**
- **Risiko:** gering, siehe `design.md` — keines der 14 Models
  erfordert zusätzliche Redaktion; das einzige Sonderthema (`Setting`)
  wird explizit ausgeklammert statt unvollständig gelöst.
- **Abhängigkeit zu `instrument-core-activity-log`:** keine inhaltliche
  Abhängigkeit (beide Changes ergänzen dieselbe Config-Datei an
  unterschiedlichen Stellen der Liste); bei parallelem Merge ist ein
  einfacher Datei-Konflikt in `backend/config/activitylog.php` möglich
  (beide Changes fügen Zeilen in dasselbe Array ein) — lösbar durch
  simples Zusammenführen der Array-Einträge, kein inhaltlicher
  Konflikt.
