# Triage: Trainer sieht beim Rechnung-Erstellen keine Kleinunternehmerregelung aus den Einstellungen

**Pfad:** klein
**Geschätzter Umfang:** ca. 3–4 Dateien, ausschließlich Backend (PHP/Laravel):
`backend/routes/api.php`, `backend/app/Policies/SettingPolicy.php`,
`backend/app/Http/Controllers/Api/SettingsController.php`, ggf. kleine
Folgeanpassung in `frontend/src/components/InvoiceFormModal.vue` (Fehlerbehandlung
im Catch-Block). Kein neues Capability/Modul, eine zusammenhängende
vertikale Scheibe.
**Risiko:** mittel — das Auth-/Policy-Layer für `Setting` wird berührt
(wer darf Settings lesen), nicht nur reiner Anwendungscode. Die eigentliche
Rechnungs-Berechnung selbst ist nachweislich **nicht** betroffen (siehe Befund
unten), daher kein Daten-/Migrations-Risiko.
**Klarheit:** klar — der Bug-Report beschreibt exakt reproduzierbar das
beobachtete Symptom; die Root Cause ist im Code eindeutig lokalisierbar.
Eine Rückfrage an den User betrifft nur die **Lösungsrichtung** (siehe unten),
nicht das Verständnis der Anforderung.

## Anforderung (Zusammenfassung)

Der User berichtet: Als Trainer eine Rechnung erstellen → die Werte aus den
Einstellungen (insbesondere Kleinunternehmerregelung §19 UStG) werden nicht
übernommen. Erwartung: Das Rechnungs-Formular soll für Trainer dieselben
Einstellungswerte berücksichtigen wie für Admins.

## Befund im Code (mit Datei:Zeile)

**Root Cause: `GET /api/v1/settings` ist exklusiv admin-gated, das
Rechnungs-Formular wird aber auch von Trainern genutzt.**

1. `backend/routes/api.php:212-214` — die Route-Gruppe für
   `GET`/`PUT /api/v1/settings` ist mit `Route::middleware('can:admin')`
   umschlossen, also ausschließlich für Admins erreichbar.
2. `backend/app/Policies/SettingPolicy.php:15-19` (`viewAny()`) —
   zusätzlich (redundant zur Route-Middleware) nochmal hart auf
   `$user->isAdmin()` beschränkt; wird in
   `backend/app/Http/Controllers/Api/SettingsController.php:25`
   (`$this->authorize('viewAny', Setting::class)`) aufgerufen.
3. `frontend/src/views/invoices/InvoicesView.vue:16`
   (`v-if="!authStore.isCustomer"`) — der "Neue Rechnung"-Button und damit
   das `InvoiceFormModal` sind für **Admin UND Trainer** sichtbar
   (bestätigt auch serverseitig durch
   `backend/app/Http/Requests/StoreInvoiceRequest.php:18`:
   `$this->user()->can('admin') || $this->user()->can('trainer')`).
   Trainer dürfen also Rechnungen erstellen, aber nicht die Settings lesen.
4. `frontend/src/components/InvoiceFormModal.vue:216-238`
   (`loadSettings()`) — ruft beim Öffnen des Formulars
   `GET /api/v1/settings` auf. Für einen Trainer liefert das wegen (1)/(2)
   einen 403. Der `catch`-Block (Zeile 235-238) schluckt den Fehler
   (nur `console.error`, keine sichtbare Fehlermeldung) und setzt
   `isSmallBusiness.value = false` als stillen Fallback.
