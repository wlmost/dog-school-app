## Kontext

Bestandscode-Referenzen (verifiziert auf `main`, 2026-12-30):

### Bestehende Lösch-/Storno-Architektur
- `backend/app/Policies/InvoicePolicy.php:81-84` — `delete()`: nur
  `isAdmin() && status === 'draft'`. Bleibt in diesem Change
  **unverändert**.
- `backend/app/Policies/InvoicePolicy.php:123-128` — `cancel()`: der
  reguläre Weg für finalisierte Rechnungen (`sent`/`paid`/`reminded`,
  kein bereits existierendes Storno). Erzeugt ein neues
  Korrekturdokument mit eigener Nummer (`InvoiceController::cancel()`,
  `backend/app/Http/Controllers/Api/InvoiceController.php:308-333`).
  Bleibt unverändert.
- `backend/app/Http/Controllers/Api/InvoiceController.php:204-218` —
  `destroy()`: prüft `authorize('delete', $invoice)`, blockt bei
  bestehenden `completed`-Zahlungen mit 422, löscht sonst. Dieser Pfad
  bleibt unverändert und wird vom neuen Admin-Cleanup-Pfad **nicht**
  wiederverwendet (separate Controller-Klasse, siehe Entscheidung 3).
- `openspec/specs/invoice-status-lifecycle/spec.md` Requirement
  "Rechnung ist ab Status 'Offen' inhaltlich unveränderlich" — bleibt
  wortwörtlich bestehen; dieser Change fügt **keine** MODIFIED-Zeile zu
  dieser Capability hinzu (siehe `proposal.md`, "Capabilities").

### Datenmodell und FK-Constraints (Grundlage für Entscheidung 5)
- `backend/database/migrations/2025_12_22_185107_create_invoices_table.php:14-30` —
  Basis-Schema `invoices`: `customer_id` (`onDelete('cascade')`),
  `invoice_number` (unique), `status` (enum draft/sent/paid/overdue/
  cancelled), `total_amount`, `issue_date`, `due_date`, `paid_date`,
  `notes`.
- `backend/database/migrations/2026_08_12_130001_add_reminded_status_to_invoices_table.php`,
  `2026_08_12_130003_make_invoice_number_nullable_on_invoices_table.php`,
  `2026_08_14_140001_add_document_type_to_invoices_table.php` — fügen
  `reminded`-Status, nullable `invoice_number` (für `draft`) und
  `document_type` (`invoice`/`cancellation`/`dunning_fee`) hinzu.
- `backend/database/migrations/2025_12_22_185120_create_invoice_items_table.php:16` —
  `invoice_items.invoice_id` → `constrained()->onDelete('cascade')`.
- `backend/database/migrations/2025_12_22_185135_create_payments_table.php:16` —
  `payments.invoice_id` → `constrained()->onDelete('cascade')`.
- `backend/database/migrations/2026_08_12_130002_create_invoice_dunnings_table.php:16` —
  `invoice_dunnings.invoice_id` → `constrained()->onDelete('cascade')`.
- `backend/database/migrations/2026_08_12_130004_add_original_invoice_id_to_invoices_table.php:19-23` —
  `invoices.original_invoice_id` (Selbstreferenz) →
  `constrained('invoices')->nullOnDelete()`.
- `backend/database/migrations/2026_08_14_140002_add_fee_invoice_id_to_invoice_dunnings_table.php:25-29` —
  `invoice_dunnings.fee_invoice_id` → `constrained('invoices')
  ->nullOnDelete()`.
- `backend/app/Models/Invoice.php:90-151` — Relationen `customer()`,
  `items()`, `payments()`, `dunnings()`, `originalInvoice()`,
  `cancellationInvoice()` (gefiltert auf `document_type = 'cancellation'`,
  `:135-139`), `dunningFeeInvoices()` (gefiltert auf `document_type =
  'dunning_fee'`, `:147-151`).

**Konsequenz (siehe Entscheidung 5):** Ein `$invoice->delete()` löscht
über DB-Cascade automatisch alle `InvoiceItem`-, `Payment`- und
`InvoiceDunning`-Zeilen dieser Rechnung mit. Eine zu dieser Rechnung
gehörende Stornorechnung oder ein sie referenzierendes
Mahngebühren-Dokument wird **nicht** mitgelöscht, verliert aber seine
Rückverknüpfung (`original_invoice_id`/`fee_invoice_id` wird `null`).

### Autorisierung — bestehendes Admin-Gate-Muster
- `backend/app/Providers/AppServiceProvider.php:54-56` —
  `Gate::define('admin', function ($user) { return $user->isAdmin(); })`.
