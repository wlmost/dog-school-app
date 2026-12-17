# Triage: Artikel-Auswahl mit automatischer Preisbefüllung bei Rechnungserstellung

**Pfad:** klein (nach User-Entscheidungen vom 2026-12-17, siehe Abschnitt
"User-Entscheidungen" unten — ursprünglich konservativ als "standard"
eingestuft, da die Weichenstellung vor Klärung offen war)
**Geschätzter Umfang:** ca. 4–9 Dateien (Schätzung, abhängig von offenen Fragen unten), TypeScript (Frontend sicher betroffen) + ggf. PHP (Backend, nur falls Rückverknüpfung Artikel↔Position gewünscht ist)
**Risiko:** niedrig bis mittel — keine bestehende öffentliche API wird gebrochen; falls eine neue Spalte/FK an `invoice_items` ergänzt wird, ist das eine additive Migration (MySQL/Postgres-Kompatibilität gemäß CLAUDE.md 4.2 zu prüfen), kein Breaking Change.
**Klarheit:** mehrdeutig — die fachliche Grundidee ist klar, aber mehrere Entscheidungen bestimmen den tatsächlichen Zuschnitt (siehe Rückfragen).

## Anforderung (Zusammenfassung)

Beim Erstellen einer Rechnung (sowohl als Trainer als auch als Admin) möchte
der User bei einer Rechnungsposition statt freier Texteingabe einen
vordefinierten "Artikel" (z. B. "Gruppenstunde", "Einzelstunde") aus den
Einstellungen auswählen können. Nach Auswahl soll der Preis automatisch in
das Preisfeld der Position übernommen werden, statt dass Bezeichnung und
Preis manuell eingetippt werden müssen.

## Bestandscode-Analyse (Ist-Zustand, verifiziert im Code auf `main`)

**Es gibt bereits exakt das passende "Artikel"-Konzept — `PricingItem`:**

- `backend/app/Models/PricingItem.php:12-58` — Model mit Feldern `category`,
  `title`, `price` (`decimal:2`), `unit`, `description`, `is_from_price`.
  Beispieldaten aus der ursprünglichen Triage
  (`openspec/triage/archive/20260514104852-pricing-overview.md:56-60`)
  enthalten exakt "Gruppenstunden" und "Einzelstunden" als Kategorien/Titel
  — der User bezieht sich mit "Artikel aus den Einstellungen" erkennbar auf
  dieses bereits bestehende Datenmodell, nicht auf ein neu zu erstellendes.
- `backend/database/migrations/2026_05_14_000001_create_pricing_items_table.php`
  — Tabelle existiert bereits produktiv.
- `backend/app/Http/Controllers/Api/PricingItemController.php:25-40` —
  `publicIndex()` liefert **ohne Auth** alle Pricing-Items gruppiert nach
  Kategorie (für die öffentliche Preisseite/-Modal gedacht,
  `frontend/src/components/PricingModal.vue`).
- `backend/app/Http/Controllers/Api/PricingItemController.php:45-50` sowie
  `backend/routes/api.php:87-94` — Die CRUD-Verwaltung
  (`/api/v1/admin/pricing-items`) liegt hinter `can:admin`-Middleware,
  **nicht** hinter `can:trainer`. Pflege ist also bereits laut bestehender
  Architektur-Entscheidung admin-only (konsistent mit der Rückfrage #3 aus
  der `pricing-overview`-Triage: "Neuer Tab in SettingsView", dort ebenfalls
  nur im Admin-Bereich sichtbar — `frontend/src/views/SettingsView.vue:477-584`).
- Frontend-Pflege bereits vorhanden: `frontend/src/composables/usePricingItems.ts`,
  `frontend/src/components/PricingItemForm.vue`,
  `frontend/src/api/pricingItems.ts`.

**Rechnungserstellung ist aktuell komplett freitextbasiert, keine Verbindung
zu `PricingItem`:**

- `frontend/src/components/InvoiceFormModal.vue:86-98` — Pro Position nur
  drei freie Eingabefelder: `item.description` (Text), `item.quantity`,
  `item.unit_price`. Keine Auswahl/Dropdown, keine Vorbefüllung.
- `frontend/src/components/InvoiceFormModal.vue:174-182,241-243` — `form.items`
  wird mit leeren Werten initialisiert (`addItem()` fügt `{ description: '',
  quantity: 1, unit_price: 0 }` hinzu); kein Bezug zu `PricingItem` oder
  dessen API.
- `backend/app/Http/Requests/StoreInvoiceRequest.php:33-37` — Validierung
  erwartet nur `items.*.description` (string), `items.*.quantity`,
  `items.*.unitPrice`, `items.*.taxRate` — **kein** `pricingItemId`-Feld.
