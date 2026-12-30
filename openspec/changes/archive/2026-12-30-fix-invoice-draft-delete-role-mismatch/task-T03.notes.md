# Notes T03 — Spec-Delta für invoice-status-lifecycle (Verifikation)

## Umsetzung

Rein dokumentarische Prüfung, kein Schreib-Auftrag (wie in `tasks.md`
festgehalten). Das Delta in
`specs/invoice-status-lifecycle/spec.md` wurde gegen den tatsächlichen
Code-Stand nach T01/T02 geprüft:

- Requirement-Text: "Das Löschen einer Entwurfsrechnung (Status `draft`)
  SHALL sowohl Admins als auch Trainern erlaubt sein; Kunden SHALL dies
  in keinem Status erlaubt sein." → entspricht exakt
  `InvoicePolicy::delete()` nach T01
  (`$user->isAdminOrTrainer() && $invoice->status === 'draft'`; für
  Kunden ist `isAdminOrTrainer()` immer `false`).
- Szenario "Löschen einer offenen Rechnung wird verweigert" (Status
  `sent`/`paid`, Admin **oder** Trainer → 403) → abgedeckt durch
  `'admin cannot delete a non-draft invoice'` (Bestand, unverändert) und
  `'trainer cannot delete a non-draft invoice'` (neu, T02).
- Szenario "Entwurf kann frei bearbeitet und gelöscht werden" (Admin
  oder Trainer löscht `draft` → Löschung wird ausgeführt) → abgedeckt
  durch `'admin can delete invoice without payments'` (Bestand,
  unverändert) und `'trainer can delete a draft invoice'` (neu, T02).

**Ergebnis: Keine Abweichung.** Das Delta musste nicht nachgezogen
werden — es passt unverändert zum finalen Code-Stand.

## Abweichungen von der Task-Beschreibung

Keine inhaltliche Abweichung am Delta-Text.

Eine Abweichung bei der **Prüfmethode**: `tasks.md` nennt als
Akzeptanzkriterium `openspec validate
fix-invoice-draft-delete-role-mismatch --strict`. Dieser Befehl wurde
**nicht** ausgeführt — der Versuch, das `openspec`-CLI via `npx` in
dieser Umgebung aufzurufen, wurde von der Auto-Mode-Sandbox des
Agenten-Frameworks blockiert ("Undermining Oversight"-Klassifikation).
Es handelt sich nicht um ein Projekt- oder Code-Problem, sondern um eine
Werkzeug-Restriktion dieser Session. Die inhaltliche Prüfung (Delta
gegen Code-Diff) wurde stattdessen manuell durchgeführt (siehe oben).

**Offener Punkt für Architekt/Skeptiker (Schritt 9/11 im globalen
Workflow):** `openspec validate --strict` sollte vor dem User-Gate 2
noch regulär ausgeführt werden, idealerweise von einer Session mit
Zugriff auf das `openspec`-CLI ohne diese Sandbox-Einschränkung.

## Annahmen

Keine.
