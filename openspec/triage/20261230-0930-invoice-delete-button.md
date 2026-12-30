# Triage: Löschen-Button Rechnungsübersicht

**Pfad:** standard
**Geschätzter Umfang:** vermutlich 1–2 Dateien (Backend PHP: `InvoicePolicy.php`, ggf. `InvoiceController.php`), aber mit steuerrechtlicher Risikofrage, die vor Architekt-Beauftragung geklärt werden muss
**Risiko:** mittel bis hoch — betrifft Autorisierungslogik (Rollen) und ggf. die Unveränderlichkeit finalisierter/nummerierter Rechnungen (Lückenlosigkeit der Rechnungsnummern ist steuerrechtlich relevant)
**Klarheit:** mehrdeutig — die wörtliche Anforderung ("Button fehlt") ist durch den Bestandscode widerlegt; was der User tatsächlich beobachtet hat, ist ungeklärt

## Anforderung (Zusammenfassung)

Der User berichtet, dass in der Rechnungsübersicht ein "Löschen"-Button fehlt,
um zu Testzwecken erstellte Rechnungen zu löschen.

## Befund im Bestandscode (widerspricht der wörtlichen Anforderung)

Die Lösch-Funktionalität existiert bereits vollständig und ist auf `main`
gemerged (nicht Teil eines offenen Feature-Branches):

- **Route:** `Route::apiResource('invoices', InvoiceController::class)`
  registriert implizit `DELETE /invoices/{invoice}`
  (`backend/routes/api.php:206`).
- **Controller:** `InvoiceController::destroy()` prüft Policy, blockt bei
  vorhandenen abgeschlossenen Zahlungen (422) und löscht sonst
  (`backend/app/Http/Controllers/Api/InvoiceController.php:204-218`).
- **Policy:** `InvoicePolicy::delete()` erlaubt Löschen **nur** wenn
  `$user->isAdmin() && $invoice->status === 'draft'`
  (`backend/app/Policies/InvoicePolicy.php:81-84`). Kommentar im Code
  (Zeilen 73-80) bestätigt die Architekturentscheidung: finalisierte
  Rechnungen (mit vergebener Rechnungsnummer) müssen storniert werden
  (`cancel()`), nicht gelöscht — exakt das im Auftrag erwähnte
  Storno-Konzept aus den archivierten Rechnungs-Changes.
- **Frontend-Button:** existiert bereits —
  `<button v-if="canDelete(invoice)" @click="deleteInvoice(invoice)" ...>Löschen</button>`
  (`frontend/src/views/invoices/InvoicesView.vue:102`).
- **Frontend-Sichtbarkeitsregel:** `canDelete(invoice)` gibt
  `!authStore.isCustomer && invoice.status === 'draft'` zurück
  (`frontend/src/views/invoices/InvoicesView.vue:289-291`) — zeigt den
  Button also für **Trainer UND Admin**, nicht nur Admin.
- **Frontend-Handler:** `deleteInvoice()` fragt per `confirm()` nach, ruft
  `DELETE /api/v1/invoices/{id}` auf, lädt neu und zeigt eine
  Erfolgsmeldung (`frontend/src/views/invoices/InvoicesView.vue:425-440`).
- **Tests:** `InvoicesView.test.ts` deckt den Button für den
  `draft`-Status ab, u. a. "zeigt PDF, Bearbeiten, Löschen und Freigeben"
  (Zeile 155) und den DELETE-Request-Trigger (Zeile 167) — **aber beide
  Tests laufen mit `mockTrainerAuth()`** (`isTrainer: true, isAdmin: false`,
  `InvoicesView.test.ts:58-65` und `:113-119`), und der DELETE-Call wird
  nur gemockt, nicht gegen die echte Policy geprüft.

## Entdeckter Widerspruch zwischen Frontend und Backend (ungeprüfte Referenz nicht nötig — beides im Repo verifiziert)

