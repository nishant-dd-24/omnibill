# OmniBill

<div align="center">
  <p><strong>Multi-tenant SaaS billing API with tenant isolation enforced by PostgreSQL</strong></p>

  [![PHP Version](https://img.shields.io/badge/PHP-8.4-777BB4.svg?logo=php)](https://php.net)
  [![Laravel Version](https://img.shields.io/badge/Laravel-13-FF2D20.svg?logo=laravel)](https://laravel.com)
  [![PHPStan](https://img.shields.io/badge/PHPStan-Level%20Max-brightgreen.svg)](https://phpstan.org/)
  [![Pest](https://img.shields.io/badge/Testing-Pest-FF2D20.svg)](https://pestphp.com/)
  [![License](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
</div>

---

## Project Overview

OmniBill is a multi-tenant billing API built on Laravel 13. It keeps plans, subscriptions, invoices and payments for many companies in one PostgreSQL database, takes payments through Stripe, and tells each company about billing events through signed webhooks. It puts correctness and auditability ahead of early optimization.

> **Status:** pre-release, not yet run in production. The billing, tenant isolation and webhook tests pass in CI on PostgreSQL 15. Before a first release: a payment through Stripe test mode, a check of the Docker build, a browser login for the Horizon, Telescope and Pulse dashboards, and a real address for backup failure e-mails.

## How tenants are kept apart

Two independent layers. The application adds the tenant to every query, and PostgreSQL checks it again with a login that cannot switch the check off.

```mermaid
flowchart LR
    req["API request<br/>or tenant job"] --> scope["TenantScope<br/>adds tenant_id to each query"]
    scope --> app["App login<br/>DB_USERNAME"]
    app --> rls{"Row-Level Security<br/>on tenant tables"}
    rls -->|"own rows only"| data[("Tenant tables")]
    sys["Stripe event intake,<br/>outbox dispatcher"] --> bypass["PostgresRlsManager::<br/>executeBypassed()"]
    bypass --> syslogin["System login<br/>DB_SYSTEM_USERNAME, BYPASSRLS"]
    migrate["Migrations, seeding"] --> syslogin
    syslogin --> data
```

If no tenant is set, `TenantScope` returns nothing. Neither login is a superuser in the Docker and CI setups.

## Key Features

The system is compartmentalized into strict Bounded Contexts representing discrete business capabilities:

- **Identity and roles**: token login with Laravel Sanctum, tenant roles, and a super admin role for platform tasks.
- **Multi-tenancy**: a global Eloquent scope, backed by **PostgreSQL Row-Level Security (RLS)** that still applies when application code misses the scope.
- **Catalog**: plans, features and prices, with a cached plan list.
- **Subscriptions**: hourly renewal, with status changes driven by payment results.
- **Invoices**: line items cannot be changed or deleted once an invoice leaves `draft`. Credit notes handle corrections.
- **Payments**: Stripe payment intents, a payment state machine, and a daily dunning run that asks for a failed payment again.
- **Webhooks**: Stripe events are verified and stored once. Outbound webhooks are signed and retried.
- **Operations**: scheduled database backups, health checks, and Laravel Pulse.

## Architecture

OmniBill is a **modular monolith** organized along Domain-Driven Design (DDD) lines.

- **Nine modules**: `Customer`, `IdentityAccess`, `Invoice`, `Notification`, `Payment`, `Shared`, `Subscription`, `Tenant` and `Webhook`.
- **Checked boundaries**: a module may use only another module's application services, contracts, data objects and domain events. `tests/Arch/ModuleBoundaryTest.php` enforces it.
- **Domain events**: modules react to each other through events raised after the database transaction commits.
- **Outbox table**: events a company should hear about are written to `outbox_events`, and a dispatcher sends them every minute. The row is written just after the commit, so a crash in between can lose that one webhook.

```mermaid
flowchart TB
    stripe["Stripe"] -->|"signed webhook"| intake["Webhook intake<br/>verify, store once"]
    intake -->|"queued job"| pay["Payment"]
    pay -->|"events"| inv["Invoice"]
    inv -->|"events"| sub["Subscription"]
    inv -->|"asks for payment"| pay
    sub -->|"events"| inv
    inv -->|"events"| mail["E-mail and PDF jobs"]
    inv -->|"events"| outbox[("outbox_events")]
    sub -->|"events"| outbox
    outbox -->|"every minute"| deliver["Delivery job<br/>signed, 3 tries"]
    deliver --> company["Company's webhook URL"]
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

The whole stack runs with **Docker Compose**.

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

CI runs formatting, static analysis and the full test suite on every push to any branch.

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

OmniBill utilizes **Scramble** to automatically generate OpenAPI documentation directly from source code and docblocks.

- **Local UI:** Start the application and navigate to `http://localhost:8000/docs/api`.
- **Access:** the docs are always open when `APP_ENV=local`. In any other environment they are closed unless `API_DOCS_PUBLIC=true`.
- **Exported Schema:** CI exports `openapi.json` on every push to `main` and keeps it as a build artifact.

## Operations & Observability

What is in place for running it:
- **Laravel Pulse** (`/pulse`), **Horizon** (`/horizon`) and **Telescope** (`/telescope`): queue, slow query and business metric (MRR) dashboards. Locally (`APP_ENV=local`) anyone can open them. Elsewhere only super admins may, and the dashboards use the browser (session) login, which OmniBill does not have yet: the API uses tokens. So on a server they stay closed for now; `php artisan horizon:status` and `php artisan health:list` work there.
- **Spatie Health Checks**: checks PostgreSQL, Redis, the queues and the Stripe API. `GET /api/v1/health` is public and returns only `{"status": "ok" | "failing", "checked_at": ...}` (30 calls a minute per address); `php artisan health:list` shows each check's result.
- **Context Tracing**: Fully threaded `correlation_id` and `tenant_id` propagation across standard logs, queues, and HTTP boundaries.
- **Disaster Recovery**: `spatie/laravel-backup` backs up the database daily at 02:00 and deletes old backups at 01:00. Backups go to the disks in `BACKUP_DISKS` (default `local`); set `BACKUP_DISKS=s3` to keep them on S3.

## Security

Security is foundational, not bolted on.
> [!IMPORTANT]
> **Tenant Isolation:** A Global Eloquent Scope (`TenantScope`) implicitly appends `WHERE tenant_id = ?` to all relevant queries. This is reinforced at the database layer by **PostgreSQL Row-Level Security (RLS)**. RLS still applies when an application-level check is missed. Under no circumstances should `withoutGlobalScope(TenantScope::class)` be executed outside of explicit Admin reporting CLI commands.
>
> **Two database logins:** the app connects as `DB_USERNAME`, which can only read and write rows and is always subject to RLS. Work that must see every tenant (migrations, seeding, background jobs that start without a tenant) runs through `PostgresRlsManager::executeBypassed()` on the `pgsql_system` connection, which logs in as `DB_SYSTEM_USERNAME`, a role with `BYPASSRLS`. Nothing the app's login can run in SQL turns RLS off. Run migrations with `php artisan migrate --database=pgsql_system`. The local Docker setup creates both logins (`docker/postgres/initdb`), and neither is a superuser. That script runs only on an empty database volume.

- **Idempotency**: subscription changes, invoice finalization and credit notes accept an `Idempotency-Key` header. A repeat within 24 hours gets the first response back.
- **IDOR Protection**: Resources are strictly bounded by Tenant IDs preventing cross-tenant URL manipulation.

## Deep-Dive Documentation

For engineers contributing to the core, please consult the authoritative architecture documentation located in the `/docs` directory:

- [Architecture Blueprint](docs/blueprint/OmniBill_Architecture_Blueprint.md) - The master architectural law.
- [Software Architecture Document (SAD)](docs/sad/OmniBill_SAD.md) - System context and design decisions.
- [High Level Design (HLD)](docs/hld/OmniBill_HLD.md) - Module boundaries and interactions.
- [Low Level Design (LLD)](docs/lld/OmniBill_LLD.md) - Specific technical implementation rules.
- [Software Requirements Specification (SRS)](docs/srs/OmniBill_SRS.md) - Product requirements and SLA targets.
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
