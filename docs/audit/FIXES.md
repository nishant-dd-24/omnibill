# Fixes on `claude/omnibill-audit-fixes`

Each fix is its own commit with a test that failed before and passes after, unless noted. Checked on SQLite and on PostgreSQL 15 as a non-superuser role, plus live requests against `php artisan serve`.

| Finding | Status | Commit subject |
|---------|--------|----------------|
| F-A3.1 login / token table | Fixed | fix(auth): point Token model at personal_access_tokens |
| F-A3.2 / F-A9.6 401 not 500 | Fixed | fix(api): return 401 for unauthenticated requests |
| F-A3.3 POST /users | Fixed | fix(users): resolve CreateUser per request |
| F-A3.6 POST /subscriptions | Fixed | fix(subscriptions): read the tenant per request in store |
| F-A2.1 Stripe webhook secret key | Fixed | fix(webhooks): name the Stripe webhook secret key webhook_secret |
| F-A4.2 health migration down() | Fixed | fix(db): add down() to the health tables migration |
| F-A5.1 tests never run | Fixed, 1 test left failing on purpose | test: run tests/Modules and tests/Arch in the main suite |
| F-A5.3 test hits Stripe | Fixed | test: block real HTTP calls in tests |
| F-A5.5 test noise | Fixed (dump, use warning) | test: remove a no-op 'use RuntimeException' |
| F-A8.2 SET built from header | Fixed | fix(tenancy): validate tenant ids and bind them in set_config |
| F-A9.1 no rate limiting | Fixed | fix(security): apply API rate limiting and a login limiter |
| F-A9.2 anyone creates plans | Fixed | fix(security): only super admins can create catalog plans |
| F-A9.4 tenant admin makes super admin | Fixed | fix(security): stop tenant admins from creating super admins |
| F-A1.1 / F-A1.2 / F-A7.1 deps | Fixed (0 advisories) | chore(deps): composer update within existing constraints |
| Boundary break in webhook controller | Fixed | fix(webhooks): move event recording out of the controller |
| F-A4.1 RLS switch any SQL can turn on | Fixed (his choice: separate database login) | fix(tenant): run cross-tenant work on a separate database login |
| F-A8.1 tests run with RLS off | Fixed for requests and jobs; test setup still runs as the system login | same commit, plus chore: set up the app and system database logins in CI and Docker |
| F-A8.3 Stripe payment webhooks lost | Fixed | fix(webhooks): find the payment for a Stripe webhook under the tenant rules |
| F-A9.3 role checks (his choice: members manage billing) | Fixed: only tenant admins set the webhook URL and read the audit log; members keep invoices, credit notes and subscriptions | fix(security): only tenant admins change the webhook URL or read the audit log |
| F-A9.3 super admins inside a tenant (his choice: platform tasks only) | Kept as is and locked in by a test | test: lock in that super admins stay out of company data |
| BindTenantContextTest broken by the UUID check | Fixed | test: give BindTenantContextTest a UUID tenant id |
| F-A10.1 part 1, payment results (his choice: connect all of billing, in order) | Fixed | feat(billing): settle invoices and send receipts from Stripe payment results |
| Nested jobs wiped the tenant rules (found while wiring billing) | Fixed | fix(tenancy): keep the tenant's rules after a job runs inside its work |
| F-A10.1 part 2, renewal cycle | Fixed | feat(billing): bill each subscription period and retry failed payments |
| Tenant settings returned as the stored row (found while wiring webhooks) | Fixed | fix(tenant): return a tenant's settings, not the row that stores them |
| Horizon and `composer dev` only worked the default queue | Fixed | fix(queue): have Horizon and the dev queue listener work every queue |
| F-A10.1 part 3, outbound webhooks | Fixed | feat(webhooks): deliver signed billing webhooks to companies through the outbox |
| F-A9.5 webhook URL could point at internal addresses (SSRF) | Fixed | same commit |
| F-A3.4 / F-A8.4 subdomains and unchecked tenant ids (his choice: short names) | Fixed | feat(tenancy): find companies by short name and turn away closed ones |
| F-A2.2 invoice PDFs never saved (his choice: add S3 support) | Fixed; checked live against an S3 test server | fix(invoice): save invoice PDFs to S3 and fail the job when a save fails |
| F-A7.2 Stripe library two majors behind (his choice: upgrade to 23) | Upgraded; real Stripe test-mode check still his to run | chore(deps): upgrade the Stripe library to 23 |
| F-A10.4 modules reaching into each other's models (his choice: keep the strict rule) | Fixed; the Subscription arch test passes unedited | test(arch): check that modules only use each other's services and events, then three refactor commits |
| F-A2.3, F-A2.4, F-A10.5 Docker setup, and F-A2.7 unpinned images (his choice: fix the Docker setup) | Fixed; database, storage and config checked here; the image build is still his to run | fix(docker): install packages, pin images, and replace MinIO and MailHog |
| F-A2.5 Redis client default (his choice: switch to predis) | Fixed | chore(env): use the predis Redis client in .env.example |
| F-A4.3 / F-A8.5 child tables outside the tenant rules (his choice: fix the medium findings) | Fixed | fix(rls): give line items and subscription items a company, and hide Stripe events from the app login |
| F-A5.4 tenant rules never checked in a local run | Fixed | test: add composer test:pgsql so a local run can check the tenant rules |
| F-A0.1 CI only on main | Fixed; CI passes on this branch | ci: run the checks on every branch, not only main; ci: run the tests with the cache and queue that phpunit.xml sets |
| New: the plan list failed after its first read with a Redis, file or database cache | Fixed; found by the first CI run on this branch | fix(catalog): cache the plan list as plain values so Redis can return it |
| F-A10.3 README says Production Ready | Fixed | docs: describe the project as in development, not production ready |
| F-A9.7 API tokens never expire (his choice: 7 days) | Fixed | fix(auth): make API tokens expire 7 days after login |
| F-A5.2 no test of the real login or webhook settings | Already fixed by the F-A3.1 and F-A2.1 commits: `tests/Feature/AuthTest.php` logs in through `POST /api/v1/login` and uses the token, and `StripeWebhookControllerTest` checks that the shipped config reads `STRIPE_WEBHOOK_SECRET` | none |
| F-A1.3 no npm lock file (his ask: fix the small findings too) | Fixed; CI now runs `npm ci` and `npm run build` | build: commit package-lock.json and build the frontend in CI |
| F-A1.4 build downloads fonts | Fixed; `npm run build` works with no internet | build: stop npm run build downloading fonts |
| F-A2.6 / F-A9.10 committed `.env.testing` and key | Fixed; tests take APP_KEY from the environment or `.env`, or make one for the run | test: remove the committed .env.testing and its key |
| F-A2.7 `APP_NAME=Laravel` | Fixed (the image tags were pinned by the Docker fix) | chore(env): name the app OmniBill |
| F-A3.5 database error text in responses | Fixed in every mode, debug included | fix(api): never show database error text in API responses |
| F-A8.7 RLS rollback leaves FORCE set, and F-A4.4 redundant policy branch | Fixed; F-A4.4 was already gone from the live policies | fix(rls): undo FORCE when the RLS migration is rolled back |
| F-A6.2 PHPStan skips `database/` and `routes/`; unused `check_imports.php` | Fixed; `tests/` stays out (339 Pest-only errors) | chore(phpstan): analyse database/ and routes/ too; chore: remove check_imports.php |
| F-A6.1 badge says Level Max, config says 9 | Fixed by raising the level to max | chore(phpstan): raise the level to max, as the README badge says |
| F-A8.6 TenantConfig keeps the first tenant's settings | Fixed | fix(tenancy): stop TenantConfig keeping the first tenant's settings |
| F-A9.9 health check shows internals | Fixed | fix(health): show only the overall status on the public health check |
| F-A9.8 / F-A10.8 API docs open to anyone | Fixed: open locally, elsewhere only with `API_DOCS_PUBLIC=true` | fix(docs): close the API docs outside local development |
| F-A9.11 / F-A10.6 Horizon, Telescope and Pulse access | Gates now allow super admins; the dashboards still need a browser login the app lacks, so on a server they stay closed | fix(ops): let super admins open Horizon and Telescope, as with Pulse |
| F-A10.7 backups only on the local disk | Fixed: `BACKUP_DISKS` (default `local`) | feat(backup): store backups on the disks in BACKUP_DISKS |

