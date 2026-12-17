# Review: T01

**Gesamtempfehlung:** ok

## Muss (blockiert Abnahme)
Keine.

## Sollte (vor Merge erledigen, kann diskutiert werden)
Keine.

## Könnte (optional, Verbesserung)
- **[Stil]** `backend/app/Http/Controllers/Api/PricingItemController.php:45-61`: `index()` und `options()` sind bitidentisch (Query + Resource-Wrapping). Das ist im `design.md` ("Risiken/Trade-offs") bewusst als YAGNI/KISS-Entscheidung dokumentiert und nachvollziehbar — nur zur Kenntnis, falls eine dritte ähnliche Methode hinzukommt, lohnt sich eine private Helper-Extraktion.

## Lob (kurz, was gut gelöst wurde)
- `backend/routes/api.php:87-90`: Neue Route exakt nach dem bestehenden `/trainers/options`-Vorbild platziert (`can:trainer`-Gate, innerhalb `auth:sanctum`, außerhalb des `can:admin`-Blocks) — korrekt verifiziert, dass `trainer` in `backend/app/Providers/AppServiceProvider.php:58-60` tatsächlich Admin UND Trainer zulässt, Customer dagegen über das separate `customer`-Gate (Zeile 62-64) und damit `403` statt `200` erhält.
- Keine Kollision mit der öffentlichen `publicIndex()`-Route oder der admin-only `index()`-Route; keine Migration, kein neues Model-Feld — exakt wie in `proposal.md`/`design.md` gefordert.
- `backend/tests/Feature/Api/PricingItemControllerTest.php:129-178`: Vier neue Tests decken Admin (200), Trainer (200), Customer (403) und unauthentifiziert (401) ab — entspricht `TESTING.md` (Factory-States, `it(...)`-Stil, Laravel-Style HTTP-Assertions, bestehende `uses()->group('api', 'pricing')` deckt die Datei ab). Kein PHP-8.3/8.4-Feature im Diff (reine Methode mit Eloquent-Query, kein Typed-Constant, kein `#[\Override]`, keine Property Hooks etc.).
