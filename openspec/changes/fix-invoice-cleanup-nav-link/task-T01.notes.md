# T01 — Sidebar-Eintrag für die Rechnungs-Bereinigungsseite ergänzen

## Status
Implementiert. Alle Akzeptanzkriterien in `tasks.md` T01 abgehakt.

## Was wurde umgesetzt

### Geänderte Dateien

- `frontend/src/layouts/DefaultLayout.vue`:
  - `TrashIcon` zur bestehenden Heroicons-Importliste (`@heroicons/vue/24/outline`,
    vorher Zeile 111-126) hinzugefügt.
  - Neuer Eintrag im `navigation`-Array (computed Property), direkt nach
    dem bestehenden "Rechnungen"-Eintrag und vor "Einstellungen":
    ```ts
    {
      name: 'Rechnungs-Bereinigung',
      to: { name: 'InvoiceCleanup' },
      icon: TrashIcon,
      roles: ['admin']
    }
    ```
  - Keine Änderung an der bestehenden Filterlogik
    (`items.filter(item => !user.value || item.roles.includes(user.value.role))`,
    Zeile ~260) nötig — die greift automatisch auch auf den neuen Eintrag,
    exakt wie in `design.md` beschrieben.

Keine weiteren Dateien angefasst. Insbesondere `frontend/src/router/index.ts`
und `frontend/src/views/invoices/InvoicesView.vue` wurden wie in `proposal.md`
und `design.md` gefordert **nicht** geändert — Route `InvoiceCleanup` und
Router-Guard existierten bereits.

## Tests / Checks — Ergebnisse

- `npx eslint src/layouts/DefaultLayout.vue src/layouts/DefaultLayout.test.ts`:
  0 Fehler, nur bereits vorher in der Datei vorhandene Stil-Warnungen
  (`vue/max-attributes-per-line`, `vue/singleline-html-element-content-newline`,
  `vue/attributes-order`) in unveränderten Template-Bereichen — keine neuen
  Warnungen durch diese Task.
- `npm run build`: erfolgreich, inkl. `vue-tsc -b` (Teil des Build-Skripts,
  siehe CLAUDE.md 4.4) — keine TypeScript-Fehler, `TrashIcon` korrekt
  typisiert importiert. `DefaultLayout-DNRCmVwV.js`-Chunk (12.99 kB) enthält
  den neuen Eintrag.

## Abweichungen von der Task-Beschreibung

Keine. Umsetzung entspricht exakt dem in `design.md`/`tasks.md` vorgegebenen
Code-Snippet und der vorgegebenen Platzierung.
