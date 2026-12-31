# Abnahme: fix-invoice-cleanup-nav-link

**Status:** bereit-für-user-review

## Prüfschritte

### 0. Strukturelle Validität
```
$ openspec validate fix-invoice-cleanup-nav-link --strict
Change 'fix-invoice-cleanup-nav-link' is valid
```
Keine Beanstandungen.

### 1. Vollständigkeit der Tasks
`tasks.md` enthält T01 und T02; alle Akzeptanzkriterien beider Tasks sind
als `[x]` markiert. Abgleich mit den Notizen (`task-T01.notes.md`,
`task-T02.notes.md`) bestätigt, dass die Umsetzung den Kriterien entspricht
— keine als erledigt markierte, aber tatsächlich unvollständige Task
gefunden.

### 2. Spec-Konformität
`git diff main...feature/fix-invoice-cleanup-nav-link` zeigt an
Produktivcode ausschließlich:

- `frontend/src/layouts/DefaultLayout.vue` (+7/-0): `TrashIcon`-Import
  ergänzt (nach `XMarkIcon`), neuer Navigationseintrag
  `{ name: 'Rechnungs-Bereinigung', to: { name: 'InvoiceCleanup' }, icon: TrashIcon, roles: ['admin'] }`
  direkt nach dem "Rechnungen"-Eintrag und vor "Einstellungen". Das
  entspricht wortgleich dem in `design.md` (Z. 11-18) und `tasks.md` (T01)
  vorgegebenen Snippet und der vorgegebenen Platzierung.
- `frontend/src/layouts/DefaultLayout.test.ts` (+85/-2): `mockAuth()`
  rückwärtskompatibel parametrisiert, neue Hilfsfunktion
  `mockAuthWithoutUser()`, neuer `describe`-Block "Navigationseintrag
  Rechnungs-Bereinigung" mit 5 Tests (admin sichtbar+korrektes Ziel,
  trainer nicht sichtbar, customer nicht sichtbar, Positions-Check,
  Verhalten ohne eingeloggten User).

Keine Änderung an `frontend/src/router/index.ts`,
`frontend/src/views/invoices/InvoicesView.vue` oder Backend-Dateien — wie
in `proposal.md`/`design.md` explizit gefordert, per `git diff --stat`
bestätigt (nur die zwei genannten Dateien plus openspec-Artefakte und die
Triage-Datei sind geändert).

Das Spec-Delta `specs/invoice-cleanup-audit-log/spec.md` (ADDED
Requirement "Admin erreicht die Bereinigungsseite über einen
Navigationseintrag in der Sidebar", 3 Szenarien: admin sieht Eintrag,
trainer sieht ihn nicht, customer sieht ihn nicht) deckt sich 1:1 mit dem
implementierten Verhalten und den dafür geschriebenen Tests.

**Ergebnis:** Implementierung entspricht `proposal.md`, `design.md`,
`tasks.md` und dem Spec-Delta vollständig und ohne Abweichung.

### 3. Review-Befunde
`task-T01-T02.review.md`: Gesamtempfehlung "ok". Keine "Muss"-Befunde,
keine "Sollte"-Befunde. Zwei "könnte"-Punkte (redundanter expliziter
`mockAuth('admin')`-Aufruf trotz Default im `beforeEach`; nicht-alphabetische
Einordnung von `TrashIcon` in der Importliste, konsistent mit dem bereits
nicht-alphabetischen Bestand) sind rein kosmetisch, nicht blockierend und
werden hiermit dokumentiert, nicht nachgefordert.

