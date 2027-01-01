# Dog School Management Software

Webanwendung für Hundeschulen: Kunden- & Hundeverwaltung, Kurs- und
Terminplanung, Anamnese, Trainingsdokumentation und Rechnungsstellung.
Laravel-Backend + Vue-Frontend, für den Betrieb auf Shared Hosting ausgelegt.

## 🚀 Tech-Stack

### Backend
- **Laravel 11** (PHP 8.4 lokal, **PHP 8.2 als Mindest-Ziel** für Shared Hosting — siehe [CLAUDE.md](CLAUDE.md#3-umgebungs-matrix--kritisch))
- **PostgreSQL 16** lokal (Docker) / **MySQL 8** auf Demo & Produktion
- **Laravel Sanctum** — API-Authentifizierung (SPA)
- **barryvdh/laravel-dompdf** — PDF-Erzeugung (Rechnungen, Anamnese)
- **paypal/paypal-server-sdk** — PayPal-Zahlungsabwicklung
- **Pest** (über PHPUnit) — Testing

### Frontend
- **Vue 3** mit TypeScript (`<script setup lang="ts">`, Composition API)
- **Vite** — Build-Tool (`vue-tsc -b && vite build`)
- **Pinia** — State Management
- **Vue Router**
- **TailwindCSS** — Styling
- **Vitest** — Unit-/Komponententests, **Playwright** — E2E-Tests
- **Tiptap** — Rich-Text-Editor (z. B. Ankündigungen)

### DevOps & Infrastructure
- **Docker & Docker Compose** — lokale Entwicklungsumgebung (PHP-FPM, Nginx, PostgreSQL, Redis, Node, Queue-Worker, Scheduler, Mailpit)
- **GitHub Actions** — CI mit Test-Matrix gegen MySQL **und** PostgreSQL
- **Shared Hosting Deployment** — Build-Artefakte (`build-deployment.sh`) + Web-Installer (`install.php`) / Updater (`update.php`), siehe [DEPLOYMENT.md](DEPLOYMENT.md)

## ✨ Funktionsumfang

- **Kunden- & Hundeverwaltung** — CRUD für Kunden und Hunde, Besitzerhistorie, Registrierungs-/Löschanfragen mit Freigabe-Workflow, Bild- und Datei-Upload (`DogAttachment`)
- **Kurse & Termine** — Kurse, Kurs-Durchläufe (`CourseRun`), Einzeltermine (`TrainingSession`), Buchungen mit Bestätigung/Stornierung
- **Mehrfachkarten** — Credit-Packages und kundenbezogene Guthaben (`CustomerCredit`) mit Verbrauchslogik
- **Anamnese** — Dynamische Anamnese-Vorlagen mit Fragen/Antworten, Vorlagen-Sharing zwischen Trainern, JSON-Import, PDF-Export
- **Trainingsdokumentation** — Trainingsnotizen (`TrainingLog`) und Anhänge (`TrainingAttachment`) pro Hund
- **Impfmanagement** — Impfaufzeichnungen mit Fälligkeits-/Überfälligkeits-Übersicht
- **Rechnungswesen** — Rechnungs-Lifecycle (Entwurf → finalisiert → storniert), Positionen über Preisliste (`PricingItem`) oder frei, PDF mit Bankdaten, Mailversand, Mahnwesen (`InvoiceDunning`), Zahlungserfassung (inkl. PayPal), Admin-Bereinigung mit Audit-Log (`InvoiceDeletionLog`)
- **Trainer- & Rollenverwaltung** — Admin/Trainer/Kunde-Rollen, trainerbezogene Berechtigungen
- **Ankündigungen** — Banner/Mitteilungen für Kunden, öffentlich oder intern
- **Aktivitätsprotokoll** — zentrales Audit-Log für schreibende Aktionen, Admin-Ansicht mit Filtern
- **Kontaktformular & öffentliche Seiten** — Impressum/Datenschutz/AGB, öffentliche Kurs- und Preislisten-Ansicht ohne Login

## 📁 Projektstruktur

```
dog-school-app/
├── backend/                 # Laravel-Backend
│   ├── app/
│   │   ├── Http/Controllers/Api/   # REST-API-Controller
│   │   ├── Models/                 # Eloquent-Models
│   │   └── Policies/                # Autorisierung
│   ├── database/migrations/        # ~54 Migrationen
│   ├── routes/api.php              # API-Routen (v1)
│   └── tests/{Feature,Unit}/       # Pest-Tests
├── frontend/                # Vue 3 + TypeScript Frontend (eigenständiges Projekt)
│   └── src/
│       ├── views/           # Seiten, u. a. customers/, dogs/, bookings/,
│       │                      courses/, invoices/, anamnesis/, training/,
│       │                      trainers/, admin/, auth/
│       ├── components/, composables/, stores/, router/, api/
├── docker/                  # Docker-Konfiguration (php, nginx, postgres)
├── openspec/                # Spec-getriebener Änderungs-Workflow (siehe unten)
├── docker-compose.yml
├── Makefile
└── CLAUDE.md                # Projektregeln für KI-Agenten (Umgebungs-Matrix, Konventionen)
```

## ⚠️ Umgebungs-Matrix

Der Code muss in drei Umgebungen laufen: lokale Docker-Entwicklung, Demo- und
Produktiv-Hosting auf Shared Hosting. Kleinster gemeinsamer Nenner:
**PHP 8.2, MySQL, kein Shell-Exec, kein Node zur Laufzeit, kein dauerhafter
Queue-Worker.** Details und alle Kompatibilitätsregeln (verbotene
PHP-8.3/8.4-Features, SQL-Portabilität, Laravel-Features mit
Shared-Hosting-Risiko) stehen verbindlich in [CLAUDE.md](CLAUDE.md).

## 🏃 Schnellstart (lokale Entwicklung)

### Voraussetzungen
- Docker Desktop
- Git
- Make (optional, aber empfohlen)

### Installation

```bash
git clone <repository-url>
cd dog-school-app
cp .env.example .env

make install
# entspricht: build, up, composer-install, key-generate, migrate-seed
```

### Zugriff

| Dienst         | URL                     |
|----------------|-------------------------|
| Backend API    | http://localhost:8081   |
| Frontend (Vite dev) | http://localhost:5173 |
| Mailpit UI     | http://localhost:8025   |
| PostgreSQL     | localhost:5432           |
| Redis          | localhost:6379           |

### Wichtige Befehle

```bash
make up / make down       # Container starten/stoppen
make shell                # Shell im PHP-Container
make migrate              # Migrationen ausführen
make test                 # Pest-Tests im Container
make logs                 # Logs aller Container
```

Frontend separat (im `frontend/`-Verzeichnis oder via `node`-Container):

```bash
cd frontend
npm ci
npm run dev       # Vite Dev-Server
npm run test      # Vitest
npm run e2e       # Playwright E2E
npm run build     # Produktions-Build inkl. vue-tsc-Typecheck
```

Siehe [README-Docker.md](README-Docker.md) für die ausführliche
Docker-Dokumentation.

## ✅ Tests & QA

```bash
# Backend (innerhalb Docker)
docker compose exec php composer qa     # lint + stan + compat-check + pest
docker compose exec php composer test   # nur Pest

# Frontend
npm run lint
npm run test
npm run build
```

Die CI (`.github/workflows/ci.yml`) führt die Backend-Tests in einer Matrix
gegen **MySQL und PostgreSQL** aus, damit DB-Portabilität laufend geprüft
wird. Test-Konventionen sind verbindlich in [TESTING.md](TESTING.md)
dokumentiert.

## 🚢 Deployment

Produktion und Demo laufen auf Shared Hosting ohne Shell-Zugriff. Der
Rollout-Weg:

1. `build-deployment.sh` (bzw. `build-deployment-docker.sh`) baut ein
   deploy-fertiges Artefakt (Composer-Vendor-Autoload, Frontend-Build,
   ohne Dev-Abhängigkeiten).
2. Erstinstallation über den Web-Installer `install.php`, spätere Updates
   über `update.php`.

Details, Voraussetzungen und Troubleshooting stehen in
[DEPLOYMENT.md](DEPLOYMENT.md), [PRODUCTION-SETUP.md](PRODUCTION-SETUP.md)
und [DEPLOY-WORKFLOW.md](DEPLOY-WORKFLOW.md).

## 🔒 Sicherheit

CSRF-/XSS-Schutz über Laravel/Blade, SQL-Injection-Prävention über
Eloquent, rollenbasierte Zugriffskontrolle (Admin/Trainer/Kunde) via
Policies, Audit-Log aller schreibenden Aktionen. Siehe
[SECURITY-CHECKLIST.md](SECURITY-CHECKLIST.md) und
[SECURITY-HARDENING.md](SECURITY-HARDENING.md).

## 🛠️ Entwicklungs-Workflow

Änderungen laufen über einen spec-getriebenen Workflow
(`openspec/changes/<change-id>/`: proposal → design → tasks → Umsetzung →
Review → Archivierung). Details dazu sowie alle projektspezifischen
Konventionen (Branch-Namen, Commit-Stil, Agenten-Zuständigkeiten) stehen in
[CLAUDE.md](CLAUDE.md).

## 📚 Weitere Dokumentation

| Datei | Inhalt |
|---|---|
| [CLAUDE.md](CLAUDE.md) | Stack, Umgebungs-Matrix, Kompatibilitätsregeln, Konventionen |
| [README-Docker.md](README-Docker.md) | Docker-Setup im Detail |
| [TESTING.md](TESTING.md) | Verbindliche Test-Konventionen |
| [DEPLOYMENT.md](DEPLOYMENT.md) | Shared-Hosting-Deployment (Installer/Updater) |
| [PRODUCTION-SETUP.md](PRODUCTION-SETUP.md) | Produktions-Konfiguration |
| [DEPLOY-WORKFLOW.md](DEPLOY-WORKFLOW.md) | Ablauf eines Releases |
| [EMAIL-CONFIGURATION.md](EMAIL-CONFIGURATION.md) / [EMAIL-SYSTEM-USAGE.md](EMAIL-SYSTEM-USAGE.md) | Mail-Setup & -Versand |
| [PAYPAL-INTEGRATION.md](PAYPAL-INTEGRATION.md) | PayPal-Zahlungsintegration |
| [FILE-UPLOAD-SYSTEM.md](FILE-UPLOAD-SYSTEM.md) | Datei-/Bild-Upload (Hunde, Trainingsanhänge) |
| [SECURITY-CHECKLIST.md](SECURITY-CHECKLIST.md) / [SECURITY-HARDENING.md](SECURITY-HARDENING.md) | Sicherheitsmaßnahmen |
| [MANUAL-TESTING.md](MANUAL-TESTING.md) | Manuelle Testfälle |

## 📝 Lizenz

[GNU General Public License v3.0](LICENSE)