- `backend/app/Models/InvoiceItem.php:37-44` und
  `backend/database/migrations/2025_12_22_185120_create_invoice_items_table.php:14-21`
  — Tabelle/Model kennen nur `description`, `quantity`, `unit_price`,
  `tax_rate`, `amount` — **keine** Fremdschlüssel-Spalte zu `pricing_items`.
  Eine Rückverfolgung "welche Rechnungsposition basiert auf welchem Artikel"
  existiert nicht.
- `backend/app/Http/Resources/InvoiceItemResource.php:20-29` — exponiert
  entsprechend ebenfalls kein `pricingItemId`.

**Rollen Trainer/Admin bei Rechnungserstellung:**

- `backend/app/Policies/InvoicePolicy.php:51-55` — `create()`: sowohl Admin
  als auch Trainer dürfen Rechnungen erstellen (`$user->isAdminOrTrainer()`).
  Kein rollenspezifischer Unterschied in der Rechnungserstellungs-Maske zu
  erwarten.
- Für die Artikel-**Auswahl** (nicht Pflege) würde ein Trainer mangels
  `can:admin` nicht auf `/api/v1/admin/pricing-items` zugreifen können,
  wohl aber auf die bereits ungeschützte `publicIndex`-Route
  (`backend/routes/api.php:57`, kein Auth-Middleware) — technisch
  funktionsfähig, aber architektonisch bemerkenswert, dass eine
  authentifizierte Trainer-Maske eine öffentliche, auth-freie Route
  mitbenutzen würde. Der Architekt sollte entscheiden, ob stattdessen eine
  eigene auth-geschützte "nur lesen"-Route für Admin+Trainer sauberer ist.

## Komplexitätsbewertung

Minimal-Variante (nur UI-Vorbefüllung, keine dauerhafte Verknüpfung):
- Frontend: `InvoiceFormModal.vue` um ein Auswahlfeld (Datalist/Select)
  erweitern, das `PricingItem`-Liste lädt und bei Auswahl `description` +
  `unit_price` vorbefüllt, Preis bleibt danach frei editierbar. Ggf. neuer
  Composable-Aufruf (`usePricingItems` existiert bereits und kann
  wiederverwendet werden) plus zugehöriger Test
  (`frontend/src/components/InvoiceFormModal.test.ts`, falls vorhanden —
  nicht separat verifiziert, siehe Hinweis unten).
- Kein Backend-Change nötig, wenn keine Rückverknüpfung gespeichert werden
  muss.
→ Das wäre **klein** (1–3 Dateien, kein Schnittstellenbruch).

Erweiterte Variante (Artikel-Referenz wird pro Rechnungsposition
gespeichert, z. B. für Auswertungen/Reporting):
- Neue additive Migration (`pricing_item_id` nullable FK auf
  `invoice_items`), Model-Erweiterung (`InvoiceItem::$fillable`,
  Relation), `StoreInvoiceRequest`/`UpdateInvoiceRequest`-Erweiterung,
  `InvoiceItemResource`-Erweiterung, Frontend-Payload-Erweiterung.
→ Das wäre **standard** (mehrere Backend- + Frontend-Dateien, zusätzliches
  Feld in einer bestehenden Response-Struktur — kein Bruch, aber
  Schnittstellen-Erweiterung).

Da diese Weichenstellung vor der Architekten-Arbeit nicht sicher zu
entscheiden ist und zusätzlich die Zugriffsfrage (öffentliche vs.
auth-geschützte Pricing-Item-Route für die Auswahl) offen ist, wird
konservativ **standard** eingestuft, nicht "klein". Der Architekt kann bei
Klärung "keine Rückverknüpfung nötig + öffentliche Route reicht" im
Vorschlag selbst auf "klein" herunterstufen.

**Ungeprüfte Referenz:** Ob für `InvoiceFormModal.vue` bereits ein
Vitest-Test existiert, wurde nicht verifiziert (nur `InvoiceDetailModal.test.ts`,
`InvoicePaymentDialog.test.ts`, `InvoiceSendDialog.test.ts` wurden per Grep
gefunden, kein `InvoiceFormModal.test.ts` in der Trefferliste) — der
Tester-Agent sollte das zu Beginn der Implementierung erneut prüfen.

## Rückfragen an den User

- **Dauerhafte Verknüpfung:** Soll gespeichert werden, welcher Artikel
  (`PricingItem`) einer Rechnungsposition zugrunde liegt (z. B. für
  spätere Auswertung "wie oft wurde Artikel X abgerechnet"), oder dient die
  Auswahl nur der komfortablen Erstbefüllung, danach ist die Position reiner
  Freitext wie bisher (keine Rückverknüpfung in der DB)?
- **Preis nach Auswahl überschreibbar?** Soll der automatisch befüllte Preis
  danach weiterhin frei änderbar bleiben (z. B. für Rabatte/Sonderfälle),
  oder soll er bei Artikel-Auswahl fix sein?
