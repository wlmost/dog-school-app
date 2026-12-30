# Review: T01–T04 (gemeinsamer Bericht, add-invoice-cleanup-audit-log)

**Gesamtempfehlung:** ok

## Muss (blockiert Abnahme)

_Keine._

## Sollte (vor Merge erledigen, kann diskutiert werden)

- **[Spec-Konformität]** `openspec/changes/add-invoice-cleanup-audit-log/specs/invoice-cleanup-audit-log/spec.md:34-43` (Requirement "Jeder Hard-Delete erfordert eine Begründung und wird vollständig protokolliert") formuliert "aggregierte Zahlungs-/Mahnungs-Kennzahlen (Anzahl **und Summe**)" — wörtlich gelesen würde das auch eine Mahnungs-Summe verlangen. Das tatsächliche Schema (`design.md:122-148`, umgesetzt exakt in `backend/database/migrations/2026_12_30_150000_create_invoice_deletion_logs_table.php:39` und `backend/app/Http/Controllers/Api/InvoiceCleanupController.php:95`) enthält nur `dunnings_count`, bewusst **keine** `dunnings_total` (es gäbe mit `invoice_dunnings.fee_amount` durchaus einen sinnvollen Summen-Kandidaten, `backend/database/migrations/2026_08_12_130002_create_invoice_dunnings_table.php:19`). Die Implementierung folgt korrekt `design.md`/`tasks.md` (beide User-/Skeptiker-geprüft und ohne `dunnings_total`), aber der Wortlaut im Spec-Delta selbst ist dadurch ungenau und könnte bei einer späteren Prüfung fälschlich als nicht erfüllt gewertet werden. Vorschlag: `spec.md` redaktionell präzisieren, z. B. "aggregierte Zahlungs-Kennzahlen (Anzahl und Summe) sowie die Anzahl der Mahnungen", damit Spec und Code wortwörtlich übereinstimmen. Kein Code-Fix nötig, nur eine Doku-Korrektur am Spec-Delta.

## Könnte (optional, Verbesserung)

- **[Lesbarkeit]** `backend/app/Http/Controllers/Api/InvoiceCleanupController.php:12`: `use App\Policies\InvoicePolicy;` wird im Code nirgends aufgerufen, nur innerhalb eines `@see`-Docblock-Verweises referenziert (Zeile 27). Pint/PHPStan beanstanden das nicht (verifiziert: `composer lint`/`composer stan` laufen fehlerfrei), daher kein Muss — aber ein Import, der ausschließlich der Dokumentation dient, ist etwas ungewöhnlich und könnte stattdessen als reiner Textverweis im Kommentar (ohne `use`-Statement) oder per vollqualifiziertem Klassennamen im Docblock gelöst werden.

## Lob

- Die Umsetzung folgt `design.md`/`tasks.md` in allen Details exakt: Schema der Migration (`backend/database/migrations/2026_12_30_150000_create_invoice_deletion_logs_table.php`) entspricht Zeile für Zeile Entscheidung 2, inkl. der bewusst fehlenden FK-Constraint auf `invoice_id` und der nachvollziehbar begründeten `nullOnDelete()`-Semantik für `deleted_by_user_id`.
- Audit-Log-Eintrag und `$invoice->delete()` laufen korrekt in einer gemeinsamen `DB::transaction()` (`backend/app/Http/Controllers/Api/InvoiceCleanupController.php:83-104`) — Atomarität wie in `design.md` Entscheidung 5 Punkt 2 gefordert ist gegeben, inkl. zugehörigem Rollback-Test (siehe Tester-Report).
- Keine Vermischung mit der bestehenden `InvoicePolicy`: Autorisierung läuft sauber ausschließlich über `can:admin`-Middleware (`backend/routes/api.php:259-262`), beide neuen Routen (GET/DELETE) liegen in derselben Middleware-Gruppe — keine Lücke. `InvoicePolicy::delete()` bleibt laut Diff unverändert (keine Datei `InvoicePolicy.php` im Diff enthalten).
- Kein Config-Flag, kein Rest des ursprünglich verworfenen `cleanup_enabled`-Ansatzes im Code gefunden (`grep` über den Diff liefert keinen Treffer für `cleanup_enabled`/`INVOICE_CLEANUP_ENABLED`).
- DB-Portabilität sauber: Migration nutzt ausschließlich Laravel-Schema-Builder-Methoden, keine Postgres-/MySQL-spezifischen Konstrukte; `composer compat-check` (phpcs/PHPCompatibility gegen PHP 8.2) läuft ohne Treffer auf allen neuen Dateien.
- Frontend: Kein Link in `InvoicesView.vue` (unverändert laut Diff), Router-Guard (`requiresAdmin`) korrekt analog zu `SettingsView`/`AnnouncementsView` eingebunden. Pflicht-Begründungsfeld ist sowohl clientseitig (`MIN_REASON_LENGTH`, `InvoiceCleanupView.vue:174-177,252-256`) als auch serverseitig (`DestroyInvoiceCleanupRequest::rules()`, `min:10`) abgesichert. Warnhinweise (Zahlungen/Mahnungen/Storno-/Mahngebühren-Verknüpfung) werden korrekt aus den Resource-Feldern gelesen und sowohl in der Tabelle als auch im Bestätigungsdialog angezeigt, ohne Duplikation der Logik (`warningsFor()`).
- Fehlerbehandlung im Frontend robust: 403 beim Laden zeigt eigenen Berechtigungshinweis, Fehler beim Löschen lassen den Dialog offen statt abzustürzen (`InvoiceCleanupView.vue:192-206, 248-274`).
- `composer qa` (Pint, PHPStan Level 5, PHPCompatibility 8.2) sowie `npm run lint`/`npm run build` laufen für den gesamten Diff fehlerfrei; `npm run build` erzeugt einen eigenen Chunk ohne Warnings.
