# Tasks für fix-invoice-draft-delete-role-mismatch

## T01: Policy für Löschen von Entwurfsrechnungen auf Trainer erweitern
- **Agent:** dev-php
- **Dateien:** `backend/app/Policies/InvoicePolicy.php`
- **Abhängigkeiten:** keine
- **Beschreibung:** `delete()` (aktuell Zeile 81-84) von `$user->isAdmin()
  && $invoice->status === 'draft'` auf `$user->isAdminOrTrainer() &&
  $invoice->status === 'draft'` ändern — identisch zum bestehenden Muster
  in `update()` (Zeile 68-72). Inline-Kommentar in `delete()` ("Only
  admins can delete draft invoices") entsprechend auf "Admins and
  trainers can delete draft invoices" anpassen. Der Docblock oberhalb der
  Methode (Zeile 74-80) bleibt unverändert (beschreibt nur die
  Status-Regel, nicht die Rollen-Regel). Details und Begründung gegen
  Ownership-Scoping siehe `design.md`.
- **Akzeptanzkriterien:**
  - [x] `InvoicePolicy::delete()` gibt `true` zurück für
        `User::isAdminOrTrainer() === true` **und**
        `$invoice->status === 'draft'`.
  - [x] `InvoicePolicy::delete()` gibt `false` zurück für Kunden
        (`isCustomer()`) unabhängig vom Status.
  - [x] `InvoicePolicy::delete()` gibt `false` zurück für Admin **und**
        Trainer, wenn `$invoice->status !== 'draft'`.
  - [x] `composer compat-check` bleibt grün (keine PHP-8.3+-Syntax
        eingeführt).
  - [x] `declare(strict_types=1);` bleibt am Dateianfang erhalten (war
        bereits vorhanden, Zeile 3).

## T02: Bestehenden Trainer-Delete-Test korrigieren + Statuswechsel-Test ergänzen
- **Agent:** dev-php
- **Dateien:** `backend/tests/Feature/InvoiceApiTest.php`
- **Abhängigkeiten:** T01
- **Beschreibung:** Der bestehende Test `'trainer cannot delete invoice'`
  (Zeile 433-439) erstellt eine Rechnung mit Default-Status `draft`
  (`InvoiceFactory::definition()`, Zeile 23: `'status' => 'draft'`) und
  erwartet `403` für einen Trainer — das widerspricht nach T01 dem neuen
  Soll-Verhalten und muss ersetzt werden durch zwei Tests, analog zu den
  bereits vorhandenen Admin-Pendants:
  1. Ein Test `'trainer can delete a draft invoice'`, der analog zu
     `'admin can delete invoice without payments'` (Zeile 410-418) eine
     `draft`-Rechnung per Trainer löscht und `assertNoContent()` +
     `Invoice::find($invoice->id)` → `null` erwartet.
  2. Ein Test `'trainer cannot delete a non-draft invoice'`, der analog
     zu `'admin cannot delete a non-draft invoice'` (Zeile 400-408) eine
     Rechnung mit `status: 'sent'` per Trainer zu löschen versucht und
     `assertForbidden()` + unverändert existierende Rechnung erwartet.
  Der alte Test-Name/-Inhalt (`'trainer cannot delete invoice'`) entfällt
  vollständig, damit kein widersprüchlicher Test im Suite verbleibt.
  `$this->trainer` ist im Testfile bereits als Fixture vorhanden
  (verwendet u. a. in Zeile 436, 441ff.) — keine neue Fixture nötig.
- **Akzeptanzkriterien:**
  - [x] Kein Test im File erwartet mehr `403` für einen Trainer, der eine
        `draft`-Rechnung löscht.
  - [x] Neuer Test deckt ab: Trainer löscht `draft`-Rechnung → 204, Zeile
        in DB gelöscht.
  - [x] Neuer Test deckt ab: Trainer versucht `sent`-Rechnung zu löschen
        → 403, Zeile bleibt in DB bestehen.
  - [x] Bestehende Admin-Tests (`'admin cannot delete a non-draft
        invoice'`, `'admin can delete invoice without payments'`,
        `'cannot delete invoice with completed payments'`) bleiben
        unverändert grün.
  - [x] `composer qa` (lint + stan + compat-check + pest) läuft
        vollständig grün in der Docker-Umgebung.

## T03: Spec-Delta für invoice-status-lifecycle
- **Agent:** dev-php
- **Dateien:** `openspec/changes/fix-invoice-draft-delete-role-mismatch/specs/invoice-status-lifecycle/spec.md` (bereits als Teil dieses Change-Vorschlags angelegt, siehe Architekt)
- **Abhängigkeiten:** keine (rein dokumentarisch, kann parallel zu T01/T02 erfolgen)
- **Beschreibung:** Dieses Delta ist bereits vom Architekten im
  Change-Ordner angelegt worden (siehe `design.md`, Abschnitt
  "Spec-Delta"). Diese Task ist nur dafür da, dass beim Review geprüft
  wird, dass der finale Code-Stand (nach T01/T02) exakt dem im Delta
  beschriebenen Soll-Verhalten entspricht — **kein eigener
  Schreib-Auftrag für den Entwickler-Agenten**, sofern das Delta
  unverändert zum Code passt. Falls bei der Umsetzung Abweichungen
  nötig werden (z. B. andere Fehlermeldung, anderer Statuscode), ist das
  Delta entsprechend nachzuziehen.
- **Akzeptanzkriterien:**
  - [ ] `openspec validate fix-invoice-draft-delete-role-mismatch --strict`
        läuft ohne Fehler. (Von dev-php nicht ausgeführt — `npx`/CLI-Aufruf
        wurde von der Auto-Mode-Sandbox blockiert; siehe
        `task-T03.notes.md`. Architekt/Skeptiker muss dies nachholen.)
  - [x] Das Delta in `specs/invoice-status-lifecycle/spec.md` entspricht
        nach Abschluss von T01/T02 dem tatsächlichen Verhalten (manuell
        gegen den Diff aus T01/T02 geprüft, siehe `task-T03.notes.md`) —
        keine Abweichung, kein Nachziehen nötig.
