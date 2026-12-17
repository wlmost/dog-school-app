# Test-Report: T01 + T02 (add-invoice-article-selection)

**Status:** alle-gruen

**Rolle:** Cross-Task-/Cross-Change-Lückenprüfung (siehe Auftrag). T01
(Backend) und T02 (Frontend) waren bereits implementiert und beide mit
eigenen, grünen Tests versehen (`task-T01.notes.md`, `task-T02.notes.md`).
Dieser Report dokumentiert die zusätzlich gefundenen und geschlossenen
Lücken sowie einen echten, nicht gefixten Produktcode-Befund.

---

## Geprüfte Lücken-Hypothesen und Ergebnis

1. **End-to-End-Fluss (kompletter Rechnungserstellungs-Flow über
   `InvoiceFormModal.vue` inkl. Artikel-Auswahl):** Bereits durch T02
   abgedeckt — die bestehenden Tests `sendet beim Speichern ausschließlich
   description, quantity und unitPrice pro Position, auch nach einer
   Artikel-Auswahl` und `erlaubt eine Position ohne Artikel-Auswahl
   komplett frei ... zu erfassen und zu versenden` mounten die komplette
   Komponente, lösen eine echte Formular-Submission aus und prüfen den
   tatsächlich an `apiClient.post('/api/v1/invoices', ...)` gesendeten
   Payload. Keine zusätzliche Lücke gefunden, keine neuen Tests nötig.

2. **Mehrere Positionen gleichzeitig (Cross-Talk zwischen Array-Indizes):**
   Bereits durch T02 abgedeckt — `befüllt description und unit_price exakt
   der Position, in der ein Artikel ausgewählt wurde` legt explizit eine
   zweite Position an, befüllt nur Position 1 und prüft, dass Position 0
   leer bleibt. Keine zusätzliche Lücke gefunden.

3. **Leere/fehlgeschlagene Artikel-Liste (Frontend-Verhalten bei
   500/Netzwerkfehler):** **Echte Lücke gefunden und geschlossen.**
   `usePricingItems.test.ts` deckte den Fehlerfall für `loadOptions()`
   bereits auf Composable-Ebene ab (`setzt error bei API-Fehler und belässt
   items leer`), aber es gab **keinen** Test auf Komponenten-Ebene, der
   zeigt, dass `InvoiceFormModal.vue` bei einem fehlschlagenden
   `GET /api/v1/pricing-items/options` weiterhin benutzbar bleibt (Select
   zeigt nur die Default-Option, Freitext-Eingabe und Absenden
   funktionieren unverändert). Neuer Test ergänzt:
   `InvoiceFormModal.test.ts::bleibt bedienbar und erlaubt freie
   texteingabe, wenn das laden der artikel-liste fehlschlägt`.

4. **Rollenkombination im echten Request-Flow (Trainer ohne Admin-Rechte
   bekommt Zugriff auf Artikel-Liste UND darf Rechnungen anlegen):** Keine
   serverseitige Kopplung zwischen beiden Routen vorhanden (laut
   `design.md` bewusst — reine clientseitige Erstbefüllung, kein
   `pricingItemId` im Payload). Die Kombination ist durch zwei bereits
   bestehende, unabhängige Tests belegt: `PricingItemControllerTest.php::it
   liefert dieselbe liste für trainer über die options-route` (HTTP 200 für
   Trainer auf `/pricing-items/options`) und `InvoiceApiTest.php::trainer
   can create invoice` (HTTP 201 für Trainer auf `POST /api/v1/invoices`).
   Ein zusätzlicher kombinierter Test wäre redundant, da keine gemeinsame
   Codepfad-Logik existiert, die beide Routen koppelt — stattdessen wurde
   eine **angrenzende Regressionslücke** geschlossen (siehe Punkt 4b).

   **4b. Zusätzlich gefundene Lücke (Rollen-Trennschärfe):** Es gab keinen
   Test, der verifiziert, dass ein Trainer **nicht** versehentlich auch
   Zugriff auf die bestehende, admin-only Artikel-**Verwaltung**
   (`GET`/`POST /api/v1/admin/pricing-items`) erhält. Da die neue
   `can:trainer`-Route und die bestehende `can:admin`-Route denselben
   Ressourcennamen (`pricing-items`) unter unterschiedlichen Präfixen
   benutzen, ist eine explizite Abgrenzungs-Prüfung sinnvoll, um
   Konfigurationsfehler (z. B. versehentliches Registrieren der
   Verwaltungsroute unter der falschen Middleware-Gruppe) zukünftig sofort
   auffliegen zu lassen. Zwei neue Tests ergänzt:
   - `weist den zugriff auf die admin-verwaltungsliste für trainer zurück`
     (`GET /api/v1/admin/pricing-items` als Trainer → 403)
   - `weist das erstellen eines pricing-items für trainer zurück`
     (`POST /api/v1/admin/pricing-items` als Trainer → 403)

