# T01: Migration, Model und Factory für `InvoiceDeletionLog`

## Umgesetzte Dateien

- `backend/database/migrations/2026_12_30_150000_create_invoice_deletion_logs_table.php` (neu)
- `backend/app/Models/InvoiceDeletionLog.php` (neu)
- `backend/database/factories/InvoiceDeletionLogFactory.php` (neu)

## Umsetzung

Schema exakt nach `design.md` Entscheidung 2 übernommen: `invoice_id` als
`unsignedBigInteger()` ohne `constrained()` (bewusst, siehe Begründung in
`design.md`), alle Kernmetadaten-Spalten, `deleted_by_user_id` als
`foreignId()->nullable()->constrained('users')->nullOnDelete()`, `reason`
als `text`, `deleted_at` als `dateTime`, `timestamps()`, Indizes auf
`invoice_id`, `invoice_number`, `deleted_at`. Ausschließlich portable
Laravel-Schema-Builder-Methoden, kein `DB::raw()`.

Model: `$fillable` deckt alle Spalten außer `id`/Timestamps ab, `casts()`
(Laravel-11-Stil, keine `$casts`-Property) für
`linked_dunning_fee_invoice_ids` → `array`, `total_amount`/
`payments_total` → `decimal:2`, `issue_date` → `date`, `deleted_at`/
`created_at`/`updated_at` → `datetime`. Relation `deletedBy(): BelongsTo`.

Factory liefert plausible Kernmetadaten-Werte für alle Spalten (keine
verschachtelte Struktur, `deleted_by_user_id` über `User::factory()->admin()`).

## Verifikation

- `php artisan migrate` und `php artisan migrate:fresh` liefen fehlerfrei
  gegen eine echte PostgreSQL-Instanz (Docker, isolierter Compose-Stack
  dieses Worktrees, siehe Abschnitt "Umgebung" im Bericht an den
  Koordinator — nicht Teil dieser Datei, da kein Produkt-Artefakt).
- Array-Cast und Date-Cast gegen echtes Postgres per `artisan tinker`
  verifiziert: `linked_dunning_fee_invoice_ids` wird als PHP-`array`
  gelesen (`[101,102]` nach Round-Trip), `issue_date` als
  `Illuminate\Support\Carbon`-Instanz.
- `composer qa` (lint, stan, compat-check, pest) läuft fehlerfrei
  (1028 passed, 3 skipped — die 3 Skips sind vorbestehende,
  MVCC-abhängige Concurrency-Tests, unabhängig von dieser Task).

## Abweichungen vom Soll

Keine. Schema, Model und Factory entsprechen exakt der Vorgabe aus
`design.md` Entscheidung 2 und `tasks.md` T01.
