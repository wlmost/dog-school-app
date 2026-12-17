# Abnahme: add-invoice-article-selection

**Status:** bereit-für-user-review

Geprüft auf `feature/add-invoice-article-selection`, Commit `c3c0740`.

## 0. Strukturelle Validität

```
$ openspec validate add-invoice-article-selection --strict
Change 'add-invoice-article-selection' is valid
```

## 1. Vollständigkeit (tasks.md)

Beide Tasks T01 (Backend) und T02 (Frontend) sind in `tasks.md`
vollständig als `[x]` markiert, alle Akzeptanzkriterien beider Tasks
sind abgehakt. Für jede Task existiert ein `task-T0X.notes.md` mit
Datei:Zeile-Belegen (`task-T01.notes.md`, `task-T02.notes.md`).

## 2. Die vier bindenden User-Entscheidungen — verifiziert gegen Code

- **(a) Nur Erstbefüllung, keine dauerhafte Verknüpfung:**
  `selectPricingItem()` (`frontend/src/components/InvoiceFormModal.vue:297-313`)
  schreibt ausschließlich in `position.description`/`position.unit_price`
  der betroffenen Position; `form.items` behält exakt die Struktur
  `{ description, quantity, unit_price }`, kein `pricingItemId` o. ä.
  Bestätigt durch `InvoiceFormModal.test.ts` (Payload-Test prüft per
  `Object.keys(...).sort()`, dass nur `description`/`quantity`/`unitPrice`
  gesendet werden) sowie Backend-seitig durch Unterlassung (keine
  Migration, `StoreInvoiceRequest`/`InvoiceItem`/`InvoiceItemResource`
  unverändert, siehe `task-T01.notes.md` "Keine Änderung an").
- **(b) Preis bleibt überschreibbar:** `unit_price`-Input bleibt ein
  normales, editierbares `<input>` ohne `readonly`/Sperr-Logik — selbst
  gelesen in `InvoiceFormModal.vue`, dort kein neues Attribut auf dem
  Preisfeld. Explizit getestet (`InvoiceFormModal.test.ts:144-153` laut
  `task-T02.review.md`).
- **(c) Freie Positionen ohne Artikel-Bezug bleiben möglich:** Das
  `<select>` ist ein zusätzliches, optionales Element mit
  Default-Option (leerer Wert, kein Effekt bei `change` ohne Auswahl);
  `item.description` bleibt frei editierbar unabhängig von einer
  vorherigen Auswahl. Getestet (`InvoiceFormModal.test.ts:155-172`).
- **(d) Neue geschützte Route statt Wiederverwendung bestehender
  Pricing-Item-Routen:** `GET /api/v1/pricing-items/options`
  (`backend/routes/api.php`, neue Zeilen laut `task-T01.notes.md`),
  `can:trainer`-Gate (lässt laut `AppServiceProvider.php:58-60` Admin
  UND Trainer zu), innerhalb der `auth:sanctum`-Gruppe, außerhalb des
  `can:admin`-CRUD-Blocks. Vier Tests decken Admin (200), Trainer (200),
  Customer (403), unauthentifiziert (401) ab
  (`PricingItemControllerTest.php`, bestätigt im eigenen Testlauf unten).

## 3. Spec-Deltas vs. implementierter Code

`specs/invoice-article-selection/spec.md` gelesen und gegen den Diff
geprüft — alle vier Requirements (geschützte Leseroute,
Einmal-Befüllung, überschreibbarer Preis, freie Positionen bleiben
möglich) sind 1:1 in `proposal.md`/`design.md`/`tasks.md` und im
implementierten Diff wiederzufinden. Keine Abweichung zwischen
Spec-Delta und Implementierung gefunden. Die Capability ist korrekt als
**New Capability** markiert (`openspec/specs/` enthält laut
`verification.md` keine kollidierende `pricing-*`- oder
`invoice-creation`-Capability).

## 4. Review- und Testbefunde

- `task-T01.review.md`: Gesamtempfehlung "ok", keine "Muss"-/
  "Sollte"-Befunde. Ein "Könnte"-Hinweis (bitidentische `index()`/
  `options()`-Methoden, bewusstes YAGNI/KISS laut `design.md`) — kein
  Blocker.
- `task-T02.review.md`: Gesamtempfehlung "ok", keine "Muss"-/
  "Sollte"-Befunde. Zwei "Könnte"-Hinweise (lokale
  `PricingItemGroup`-Interface-Duplizierung statt `PricingGroup`-Import;
  geringfügig O(n²) Gruppierung bei der üblichen Artikel-Listengröße
  irrelevant) — beide kosmetisch, kein Blocker.
