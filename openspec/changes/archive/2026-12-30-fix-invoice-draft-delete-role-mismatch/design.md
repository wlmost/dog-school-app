# Design: fix-invoice-draft-delete-role-mismatch

## Wie

`InvoicePolicy::delete()` (`backend/app/Policies/InvoicePolicy.php:81-84`)
wird von

```php
public function delete(User $user, Invoice $invoice): bool
{
    // Only admins can delete draft invoices
    return $user->isAdmin() && $invoice->status === 'draft';
}
```

auf

```php
public function delete(User $user, Invoice $invoice): bool
{
    // Admins and trainers can delete draft invoices
    return $user->isAdminOrTrainer() && $invoice->status === 'draft';
}
```

geändert. Der Docblock-Kommentar oberhalb der Methode (Zeilen 74-80,
"Only draft invoices may be deleted — a finalized invoice has already
been assigned a number and must be storno'd...") bleibt inhaltlich
korrekt und unverändert — er beschreibt die Status-Regel, nicht die
Rollen-Regel.

`isAdminOrTrainer()` ist bereits auf `User` vorhanden
(`backend/app/Models/User.php:116`) und wird im selben Policy-File
bereits fünfmal für andere Methoden verwendet (`view()`, `create()`,
`update()`, `finalize()`, `cancel()`, `send()`, `remind()`) — kein neuer
Helper nötig.

## Entscheidung: kein Ownership-Scoping auf einzelne Trainer

**Frage aus dem Auftrag:** Soll ein Trainer nur **seine eigenen**
Entwurfsrechnungen löschen dürfen (z. B. über eine `trainer_id`-Zuordnung
auf der Rechnung), oder alle Entwurfsrechnungen im System?

**Befund im Bestandscode:**

- `Invoice` hat **kein** `trainer_id`-Feld. Weder in
  `$fillable` noch in den PHPDoc-`@property`-Annotationen von
  `backend/app/Models/Invoice.php:1-47` taucht ein Trainer-Bezug auf —
  nur `customer_id`. Eine Suche über alle Invoice-Migrationen
  (`backend/database/migrations/*invoice*`) bestätigt das: keine
  Migration fügt `trainer_id` zu `invoices` hinzu.
- `trainer_id` existiert im Projekt ausschließlich auf `customers`
  (`backend/database/migrations/2026_01_03_165018_add_trainer_id_to_customers_table.php`),
  d. h. ein Kunde kann einem Trainer zugeordnet sein — aber diese
  Zuordnung wird in **keiner** bestehenden `InvoicePolicy`-Methode
  ausgewertet.
- Konsistenz-Check über alle übrigen rollenbasierten Methoden derselben
  Datei (`backend/app/Policies/InvoicePolicy.php`):
  - `update()` (Zeile 68-72): `isAdminOrTrainer() && status === 'draft'`
    — kein Ownership-Check.
  - `finalize()` (Zeile 104-107): `isAdminOrTrainer()` — kein
    Ownership-Check, Begründung im Docblock (Zeile 90-102) betrifft nur
    den 403-vs-422-Split, nicht Ownership.
  - `cancel()` (Zeile 123-128): `isAdminOrTrainer() && status in
    [...] && original_invoice_id === null` — kein Ownership-Check.
  - `send()` (Zeile 141-144), `remind()` (Zeile 159-162): jeweils nur
    `isAdminOrTrainer()`.

  **Keine einzige bestehende Methode** beschränkt einen Trainer auf
  "seine eigenen" Kunden/Rechnungen über `customer->trainer_id`. Ein
  Trainer kann im Ist-Zustand jede Rechnung jedes Kunden bearbeiten,
  freigeben, stornieren, versenden und mahnen — unabhängig davon, ob er
  diesem Kunden zugeordnet ist.

**Entscheidung:** `delete()` folgt konsistent demselben, bereits
etablierten Muster wie `update()`/`finalize()`/`cancel()`/`send()`/
`remind()`: reine Rollenprüfung, kein Ownership-Scoping. Eine
Einzelfall-Einschränkung nur für `delete()` wäre:

1. **inkonsistent** mit der sonst durchgängigen Policy-Architektur
   dieses Projekts (ein Trainer, der eine fremde Entwurfsrechnung
   bearbeiten oder freigeben darf, aber nicht löschen — ohne fachliche
   Begründung für genau diese Ausnahme),
2. **nicht vom User gefordert** — die Triage-Entscheidung lautet
   wörtlich "Auch Trainer [sollen löschen dürfen]", ohne Einschränkung
   auf "eigene" Rechnungen, und
3. ein größerer, eigenständiger Architektur-Schritt (Einführung von
   Ownership-Scoping für Trainer über alle Invoice-Policy-Methoden
   hinweg), der über den in der Triage für diesen Change vorgesehenen
   "kleinen" Pfad hinausginge und — falls gewünscht — ein eigener Change
   wäre, der konsistent alle sieben Policy-Methoden beträfe, nicht nur
   `delete()`.

Diese Entscheidung ist in `proposal.md` ("What Changes") dokumentiert.
**Offene Frage an den User, falls die Annahme nicht zutrifft:** Falls
doch ein Ownership-Scoping für Trainer gewünscht wird, müsste das als
eigener, projektweiter Change behandelt werden (betrifft dann
`update()`, `finalize()`, `cancel()`, `send()`, `remind()` und `delete()`
gleichermaßen) — nicht als Teil dieses kleinen Bugfixes.

## Betroffene Module

- `backend/app/Policies/InvoicePolicy.php` — `delete()`-Methode
  (Task T01).
- `backend/tests/Feature/InvoiceApiTest.php` — Test
  `'trainer cannot delete invoice'` (Zeile 433-439) widerspricht dem
  neuen Verhalten (Default-Factory-Status ist `draft`, siehe
  `backend/database/factories/InvoiceFactory.php:23`) und muss ersetzt
  werden durch:
  - einen Test, dass ein Trainer eine `draft`-Rechnung löschen darf
    (analog zu `'admin can delete invoice without payments'`,
    Zeile 410-418),
  - einen Test, dass ein Trainer eine **nicht-draft**-Rechnung weiterhin
    nicht löschen darf (analog zu
    `'admin cannot delete a non-draft invoice'`, Zeile 400-408)
    (Task T02).
- `openspec/specs/invoice-status-lifecycle/spec.md` — Spec-Delta, siehe
  unten (Task T03, dokumentarisch, kein Code).

## DB-/Migrations-Bezug (CLAUDE.md Abschnitt "Projektspezifische Workflow-Regeln")

**Kein DB-bezogener Task.** Keine Migration, keine DB-Änderung, kein raw
SQL. Reine Eloquent-/Policy-Änderung (Rollenprüfung über ein bereits
vorhandenes Model-Attribut `role`, kein neues Feld). Automatisch
MySQL-/Postgres-neutral, kein Shared-Hosting-Risiko (CLAUDE.md
Abschnitt 4.3 betrifft diesen Change nicht).

## Spec-Delta: Erweiterung bestehender Capability `invoice-status-lifecycle`

Die Requirement "Rechnung ist ab Status 'Offen' inhaltlich
unveränderlich" (`openspec/specs/invoice-status-lifecycle/spec.md:37-58`)
dokumentiert das Lösch-Verhalten bereits, aber mit rollenseitig veralteter
Formulierung:

- Szenario "Löschen einer offenen Rechnung wird verweigert" (Zeile 49-52)
  sagt nur "WHEN ein Admin versucht, die Rechnung zu löschen" — muss auf
  "ein Admin oder Trainer" erweitert werden, da beide Rollen jetzt
  löschen dürfen (und beide für nicht-draft-Rechnungen abgelehnt werden
  müssen).
- Szenario "Entwurf kann frei bearbeitet und gelöscht werden" (Zeile
  54-58) sagt "WHEN ein Admin oder Trainer die Rechnung bearbeitet oder
  **ein Admin** sie löscht" — das "ein Admin" vor "sie löscht" muss auf
  "ein Admin oder Trainer" erweitert werden.

Das Szenario "Entwurf zeigt PDF, Bearbeiten, Löschen und Freigeben"
(Zeile 75-79) ist bereits korrekt ("ein Admin oder Trainer die Liste
betrachtet") und braucht keine Änderung — es beschreibt die
Frontend-Sichtbarkeit, die bereits vor diesem Change richtig war; der
Bug lag ausschließlich im Backend.

Siehe `specs/invoice-status-lifecycle/spec.md` in diesem Change-Ordner
für das vollständige Delta (MODIFIED Requirement, vollständiger
Soll-Text nach `openspec`-Konvention, siehe z. B.
`openspec/changes/archive/2026-05-13-dog-image-upload-bug/specs/dog-image-upload/spec.md`
als Format-Referenz für MODIFIED-Deltas in diesem Projekt).
