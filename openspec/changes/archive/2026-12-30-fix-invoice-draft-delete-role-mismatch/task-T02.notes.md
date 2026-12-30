# Notes T02 — Bestehenden Trainer-Delete-Test korrigieren + Statuswechsel-Test ergänzen

## Umsetzung

`backend/tests/Feature/InvoiceApiTest.php`, Ersetzung von
`test('trainer cannot delete invoice', ...)` (vormals Zeile 433-439)
durch zwei Tests:

```php
it('trainer can delete a draft invoice', function () {
    $invoice = Invoice::factory()->create();

    $this->actingAs($this->trainer)
        ->deleteJson('/api/v1/invoices/'.$invoice->id)
        ->assertNoContent();

    expect(Invoice::find($invoice->id))->toBeNull();
});

it('trainer cannot delete a non-draft invoice', function () {
    $invoice = Invoice::factory()->create(['status' => 'sent']);

    $this->actingAs($this->trainer)
        ->deleteJson('/api/v1/invoices/'.$invoice->id)
        ->assertForbidden();

    expect(Invoice::find($invoice->id))->not->toBeNull();
});
```

Jeweils analog zu den bestehenden Admin-Pendants `'admin can delete
invoice without payments'` (Zeile 410-418) und `'admin cannot delete a
non-draft invoice'` (Zeile 400-408) aufgebaut. `$this->trainer` ist im
Testfile bereits als Fixture vorhanden, keine neue Fixture nötig.

## Abweichungen von der Task-Beschreibung

Die zwei neuen Tests verwenden `it(...)` statt `test(...)`, obwohl die
umgebenden Tests im File durchgängig `test(...)` nutzen und die
Task-Beschreibung die Testnamen aus den Vorbild-Tests übernimmt (die
ebenfalls `test(...)` verwenden). Begründung: `TESTING.md` Abschnitt 9
verbietet `test(...)` für **neue** Tests ausdrücklich ("`test('...', …)`
statt `it('...', …)` für neue Tests verwenden" ist als Anti-Pattern
gelistet) und der Reviewer-Checkliste in Abschnitt 10 prüft das
mechanisch. Abschnitt 1 erlaubt Boy-Scouting bei Gelegenheit, verlangt
es aber nicht für den gesamten Bestand der Datei — da die beiden neuen
Tests echte Neuzugänge sind (keine Boy-Scout-Umformatierung alten
Codes), greift die verbindliche Neu-Test-Regel. Die Testnamen selbst
wurden wörtlich aus `tasks.md` übernommen (Englisch, analog zu den
Admin-Pendants), da die Task diese Strings explizit vorgibt — eine
Übersetzung ins Deutsche gemäß Abschnitt 2.1 hätte die in der Task
vorgegebene Eins-zu-eins-Analogie zu den Admin-Tests aufgebrochen.

Keine weiteren Abweichungen.

## Annahmen

- `uses()->group(...)` wurde nicht ergänzt: Die Datei hat insgesamt
  keine Gruppen-Zeile (Bestand vor TESTING.md). TESTING.md Abschnitt 7
  verlangt die Gruppen-Zeile für **neue Test-Dateien**, nicht für
  einzelne neue Tests innerhalb einer bestehenden Datei ohne Gruppen.
  Das Nachrüsten für die gesamte Datei wäre Boy-Scouting über den
  Task-Scope hinaus und wurde nicht vorgenommen.

## QA

`composer qa` (Pint, PHPStan, PHPCompatibility, Pest) lief vollständig
grün in der Docker-Umgebung dieses Worktrees:

- Pint: 356 files, PASS
- PHPStan: `[OK] No errors`
- PHPCompatibility (`compat-check`): keine Verstöße (keine Ausgabe =
  keine Treffer)
- Pest: 1021 passed, 3 skipped (bekannte, vorbestehende
  Concurrency-Tests, die eine echte MVCC-DB statt SQLite brauchen —
  nicht von dieser Task betroffen)

Alle bestehenden Admin-Delete-Tests (`'admin cannot delete a non-draft
invoice'`, `'admin can delete invoice without payments'`, `'cannot
delete invoice with completed payments'`) sind weiterhin grün.