- `task-T01-T02.test-report.md` (Cross-Task-Lückenprüfung durch den
  Tester): Status "alle-gruen". Drei echte Lücken gefunden und durch
  neue Tests geschlossen (Fehlerfall beim Laden der Artikel-Liste,
  Rollen-Trennschärfe Trainer vs. Admin-CRUD-Verwaltung) sowie **ein
  dokumentierter, nicht behobener Produktcode-Befund** zu
  `is_from_price` (siehe Abschnitt 6). Kein offener "Muss"-Punkt aus
  Review oder Test-Report.

## 5. Pre-Flight-Check (CLAUDE.md 7.1, "Vor User-Gate 2") — selbst ausgeführt

```
$ openspec validate add-invoice-article-selection --strict
Change 'add-invoice-article-selection' is valid

$ docker compose exec php composer qa
  Pint (Lint):    PASS, 345 files
  PHPStan:        [OK] No errors
  compat-check:   keine Ausgabe (exit 0) — keine PHP-8.3/8.4-Verstöße
  Pest:           Tests: 3 skipped, 978 passed (3079 assertions)
                  (3 übersprungen: vorbestehende Concurrency-Tests, die
                  eine echte MVCC-DB benötigen — nicht Teil dieses Changes)
  Exit code: 0

$ npm run test -- --run   (frontend/, auf dem Host ausgeführt — der
                            node-Container hatte eine vorbestehende,
                            changeunabhängige Alpine/musl-Rollup-
                            Bindings-Inkonsistenz, siehe Abschnitt 7)
  Test Files  33 passed (33)
       Tests  407 passed (407)

$ npm run build
  vue-tsc -b && vite build
  ✓ 651 modules transformed, built in 1.57s, keine Warnings/Fehler

$ git diff main...feature/add-invoice-article-selection --stat
  12 files changed, 1051 insertions(+), 7 deletions(-)
  (Produktivcode: backend/app/Http/Controllers/Api/PricingItemController.php
  +11, backend/routes/api.php +5, frontend/src/api/pricingItems.ts +5,
  frontend/src/composables/usePricingItems.ts +13,
  frontend/src/components/InvoiceFormModal.vue +77/-7; Rest sind Tests
  und openspec-Dokumentation)
```

Alle Werte decken sich mit den in `task-T01.notes.md`, `task-T02.notes.md`
und `task-T01-T02.test-report.md` dokumentierten Zahlen (Backend-Zuwachs
von 976 auf 978 Tests, Frontend-Zuwachs von 405 auf 407 Tests — exakt die
in der Cross-Task-Session ergänzten Tests).

## 6. Offene Fachfrage für User-Gate 2: `is_from_price` ("ab-Preis")

Der Tester hat einen echten, nicht behobenen Punkt dokumentiert (siehe
`task-T01-T02.test-report.md`, Abschnitt "Gefundener Befund"): Bei
Artikeln mit `is_from_price`-Flag (z. B. "Einzelstunde — ab 50 €")
übernimmt die neue Artikel-Auswahl in `InvoiceFormModal.vue` den Preis
ohne "ab"-Hinweis, anders als das bestehende öffentliche Pricing-Widget
(`PricingModal.vue:41`), das `"ab "` voranstellt. Kein
Datenintegritätsrisiko (der Preis bleibt laut Entscheidung 3 ohnehin
frei überschreibbar), aber ein UX-Punkt, der weder in der Triage noch in
`proposal.md`/`design.md` behandelt wurde — der Architekt hat das Feld
beim Design-Review der Bestandscode-Referenzen nicht aufgegriffen. Der
Tester hat einen Test ergänzt, der das **aktuelle** Verhalten fixiert
(`InvoiceFormModal.test.ts::übernimmt bei einem ab-preis-artikel den
exakten preis ohne "ab"-hinweis in auswahl und position`), ohne es zu
korrigieren.

**Zwei Varianten zur Entscheidung:**

- **Variante A — So akzeptieren wie ist:** Kein Nacharbeit nötig für
  diesen Change. Der Preis bleibt ohnehin überschreibbar, Trainer/Admin
  kennen in der Regel den abgerechneten Artikel und den tatsächlichen
  Preis. Ein "ab "-Präfix im Select-Label wäre ein separater, kleiner
  Folge-Change (`dev-typescript`, ein Label plus ggf. ein Hinweistext
  beim Preisfeld nach Auswahl eines `isFromPrice`-Artikels).
- **Variante B — Jetzt noch nachbessern:** Vor Erteilung von
  User-Gate 2 das Select-Label um `"ab "` ergänzen (analog
  `PricingModal.vue:41`), damit die neue Komfortfunktion von Anfang an
  konsistent mit dem bestehenden öffentlichen Widget ist. Das wäre eine
  kleine Korrektur durch `dev-typescript` an
  `frontend/src/components/InvoiceFormModal.vue` (Select-Options-Label)
  plus Anpassung des fixierenden Tests, danach erneuter Durchlauf von
  Reviewer/Tester für diesen Nachtrag.

