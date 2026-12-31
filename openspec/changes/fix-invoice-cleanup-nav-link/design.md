# Design: fix-invoice-cleanup-nav-link

## Wie

In `frontend/src/layouts/DefaultLayout.vue` wird das `navigation`-Array
(aktuell Zeile 184-258, definiert innerhalb der `computed`-Property
`navigation`) um einen neuen Eintrag ergänzt, analog zu den bestehenden
admin-only Einträgen "Trainer" (Zeile 216-221) und "Einstellungen"
(Zeile 234-239):

```ts
{
  name: 'Rechnungs-Bereinigung',
  to: { name: 'InvoiceCleanup' },
  icon: TrashIcon,
  roles: ['admin']
}
```

Platzierung: direkt nach dem bestehenden "Rechnungen"-Eintrag (aktuell
Zeile 228-233), damit die Bereinigungsseite im Menü thematisch neben der
regulären Rechnungsübersicht steht, statt isoliert ans Ende der Liste
gehängt zu werden.

**Icon-Wahl:** `TrashIcon` aus `@heroicons/vue/24/outline`. Verifiziert:
Das Paket `@heroicons/vue` ist bereits Projekt-Dependency
(`frontend/package.json:28`, Version `^2.2.0`), und
`TrashIcon.js`/`TrashIcon.d.ts` existieren bereits unter
`frontend/node_modules/@heroicons/vue/24/outline/`. `DefaultLayout.vue`
importiert aktuell (Zeile 111-126) `HomeIcon`, `UsersIcon`,
`ClipboardDocumentListIcon`, `AcademicCapIcon`, `UserIcon`,
`CalendarIcon`, `DocumentTextIcon`, `Cog6ToothIcon`, `MegaphoneIcon`,
`ArrowRightOnRectangleIcon`, `SunIcon`, `MoonIcon`, `EnvelopeIcon`,
`IdentificationIcon`, `Bars3Icon`, `XMarkIcon` — `TrashIcon` muss dieser
Importliste neu hinzugefügt werden. `TrashIcon` passt stilistisch zum
bestehenden Set (durchgängig Heroicons `24/outline`) und signalisiert
inhaltlich korrekt "Löschen/Bereinigen", ohne mit dem bereits für
"Rechnungen" verwendeten `DocumentTextIcon` zu kollidieren.

Die Sichtbarkeits-Filterung erfolgt bereits generisch über
`items.filter(item => !user.value || item.roles.includes(user.value.role))`
(Zeile 260) — kein Code-Änderungsbedarf an der Filterlogik selbst, nur ein
neuer Array-Eintrag mit `roles: ['admin']`.

## Offene Entscheidung aus der Triage: zusätzlicher Hinweis-Link in `InvoicesView.vue`?

**Entscheidung: Nein, kein zusätzlicher Link/Button in
`InvoicesView.vue`.**

Begründung:

1. **Expliziter User-Scope.** Der User hat den Auftrag nach der Triage
   explizit präzisiert: "Bugfix – ergänze in der Sidebar-Navigation der
   Eintrag für die Admin-Bereinigungsseite." Das benennt konkret die
   Sidebar als gewünschten Einstiegspunkt, nicht die Rechnungsübersicht.
2. **Konsistenz mit bestehendem Muster.** Andere admin-only Funktionen
   im Projekt (`Trainer`, `Einstellungen`, `Ankündigungen`) sind
   ebenfalls ausschließlich über die Sidebar erreichbar, ohne
   zusätzliche Verweis-Links in thematisch verwandten Views. Ein
   Sonderfall nur für die Bereinigungsseite würde dieses Muster
   durchbrechen, ohne dass dafür ein fachlicher Grund dokumentiert ist.
3. **YAGNI.** Der in `InvoicesView.vue` sichtbare, reguläre
   Löschen-Button (`canDelete()`, Zeile 289-290) ist laut Triage
   korrektes, beabsichtigtes Verhalten und explizit nicht Teil dieses
   Scopes. Ein zusätzlicher Admin-Hinweis-Button dort würde Scope und
   Risiko dieses kleinen Bugfixes ohne angeforderten Mehrwert erhöhen
   (mehr Code, mehr Testfälle, zwei Stellen, die bei künftigen
   Änderungen an der Route synchron gehalten werden müssten).
4. **Sicherheit unberührt.** Die Admin-Autorisierung läuft unabhängig
   von der UI-Sichtbarkeit bereits über den Router-Guard
   (`requiresAdmin`, `router/index.ts:200`) und die Backend-Policy
   (`can:admin`-Middleware). Ein fehlender Zusatzlink in
   `InvoicesView.vue` ist daher kein Sicherheits-, sondern rein ein
   Komfort-Aspekt, und für den gemeldeten Bug (kein Einstiegspunkt
   überhaupt) reicht der Sidebar-Eintrag aus.

Sollte sich in der Praxis zeigen, dass Admins die Bereinigungsseite auch
von der Rechnungsübersicht aus erwarten, ist das ein eigenständiger,
nachträglich zu triagierender UX-Wunsch — kein Teil dieses Bugfixes.

## Betroffene Module

- `frontend/src/layouts/DefaultLayout.vue` — einzige zu ändernde
  Bestandsdatei (Task T01).
- `frontend/src/layouts/DefaultLayout.test.ts` — bestehende Testdatei
  (aktuell 105 Zeilen, deckt bislang nur `backgroundStyle` ab, keine
  Tests für `navigation`) wird um Testfälle für den neuen Eintrag
  erweitert (Task T02).

## DB-/Migrations-Bezug (CLAUDE.md Abschnitt "Projektspezifische Workflow-Regeln")

**Kein DB-bezogener Task.** Keine Migration, keine DB-Änderung, kein raw
SQL, kein Backend-Change überhaupt. Reine Vue/TypeScript-Änderung an
einer bestehenden Komponente plus Erweiterung einer bestehenden
Vitest-Testdatei. Damit automatisch MySQL-/Postgres-neutral und ohne
Shared-Hosting-Risiko (Abschnitt 4.3 CLAUDE.md betrifft diesen Change
nicht).

## Spec-Delta: MODIFIED statt neuer Capability

Anders als beim Muster in `fix-anamnesis-edit-missing-answers` (dort:
neue schlanke Capability, weil keine passende bestehende Capability
existierte) gibt es hier bereits eine passende, direkt zugehörige
Capability: `invoice-cleanup-audit-log`
(`openspec/specs/invoice-cleanup-audit-log/spec.md`, archiviert aus
`add-invoice-cleanup-audit-log`). Deren erste Anforderung ("Nur Admins
können finalisierte Rechnungen über die Bereinigungsseite hart löschen")
setzt bereits voraus, dass "die zugehörige Admin-Seite" existiert und
adressiert ausschließlich die serverseitige Zugriffsbeschränkung — nicht
die Erreichbarkeit/Auffindbarkeit dieser Seite in der UI. Diese Lücke
wird mit einer neuen, zusätzlichen Requirement innerhalb derselben
Capability geschlossen (siehe
`specs/invoice-cleanup-audit-log/spec.md`, `## ADDED Requirements`),
statt eine inhaltlich eng verwandte Capability künstlich zu splitten.