## Still failing on purpose

Nothing. Every test passes on SQLite and on PostgreSQL 15.

## Waiting on a decision

Nothing.

## Not fixed yet

Every finding in FINDINGS.md has a fix on this branch. Left as is:

- Horizon, Telescope and Pulse can't be opened on a server, because the app has no browser login (F-A9.11, F-A10.6).
- Backup failure e-mails in `config/backup.php` still go to the placeholder `your@example.com`.
- The test key that `.env.testing` held is still in the git history; it was only ever a test key.

## How the two database logins work

- `DB_USERNAME` is the app's login. It only reads and writes rows, and row level security always applies to it. The policies compare `tenant_id` with `omnibill.current_tenant_id` and nothing else.
- `DB_SYSTEM_USERNAME` is the system login, used by the `pgsql_system` connection. It owns the tables, runs migrations (`php artisan migrate --database=pgsql_system`) and runs `PostgresRlsManager::executeBypassed()` callbacks. It has `BYPASSRLS` and should not be a superuser in production.
- Tests on PostgreSQL log in as the system login and run each request and queued job as the app's role (`DB_TEST_APP_ROLE`), so the tenant rules apply to them.
- Checked: full suite on PostgreSQL in the CI setup (fresh `postgres:15-alpine`, root made the system login), migrate and seed on a fresh Docker-style database, live login and 9 tenant endpoints as the app login, and signed Stripe webhooks through a real Redis queue worker (a known payment is processed; an unknown one is retried and stays unprocessed).

