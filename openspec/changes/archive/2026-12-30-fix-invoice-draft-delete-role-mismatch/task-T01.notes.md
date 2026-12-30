# Notes T01 — Policy für Löschen von Entwurfsrechnungen auf Trainer erweitern

## Umsetzung

`backend/app/Policies/InvoicePolicy.php`, Methode `delete()` (vormals
Zeile 81-84):

```php
public function delete(User $user, Invoice $invoice): bool
{
    // Admins and trainers can delete draft invoices
    return $user->isAdminOrTrainer() && $invoice->status === 'draft';
}
```

Identisches Muster wie `update()` (Zeile 68-72) derselben Datei. Der
Inline-Kommentar wurde von "Only admins can delete draft invoices" auf
"Admins and trainers can delete draft invoices" angepasst. Der Docblock
oberhalb der Methode (Status-Regel, nicht Rollen-Regel) blieb wie in der
Task-Beschreibung gefordert unverändert.

## Abweichungen von der Task-Beschreibung

Keine. 1:1 wie in `design.md`/`tasks.md` spezifiziert.

## Annahmen

Keine zusätzlichen Annahmen nötig — `isAdminOrTrainer()` existiert bereits
auf `User` (`backend/app/Models/User.php:116`) und wird im selben Policy-
File bereits mehrfach verwendet.

## QA

Siehe `task-T02.notes.md` für den gemeinsamen `composer qa`-Lauf (T01 und
T02 wurden im selben QA-Durchlauf verifiziert, da T02 von T01 abhängt).