- **Weiterhin freie Positionen möglich?** Soll es neben der Artikel-Auswahl
  weiterhin möglich sein, eine Position komplett frei (Bezeichnung + Preis
  manuell) ohne Artikel-Bezug zu erfassen (z. B. für Sonderleistungen, die
  nicht in der Preisliste stehen)?
- **Zugriffsweg für die Auswahl:** Soll die Artikel-Auswahl in der
  Rechnungsmaske die bestehende öffentliche, auth-freie Route
  `GET /api/v1/pricing-items` (`backend/routes/api.php:57`) mitbenutzen,
  oder ist eine neue auth-geschützte Nur-Lese-Route für Admin+Trainer
  (analog zu anderen Leseendpunkten) sauberer? Das betrifft nur den
  Zugriffsweg, nicht die Datenpflege — die Pflege bleibt in jedem Fall
  admin-only wie bisher.
- **Mandantenfähigkeit/Varianten:** Gibt es nur eine globale Preisliste
  (wie aktuell implementiert) oder wird hier implizit eine Unterscheidung
  je Hundeschule/Standort erwartet? (Aktueller Code kennt keine
  Mandantentrennung bei `PricingItem` — falls hier nichts anderes gewünscht
  ist, einfach bestätigen, dass die globale Liste ausreicht.)

## User-Entscheidungen (2026-12-17)

Die vier Rückfragen oben wurden vom User wie folgt entschieden:

1. **Dauerhafte Verknüpfung:** Keine. Die Artikel-Auswahl dient nur der
   komfortablen Erstbefüllung von `description`/`unit_price`; danach ist
   die Position weiterhin reiner Freitext wie bisher. **Keine** neue
   Migration/FK auf `invoice_items`, **kein** Backend-Change an
   `StoreInvoiceRequest`/`InvoiceItem`/`InvoiceItemResource`.
2. **Preis nach Auswahl überschreibbar:** Ja — der vorbefüllte Preis bleibt
   frei editierbar (z. B. für Rabatte/Sonderfälle).
3. **Weiterhin freie Positionen möglich:** Ja — die Artikel-Auswahl ist eine
   zusätzliche Komfortfunktion, Freitext-Positionen ohne Artikel-Bezug
   bleiben weiterhin möglich.
4. **Zugriffsweg:** Neue auth-geschützte Nur-Lese-Route für Admin+Trainer
   (nicht die bestehende öffentliche `publicIndex()`-Route
   `backend/routes/api.php:57` mitbenutzen). Die Artikel-**Pflege** bleibt
   unverändert admin-only.

**Why:** Damit entfällt die in der Komplexitätsbewertung beschriebene
"Erweiterte Variante" (Rückverknüpfung) vollständig — es bleibt bei der
"Minimal-Variante" aus diesem Dokument, erweitert nur um eine neue
auth-geschützte Leseroute (Backend: ein neuer Controller-Method/Route statt
`publicIndex()`-Wiederverwendung; kein neues Model, keine Migration).

**How to apply:** Architekt und nachfolgende dev-Agenten müssen diese vier
Entscheidungen als bindend behandeln. Konkret:
- `backend/app/Http/Controllers/Api/PricingItemController.php` um eine neue
  Methode (z. B. `indexForAuthenticatedUsers()`) erweitern, neue Route in
  `backend/routes/api.php` hinter normaler Auth-Middleware (nicht
  `can:admin`, aber auch nicht auth-frei) für Admin+Trainer.
- `frontend/src/components/InvoiceFormModal.vue` um Artikel-Auswahl
  (z. B. Select/Datalist pro Position) erweitern, die bestehende
  `usePricingItems`-Infrastruktur ggf. um einen Aufruf der neuen Route
  erweitern; bei Auswahl `description` + `unit_price` vorbefüllen, Feld
  bleibt editierbar; "freie Position" bleibt Default-Verhalten ohne
  Pflichtauswahl.
- Mandantenfähigkeit (Rückfrage 5) wurde nicht explizit verneint — da keine
  der vier Antworten das Thema berührt und der Bestandscode ohnehin keine
  Mandantentrennung bei `PricingItem` kennt, gilt implizit: globale Liste
  ausreichend, keine Änderung an diesem Punkt nötig. Der Architekt sollte
  das im `design.md` kurz als Annahme festhalten, nicht erneut beim User
  nachfragen.

## Empfohlene nächste Aktion

`@architect` (Modus A) mit dem Auftrag, `add-invoice-article-selection`
(oder ähnliche change-id) als openspec-Change auf Basis dieser Triage-Datei
**inklusive der User-Entscheidungen oben** auszuarbeiten. Umfang ist jetzt
klar als **klein** umrissen: eine neue Backend-Route (kein neues Model,
keine Migration) + eine Frontend-Erweiterung von `InvoiceFormModal.vue`.