## How payment results flow now

- A Stripe `payment_intent.succeeded`, `payment_intent.payment_failed` or `invoice.payment_failed` webhook is recorded, then `ProcessInboundWebhookJob` finds the payment on the system login and, inside the payment's tenant, hands it to `PaymentProcessor`. A repeat of a result the payment already has is ignored.
- `PaymentSucceeded` adds the amount to its invoice; when nothing is left due the invoice becomes `paid` and `InvoicePaid` queues the receipt e-mail. A part payment leaves the invoice open with the rest due.
- `PaymentFailed` moves an open invoice to `payment_failed`, and `InvoicePaymentFailed` queues the payment-failed e-mail.
- `InvoiceFinalized` queues the invoice PDF. Outside tests that still needs the S3 adapter (F-A2.2).
- Listeners are registered in `app/Providers/DomainEventServiceProvider.php`. In development, mail goes to Mailpit; tests use the array mailer.
- Not changed: a payment that failed can't later succeed (`PaymentStateMachine` treats `failed` as final), although Stripe can retry the same payment intent. Worth a decision with dunning.

## How the renewal cycle works now

- Starting a subscription sets its first period (now until one price interval later) and bills it: a draft invoice with one line per item, finalized straight away.
- `omnibill:renew-subscriptions` runs hourly. For each tenant with status `Active` it finds active subscriptions whose period has ended, moves each into its next period and bills it. A subscription set to cancel at period end is ended instead. Running it twice does not bill twice.
- A finalized invoice queues its PDF and a payment request: a Stripe payment intent, which the customer confirms. Nothing here charges a saved card on its own. In tests Stripe is replaced by `tests/Support/FakeBillingGateway`.
- A failed payment makes the subscription `past_due`; paying the invoice makes it `active` again.
- `omnibill:orchestrate-dunning` runs daily at 03:00 (app time zone). An invoice whose payment failed is reopened and a new payment is requested once 3 days have passed since the last failure; after 3 failed payments it becomes `uncollectible` and its subscription ends. Both numbers are in `config/billing.php` (`BILLING_DUNNING_MAX_ATTEMPTS`, `BILLING_DUNNING_RETRY_AFTER_DAYS`).
- The old dunning job only flipped failed payments back to `pending` without asking Stripe again; it is replaced.
- Free periods (total 0) are not invoiced. Plan changes do not create proration invoices yet.