**Empfehlung des Architekten:** Variante A. Der Preis ist laut
Spec-Entscheidung des Users ohnehin in jedem Fall frei überschreibbar
(Entscheidung 3, `design.md`), die Zielgruppe (Admin/Trainer) kennt den
Artikel und den tatsächlich zu berechnenden Preis aus eigener fachlicher
Kenntnis, und das `is_from_price`-Flag war nie Teil der ursprünglichen
Anforderung oder der vier bindenden Triage-Entscheidungen. Eine
Nachbesserung jetzt würde den engen Scope dieses Changes
(reine Komfort-Erstbefüllung) um ein neues, nicht angefordertes
UI-Detail erweitern (YAGNI). Ein kleiner, eigenständiger Folge-Change für
das "ab "-Präfix ist jedoch sinnvoll und wird empfohlen, sauber getrennt
vom aktuellen Scope. **Diese Entscheidung liegt beim User — der
Architekt trifft sie nicht final.**

## 7. Hinweis: Frontend-Testumgebung (kein Change-Befund)

`docker compose exec node npm run test` schlägt aktuell mit
`Cannot find module @rollup/rollup-linux-arm64-musl` fehl — der
node-Container (`node:20-alpine`, musl libc) hat kein zur
Alpine-Plattform passendes optionales Rollup-Binary installiert, nur
`node_modules/@rollup/rollup-darwin-arm64` ist auf dem Host vorhanden.
Das ist eine vorbestehende, von diesem Change unabhängige
Umgebungs-Inkonsistenz (nicht Teil des Diffs, keine Datei dieses Changes
betroffen) — kein Hinweis auf einen Produktivcode-Fehler, da derselbe
Testlauf auf dem Host (`npm run test -- --run` in `frontend/`)
anstandslos mit `33 passed (33)` / `407 passed (407)` durchläuft (siehe
Abschnitt 5). Empfehlung: separater Triage-Eintrag für die
Docker-Node-Container-Umgebung, analog zum bereits offenen Triage-Eintrag
zur fehlenden `docker-compose.mysql.yml` (siehe Auto-Memory
"Missing local MySQL compose triage") — nicht Teil dieser Abnahme.

## Erfüllt

- Beide Tasks (T01 Backend, T02 Frontend) vollständig, spec-konform
  implementiert und getestet.
- Alle vier bindenden User-Entscheidungen aus der Triage im Code
  nachweisbar umgesetzt und durch dedizierte Tests abgesichert.
- Keine "Muss"-/"Sollte"-Befunde aus den Reviews offen, nur kosmetische
  "Könnte"-Hinweise.
- Drei vom Tester gefundene Cross-Task-Lücken geschlossen (Fehlerfall,
  Rollen-Trennschärfe), volle Suite grün (Backend 978/981, Frontend
  407/407).
- `openspec validate --strict` erfolgreich.
- Kein Merge-Konfliktrisiko: `git merge-base feature/add-invoice-article-selection main`
  ist identisch mit dem aktuellen `main`-HEAD (`790ca3f`) — `main` ist
  seit dem Branchen nicht weitergelaufen, ein künftiger Merge ist
  konfliktfrei (Fast-Forward-fähig).
- `composer qa`, `npm run test`, `npm run build` laufen alle grün/ohne
  Warnings (Frontend-Suite auf dem Host verifiziert, siehe Abschnitt 7
  zur Docker-Node-Umgebungsbesonderheit).

## Offen / Nacharbeit

- **Kein Muss-Punkt.** Eine Fachfrage zur Entscheidung bei User-Gate 2:
  siehe Abschnitt 6 (`is_from_price`/"ab-Preis" im Artikel-Select).
  Architekten-Empfehlung: Variante A (so akzeptieren, optionaler
  Folge-Change).
- Rein prozessual: `proposal.md`, `design.md`, `specs/`,
  `verification.md`, beide `task-T0X.review.md` sowie die Triage-Datei
  lagen zum Zeitpunkt dieser Abnahme noch ungetrackt im
  Arbeitsverzeichnis (nicht committet). Inhaltlich wurden alle Dateien
  bereits vollständig gelesen und geprüft — sie fehlten nur im
  Commit-Verlauf. Ich committe sie zusammen mit `acceptance.md`, damit
  der vollständige Papier-Trail Teil der Historie ist (reine
  Dokumentation, kein Code).

## Empfehlung an den User

Der Change ist inhaltlich, testtechnisch und strukturell vollständig und
bereit für User-Gate 2. Vor der finalen Freigabe nur noch die in
Abschnitt 6 beschriebene Fachfrage zum `is_from_price`-Select-Label
entscheiden (Variante A empfohlen) — technisch und prozessual steht der
Archivierung/dem PR danach nichts entgegen.
