# Review: T01–T03 (gemeinsamer Bericht)

**Gesamtempfehlung:** ok

## Muss (blockiert Abnahme)
_Keine._

## Sollte (vor Merge erledigen, kann diskutiert werden)

- **[Testbarkeit/TESTING.md 2.1]** `backend/tests/Feature/InvoiceApiTest.php:433` und `:443`: Die beiden neuen Tests `it('trainer can delete a draft invoice', ...)` und `it('trainer cannot delete a non-draft invoice', ...)` sind englisch und beginnen nicht mit einem konjugierten Verb in dritter Person ("trainer can …" statt z. B. "es erlaubt dem trainer …"). `TESTING.md` Abschnitt 2.1 ist laut Datei-Präambel ("diese Datei gewinnt für **neue** Tests") verbindlich für neu hinzugefügte Tests, unabhängig davon, ob die Datei selbst neu ist — die dort gelisteten Anti-Pattern-Beispiele ("`test('test create response', …)` // ❌ 'test' + Englisch + ohne Verb") treffen strukturell auch auf die beiden neuen Tests zu. Die Notes (`task-T02.notes.md`, "Abweichungen von der Task-Beschreibung") begründen ausführlich die `it()`-vs-`test()`-Entscheidung, gehen aber auf die Sprach-/Verbform-Abweichung nicht ein — das ist eine unvollständige Dokumentation einer tatsächlichen TESTING.md-Abweichung.
  Vorschlag: Entweder die beiden Testnamen auf die verbindliche Form ummünzen (z. B. `it('erlaubt einem trainer das löschen einer entwurfsrechnung', ...)` / `it('verweigert einem trainer das löschen einer nicht-entwurfsrechnung', ...)`), oder die bewusste Abweichung (Konsistenz mit den unmittelbar benachbarten, vordatierten Admin-Pendants `'admin cannot delete a non-draft invoice'` / `'admin can delete invoice without payments'`) explizit in den Notes als solche benennen, damit Architekt/User das im Gate 2 bewusst absegnen.

- **[Testbarkeit/TESTING.md 7]** `backend/tests/Feature/InvoiceApiTest.php:1-16`: Die Datei hat keine `uses()->group(...)`-Zeile. Abschnitt 7 ist überschrieben mit "verbindlich für **alle neuen Tests**", der Fließtext spricht dann enger von "jede neue Test-**Datei**"; die Reviewer-Checkliste in Abschnitt 10 prüft "`uses()->group(` vorhanden" aber pauschal "bei jedem PR mit Test-Änderungen", nicht nur bei neuen Dateien. Die Notes (`task-T02.notes.md`, "Annahmen") entscheiden sich für die engere Lesart (nur neue Dateien) und begründen das nachvollziehbar mit Boy-Scout-Abgrenzung — das ist vertretbar, aber die Formulierung in TESTING.md ist an dieser Stelle tatsächlich doppeldeutig. Kein Blocker, aber dem Architekten zur Klärung/Schärfung von TESTING.md Abschnitt 7 vorlegen, damit künftige Entwickler-Agenten nicht erneut unterschiedlich interpretieren.

## Könnte (optional, Verbesserung)

- **[Prozess]** `task-T03.notes.md`, Abschnitt "Abweichungen von der Task-Beschreibung": `openspec validate fix-invoice-draft-delete-role-mismatch --strict` wurde nicht ausgeführt (Sandbox-Blockade). Die inhaltliche Prüfung des Deltas gegen den Code wurde manuell und nachvollziehbar durchgeführt (siehe unten, inhaltlich korrekt). Der offene Punkt ist bereits vom Entwickler-Agenten selbst für Architekt/Skeptiker vorgemerkt — hier nur als Erinnerung, dass das vor User-Gate 2 nachgeholt werden muss.

## Prüfergebnisse im Detail

**1. Spec-Konformität (design.md/tasks.md T01):**
`backend/app/Policies/InvoicePolicy.php:81-85` ändert exakt wie spezifiziert von `$user->isAdmin() && $invoice->status === 'draft'` auf `$user->isAdminOrTrainer() && $invoice->status === 'draft'`, inklusive angepasstem Inline-Kommentar. Kein Ownership-Scoping eingeführt — das ist laut `design.md` ("Entscheidung: kein Ownership-Scoping auf einzelne Trainer") bewusst, und der Vergleich mit `update()` (`InvoicePolicy.php:68-72`, identische Bedingung), `finalize()`, `cancel()`, `send()`, `remind()` (alle nur `isAdminOrTrainer()`, teils plus Status-Check, nie Ownership) bestätigt die Konsistenz mit dem bestehenden Muster. Der Docblock oberhalb von `delete()` (`InvoicePolicy.php:74-80`) blieb unverändert, wie gefordert.

**2. PHP-Kompatibilität (CLAUDE.md 4.1):**
Die einzige Code-Änderung ist ein Methodenaufruf-Austausch (`isAdmin()` → `isAdminOrTrainer()`) innerhalb einer bestehenden Boolean-Expression. Keine 8.3/8.4-Syntax (keine Typed Class Constants, kein `#[\Override]`, kein `json_validate()`, keine Property Hooks, kein `new Foo()->bar()` ohne Klammern, keine Lazy-Objects-API). `declare(strict_types=1);` bleibt am Dateianfang erhalten (`InvoicePolicy.php:3`). `isAdminOrTrainer()` existiert bereits auf `User` (`backend/app/Models/User.php:116`) — verifiziert per `grep`.