5. **`PricingItem.is_from_price` ("ab-Preis") bei Artikel-Auswahl:**
   **Echter Produktcode-Befund, NICHT gefixt** (siehe Abschnitt
   "Gefundener Befund (nicht gefixt)" unten). Test ergänzt, der das
   aktuelle Verhalten dokumentiert/fixiert.

6. **Backend-DB-Portabilität der neuen `options()`-Methode:**
   Plausibilitätscheck durchgeführt (`git diff` gelesen,
   `backend/app/Http/Controllers/Api/PricingItemController.php`): Die
   Methode verwendet ausschließlich
   `PricingItem::query()->orderBy('category')->orderBy('id')->get()` —
   identisch zur bestehenden, bereits produktiv laufenden `index()`-Methode.
   Kein raw SQL, kein `DB::raw()`/`whereRaw()`, keine Migration. Die
   Einschätzung aus `design.md` ("DB-Portabilität: nicht betroffen") ist
   zutreffend. Keine MySQL/Postgres-Matrix nötig für diesen kleinen,
   rein-additiven Change.

---

## Gefundener Befund (nicht gefixt): `is_from_price` ("ab-Preis") bei Artikel-Auswahl

**Beschreibung:** `backend/app/Models/PricingItem.php:22` (`$is_from_price`)
kennzeichnet Artikel, deren Preis als Mindestpreis zu verstehen ist (z. B.
"Einzelstunde — ab 50 €"). Das bestehende öffentliche Preis-Widget zeigt
diesen Charakter explizit an: `frontend/src/components/PricingModal.vue:41`
— `<span v-if="item.isFromPrice">ab </span>{{ formatPrice(item.price) }}`.

In der neuen Artikel-Auswahl in `InvoiceFormModal.vue` (T02,
`selectPricingItem()`, Zeile ~297-313 laut Diff) wird dieser Hinweis
**nicht** übernommen:

- Die Select-Option zeigt nur `{{ pricingItem.title }}
  ({{ formatCurrency(parseFloat(pricingItem.price)) }})`, ohne "ab"-Präfix,
  obwohl `PricingItem.isFromPrice` im geladenen Objekt bereits vorhanden
  ist (kommt aus derselben `PricingItemResource`, die `isFromPrice` liefert,
  siehe `backend/app/Http/Resources/PricingItemResource.php:28`).
- Bei Auswahl wird `unit_price` auf den **exakten** `price`-Wert gesetzt
  (z. B. `50.00`), ohne jeden Hinweis, dass es sich um einen Mindestpreis
  handelt, der im konkreten Rechnungsfall ggf. höher ausfallen muss.

**Einordnung — ist das ein echtes Problem?** Ja, aus Nutzersicht
potenziell problematisch: Ein Admin/Trainer könnte den vorbefüllten Preis
unverändert übernehmen und damit eine "ab"-Leistung zum Mindestpreis statt
zum tatsächlich erbrachten Preis abrechnen, ohne dass die UI einen Hinweis
gibt. Das ist **keine bewusste Spec-Entscheidung** — `proposal.md`,
`design.md` und `tasks.md` erwähnen `is_from_price`/`isFromPrice` an
keiner Stelle; der Architekt hat dieses Feld beim Review der
Bestandscode-Referenzen (`design.md`, "Kontext") nicht aufgegriffen. Da
der Preis laut Entscheidung 3 (`design.md`) ohnehin frei überschreibbar
bleibt, ist das Risiko ein UX-/Sorgfalts-Risiko, kein Datenintegritäts-
Risiko — aber ein reales Verbesserungspotenzial.

