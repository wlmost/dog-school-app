# Notes T02: Artikel-Auswahl in `InvoiceFormModal.vue`

**Agent:** dev-typescript
**Datum:** 2026-12-17

## Ergebnis (Kurzfassung)

**Grün, keine Abweichung vom Design.** Artikel-Auswahl pro
Rechnungsposition implementiert, lädt über die neue, auth-geschützte
Route `GET /api/v1/pricing-items/options` (T01). Auswahl befüllt
`description`/`unit_price` der betroffenen Position einmalig; es wird
keine Artikel-Referenz in `form.items` gespeichert oder an die API
gesendet. Preis bleibt danach frei editierbar. Freie Positionen ohne
Artikel-Auswahl funktionieren unverändert. `npm run lint`, `npm run
test` und `npm run build` laufen alle grün/ohne Warnings.

## Geänderte/neue Dateien

- `frontend/src/api/pricingItems.ts` — neue Methode
  `pricingItemsApi.getOptions(): Promise<PricingItem[]>`, analog zu
  `getAll()`, ruft `GET /api/v1/pricing-items/options` auf, gleiches
  Antwortformat `{ data: PricingItem[] }`.
- `frontend/src/composables/usePricingItems.ts` — neue Funktion
  `loadOptions()`, analog zu `loadAll()` (gleiches Loading-/
  Error-Handling-Muster), schreibt in `items`; im Rückgabe-Objekt des
  Composable ergänzt.
- `frontend/src/components/InvoiceFormModal.vue`:
  - Neue Spalte "Artikel" mit einem `<select>` pro Position (vor dem
    Beschreibungsfeld), gruppiert per `<optgroup>` nach `category`.
    Default-Option "Artikel wählen..." (Wert `""`, keine Auswahl = kein
    Effekt).
  - `usePricingItems().loadOptions()` wird in `onMounted()` zusätzlich
    zu `loadCustomers()`/`loadSettings()` aufgerufen.
  - Neuer `@change`-Handler `selectPricingItem(index, event)`: liest
    die gewählte `pricingItem.id` aus dem nativen `<select>`-Element,
    sucht das passende `PricingItem` in der geladenen Liste und
    überschreibt `form.items[index].description` (= `title`) und
    `form.items[index].unit_price` (= `parseFloat(price)`, da
    `PricingItem.price` als `string` typisiert ist). Danach wird
    `select.value` wieder auf `''` zurückgesetzt — das Select ist eine
    reine Auslöse-Aktion, keine dauerhaft gebundene Auswahl (kein
    `pricingItemId` o. ä. im Positions-Objekt, `form.items` behält
    exakt die bestehende Struktur `{ description, quantity,
    unit_price }`). Der Payload in `handleSubmit()` ist dadurch
    strukturell unverändert geblieben (keine Änderung an
    `handleSubmit()` nötig).
  - Beide Eingabefelder (`item.description`, `item.unit_price`) bleiben
    normale, editierbare `<input>`-Elemente — keine `readonly`/Sperr-
    Logik nach Auswahl.
- `frontend/src/components/InvoiceFormModal.test.ts` (neu) — erste
  Testdatei für diese Komponente (existierte laut Skeptiker-Bericht
  noch nicht). Deckt ab:
  - Artikel-Liste wird beim Öffnen über `pricingItemsApi.getOptions()`
    geladen, Optionen enthalten Titel + formatierten Preis.
  - Auswahl eines Artikels befüllt `description`/`unit_price` exakt
    der ausgewählten Position (zweite Position befüllt, erste bleibt
    leer).
  - Preis bleibt nach Auswahl frei editierbar, manuelle Änderung wird
    nicht zurückgesetzt.
  - Eine Position ohne Artikel-Auswahl kann frei erfasst und abgesendet
    werden (Payload enthält `description`/`quantity`/`unitPrice` wie
    eingegeben).
  - Payload beim Absenden enthält nach einer Artikel-Auswahl
    ausschließlich `description`, `quantity`, `unitPrice` pro Position
    (explizit per `Object.keys(...).sort()` geprüft, kein
    `pricingItemId` o. ä.).
  - Mocking-Stil orientiert an `InvoiceDetailModal.test.ts`/
    `InvoicesView.integration.test.ts`: `@/api/client` und
    `@/api/pricingItems` komplett gemockt, HeadlessUI-Stubs identisch
    zum etablierten Vorbild.