- `backend/routes/api.php:228-231` (Trainer-Verwaltung), `:242-245`
  (Settings), `:247-253` (Announcement-Verwaltung, unter
  `/admin/...`-Pfaden) — alle nutzen
  `Route::middleware('can:admin')->group(function () { ... })`. Dieses
  bereits etablierte Muster wird für die neuen Cleanup-Routen
  wiederverwendet (siehe Entscheidung 3).
- `backend/app/Models/User.php:92-95` — `isAdmin(): bool { return
  $this->role === 'admin'; }`.

### Frontend — bestehendes Admin-only-Seitenmuster
- `frontend/src/router/index.ts:134-143` — `SettingsView`
  (`requiresAdmin: true`) und `AnnouncementsView` (`requiresAdmin: true`)
  als direkte Vorbilder für eine neue, admin-only erreichbare Seite.
- `frontend/src/views/invoices/InvoicesView.vue:102,289-291` —
  bestehender `canDelete()`/Löschen-Button, ausschließlich für
  `draft`-Rechnungen. Bleibt unverändert; die neue Seite ist bewusst
  **getrennt**.

## Entscheidungen

> **Hinweis (Stand 2026-12-30, aktualisiert):** Entscheidungen 1–5
> entsprechen den fünf offenen Rückfragen aus `proposal.md`. Der User
> hat die vier echten Entscheidungspunkte (Audit-Inhalt,
> Umgebungs-Flag, Umgang mit verwaisten Dokumenten, Absicherung gegen
> Aufbewahrungspflicht-Verstöße) bereits getroffen — siehe
> aktualisierte Entscheidungen 2 und 4 unten sowie Memory
> `project_invoice_delete_cleanup_decisions`. Entscheidungen 1, 3 und 5
> (Datenmodell-Ansatz, Autorisierungsmuster, Umgang mit
> Cascade/`nullOnDelete()`) waren unstrittig und bleiben wie vom
> Architekten vorgeschlagen. `@skeptic` prüft den gesamten Change
> trotzdem auf Realismus, bevor **User-Gate 1** final bestätigt.

### Entscheidung 1: Neues `InvoiceDeletionLog`-Model statt Fremdpaket

Kein bestehender Audit-Mechanismus im Projekt (siehe `proposal.md`
Frage 1, Bestandscode-Check). Ein generisches Audit-Paket
(`spatie/laravel-activitylog` oder ähnlich) würde eine neue
Composer-Abhängigkeit einführen, die nur für genau einen schmalen
Anwendungsfall (Hard-Delete von Rechnungen) gebraucht wird — YAGNI.
Zusätzlich müsste ein Fremdpaket gegen die Shared-Hosting-Matrix
(CLAUDE.md Abschnitt 3: PHP 8.2 Minimalziel, MySQL **und** Postgres)
geprüft werden, was unnötiges Risiko für diesen eng begrenzten Zweck
wäre.

**Konsequenz:** Neues Model `App\Models\InvoiceDeletionLog`, neue
Migration `invoice_deletion_logs` (Schema siehe Entscheidung 2).

### Entscheidung 2 (User-Entscheidung 2026-12-30): Referenz + Kernmetadaten statt vollständigem Snapshot