**Nicht behoben**, da Produktivcode-Änderung außerhalb des Testers-Mandats.
Stattdessen dokumentiert und per Test fixiert:
`InvoiceFormModal.test.ts::übernimmt bei einem ab-preis-artikel den
exakten preis ohne "ab"-hinweis in auswahl und position`. Dieser Test
**bestätigt lediglich das aktuelle Verhalten** (grün, keine
Fehlerbehauptung) — er dient dazu, dass eine künftige Korrektur (z. B.
"ab "-Präfix im Select-Label ergänzen, siehe `PricingModal.vue:41` als
Vorbild) bewusst gegen diesen Test entscheidet, statt ihn unbemerkt zu
brechen.

**Empfehlung an Architekt/User:** Prüfen, ob ein kleiner Folge-Change
sinnvoll ist, der (a) das "ab "-Präfix im Select-Label ergänzt (analog
`PricingModal.vue:41`) und/oder (b) nach Auswahl eines `isFromPrice`-Artikels
einen kurzen visuellen Hinweis beim Preisfeld einblendet. Kein Blocker für
diesen Change, da reine Komfortfunktion mit frei überschreibbarem Preis.

---

## Hinzugefügte / geänderte Dateien

| Datei | Art | Änderung |
|---|---|---|
| `backend/tests/Feature/Api/PricingItemControllerTest.php` | geändert | 2 neue Tests (Trainer-Abgrenzung gegen Admin-CRUD) |
| `frontend/src/components/InvoiceFormModal.test.ts` | geändert | `mountModal()` um optionalen Fehler-/Override-Parameter erweitert (kein Verhaltenswechsel bestehender Aufrufe), 2 neue Tests (Fehlerfall + `is_from_price`-Befund), 1 neue Fixture `abPreisItem` |

Keine Produktivcode-Datei wurde geändert (verifiziert per `git status`
unten).

---

## Akzeptanzkriterien-Abdeckung (T01 + T02, zusätzlich zur bestehenden Abdeckung)

Alle in `tasks.md` gelisteten Akzeptanzkriterien waren bereits von T01/T02
grün (siehe `task-T01.notes.md`, `task-T02.notes.md`). Diese Session ergänzt
keine neuen formalen Akzeptanzkriterien, sondern schließt Lücken, die bei
isolierter Task-Betrachtung nicht abgedeckt waren (siehe oben, Punkte 3, 4b,
5). Kein Akzeptanzkriterium ist nicht-testbar.

---

## Ausführungs-Ergebnis

### Backend — gezielter Lauf (`PricingItemControllerTest`)

```
$ docker compose exec php vendor/bin/pest --filter=PricingItemControllerTest

   PASS  Tests\Feature\Api\PricingItemControllerTest
  ✓ it liefert http 200 für die öffentliche preisübersicht ohne authent…
  ✓ it liefert ein leeres data-array wenn keine pricing-items vorhanden…
  ✓ it liefert die response-struktur mit einem data-array
  ✓ it gibt pricing-items gruppiert nach kategorie zurück
  ✓ it liefert je einen gruppen-eintrag mit category und items-schlüsse…
  ✓ it serialisiert isFromPrice als camelcase-schlüssel
  ✓ it weist die admin-liste zurück wenn kein token vorhanden ist
  ✓ it liefert eine flache liste aller pricing-items für admins
  ✓ it liefert eine flache liste aller pricing-items für admins über di…
  ✓ it liefert dieselbe liste für trainer über die options-route
  ✓ it weist die options-route für customer zurück
  ✓ it weist die options-route zurück wenn kein token vorhanden ist
  ✓ it weist den zugriff auf die admin-verwaltungsliste für trainer zur…   [NEU]
  ✓ it weist das erstellen eines pricing-items für trainer zurück          [NEU]
  ✓ it weist das erstellen zurück wenn kein token vorhanden ist
  ✓ it erstellt ein pricing-item als admin mit validen daten
  ✓ it lehnt das erstellen ab wenn pflichtfelder fehlen
  ✓ it aktualisiert ein pricing-item als admin
  ✓ it löscht ein pricing-item als admin
  ✓ it weist das löschen zurück wenn kein token vorhanden ist

  Tests:    20 passed (114 assertions)
  Duration: 1.06s
```