- `frontend/src/composables/usePricingItems.test.ts` — ergänzt um
  `getOptions` im `vi.mock(...)`-Factory-Objekt (sonst hätte
  `usePricingItems.ts` beim Import des gemockten Moduls ein
  `undefined` für `getOptions` erhalten) sowie zwei neue Tests für
  `loadOptions()` (Erfolg befüllt `items`, Fehler setzt `error` und
  lässt `items` leer), analog zu den bestehenden `loadAll()`-Tests.

## Entscheidungen / Annahmen

- **Gruppierung der Artikel-Liste:** Per `<optgroup>` nach `category`,
  da die Backend-Route bereits nach `category, id` sortiert ausliefert
  (T01) — kein zusätzliches Client-seitiges Sortieren nötig, nur
  Gruppierung via `computed`.
- **Select-Reset nach Auswahl:** Nicht explizit in `tasks.md`
  vorgeschrieben, aber notwendig, damit ein erneutes Auswählen
  *desselben* Artikels (z. B. nach manueller Preisänderung, wenn der
  Nutzer den Startwert erneut übernehmen möchte) überhaupt ein
  `change`-Event auslöst — ein natives `<select>` ohne Reset würde bei
  identischem Wert kein zweites `change` feuern. Das Select ist damit
  bewusst nicht an `form.items` gebunden (kein `v-model`), sondern ein
  reiner, zustandsloser Auslöser.
- **Spaltenlayout:** Die bestehende 12-Spalten-Grid-Aufteilung wurde
  umverteilt (Artikel 3, Beschreibung 4, Menge 1, Einzelpreis 1,
  Gesamt 2, Löschen 1), um Platz für die neue Spalte zu schaffen, ohne
  die Gesamtbreite zu sprengen.

## QA-Lauf

Hinweis: `node_modules/esbuild` lag initial mit
`@esbuild/linux-arm64` statt `@esbuild/darwin-arm64` vor (Artefakt
einer früheren Docker-/Linux-Installation im selben `node_modules`),
wodurch `npm run build`/`vitest` zunächst mit einem Startup-Error
abbrachen. Behoben durch `npm install` (plattformspezifisches
Optional-Dependency nachinstalliert). Dabei entstandene
`package-lock.json`-Diffs (reine `"peer": true`-Marker-Ergänzungen
durch eine neuere lokale npm-Version, keine inhaltliche Änderung)
wurden **nicht committet** (`git checkout -- frontend/package-lock.json`),
um das Review nicht mit unzusammenhängendem Lockfile-Rauschen zu
belasten.

```bash
npm run lint    # 0 errors, nur bestehende Baseline-Warnings (any, etc.)
npm run test    # 33 Test-Dateien, 405 Tests, alle grün
npm run build   # vue-tsc -b && vite build — erfolgreich, keine Warnings/Fehler
```

Ein TypeScript-Strict-Fehler (`noUncheckedIndexedAccess`, aus
`@vue/tsconfig`) trat beim ersten Build-Lauf in
`InvoiceFormModal.vue` (`form.value.items[index]` ohne Undefined-Guard)
und im neuen Test (`findAll(...)[index]`-Zugriffe) auf — behoben durch
eine explizite `position`-Variable mit Existenz-Check in
`selectPricingItem()` bzw. durch Non-Null-Assertions (`!`) in den
Test-Helper-Funktionen (dort durch Testdesign garantiert, da die
Indizes nur nach vorherigem `addPosition()` verwendet werden).

## Abgrenzung

- Keine Änderung an `backend/` (T01, bereits gemergt als Commit
  `1508fd4`).
- Keine neue Datenbank-Spalte/Migration, keine Artikel-Referenz im
  Rechnungs-Payload — wie in `design.md` Entscheidung 2 gefordert.
- `tasks.md` T02 in diesem Change ist abgehakt (alle
  Akzeptanzkriterien auf `[x]`).
