## ADDED Requirements

### Requirement: Admin erreicht die Bereinigungsseite über einen Navigationseintrag in der Sidebar

Das System SHALL für Nutzer mit der Rolle Admin einen Navigationseintrag
"Rechnungs-Bereinigung" in der Haupt-Sidebar-Navigation anzeigen, der
direkt zur Admin-Bereinigungsseite (Route `InvoiceCleanup`) führt.
Nutzer mit der Rolle Trainer oder Kunde SHALL diesen Navigationseintrag
nicht sehen. Dies ergänzt die bestehende serverseitige
Zugriffsbeschränkung (Router-Guard `requiresAdmin`, Backend-Middleware
`can:admin`) um einen UI-Einstiegspunkt — die Admin-Seite war zuvor
funktional erreichbar, aber ausschließlich per manueller URL-Eingabe
auffindbar.

#### Scenario: Admin sieht den Navigationseintrag zur Bereinigungsseite
- **GIVEN** ein eingeloggter Nutzer mit der Rolle `admin`
- **WHEN** die Sidebar-Navigation gerendert wird
- **THEN** enthält sie einen Eintrag "Rechnungs-Bereinigung"
- **AND** ein Klick darauf navigiert zur Route `InvoiceCleanup`

#### Scenario: Trainer sieht den Navigationseintrag nicht
- **GIVEN** ein eingeloggter Nutzer mit der Rolle `trainer`
- **WHEN** die Sidebar-Navigation gerendert wird
- **THEN** enthält sie KEINEN Eintrag "Rechnungs-Bereinigung"

#### Scenario: Kunde sieht den Navigationseintrag nicht
- **GIVEN** ein eingeloggter Nutzer mit der Rolle `customer`
- **WHEN** die Sidebar-Navigation gerendert wird
- **THEN** enthält sie KEINEN Eintrag "Rechnungs-Bereinigung"