## How outbound webhooks work now

- A tenant admin sets a webhook URL with `PUT /api/v1/tenant/webhook-config`. The URL must be http or https and must resolve to a public address. The first save creates a signing secret (`whsec_...`), returned by the show and update endpoints; changing the URL keeps the secret.
- When an invoice is finalized, paid or its payment fails, and when a subscription starts, becomes past due or is cancelled, a row is written to `outbox_events` (queue `webhooks-outbound`) for tenants that have a URL. Event types are `invoice.finalized.v1`, `invoice.paid.v1`, `invoice.payment_failed.v1`, `subscription.activated.v1`, `subscription.past_due.v1`, `subscription.cancelled.v1`.
- `omnibill:dispatch-outbox` runs every minute on the system login, takes unsent rows (two runs never take the same row) and queues `DeliverOutboundWebhookJob`, using the row id as the delivery id so a row is delivered once.
- The job checks the URL's address again before each send, pins the connection to that address, doesn't follow redirects and times out after 10 seconds. A private or internal address is refused and recorded on the delivery. Settings: `config/webhooks.php` (`WEBHOOKS_ALLOW_PRIVATE_URLS` for local development only, `WEBHOOKS_TIMEOUT`).
- Each request carries `X-OmniBill-Signature` (HMAC-SHA256 of the raw body with the secret), `X-OmniBill-Event-Id` and `X-OmniBill-Event-Type`. Failed sends retry 3 times (10 s, 60 s, 300 s).
- Not changed: the signing secret is stored as plain text in tenant settings (the SAD suggests encrypting it), and the outbox row is written just after the change commits, so a crash in between can lose one webhook.

## How companies are found now

- Every company has a unique short name (`tenants.slug`): lower-case letters, digits and hyphens, 3 to 63 characters, not starting or ending with a hyphen. Names the app uses for itself (`api`, `www`, `admin`, `app` and a few more, in `TenantSlug::RESERVED`) are refused. Without a chosen one, it is made from the company's name (`Acme Widgets Ltd.` becomes `acme-widgets-ltd`, then `acme-widgets-ltd-2`). The migration gives existing companies one the same way.
- A request is matched to its company by subdomain first (`acme.omnibill.app`, case does not matter), then by the `X-Tenant-ID` header. With `TENANCY_BASE_DOMAIN` set (`config/tenancy.php`), only hosts directly under that domain count as company subdomains.
- An unknown or deleted company gets 404 `tenant_not_found`, a header that is not a UUID gets 400 `invalid_tenant`, and a `Suspended` or `Cancelled` company gets 403 `tenant_inactive`. `Pending`, `Active` and `PastDue` companies are let in, so a past-due company can still pay.
- The tenant create and update requests accept `slug`, and the tenant resource returns it, but the tenant endpoints are still not routed (F-A10.2).
- The lookup is one indexed query per request and is not cached.

## How modules use each other now

The rule in GEMINI.md, that modules talk only through application services and domain events, is now checked by `tests/Arch/ModuleBoundaryTest.php`:

- A module may use another module's `Application\Services`, `Application\Contracts`, `Application\Data` and `Domain\Events`, and nothing else of it. `Shared` uses no other module.
- Those shared classes never take or return another module's model. Services hand out read-only data objects instead (`CustomerData`, `InvoiceData`, `SubscriptionData`), through `CustomerDirectory`, `InvoiceDirectory`, `SubscriptionDirectory`, `TenantDirectory` and `PaymentHistory`.
- Domain events carry ids (and, for payments, the amount), not models. A listener reads the current record through the owning module's service. Outbound webhook payloads keep the same fields.
- Where a module must not depend on another at all (Subscription may only use Shared and Tenant), it asks through a `Shared` contract that the other module implements: `FindCustomer`, `QueuesOutboundWebhooks`. Application code reaches the tenant rules through the `TenantDatabase` contract, not `PostgresRlsManager`.
- Code that changes a module's own data moved into that module: the Stripe gateway into Payment, dunning into Invoice, recording a Stripe payment result into Payment (`RecordGatewayPaymentResult`), and subscription status changes behind `SubscriptionPaymentStatus`.
- The Subscription module dispatches events with the `Event` facade, because its arch test does not allow the global `event()` helper.

