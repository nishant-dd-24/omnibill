# OmniBill

<div align="center">
  <p><strong>Enterprise-Grade Multi-Tenant SaaS Billing Platform</strong></p>

  [![PHP Version](https://img.shields.io/badge/PHP-8.4-777BB4.svg?logo=php)](https://php.net)
  [![Laravel Version](https://img.shields.io/badge/Laravel-13-FF2D20.svg?logo=laravel)](https://laravel.com)
  [![PHPStan](https://img.shields.io/badge/PHPStan-Level%20Max-brightgreen.svg)](https://phpstan.org/)
  [![Pest](https://img.shields.io/badge/Testing-Pest-FF2D20.svg)](https://pestphp.com/)
  [![License](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
</div>

---

## Project Overview

OmniBill is a high-performance, strictly isolated, multi-tenant billing engine built on the Laravel 13 framework. 

Designed for SaaS organizations processing complex recurring revenue models, OmniBill acts as an isolated financial ledger and subscription orchestrator. It acts as an abstraction layer over Stripe, prioritizing **correctness, maintainability, and auditability** over premature optimization. The system is designed to handle thousands of tenants securely, enforcing strict data isolation while orchestrating complex asynchronous payment workflows.

> **Status**: 🟡 **In development, not yet production ready.** The billing flow (subscriptions, renewals, invoices, Stripe payments, webhooks) works and is tested, but it has not run in production. Before a first release: a payment through Stripe test mode, a check of the Docker build, and the open items in [`docs/audit/FIXES.md`](docs/audit/FIXES.md).

## Key Features

The system is compartmentalized into strict Bounded Contexts representing discrete business capabilities:

- **Identity & RBAC**: API token-based authentication using Laravel Sanctum with strict Role-Based Access Control and Global Super Admin capabilities.
- **Defense-in-Depth Multi-Tenancy**: Complete horizontal logical isolation. Every financial query is implicitly scoped to the active tenant via global Eloquent scopes. This is backed by an independent database-level layer of **PostgreSQL Row-Level Security (RLS)** which guarantees tenant isolation even in the event of an application logic bug.
- **Customer & Catalog Management**: Highly customizable Subscription Plans, Features, and Pricing schemas synced synchronously.
- **Subscription Engine**: Orchestration of recurring subscription states (Active, Canceled, Past Due) driven by secure webhooks.
- **Invoice Engine**: Immutable financial ledgers. Invoices enforce strict immutability once transitioned out of `Draft` state.
- **Payment State Machines**: Complex Dunning flows, webhook-driven payment retries, and asynchronous tracking of Payment Intents.
- **Robust Operations**: Surgical Cache-Aside architecture, automated Spatie DB Backups, Laravel Pulse observability, and deterministic IDOR protection.

## Architecture

OmniBill employs a **Modular Monolith** architecture governed by Domain-Driven Design (DDD).

- **Strict Boundaries**: Modules (`Tenant`, `IdentityAccess`, `Subscription`, `Invoice`, `Payment`) are explicitly isolated.
- **CQRS**: Commands (Mutations) and Queries (Reads) are separated via discrete Application Services.
- **Event-Driven Workflows**: Modules communicate asynchronously using the **Transactional Outbox Pattern** instead of distributed database transactions, guaranteeing cross-module event delivery even during external network failures.

```mermaid
flowchart TD
    API[API Gateway / REST] --> Auth[Identity & Middleware]
    Auth --> M_TEN[Tenant Module]
    Auth --> M_SUB[Subscription Module]
    Auth --> M_INV[Invoice Module]
    Auth --> M_PAY[Payment Module]
    
    M_SUB -.-> Outbox[(Outbox Events)]
    M_INV -.-> Outbox
    M_PAY -.-> Outbox
    
    Outbox --> Queue[Redis Background Queue]
    Queue --> Webhooks[Stripe / Outbound Webhooks]
    Queue --> Notification[Email / PDF]
```

## Tech Stack

| Domain | Technology |
|---|---|
| **Backend Framework** | Laravel 13 (PHP 8.4) |
| **Database** | PostgreSQL 15 |
| **Queue & Cache** | Redis 7, Laravel Horizon |
| **Payment Gateway** | Stripe SDK |
| **Observability** | Laravel Pulse, Spatie Health |
| **Documentation** | Scramble (OpenAPI) |
| **Testing & CI/CD** | Pest PHP, GitHub Actions |
| **Static Analysis** | PHPStan (Level Max), Laravel Pint |

## Repository Structure

<details>
<summary>Click to view directory tree</summary>

```text
omnibill/
├── Modules/                  # Core Business Domains (Modular Monolith)
│   ├── Customer/             # Customer CRM records
│   ├── IdentityAccess/       # Auth, Tokens, RBAC
│   ├── Invoice/              # Invoices, Line Items, Credit Notes
│   ├── Notification/         # Dispatched email and system notifications
│   ├── Payment/              # Transactions, Stripe Intents
│   ├── Queue/                # Background job structures
│   ├── Shared/               # Cross-cutting concerns (Context, Exceptions)
│   ├── Subscription/         # Plans, Catalogs, Active Subscriptions
│   ├── Tenant/               # Multi-tenancy, RLS Scopes, Settings
│   └── Webhook/              # Inbound/Outbound event routing
├── app/                      # Standard Laravel framework files
├── database/                 # Migrations & Factories
├── docs/                     # Deep-dive architectural documentation
├── public/                   # Public assets and openapi.json
└── tests/                    # Comprehensive Pest Test Suite
```
</details>

## Getting Started

Frictionless developer onboarding is a priority. OmniBill is containerized out of the box using **Docker Compose**.

### Prerequisites
- Docker & Docker Compose
- Composer (Optional, can run inside the container)

### Installation

1. **Clone the repository:**
   ```bash
   git clone https://github.com/nishant-dd-24/omnibill.git
   cd omnibill
   ```

2. **Prepare Environment Variables:**
   ```bash
   cp .env.example .env
   # Update STRIPE_SECRET and STRIPE_WEBHOOK_SECRET in .env if needed
   ```

3. **Build and start the stack:**
   ```bash
   docker compose up -d --build
   ```
   The first run builds the app image and installs the PHP packages into your checkout (the one-off `deps` service), so it takes a few minutes. It also creates the `local-bucket` storage bucket. The app and the queue worker start once both are done.

4. **Generate Keys & Migrate the Database:**
   ```bash
   docker compose exec app php artisan key:generate
   docker compose exec app php artisan migrate --database=pgsql_system --seed
   ```

The API is now running locally at `http://localhost:8000`. E-mails the app sends are caught by Mailpit at `http://localhost:8025`, and invoice PDFs are saved to the S3-compatible store on port `8333`.

Stop everything with `docker compose down`. Nothing in the stack starts by itself when your computer boots. If a PostgreSQL on your computer already uses port 5432, set `FORWARD_DB_PORT` (for example `FORWARD_DB_PORT=5433 docker compose up -d`).

## Development Workflow

We enforce strict quality gates before any code is merged to `main`. 

### Testing
OmniBill uses [Pest](https://pestphp.com/) for its elegant, expectation-based testing API.
```bash
docker compose exec app vendor/bin/pest
```
The suite runs on SQLite by default, which has no row level security, so the tenant isolation tests are skipped there. Run them on PostgreSQL with:
```bash
docker compose exec app composer test:pgsql
```
That runs the whole suite on the `omnibill_testing` database (your development data is untouched), logged in as the system role (BYPASSRLS) with `DB_TEST_APP_ROLE` set to the app's role; requests and jobs in the tests then run as that role, so row level security applies to them. The system role must be a member of the app's role (`GRANT omnibill_app TO omnibill_system`), as in the Docker setup and CI.

*To verify architectural boundaries specifically, run:* `docker compose exec app vendor/bin/pest --group arch`

### Static Analysis & Formatting
Zero PHPStan errors are required.
```bash
# Code Formatting
docker compose exec app vendor/bin/pint

# Static Analysis
docker compose exec app vendor/bin/phpstan analyse
```

## API Documentation

OmniBill utilizes **Scramble** to automatically generate OpenAPI documentation directly from source code and docblocks, completely eliminating documentation drift.

- **Local UI:** Start the application and navigate to `http://localhost:8000/docs/api`.
- **Access:** the docs are always open when `APP_ENV=local`. In any other environment they are closed unless `API_DOCS_PUBLIC=true`.
- **Exported Schema:** A static `openapi.json` is generated on every successful CI/CD deployment.

## Operations & Observability

OmniBill is built for production operations (Phase 6 implementation):
- **Laravel Pulse** (`/pulse`), **Horizon** (`/horizon`) and **Telescope** (`/telescope`): queue, slow query and business metric (MRR) dashboards. Locally (`APP_ENV=local`) anyone can open them. Elsewhere only super admins may, and the dashboards use the browser (session) login, which OmniBill does not have yet: the API uses tokens. So on a server they stay closed for now; `php artisan horizon:status` and `php artisan health:list` work there.
- **Spatie Health Checks**: checks PostgreSQL, Redis, the queues and the Stripe API. `GET /api/v1/health` is public and returns only `{"status": "ok" | "failing", "checked_at": ...}` (30 calls a minute per address); `php artisan health:list` shows each check's result.
- **Context Tracing**: Fully threaded `correlation_id` and `tenant_id` propagation across standard logs, queues, and HTTP boundaries.
- **Disaster Recovery**: `spatie/laravel-backup` backs up the database daily at 02:00 and deletes old backups at 01:00. Backups go to the disks in `BACKUP_DISKS` (default `local`); set `BACKUP_DISKS=s3` to keep them on S3.

## Security

Security is foundational, not bolted on.
> [!IMPORTANT]
> **Tenant Isolation:** A Global Eloquent Scope (`TenantScope`) implicitly appends `WHERE tenant_id = ?` to all relevant queries. This is reinforced at the database layer by **PostgreSQL Row-Level Security (RLS)**. RLS completely prevents access to cross-tenant data even if application-level checks are inadvertently bypassed. Under no circumstances should `withoutGlobalScope(TenantScope::class)` be executed outside of explicit Admin reporting CLI commands.
>
> **Two database logins:** the app connects as `DB_USERNAME`, which can only read and write rows and is always subject to RLS. Work that must see every tenant (migrations, seeding, background jobs that start without a tenant) runs through `PostgresRlsManager::executeBypassed()` on the `pgsql_system` connection, which logs in as `DB_SYSTEM_USERNAME`, a role with `BYPASSRLS`. Nothing the app's login can run in SQL turns RLS off. Run migrations with `php artisan migrate --database=pgsql_system`. The local Docker setup creates both logins (`docker/postgres/initdb`), and neither is a superuser. That script runs only on an empty database volume.

- **Idempotency**: `IdempotencyMiddleware` guards all POST/PUT/PATCH/DELETE endpoints to prevent double-billing and replay attacks.
- **IDOR Protection**: Resources are strictly bounded by Tenant IDs preventing cross-tenant URL manipulation.

## Deep-Dive Documentation

For engineers contributing to the core, please consult the authoritative architecture documentation located in the `/docs` directory:

- [Architecture Blueprint](docs/blueprint/OmniBill_Architecture_Blueprint.md) - The master architectural law.
- [Software Architecture Document (SAD)](docs/sad/OmniBill_SAD.md) - System context and design decisions.
- [High Level Design (HLD)](docs/hld/OmniBill_HLD.md) - Module boundaries and interactions.
- [Low Level Design (LLD)](docs/lld/OmniBill_LLD.md) - Specific technical implementation rules.
- [Software Requirements Specification (SRS)](docs/srs/OmniBill_SRS.md) - Product requirements and SLA targets.
- [AI Engineering Guide](GEMINI.md) - Context parameters for AI assistants.
- [Development Roadmap](ROADMAP.md) - Completed and future milestones.

## Contributing

Contributions, issues, and feature requests are welcome.

Please:

- Follow the established architecture and coding standards.
- Use Conventional Commits.
- Keep commits small and atomic.
- Ensure all quality gates (Pest, PHPStan, Pint) pass before opening a pull request.

For architectural guidance, refer to the documentation in the `/docs` directory.

## License

OmniBill is open-sourced software licensed under the [MIT license](LICENSE).