Die Frontend-Sichtbarkeitsregel (`!isCustomer`, erlaubt also Trainer) und
die Backend-Policy (`isAdmin()`, erlaubt **nur** Admin) stimmen nicht
überein. Ein Trainer-Account sieht den "Löschen"-Button bei einer
Entwurfsrechnung, bekommt beim Klick aber vom Backend ein 403, weil die
Policy nur Admins zulässt. Das erzeugt genau den Eindruck "Button
fehlt/geht nicht" — eine naheliegende Erklärung für die gemeldete
Anforderung, wenn der User (oder ein Trainer-Testaccount) das ausprobiert
hat.

Zwei weitere plausible Erklärungen, warum der Button "fehlt":

1. Die zu Testzwecken angelegten Rechnungen wurden im Rahmen des Tests
   bereits finalisiert/versendet/storniert und sind daher nicht mehr im
   Status `draft` — dann blendet `canDelete()` den Button bewusst aus
   (Architekturentscheidung: Storno statt Löschen für nummerierte
   Rechnungen).
2. Der User hat tatsächlich einen älteren Stand vor dem Merge von
   `add-invoice-dunning-dashboard`/den vorherigen Rechnungs-Changes
   gesehen, oder einen Browser-Cache-Stand des Frontends.

## Rückfragen an den User

- Mit welcher Rolle (Admin oder Trainer) hast du versucht, eine
  Test-Rechnung zu löschen? Falls Trainer: Das erklärt den fehlenden
  Erfolg — Backend-Policy lässt aktuell nur Admins löschen, obwohl das
  Frontend den Button auch Trainern anzeigt.
- Welchen Status hatten die betroffenen Test-Rechnungen zum Zeitpunkt des
  Löschversuchs (Entwurf/`draft`, oder bereits freigegeben/versendet/
  storniert mit vergebener Rechnungsnummer)?
- Falls die Test-Rechnungen bereits eine Rechnungsnummer haben: Sollen
  **nur** Entwurfsrechnungen löschbar bleiben (aktuelle, steuerrechtlich
  unkritische Architektur — Storno bleibt der Weg für alles andere), oder
  wird explizit ein "Hard-Delete" auch für nummerierte Testrechnungen
  gewünscht? Letzteres würde die bisherige Architekturentscheidung
  (lückenlose Rechnungsnummern, Storno statt Löschen) durchbrechen und
  bräuchte eine bewusste, dokumentierte Ausnahme (z. B. nur in
  Demo-/Entwicklungsumgebung, nie in Produktion) — das ist eine
  Produktentscheidung, keine rein technische.
- Soll die Rolle für das Löschen von Entwurfsrechnungen auf Admin
  beschränkt bleiben (aktuelle Backend-Policy), oder sollen auch Trainer
  löschen dürfen (aktuelles Frontend-Verhalten)? Diese Inkonsistenz muss
  so oder so aufgelöst werden.

## User-Entscheidungen (2026-12-30)

Die obigen Rückfragen wurden vom User wie folgt beantwortet:

1. **Rolle/Status des ursprünglichen Löschversuchs:** Die betroffene
   Test-Rechnung war bereits nummeriert/versendet/storniert — nicht mehr
   `draft`. Die ursprüngliche Meldung ("Button fehlt") ist also durch
   Erklärung 1 aus dem Befund oben gedeckt: `canDelete()` blendet den
   Button für nicht-draft-Rechnungen bewusst aus.
2. **Berechtigung für Entwurfs-Löschen:** Auch Trainer sollen eigene
   Entwurfsrechnungen löschen dürfen, nicht nur Admin. Die
   Backend-Policy (`InvoicePolicy::delete()`, aktuell `isAdmin() &&
   status === 'draft'`) wird auf Trainer erweitert (Bedingung wird
   `(isAdmin() || isTrainer()) && status === 'draft'` o. ä.) — damit
   zieht das Backend mit dem bereits vorhandenen Frontend-Verhalten
   gleich.
