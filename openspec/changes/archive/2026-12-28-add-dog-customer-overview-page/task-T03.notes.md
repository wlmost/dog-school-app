# Notes T03: `CustomerDetailModal.vue` entfernen, Navigation in `CustomersView.vue` und `DogsView.vue` verdrahten

## Änderung

- `frontend/src/components/CustomerDetailModal.vue` gelöscht (keine
  zugehörige Testdatei im Bestand vorhanden — nichts weiter zu
  entfernen).
- `frontend/src/views/customers/CustomersView.vue`:
  - Import und Template-Vorkommen von `CustomerDetailModal` entfernt,
    Ref `showDetailModal` und `closeDetailModal()` entfernt.
  - `useRouter()` ergänzt (`import { useRouter } from 'vue-router'`).
  - `viewCustomer(customer)` umgebaut: genau ein Hund →
    `router.push({ name: 'DogOverview', params: { id: dogs[0].id } })`;
    mehrere Hunde → `router.push({ name: 'Dogs', query: { customerId:
    String(customer.id) } })`; kein Hund → `showWarning('Kein Hund
    vorhanden', 'Dieser Kunde hat noch keinen Hund.')`, kein
    Navigationsversuch (neuer Import `showWarning` aus
    `@/utils/errorHandler`).
  - `editCustomer(customer)` um die Zeile `showDetailModal.value =
    false` bereinigt — besteht jetzt nur noch aus
    `selectedCustomer.value = customer` und `showFormModal.value =
    true`, identisch zum bisherigen Verhalten.
- `frontend/src/views/dogs/DogsView.vue`:
  - `useRoute()`/`useRouter()` ergänzt.
  - `viewDog(dog)` (bisheriger wirkungsloser Stub) umgebaut zu
    `router.push({ name: 'DogOverview', params: { id: dog.id } })`.
  - `loadDogs()`: `route.query.customerId` wird, falls gesetzt, als
    zusätzlicher `customerId`-Parameter ins bestehende
    `params`-Objekt übernommen (Backend-Filterung existiert bereits,
    `DogController.php:66-68`, liest exakt `customerId` aus dem
    Request — verifiziert vor der Umsetzung).
- Neue Tests `frontend/src/views/customers/CustomersView.test.ts` (4
  Tests: alle drei Navigationsfälle + Regressionstest für
  "Bearbeiten" öffnet weiterhin `CustomerFormModal`) und
  `frontend/src/views/dogs/DogsView.test.ts` (3 Tests: Navigation beim
  Kartenklick, `customerId`-Parameter wird bei gesetzter Query ergänzt,
  bleibt bei fehlender Query weg) neu angelegt — für beide Views gab es
  zuvor keine Testdatei im Bestand.

## Abweichungen von `design.md`/`tasks.md`

Keine inhaltlichen Abweichungen. Eine Implementierungsentscheidung, die
`tasks.md` nicht explizit vorgab:

- **Pinia-Mock in `CustomersView.test.ts`:** `CustomerFormModal.vue`
  liest intern `useAuthStore()` (für die Trainer-Vorbelegung des
  Formulars, nicht Teil dieser Task). Ohne Mock schlägt das Mounten mit
  `"getActivePinia()" was called but there was no active Pinia` fehl.
  Gelöst durch `vi.mock('@/stores/auth', () => ({ useAuthStore: vi.fn(()
  => ({ user: { id: 1, role: 'admin' } })) }))`, analog zum bereits im
  Bestand etablierten Muster (`CoursesView.test.ts`).
- **Ein Kommentar in `DogOverviewView.vue:372-375`** referenziert
  weiterhin den Dateinamen `CustomerDetailModal.vue` als historische
  Quellenangabe für die 1:1 übernommene `getBookingStatusClass`/
  `getBookingStatusLabel`-Logik (siehe `task-T02.notes.md`). Das ist
  eine korrekte, beabsichtigte Dokumentation ("entfernten
  CustomerDetailModal.vue") und kein Import/keine funktionale Referenz
  — `grep -r CustomerDetailModal frontend/src` liefert daher einen
  Kommentar-Treffer, aber keinen Code-Treffer. Das
  Akzeptanzkriterium ("keine Datei im Projekt importiert sie noch")
  bleibt erfüllt.

## Bewusst nicht umgesetzt

Nichts — T03 ist laut `tasks.md` die letzte Task dieses Changes; alle
dort beschriebenen Punkte (1-4) sind vollständig umgesetzt.

## QA-Ergebnisse (`frontend/`, ausgeführt via `docker compose exec node ...`)

- `npx vitest run`: 37 Testdateien, 441 Tests, alle grün (7 neue Tests
  für `CustomersView.vue`/`DogsView.vue`, keine Regression,
  insbesondere `router/index.test.ts` bleibt grün).
- `npm run lint`: 0 Fehler (3339 Warnings, ausschließlich Bestand/
  bereits als `warn` herabgestufte Regeln — 63 weniger als bei T02,
  da `CustomerDetailModal.vue` mit seinen eigenen Warnings entfernt
  wurde).
- `npm run build` (`vue-tsc -b && vite build`): erfolgreich, keine
  TypeScript-Fehler, kein Warning-Output (nur die vom Bestand bereits
  bekannte, unabhängige `browserslist`-Datenbank-Meldung).

## Offene Punkte für Reviewer/Tester

- Keine. Damit sind alle drei Tasks (T01-T03) aus `tasks.md`
  implementiert.