## How invoice PDFs are saved now

- `league/flysystem-aws-s3-v3` is installed, so the `s3` disk works with any S3-compatible store (SeaweedFS in Docker), set by the `AWS_*` values in `.env`.
- `GenerateInvoicePdfJob` fails when the write does not succeed (the `s3` disk returns false instead of throwing), so the invoice never points at a missing file. The job tries 3 times, waiting 30 seconds and then 5 minutes.
- The bucket has to exist; the app does not create it. In Docker the one-off `s3-bucket` service creates it.
- Checked live on Dec 11 against moto, an S3 test server: a rendered 2.4 KB PDF was saved and read back, and a missing bucket failed the job with no link saved.

## Stripe library 23

- `stripe/stripe-php` is now 23.1.0 (was 21.3.3). Requests go out on Stripe API version `2026-11-18.endive` (was `2026-08-26.dahlia`). Nothing else changed version.
- OmniBill makes three Stripe calls: create a customer, create a payment intent, and verify a webhook signature. Stripe's changelog for 22 and 23 removes nothing these use. `tests/Feature/Payment/StripeAdapterTest.php` checks the requests and the API version through a recording HTTP client, and a signed webhook, with no network.
- **Still to do, by Nishant:** run one payment through Stripe test mode with test keys (`STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`), and set the webhook endpoint's API version in the Stripe dashboard to `2026-11-18.endive`, so the events it sends match. Not done here: no keys, and nothing in this work contacts Stripe.
- Found while checking: the inbound webhook job also listens for `invoice.payment_failed` and reads `payment_intent` from the invoice. Stripe's Invoice object has no such field in the API versions of library 21 or 23 (it lists `payments` instead), so those events are marked processed and change nothing. OmniBill creates payment intents, not Stripe invoices, so `payment_intent.payment_failed` already covers failed payments. Left as is.

## Docker setup

- **Packages:** the image runs `composer install`, and the one-off `deps` service installs the packages into your checkout (which the app and worker mount) before either starts, so the two never install at the same time. A `.dockerignore` keeps `vendor`, `node_modules`, `.git` and `.env` out of the image.
- **Database logins:** neither login the app uses is a superuser now. `docker/postgres/initdb` creates `omnibill_system` (owns the tables, `BYPASSRLS`, not a superuser) and `omnibill_app` (tenant rules always apply). The image's own `omnibill` superuser is only used to run that script. Before this change the app's own login was already `omnibill_app`; the system login was the superuser.
- **Worker addresses:** the app and the worker share one list of service addresses (database, Redis, mail, S3) in `docker-compose.yml`, so the worker no longer depends on `.env` having the Docker host names.
- **Storage and mail:** MinIO's image is gone from Docker Hub, so S3 storage is SeaweedFS (`chrislusf/seaweedfs`), with the `omnibill` / `secretpassword` keys from `.env.example` in `docker/seaweedfs/s3.json`. MailHog has had no update since 2020, so mail goes to Mailpit, a maintained replacement on the same ports (web page at http://localhost:8025).
- **Pinned versions:** `php:8.4-fpm-alpine3.24`, `composer:2.11.3`, `postgres:15.20-alpine`, `redis:7.4-alpine`, `axllent/mailpit:v1.35.0`, `chrislusf/seaweedfs:4.57`, `amazon/aws-cli:2.43.7`, and the phpredis extension `6.2.0` (installed so either Redis client works; `.env.example` uses predis).
- **Start order:** the app and worker wait until PostgreSQL and Redis answer, the packages are installed and the bucket exists. No service has a restart policy, so nothing starts when the computer boots.
- **Checked here on Dec 11:** `docker compose config`; the database script on `postgres:15.20-alpine`, then migrate and seed as `omnibill_system`, the app login seeing no rows without a company, and the full suite (209 tests) passing with the system login not a superuser; SeaweedFS starting, the bucket created and created again without error, wrong keys refused, and a PDF saved through the app's `s3` disk and still there after a restart; `artisan package:discover` running with no `.env`, as the image build does.
- **Not checked here:** building the app image. This container cannot reach Alpine's package server or PECL, so `apk add` and `pecl install` fail here.
- **Still to do, by Nishant, on his laptop:**
  1. If you have run the old Docker setup before, its database volume still has the old logins and no `omnibill_testing` database, and the setup scripts run only on an empty volume. `docker compose down -v` deletes the local database, Redis and storage volumes so the next start begins fresh. Skip it if you have never started the stack.
  2. `cp .env.example .env` (or set `DB_SYSTEM_USERNAME=omnibill_system`, `MAIL_HOST=mailpit` and `AWS_ENDPOINT=http://s3:8333` in your `.env`).
  3. `docker compose up -d --build`, then `docker compose ps -a`: `deps` and `s3-bucket` should show "Exited (0)", and the rest "Up".
  4. `docker compose exec app php artisan key:generate` and `docker compose exec app php artisan migrate --database=pgsql_system --seed`.
  5. Open http://localhost:8000/up, and `docker compose logs worker` should show Horizon running.
  6. `docker compose down` when you are done.