Der User hat sich bewusst **gegen** den vollständigen JSON-Snapshot
(Items/Payments/Dunnings im Detail) entschieden und für eine schlankere
Variante: Das Audit-Log hält nur die Kernmetadaten der gelöschten
Rechnung fest, keine Zeilenebene (Items/Payments/Dunnings einzeln).
Detaildaten (einzelne Positionen, einzelne Zahlungsdaten) sind nach dem
Löschen bewusst nicht mehr rekonstruierbar — nur die Eckdaten, die für
eine spätere Nachfrage ("wer hat wann welche Rechnung über welchen
Betrag warum gelöscht") ausreichen.

**Schema:**

```php
Schema::create('invoice_deletion_logs', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('invoice_id');
    $table->string('invoice_number');
    $table->string('document_type');
    $table->string('status');
    $table->decimal('total_amount', 10, 2);
    $table->string('customer_name');
    $table->string('customer_email')->nullable();
    $table->date('issue_date')->nullable();
    $table->unsignedInteger('payments_count')->default(0);
    $table->decimal('payments_total', 10, 2)->default(0);
    $table->unsignedInteger('dunnings_count')->default(0);
    $table->unsignedBigInteger('linked_cancellation_invoice_id')->nullable();
    $table->json('linked_dunning_fee_invoice_ids')->nullable();
    $table->foreignId('deleted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
    $table->text('reason');
    $table->dateTime('deleted_at');
    $table->timestamps();

    $table->index('invoice_id');
    $table->index('invoice_number');
    $table->index('deleted_at');
});
```

- **`invoice_id` bewusst ohne Foreign-Key-Constraint** (nur
  `unsignedBigInteger`, kein `constrained()`): Die referenzierte
  `Invoice`-Zeile wird im selben Vorgang gelöscht — ein FK auf eine
  Zeile, die in derselben Transaktion verschwindet, wäre entweder
  unmöglich (Constraint-Verletzung, falls nicht `nullOnDelete()`) oder
  würde bei `nullOnDelete()` die ID sofort wieder auf `null` setzen,
  was dem Zweck (Nachverfolgbarkeit der ursprünglichen ID) widerspricht.
  Die ID bleibt als reine historische Information erhalten, ohne
  referenzielle Integrität zu einer ggf. gar nicht mehr existierenden
  Zeile vorzutäuschen.
- **`document_type`/`status`/`total_amount`/`customer_name`/
  `customer_email`/`issue_date`** sind reine Kernmetadaten-Spalten
  (keine verschachtelte Struktur nötig, da keine Zeilenebene erfasst
  wird) — Snapshot der Rechnung zum Löschzeitpunkt, direkt aus
  `$invoice`/`$invoice->customer` übernommen.
- **`payments_count`/`payments_total`/`dunnings_count`** fassen die
  Zahlungs-/Mahnungshistorie aggregiert zusammen, ohne einzelne Zeilen
  zu speichern — ausreichend für die Nachfrage "wie viele Zahlungen
  über welchen Gesamtbetrag gab es", ohne Zeilendetails vorzuhalten.
- **`linked_cancellation_invoice_id`/`linked_dunning_fee_invoice_ids`**
  dokumentieren weiterhin exakt die in Entscheidung 5 beschriebenen,
  **nicht** kaskadierten Verknüpfungen, damit im Audit-Log sichtbar
  bleibt, welche verwaisten Dokumente durch diesen Löschvorgang
  entstanden sind (`linked_dunning_fee_invoice_ids` bleibt JSON, da es
  mehrere IDs sein können — keine Zeilendetails, nur eine ID-Liste).
- **`deleted_by_user_id` nullable + `nullOnDelete()`**: Der Log-Eintrag
  muss auch dann lesbar bleiben, wenn der löschende Admin-Account später
  selbst entfernt wird (z. B. Mitarbeiter-Austritt) — das Audit-Log
  verliert dann nur den Rückverweis auf den User-Datensatz, nicht den
  Log-Eintrag selbst.
- **`reason` als `text`, Pflichtfeld** (siehe `proposal.md` Frage 2,
  Compliance-Hinweis): im FormRequest als `required|string|min:10`
  validiert (Mindestlänge verhindert eine inhaltsleere Alibi-Eingabe wie
  ein einzelnes Zeichen).
- **`deleted_at`** ist der fachliche Zeitpunkt des Löschvorgangs (identisch
  zu `created_at` des Log-Eintrags in der Praxis, aber explizit benannt,
  damit das Feld unabhängig von Eloquents Timestamp-Semantik eindeutig
  les- und abfragbar ist).

### Entscheidung 3: Separate Autorisierung, kein Eingriff in `InvoicePolicy`

Die neue Funktion bekommt **keine** neue Methode auf `InvoicePolicy`
(würde den Anschein erwecken, es handle sich um eine reguläre
Rechnungs-Operation). Stattdessen: ein neuer `InvoiceCleanupController`
mit allen Routen innerhalb einer
`Route::middleware('can:admin')->group(...)`-Gruppe — identisches Muster
zu den bestehenden `/admin/announcements`-Routen
(`backend/routes/api.php:247-253`). `$this->authorize()` wird hier
bewusst **nicht** zusätzlich über eine Invoice-Policy-Methode aufgerufen
(Defense-in-Depth wäre hier redundant, da `can:admin` bereits
Middleware-seitig vor dem Controller greift — kein Policy-Objekt
notwendig für einen reinen Rollen-Check ohne Objektbezug, analog zu
`SettingsController`/`AnnouncementController`, die ebenfalls keine
eigene Policy-Klasse haben).

Routen (unter der bestehenden `/admin`-Konvention):
```php
Route::middleware('can:admin')->group(function () {
    Route::get('/admin/invoices/cleanup-candidates', [InvoiceCleanupController::class, 'index']);
    Route::delete('/admin/invoices/{invoice}/cleanup', [InvoiceCleanupController::class, 'destroy']);
});
```

### Entscheidung 4 (User-Entscheidung 2026-12-30): Kein Config-Flag — überall aktiv, nur Admin-Rolle + Pflicht-Begründungsfeld

Der User hat sich gegen einen zusätzlichen env-gesteuerten
Config-Schalter entschieden. Die Funktion ist auf allen Umgebungen
(Demo **und** Produktion) gleichermaßen aktiv, ausschließlich
abgesichert durch die `can:admin`-Middleware und das verpflichtende
`reason`-Feld (`min:10`) — **kein** zusätzlicher
`config('invoicing.cleanup_enabled')`-Schalter, **kein**
`INVOICE_CLEANUP_ENABLED`-Env-Wert, **kein** 404-Pfad für eine
deaktivierte Funktion. Der ursprünglich vom Architekten vorgeschlagene
Schalter entfällt ersatzlos — in `backend/config/invoicing.php` wird
dafür **kein** neuer Schlüssel ergänzt.

Auf die in Frage 4 von `proposal.md` erläuterte Begründung ("der
auslösende Vorfall betraf selbst eine in Produktion angelegte
Testrechnung") hatte der User ebenfalls bereits hingewiesen; die
Entscheidung "überall aktiv" bestätigt das.

**Zusätzliche Absicherung gegen versehentliches Löschen
aufbewahrungspflichtiger Rechnungen (vierte Rückfrage, User-Entscheidung):**
Das Pflicht-Begründungsfeld (`reason`, `min:10`) gilt dem User als
ausreichende Absicherung — **keine** zweite Admin-Bestätigung, **keine**
Mindestalter-Sperre für Rechnungen. Die fachliche Verantwortung für die
korrekte Nutzung (nur echte Testdaten) bleibt vollständig beim
ausführenden Admin, dokumentiert durch `reason` + Audit-Log-Eintrag.

### Entscheidung 5: Kein automatisches Mit-Löschen verwaister Verknüpfungen — Warnhinweis statt Blockade

Da `invoice_items`/`payments`/`invoice_dunnings` bereits
DB-seitig `onDelete('cascade')` auf `invoice_id` gesetzt haben (siehe
Kontext oben), muss der neue Controller dafür **nichts zusätzlich**
tun — das passiert automatisch beim `$invoice->delete()`-Aufruf.

Für die beiden **nicht** kaskadierten Fälle
(`cancellationInvoice`/`dunningFeeInvoices`, beide `nullOnDelete()`)
gilt:

1. `InvoiceCleanupController::index()` liefert pro Kandidat-Rechnung
   zusätzlich `paymentsCount`, `paymentsTotal`, `dunningsCount`,
   `hasCancellationInvoice`, `dunningFeeInvoiceIds` mit aus (für die
   Warnhinweis-Anzeige im Frontend).
2. `InvoiceCleanupController::destroy()` baut den Snapshot (Entscheidung
   2) **vor** dem `delete()`-Aufruf und schreibt ihn innerhalb derselben
   DB-Transaktion wie den `InvoiceDeletionLog`-Eintrag und das
   eigentliche Löschen (`DB::transaction()`), damit niemals ein Log ohne
   zugehöriges Löschen oder umgekehrt entstehen kann.
3. Keine serverseitige Blockade bei vorhandenen Zahlungen/Mahnungen/
   Storno-Verknüpfungen (anders als der bestehende, unveränderte
   `InvoiceController::destroy()`, der bei `completed`-Zahlungen 422
   liefert) — das widerspräche dem Zweck dieser Seite (gerade
   abgeschlossene Testrechnungen sollen vollständig entfernbar sein).
   Stattdessen zeigt das Frontend die Warnhinweise aus Punkt 1 **vor**
   der Bestätigung an (siehe `tasks.md` T04).
4. Ein evtl. verwaistes Storno- oder Mahngebühren-Dokument wird **nicht**
   automatisch mitentfernt — falls gewünscht, ruft der Admin die
   Bereinigungsseite ein zweites Mal für dieses Dokument separat auf.
   Begründung: ein einzelnes Lösch-Kommando soll keine unvorhersehbare
   Kettenreaktion auf mehrere, fachlich eigenständige Dokumente auslösen.

## Shared-Hosting-Strategie

- Keine neuen Laufzeit-Annahmen (kein `exec`/`shell_exec`, kein
  Node/Worker zur Laufzeit, kein dauerhafter Queue-Worker) — der gesamte
  Vorgang läuft synchron innerhalb eines einzelnen HTTP-Requests
  (`DB::transaction()`), analog zu bestehenden
  Lösch-/Finalisierungs-Operationen (`InvoiceController::destroy()`/
  `cancel()`).
- Kein zusätzlicher Konfigurationsschalter nötig (siehe Entscheidung 4)
  — Funktion ist ohne Env-/Config-Abhängigkeit identisch auf Demo und
  Produktion verfügbar (CLAUDE.md Abschnitt 3).

## DB-Portabilität (CLAUDE.md Abschnitt 4.2/7 — DB-bezogene Task, explizit geprüft)

- **Migration ist DB-kritisch markiert** (siehe `tasks.md`, T01).
- Ausschließlich Laravel-Schema-Builder-Methoden
  (`$table->id()`, `$table->unsignedBigInteger()`,
  `$table->foreignId()->nullable()->constrained()->nullOnDelete()`,
  `$table->string()`, `$table->text()`, `$table->json()`,
  `$table->dateTime()`, `$table->timestamps()`, `$table->index()`) —
  kein `DB::raw()`, kein `whereRaw()`, keine Postgres-/MySQL-spezifischen
  Typen oder Operatoren.
- `$table->json('linked_dunning_fee_invoice_ids')`: Laravel mappt das zu
  `JSON` auf MySQL und zu `JSONB` auf Postgres (CLAUDE.md Abschnitt 4.2,
  "Empfohlen in Migrations") — der Inhalt (reine ID-Liste) wird
  ausschließlich in PHP gebaut und gelesen (Eloquents `casts()`), nie
  über DB-JSON-Operatoren (`->`, `->>`, `@>`) abgefragt.
- Bewusst **kein** `$table->foreignId('invoice_id')->constrained()` —
  siehe Entscheidung 2, Begründung "ohne Foreign-Key-Constraint". Das ist
  kein DB-Portabilitätsproblem (eine fehlende Fremdschlüssel-Definition
  ist plattformneutral), sondern eine bewusste Datenmodell-Entscheidung.
- CI-Matrix (`.github/workflows/ci.yml`, `matrix.db: [mysql, postgres]`)
  prüft die neue Migration automatisch auf beiden Datenbanken mit.

## Risiken / Trade-offs

- **Compliance-Risiko bleibt bestehen, wird nur protokolliert, nicht
  eliminiert** (siehe `proposal.md` Frage 2, Hinweis zur gesetzlichen
  Aufbewahrungspflicht nach § 147 AO/§ 257 HGB). Diese Funktion macht das
  Hard-Delete einer bereits finalisierten Rechnung **nachvollziehbar**,
  nicht **rechtlich unbedenklich** — die fachliche Verantwortung, sie nur
  für tatsächliche Testdaten zu nutzen, bleibt beim ausführenden Admin
  und ist durch das Pflicht-Begründungsfeld dokumentiert, nicht
  technisch erzwungen.
- **Kein Soft-Delete/Undo:** Einmal über diese Seite gelöschte Rechnungen
  sind unwiderruflich entfernt (nur die Kernmetadaten im Log bleiben,
  keine Zeilendetails). Bewusst so gewählt — eine "Papierkorb"-Funktion
  wäre YAGNI für einen Testdaten-Bereinigungs-Anwendungsfall und würde
  die Komplexität unnötig erhöhen.
- **Keine Zeilendetails im Log** (User-Entscheidung, siehe Entscheidung
  2): Einzelne Items/Zahlungen/Mahnungen sind nach dem Löschen nicht
  mehr rekonstruierbar, nur aggregierte Kernmetadaten. Akzeptiertes
  Trade-off gegenüber einem vollständigen Snapshot.
- **Verwaiste Dokumente möglich** (siehe Entscheidung 5, Punkt 4) — als
  akzeptiertes, im UI sichtbares Trade-off dokumentiert statt technisch
  verhindert.
- **Funktion ist ohne jede Einschränkung überall aktiv** (User-Entscheidung,
  siehe Entscheidung 4) — ausschließlich durch Admin-Rolle + Pflicht-
  Begründungsfeld abgesichert, kein zusätzlicher Konfigurationsschalter.

## Migrationspfad

Rein additiv: neue Tabelle, neues Model, neue Routen, neue Config-Zeile,
neue Frontend-Seite. Keine Änderung an bestehenden Tabellen
(`invoices`, `invoice_items`, `payments`, `invoice_dunnings` bleiben
strukturell unverändert), keine Datenmigration nötig, keine Änderung an
`InvoicePolicy` oder dem bestehenden `InvoiceController::destroy()`.
