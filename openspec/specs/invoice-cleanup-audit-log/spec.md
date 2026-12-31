# invoice-cleanup-audit-log Specification

## Purpose
TBD - created by archiving change add-invoice-cleanup-audit-log. Update Purpose after archive.
## Requirements
### Requirement: Nur Admins können finalisierte Rechnungen über die Bereinigungsseite hart löschen

Ausschließlich Nutzer mit der Rolle Admin SHALL Zugriff auf die
Bereinigungs-Endpunkte und die zugehörige Admin-Seite haben. Trainer und
Kunden SHALL diese Funktion nicht aufrufen können. Entwurfsrechnungen
(`status = draft`) SHALL **nicht** über diese Funktion gelöscht werden
können — dafür bleibt der bestehende, reguläre Lösch-Pfad
(`InvoicePolicy::delete()`/`InvoiceController::destroy()`) zuständig.

#### Scenario: Admin sieht die Liste der bereinigbaren Rechnungen
- **GIVEN** ein authentifizierter Admin
- **WHEN** er `GET /api/v1/admin/invoices/cleanup-candidates` aufruft
- **THEN** die Antwort ist HTTP 200 und enthält alle Rechnungen mit
  einem anderen Status als `draft`

#### Scenario: Trainer oder Kunde haben keinen Zugriff auf die Bereinigungs-Endpunkte
- **GIVEN** ein authentifizierter Trainer oder Kunde
- **WHEN** er `GET /api/v1/admin/invoices/cleanup-candidates` oder
  `DELETE /api/v1/admin/invoices/{invoice}/cleanup` aufruft
- **THEN** die Antwort ist HTTP 403

#### Scenario: Entwurfsrechnungen werden über diese Funktion abgelehnt
- **GIVEN** ein Admin und eine Rechnung im Status `draft`
- **WHEN** er `DELETE /api/v1/admin/invoices/{invoice}/cleanup` für
  diese Rechnung aufruft
- **THEN** die Antwort ist HTTP 422 und die Rechnung bleibt bestehen

### Requirement: Jeder Hard-Delete erfordert eine Begründung und wird vollständig protokolliert

Ein Hard-Delete über die Bereinigungsseite SHALL nur mit einer
textuellen Begründung von mindestens 10 Zeichen möglich sein. Vor dem
endgültigen Löschen der Rechnung SHALL ein unveränderlicher Protokolleintrag
(`InvoiceDeletionLog`) erzeugt werden, der mindestens enthält: die
ursprüngliche Rechnungs-ID und -Nummer, den Dokumenttyp, den Status, den
Betrag, Kundenname und -E-Mail, das Ausstellungsdatum, die aggregierte
Zahlungsanzahl und -summe sowie die Mahnungsanzahl, den ausführenden
Admin, den Zeitpunkt und die Begründung. Einzeldaten zu Positionen,
Zahlungen oder Mahnungen SHALL **nicht** im Protokolleintrag gespeichert
werden — nach dem Löschen sind diese Detaildaten bewusst nicht mehr
rekonstruierbar. Protokollierung und Löschung SHALL atomar erfolgen
(beides oder keines).

#### Scenario: Löschen ohne Begründung wird abgelehnt
- **GIVEN** ein Admin und eine nicht-draft-Rechnung
- **WHEN** er `DELETE /api/v1/admin/invoices/{invoice}/cleanup` ohne
  `reason`-Feld aufruft
- **THEN** die Antwort ist HTTP 422 und die Rechnung bleibt bestehen,
  es wird kein Protokolleintrag erzeugt

#### Scenario: Löschen mit zu kurzer Begründung wird abgelehnt
- **GIVEN** ein Admin und eine nicht-draft-Rechnung
- **WHEN** er `DELETE /api/v1/admin/invoices/{invoice}/cleanup` mit
  `reason: "Test"` (weniger als 10 Zeichen) aufruft
- **THEN** die Antwort ist HTTP 422 und die Rechnung bleibt bestehen

#### Scenario: Erfolgreiches Löschen erzeugt einen vollständigen Protokolleintrag
- **GIVEN** ein Admin und eine Rechnung im Status `sent` mit mindestens
  einer abgeschlossenen Zahlung
- **WHEN** er `DELETE /api/v1/admin/invoices/{invoice}/cleanup` mit
  `reason: "Testdaten aus Schulung vom 2026-12-29 bereinigt"` aufruft
- **THEN** die Antwort ist HTTP 204, die Rechnung sowie ihre Positionen
  und Zahlungen sind aus der Datenbank entfernt, und es existiert ein
  neuer `InvoiceDeletionLog`-Eintrag mit der ursprünglichen
  Rechnungsnummer, dem ausführenden Admin, der angegebenen Begründung
  und den aggregierten Zahlungs-Kennzahlen (Anzahl und Summe) der
  gelöschten Zahlungen

### Requirement: Verknüpfte Storno- und Mahngebühren-Dokumente bleiben nach dem Löschen erhalten

Eine verknüpfte Stornorechnung oder ein verknüpftes Mahngebühren-Dokument SHALL
durch das Löschen der ursprünglichen Rechnung nicht mitgelöscht werden;
lediglich die jeweilige Rückverknüpfung auf die gelöschte Rechnung wird
entfernt. Der Protokolleintrag SHALL die IDs dieser verknüpften
Dokumente festhalten.

#### Scenario: Löschen einer Rechnung mit Stornorechnung
- **GIVEN** eine Rechnung im Status `cancelled`, zu der eine
  Stornorechnung existiert
- **WHEN** ein Admin die ursprüngliche Rechnung über die Bereinigungsseite
  löscht
- **THEN** die Stornorechnung bleibt in der Datenbank bestehen, ihr
  Verweis auf die gelöschte Rechnung ist entfernt, und der
  Protokolleintrag enthält die ID der Stornorechnung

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