## Company rules on child tables and Stripe events

- `invoice_line_items` and `subscription_items` have a `tenant_id`, filled from the parent invoice or subscription when a row is created. On PostgreSQL a foreign key on `(parent id, tenant_id)` makes it always match the parent, and the same row level security policy as the other company tables applies.
- `webhook_events` holds raw Stripe events, which belong to no single company. Row level security is on with no policy, so the app's login sees and changes none of it. `RecordInboundWebhookService` and `ProcessInboundWebhookJob` read and write it through `executeBypassed()` on the system login.
- `tests/Feature/Architecture/ChildTableIsolationTest.php` checks all of this.

## Running the tenant rule tests locally

- `docker compose exec app composer test:pgsql` runs the whole suite on PostgreSQL as the app's role, against the `omnibill_testing` database that `docker/postgres/initdb/02-testing-database.sql` creates. Your development database is not touched.
- An existing Docker database volume does not get the new database; see step 1 of the Docker steps above.
- Checked here on Dec 11 on a fresh `postgres:15.20-alpine` set up by the two scripts: 214 of 214 pass, and the development database stayed empty.

## CI on every branch

- `.github/workflows/ci.yml` now runs on a push to any branch, and on pull requests to `main`. The repository is private, so each run uses GitHub Actions minutes from the account's monthly allowance.
- CI used to force the Redis queue and cache for the tests. Queued jobs then never ran and rate limit counts carried over between tests, so 13 billing and login tests failed in CI only. The tests now run with the array cache and sync queue that `phpunit.xml` sets, as they do locally.
- That first run also showed a real bug: `CatalogService` cached Eloquent models, and with `cache.serializable_classes` set to `false` a Redis, file or database cache returns them as `__PHP_Incomplete_Class`, so every plan list read after the first failed. The cache now holds plain values. `CatalogServiceTest` checks it with the file cache.
- The CI run for commit 61417a3 on Dec 11 passed: Pint, PHPStan and every test on PostgreSQL 15 as a non-superuser login.

## API token lifetime

- A token stops working 7 days after login (`SANCTUM_TOKEN_EXPIRATION=10080` minutes in `.env.example`; the config default is the same). The user then signs in again. Using a token does not extend it.
- `sanctum:prune-expired --hours=24` runs daily at 04:00 and deletes tokens that expired more than a day ago.
- Tokens issued more than 7 days before this ships stop working at once.
- Sanctum still lists the `web` guard. The API routes start no session, so a browser session cannot sign in to the API; the guard is left so the tests' `actingAs()` keeps working.