### 4. Test-Ergebnisse
`task-T01.test-report.md`: Status "alle-gruen". Volle Suite 475/475 Tests
grün, `npm run lint` ohne neue Fehler/Warnings an den geänderten Zeilen,
`npm run build` inkl. `vue-tsc`-Typecheck erfolgreich. Der Tester hat zwei
ursprüngliche Testlücken aus T02 eigenständig geschlossen (Positions-Check
relativ zu "Rechnungen"/"Einstellungen", explizites Akzeptanzkriterium aus
T01; Verhalten bei `user === null`). Alle Akzeptanzkriterien aus T01 und
T02 sind im Report einzeln auf konkrete Tests oder Checks zurückgeführt;
die einzige bewusst ausgelassene Prüfung (visuelles DOM-Icon-Rendering von
`TrashIcon`) ist nachvollziehbar begründet (kein Präzedenzfall im Projekt
für andere Icons, abgesichert über `vue-tsc`-Typecheck plus manuelle
Diff-Prüfung) und keine Lücke, die dieses Projekt sonst schließt.

## Bekanntes, akzeptiertes Altverhalten (nicht Teil dieses Fixes)

Der Tester hat in `task-T01.test-report.md` (Abschnitt "Kritische Prüfung
der Dev-Abdeckung") dokumentiert, dass die bestehende Filterlogik in
`DefaultLayout.vue:267`
(`items.filter(item => !user.value || item.roles.includes(user.value.role))`)
bei `user.value === null` **alle** rollenbeschränkten Einträge anzeigt,
nicht nur den neuen "Rechnungs-Bereinigung"-Eintrag. Das ist vorbestehendes
Verhalten, das für alle admin-/rollenspezifischen Einträge (Trainer,
Einstellungen, Ankündigungen) bereits vor diesem Change identisch galt, und
wird durch T01 lediglich auf den neuen Eintrag mit übertragen — keine
Regression, kein neuer Bug. `design.md` (Abschnitt "Risiko") begründet dies
explizit als unkritisch: Die Sidebar-Sichtbarkeit ist ein UX-Aspekt, kein
Sicherheitsmechanismus; die tatsächliche Zugriffskontrolle läuft
unabhängig über den Router-Guard `requiresAdmin`
(`frontend/src/router/index.ts:200`) und die Backend-Middleware
`can:admin`. Dieses Verhalten ist damit **nicht Teil des Scopes** von
`fix-invoice-cleanup-nav-link` und wird nicht als offener Punkt gegen
diesen Change gewertet. Falls gewünscht, ist eine Härtung der Filterlogik
(z. B. explizite "kein User → keine rollenbeschränkten Einträge"-Regel)
ein eigenständiger, separat zu triagierender Change.

## Erfüllt

- Alle Tasks (T01, T02) vollständig umgesetzt, Akzeptanzkriterien erfüllt.
- Implementierung entspricht exakt proposal.md/design.md/tasks.md, keine
  Abweichung, kein Scope-Creep (insbesondere keine Änderung an
  `InvoicesView.vue`, wie in `design.md` begründet bewusst ausgeschlossen).
- Spec-Delta (`specs/invoice-cleanup-audit-log/spec.md`) ist vollständig
  durch Tests abgedeckt.
- Review: keine Muss-/Sollte-Befunde offen.
- Tests: alle grün (475/475), inkl. vom Tester selbst geschlossener
  Zusatzlücken (Positions-Check, No-User-Fall).
- `openspec validate --strict` erfolgreich.
- Das vom Tester dokumentierte Altverhalten bei fehlendem User ist korrekt
  als vorbestehend, nicht sicherheitsrelevant und außerhalb des Scopes
  eingeordnet.

## Offen / Nacharbeit

_Keine._ Die beiden "könnte"-Punkte aus dem Review sind rein kosmetisch
und werden nicht nachgefordert.

## Empfehlung an den User

Der Change ist inhaltlich, spec-konform und testseitig vollständig und
bereit für User-Gate 2 (Freigabe für Merge/PR). Es gibt keine offenen
Muss-Punkte; das dokumentierte Altverhalten bei fehlendem eingeloggten
User ist bewusst außerhalb des Scopes und blockiert die Abnahme nicht.