3. **Hard-Delete für abgeschlossene/stornierte Testrechnungen:** Das
   Storno-Prinzip (lückenlose Rechnungsnummern) soll grundsätzlich
   bestehen bleiben. Für den konkreten Testdaten-Fall wird aber eine
   bewusste, protokollierte Ausnahme gewünscht: eine **separate
   Admin-Bereinigungsseite**, über die bereits abgeschlossene Rechnungen
   hart gelöscht werden können — mit **Audit-Log** (wer, wann, welche
   Rechnung, warum) zur Nachverfolgbarkeit. Kein genereller
   Löschen-Button in der normalen Rechnungsübersicht für diesen Fall.

**Why:** Diese Entscheidungen trennen einen einfachen Rollen-Bugfix von
einer bewussten, protokollierten Compliance-Ausnahme — damit die
Architektur-Spec nicht auf der widerlegten wörtlichen Anforderung
aufbaut, sondern auf dem tatsächlich gewünschten Verhalten.

## Aufteilung in zwei Changes

Entsprechend den Entscheidungen wird die Anforderung in zwei unabhängige
Changes aufgeteilt (Muster wie beim Rechnungsworkflow-Paket vom
2026-08-12, siehe Memory `project_rechnungsworkflow_decisions`):

### Change A: `fix-invoice-draft-delete-role-mismatch` — Pfad: klein

Backend-Policy für das Löschen von Entwurfsrechnungen auf Trainer
erweitern, damit sie mit dem bestehenden Frontend-Verhalten
(`!isCustomer`) übereinstimmt. Betrifft nur
`backend/app/Policies/InvoicePolicy.php` (+ ggf. Policy-Test). Kein
Skeptiker-Schwerpunkt nötig, direkt an `@architect` (Mode A, Pfad
"klein").

### Change B: `add-invoice-cleanup-audit-log` — Pfad: standard/groß

Neue, admin-only Bereinigungsseite im Frontend + Backend-Endpunkt(e),
über die bereits finalisierte/versendete/stornierte Rechnungen hart
gelöscht werden können, inkl. Audit-Log-Eintrag (User, Zeitpunkt,
gelöschte Rechnung/Daten, ggf. Begründungsfeld). Berührt die bestehende
Storno-/Rechnungsnummern-Architektur (Compliance-Risiko: Lückenlosigkeit
wird für diesen Pfad bewusst durchbrochen) — braucht vollen Workflow
inkl. Skeptiker und User-Gate 1 vor Implementierung. Offene
Architektur-Fragen für `@architect`:

- Neues Model/Tabelle für Audit-Log (z. B. `invoice_deletion_logs`) oder
  bestehenden Audit-Mechanismus nutzen, falls im Projekt schon
  vorhanden (prüfen, nicht annehmen)?
- Soll das Audit-Log die gelöschte Rechnung (inkl. Items) als Snapshot
  festhalten, oder reicht eine Referenz auf die (dann gelöschte) ID?
- Zugriff ausschließlich Admin — eigene Policy/Route, getrennt von der
  normalen Invoice-Policy.
- Soll es eine Umgebungs-Einschränkung geben (z. B. nur in
  Demo-/Entwicklungsumgebung aktiv, nicht in Produktion), oder gilt die
  Bereinigungsseite überall, abgesichert allein durch Admin-Rolle +
  Audit-Log? (Nicht explizit vom User entschieden — ggf. in
  proposal.md als offene Frage markieren.)

## Empfohlene nächste Aktion

1. `@architect` (Mode A) für Change A (`fix-invoice-draft-delete-role-mismatch`,
   klein) beauftragen — kann parallel zu Change B laufen.
2. `@architect` (Mode A) für Change B (`add-invoice-cleanup-audit-log`,
   standard/groß) beauftragen, danach zwingend `@skeptic` und
   **User-Gate 1**, da die Storno-Architektur berührt wird.
