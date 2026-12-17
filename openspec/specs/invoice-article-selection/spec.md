# invoice-article-selection

## Purpose

Definiert die komfortable Artikel-Auswahl bei der Rechnungserstellung:
Admins und Trainer können pro Rechnungsposition einen vordefinierten
Artikel (`PricingItem`, z. B. "Gruppenstunde", "Einzelstunde") aus einer
auth-geschützten Leseroute auswählen, der Bezeichnung und Einzelpreis der
Position einmalig vorbefüllt. Es gibt keine dauerhafte Verknüpfung
zwischen Rechnungsposition und Artikel; der Preis bleibt frei
überschreibbar, und weiterhin vollständig freie Positionen ohne
Artikel-Bezug bleiben möglich.

## Requirements

### Requirement: Admin und Trainer können Pricing-Items über eine auth-geschützte Route lesen

Admins und Trainer SHALL eine vollständige, flache Liste aller
`PricingItem`-Einträge über eine authentifizierte, nur-lesende Route
abrufen können, unabhängig von der bestehenden öffentlichen Preisliste
und unabhängig von der admin-only Verwaltungsroute. Andere Rollen
(Customer, nicht authentifiziert) SHALL keinen Zugriff auf diese Route
erhalten.

#### Scenario: Admin ruft die Artikel-Liste ab
- **GIVEN** ein authentifizierter Admin
- **WHEN** er `GET /api/v1/pricing-items/options` aufruft
- **THEN** die Antwort ist HTTP 200 und enthält alle `PricingItem`-
  Einträge, sortiert nach `category` und `id`

#### Scenario: Trainer ruft die Artikel-Liste ab
- **GIVEN** ein authentifizierter Trainer
- **WHEN** er `GET /api/v1/pricing-items/options` aufruft
- **THEN** die Antwort ist HTTP 200 und enthält dieselbe Liste wie für
  einen Admin

#### Scenario: Customer wird abgelehnt
- **GIVEN** ein authentifizierter Customer
- **WHEN** er `GET /api/v1/pricing-items/options` aufruft
- **THEN** die Antwort ist HTTP 403

#### Scenario: Nicht authentifizierter Zugriff wird abgelehnt
- **GIVEN** kein authentifizierter Nutzer (kein gültiges Token)
- **WHEN** `GET /api/v1/pricing-items/options` aufgerufen wird
- **THEN** die Antwort ist HTTP 401

### Requirement: Artikel-Auswahl befüllt eine Rechnungsposition einmalig

Bei der Erstellung oder Bearbeitung einer Rechnung SHALL ein Admin oder
Trainer pro Rechnungsposition optional einen Artikel aus der
Pricing-Item-Liste auswählen können. Die Auswahl SHALL die Felder
Bezeichnung und Einzelpreis der betroffenen Position einmalig mit den
Werten des gewählten Artikels vorbefüllen (Titel → Bezeichnung, Preis →
Einzelpreis). Es SHALL keine dauerhafte Verknüpfung zwischen der
Rechnungsposition und dem Artikel gespeichert werden.

#### Scenario: Auswahl eines Artikels befüllt Bezeichnung und Preis
- **GIVEN** ein Admin oder Trainer erstellt eine Rechnung und eine
  Rechnungsposition ist noch leer
- **WHEN** er in dieser Position einen Artikel aus der Liste auswählt
- **THEN** die Bezeichnung dieser Position wird mit dem Titel des
  Artikels befüllt und der Einzelpreis mit dem Preis des Artikels

#### Scenario: Auswahl betrifft nur die ausgewählte Position
- **GIVEN** eine Rechnung mit mehreren Positionen
- **WHEN** in einer bestimmten Position ein Artikel ausgewählt wird
- **THEN** nur diese Position wird befüllt, alle anderen Positionen
  bleiben unverändert

#### Scenario: Gespeicherte Rechnungsposition enthält keinen Artikel-Bezug
- **GIVEN** ein Admin oder Trainer hat eine Position über eine
  Artikel-Auswahl befüllt
- **WHEN** die Rechnung gespeichert wird
- **THEN** der an die API gesendete Payload der Position enthält
  ausschließlich Bezeichnung, Menge und Einzelpreis, keinen
  Artikel-Bezug

### Requirement: Vorbefüllter Preis bleibt überschreibbar

Der durch eine Artikel-Auswahl vorbefüllte Einzelpreis SHALL nach der
Auswahl weiterhin frei durch den Admin oder Trainer änderbar sein.

#### Scenario: Preis wird nach Artikel-Auswahl manuell angepasst
- **GIVEN** eine Rechnungsposition wurde durch Artikel-Auswahl mit einem
  Einzelpreis vorbefüllt
- **WHEN** der Admin oder Trainer den Einzelpreis dieser Position
  manuell ändert (z. B. für einen Rabatt)
- **THEN** der geänderte Wert bleibt erhalten und wird beim Speichern
  der Rechnung verwendet

### Requirement: Freie Positionen ohne Artikel-Bezug bleiben möglich

Eine Rechnungsposition SHALL weiterhin vollständig ohne Artikel-Auswahl
erfasst werden können (freie Bezeichnung und freier Preis), zum Beispiel
für Sonderleistungen, die nicht in der Preisliste enthalten sind.

#### Scenario: Position wird ohne Artikel-Auswahl frei erfasst
- **GIVEN** ein Admin oder Trainer erstellt eine Rechnungsposition
- **WHEN** er keinen Artikel auswählt und stattdessen Bezeichnung und
  Preis frei eingibt
- **THEN** die Position wird unverändert wie bisher übernommen und
  gespeichert
