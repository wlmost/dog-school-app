# Tasks für fix-invoice-cleanup-nav-link

## T01: Sidebar-Eintrag für die Rechnungs-Bereinigungsseite ergänzen
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/layouts/DefaultLayout.vue`
- **Abhängigkeiten:** keine
- **Beschreibung:** Im `navigation`-Array der `computed`-Property
  `navigation` (aktuell Zeile 184-258) einen neuen Eintrag ergänzen,
  direkt nach dem bestehenden "Rechnungen"-Eintrag (aktuell Zeile
  228-233):
  ```ts
  {
    name: 'Rechnungs-Bereinigung',
    to: { name: 'InvoiceCleanup' },
    icon: TrashIcon,
    roles: ['admin']
  }
  ```
  `TrashIcon` muss zusätzlich in die bestehende Heroicons-Importliste
  (aktuell Zeile 111-126, Import aus `@heroicons/vue/24/outline`)
  aufgenommen werden. Keine Änderung an der bestehenden
  Filterlogik (`items.filter(...)`, Zeile 260) nötig — die greift
  automatisch auch auf den neuen Eintrag. Details und Begründung der
  Icon-Wahl siehe `design.md`.
- **Akzeptanzkriterien:**
  - [ ] Ein eingeloggter Admin sieht in der Sidebar einen neuen Eintrag
        "Rechnungs-Bereinigung", der zur Route `InvoiceCleanup`
        navigiert.
  - [ ] Ein eingeloggter Trainer oder Kunde sieht diesen Eintrag NICHT
        in der Sidebar.
  - [ ] Der neue Eintrag steht direkt nach "Rechnungen" und vor
        "Einstellungen" in der Navigationsliste.
  - [ ] `TrashIcon` ist korrekt importiert und wird für den neuen
        Eintrag gerendert (kein Platzhalter-/fehlendes Icon).
  - [ ] Keine Änderung an `frontend/src/router/index.ts`,
        `frontend/src/views/invoices/InvoicesView.vue` oder
        Backend-Dateien.
  - [ ] `npm run lint`, `npm run build` laufen ohne neue Fehler/Warnings
        durch.

## T02: Vitest-Test für den neuen Navigationseintrag ergänzen
- **Agent:** dev-typescript
- **Dateien:** `frontend/src/layouts/DefaultLayout.test.ts`
- **Abhängigkeiten:** T01
- **Beschreibung:** Bestehende Testdatei erweitern (aktuell 105 Zeilen,
  deckt bislang ausschließlich `backgroundStyle` ab — kein Test prüft
  bisher Inhalt oder Rollenfilterung des `navigation`-Arrays). Zugriff
  auf die computed Property analog zum bestehenden Muster für
  `backgroundStyle` (Zeile 75: `(wrapper.vm as any).backgroundStyle`),
  hier `(wrapper.vm as any).navigation`. `mockAuth()` (Zeile 36-47) ist
  aktuell fest auf `role: 'admin'` codiert — für die Trainer-/
  Kunden-Testfälle muss die Funktion parametrisierbar gemacht werden
  (z. B. `mockAuth(role: 'admin' | 'trainer' | 'customer' = 'admin')`),
  ohne bestehende Aufrufe ohne Argument zu brechen.
- **Akzeptanzkriterien:**
  - [ ] Neuer `describe`-Block (z. B. "Navigationseintrag
        Rechnungs-Bereinigung") mit mindestens drei Tests.
  - [ ] Test: Für `role: 'admin'` enthält `navigation` einen Eintrag mit
        `name: 'Rechnungs-Bereinigung'` und `to: { name:
        'InvoiceCleanup' }`.
  - [ ] Test: Für `role: 'trainer'` enthält `navigation` KEINEN Eintrag
        mit `name: 'Rechnungs-Bereinigung'`.
  - [ ] Test: Für `role: 'customer'` enthält `navigation` KEINEN Eintrag
        mit `name: 'Rechnungs-Bereinigung'`.
  - [ ] Bestehende Tests (Zeile 70-104, Seitenhintergrund) bleiben
        unverändert grün.
  - [ ] `npm run test` läuft grün, `npm run lint` und `npm run build`
        ohne neue Fehler/Warnings.