**3. Testqualität / TESTING.md:**
`TESTING.md` wurde gelesen. Die Behauptung des Entwicklers, Abschnitt 9 verbiete `test(...)` für neue Tests, ist korrekt belegt (`TESTING.md:9`, "Was der Tester-Agent NIE darf": `"test('...', …)" statt "it('...', …)" für neue Tests verwenden`). Die Verwendung von `it(...)` für die zwei neuen Tests ist also richtig. Zwei abweichende Punkte sind oben unter "Sollte" aufgeführt (Testnamen-Sprache/-Form, fehlende Gruppen-Zeile). Der Rest der Datei bleibt konsistent: bestehende `test(...)`-Definitionen wurden nicht angetastet (Boy-Scout-Pflicht besteht laut Präambel nur bei Gelegenheit, nicht verpflichtend).

**4. Abdeckung durch T02:**
`backend/tests/Feature/InvoiceApiTest.php:433-440` (`'trainer can delete a draft invoice'`): Rechnung mit Default-Status `draft` (`InvoiceFactory::definition()`, Status-Default `draft`), Trainer löscht → `assertNoContent()` (204) + `Invoice::find($invoice->id)` → `null`. `backend/tests/Feature/InvoiceApiTest.php:443-450` (`'trainer cannot delete a non-draft invoice'`): Rechnung mit `status: 'sent'`, Trainer-Löschversuch → `assertForbidden()` (403) + Rechnung bleibt in DB. Beide Fälle wie in `tasks.md` T02 gefordert abgedeckt. Die bestehenden Admin-Tests `'admin cannot delete a non-draft invoice'` (`:400-408`), `'admin can delete invoice without payments'` (`:410-418`) und `'cannot delete invoice with completed payments'` (`:420-431`) wurden nicht verändert und bleiben nach der reinen Policy-Änderung weiterhin korrekt (keine der drei hängt von `isAdmin()` vs. `isAdminOrTrainer()` ab, da sie mit `$this->admin` arbeiten, für den beide Prädikate `true` liefern).

**5. Spec-Delta-Konsistenz (T03):**
Vergleich von `openspec/specs/invoice-status-lifecycle/spec.md:37-58` (Hauptbranch, IST-Zustand) mit `openspec/changes/fix-invoice-draft-delete-role-mismatch/specs/invoice-status-lifecycle/spec.md` (Delta): Die MODIFIED-Fassung ersetzt im Szenario "Löschen einer offenen Rechnung wird verweigert" korrekt "ein Admin" durch "ein Admin oder Trainer" und im Szenario "Entwurf kann frei bearbeitet und gelöscht werden" korrekt "… oder ein Admin sie löscht" durch "… oder löscht" (Admin oder Trainer). Das unveränderte Szenario "Bearbeiten einer offenen Rechnung wird verweigert" wurde 1:1 übernommen. Der neue Requirement-Fließtext ergänzt explizit "Das Löschen einer Entwurfsrechnung (Status `draft`) SHALL sowohl Admins als auch Trainern erlaubt sein; Kunden SHALL dies in keinem Status erlaubt sein" — deckt sich mit der Policy (`isAdminOrTrainer()` ist für Kunden immer `false`). Delta ist inhaltlich konsistent zum finalen Code.

**6. Notes-Review (T01–T03):**
- `task-T01.notes.md`: keine Abweichungen, Umsetzung 1:1 wie `design.md`.
- `task-T02.notes.md`: zwei dokumentierte Abweichungen (it()-vs-test(), fehlende Gruppen-Zeile) — beide nachvollziehbar begründet, s. "Sollte"-Befunde oben für Details/Einschränkungen. QA-Lauf (`composer qa`: Pint, PHPStan, PHPCompatibility, Pest — 1021 passed, 3 bekannte Skips) wird berichtet; nicht selbst nachvollzogen (kein eigener Testlauf durch den Reviewer, das ist Aufgabe des Testers), aber die berichteten Ergebnisse widersprechen dem Diff nicht.
- `task-T03.notes.md`: eine Prozess-Abweichung (kein `openspec validate --strict` wegen Sandbox-Blockade) — korrekt als offenen Punkt für Architekt/Skeptiker markiert, kein Code-Thema.

## Lob

- Die `design.md`-Begründung gegen Ownership-Scoping ist außergewöhnlich sorgfältig belegt (Datei:Zeile-Referenzen für jede der sechs rollenbasierten Policy-Methoden, Migration-Suche nach `trainer_id`) und verhindert damit eine unbegründete Inkonsistenz zwischen `delete()` und den übrigen Methoden.
- Die neuen Tests sind strukturell exakt an die bestehenden Admin-Pendants angelehnt (gleicher Aufbau: Factory-Status, Request, Assertion, DB-Check) — das erleichtert den Diff-Vergleich und die Wartung.
- Die Abweichungen von TESTING.md wurden (bis auf die Namenskonvention) proaktiv in den Notes dokumentiert statt stillschweigend begangen — genau das von CLAUDE.md Abschnitt 9 geforderte Verhalten.