5. Konsequenz in der UI: Die Vorschau im Formular
   (`InvoiceFormModal.vue:111-124`, berechnet über `calculateTax()`/
   `calculateTotal()`, Zeile 257-266) zeigt einem Trainer **immer** 19%
   MwSt und nie den §19-UStG-Hinweis — unabhängig vom tatsächlichen Wert
   der Einstellung `company_small_business`. Das entspricht exakt dem
   gemeldeten Symptom ("Werte aus den Einstellungen werden nicht
   übernommen, insbesondere Kleinunternehmerregelung").

**Wichtiger Gegen-Befund — die tatsächlich gespeicherte Rechnung ist davon
nicht betroffen:**

- `backend/app/Http/Requests/StoreInvoiceRequest.php:67-68` und
  `backend/app/Http/Controllers/Api/InvoiceController.php:150-151` lesen
  `Setting::get('company_small_business', false)` **direkt über das
  Eloquent-Model** (`backend/app/Models/Setting.php:62-73`), nicht über den
  HTTP-Endpoint `/api/v1/settings`. Dieser Zugriff ist **nicht** durch
  `SettingPolicy` oder die Route-Middleware aus (1) geschützt — die
  Server-seitige Berechnung von `tax_rate`/`subtotal_amount`/`tax_amount`/
  `total_amount` berücksichtigt die Einstellung also unabhängig von der
  Trainer-Rolle korrekt.
- `frontend/src/components/InvoiceFormModal.vue:282-296`
  (`handleSubmit()`) — das an die API gesendete Payload enthält pro Item
  nur `description`, `quantity`, `unitPrice`, **keinen** `taxRate`-Wert.
  Dadurch greift in `InvoiceController::store()` immer der serverseitig
  korrekt berechnete `$defaultTaxRate` (Zeile 156:
  `$item['taxRate'] ?? $defaultTaxRate`).

**Einordnung:** Es handelt sich um einen reinen **Anzeige-/UX-Bug für die
Trainer-Rolle** (irreführende Vorschau vor dem Absenden), nicht um einen
Datenintegritäts-Bug der gespeicherten Rechnung.

**Vom User bestätigt (2026-12-16):** Im Formular wird MwSt. angezeigt, im
PDF nicht — exakt das vorhergesagte Verhalten. Bestätigt beide Teile der
Analyse:
- `backend/resources/views/pdf/invoice.blade.php:121,177-225` liest
  `Setting::get('company_small_business', false)` direkt per Eloquent,
  ohne Policy-Check → PDF zeigt korrekt keine MwSt-Spalte und den
  §19-Hinweis.
- `InvoiceFormModal.vue`s Vorschau fällt wegen des 403 auf
  `isSmallBusiness = false` zurück → zeigt im Formular fälschlich
  "MwSt (19%)" an.

Kein weiterer Abklärungsbedarf zur Persistenz-Frage nötig.

**Ungeprüfte Referenz:** Ob `InvoicePdfRenderer`
(`backend/app/Services/InvoicePdfRenderer.php`) oder `InvoiceResource`
(`backend/app/Http/Resources/InvoiceResource.php`) weitere Settings-Werte
(z. B. Firmenadresse, USt-IdNr.) auf dem PDF/in der Rechnungsanzeige
abbilden, wurde nicht geprüft (`grep` auf `Setting::` in beiden Dateien
ergab keine Treffer) — falls der User auch dort fehlende Firmendaten
meint, ist das ein separater Befund, der hier noch nicht abgedeckt ist.

## Offene Design-Frage für den Architekten (keine Rückfrage an den User nötig, aber zu entscheiden)

Zwei Lösungsrichtungen, zwischen denen der Architekt entscheiden muss:

- **Option A:** `SettingPolicy::viewAny()` und die Route-Middleware so
  erweitern, dass auch Trainer `GET /api/v1/settings` lesen dürfen (nicht
  aber `PUT`/Schreiben). Einfach, aber exponiert dem Trainer auch
  E-Mail-Vorlagen etc., die eigentlich admin-only sind.
- **Option B:** Schlanker, rollenneutraler Read-Endpoint nur für
  rechnungsrelevante Settings (z. B. `company_small_business`,
  Firmendaten), den auch Trainer aufrufen dürfen, ohne vollen
  Settings-Zugriff zu gewähren. Sauberer getrennt, aber ein zusätzlicher
  Endpoint.

Empfehlung aus der Triage: Option B, da sie das bestehende Admin-only-Modell
für Settings nicht aufweicht und dem Prinzip geringster Rechte folgt.

## Empfohlene nächste Aktion

`@architect` beauftragen, einen openspec-Change (Pfad **klein**) zu
erstellen auf Basis dieser Triage-Datei, inkl. Entscheidung zwischen
Option A/B oben im `design.md`. Tasks voraussichtlich:
1 Task `dev-php` für Policy/Route/Controller-Anpassung,
1 Task `dev-typescript` für `InvoiceFormModal.vue` (sichtbare Fehlermeldung
statt stillem Fallback bei fehlgeschlagenem `loadSettings()`, plus Anpassung
an den ggf. neuen Endpoint). Da die Reihenfolge des globalen Workflows
auch bei "klein" den Skeptiker und das User-Gate 1 vorsieht, keine
Abkürzung zum Trivial-Pfad — die Policy-/Auth-Änderung rechtfertigt die
kurze Spec-Runde.