### Backend — volle QA-Pipeline (`composer qa` in Docker)

```
$ docker compose exec php composer qa

lint (Pint --test):        PASS ... (0 Fehler)
stan (PHPStan):            [OK] No errors
compat-check (phpcs):      kein Fehlerblock → keine Verstöße
test (Pest, volle Suite):  3 skipped, 978 passed (3079 assertions)
Exit code: 0
```

(Baseline vor dieser Session laut `task-T01.notes.md`: `3 skipped, 976
passed`. Zuwachs von genau +2 Tests entspricht den beiden neuen
Backend-Tests.)

### Frontend — gezielter Lauf (`InvoiceFormModal.test.ts` + `usePricingItems.test.ts`)

```
$ npx vitest run src/components/InvoiceFormModal.test.ts src/composables/usePricingItems.test.ts --reporter=verbose

 ✓ usePricingItems > loadPublic() > befüllt groups bei Erfolg, setzt loading auf false und error auf null
 ✓ usePricingItems > loadPublic() > setzt error bei API-Fehler und belässt groups leer
 ✓ usePricingItems > loadPublic() > setzt generische Fehlermeldung wenn kein Error-Objekt geworfen wird
 ✓ usePricingItems > loadAll() > befüllt items bei Erfolg
 ✓ usePricingItems > loadAll() > setzt loading korrekt zurück nach Erfolg
 ✓ usePricingItems > loadOptions() > befüllt items bei Erfolg
 ✓ usePricingItems > loadOptions() > setzt error bei API-Fehler und belässt items leer
 ✓ usePricingItems > createItem() > ruft pricingItemsApi.create() mit korrekten Daten auf und hängt neues Item an items an
 ✓ usePricingItems > createItem() > aktualisiert items direkt ohne loadAll() aufzurufen
 ✓ usePricingItems > deleteItem() > ruft pricingItemsApi.delete() mit der übergebenen ID auf
 ✓ usePricingItems > deleteItem() > entfernt das gelöschte Item aus items
 ✓ InvoiceFormModal > lädt die Artikel-Liste beim Öffnen des Modals über pricingItemsApi.getOptions()
 ✓ InvoiceFormModal > befüllt description und unit_price exakt der Position, in der ein Artikel ausgewählt wurde
 ✓ InvoiceFormModal > lässt den befüllten Preis nach Artikel-Auswahl frei editierbar, ohne ihn zurückzusetzen
 ✓ InvoiceFormModal > erlaubt eine Position ohne Artikel-Auswahl komplett frei mit Text und Preis zu erfassen und zu versenden
 ✓ InvoiceFormModal > sendet beim Speichern ausschließlich description, quantity und unitPrice pro Position, auch nach einer Artikel-Auswahl
 ✓ InvoiceFormModal > bleibt bedienbar und erlaubt freie texteingabe, wenn das laden der artikel-liste fehlschlägt     [NEU]
 ✓ InvoiceFormModal > übernimmt bei einem ab-preis-artikel den exakten preis ohne "ab"-hinweis in auswahl und position  [NEU]

 Test Files  2 passed (2)
      Tests  18 passed (18)
```

### Frontend — volle Suite + Lint + Build

```
$ npm run test
 Test Files  33 passed (33)
      Tests  407 passed (407)

$ npm run lint
✖ 3287 problems (0 errors, 3287 warnings)
(ausschließlich bestehende Baseline-Warnings, keine neuen Fehler)

$ npm run build
vue-tsc -b && vite build
✓ 651 modules transformed.
✓ built in 1.64s
(keine Warnings/Fehler)
```

(Baseline vor dieser Session laut `task-T02.notes.md`: 405 Tests. Zuwachs
von genau +2 Tests entspricht den beiden neuen Frontend-Tests in
`InvoiceFormModal.test.ts`.)

---

## Fehler (falls vorhanden)

Keine. Alle bestehenden und neuen Tests sind grün, keine Regressionen.
Kein Produktivcode wurde verändert (nur Testdateien).
