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

## Still failing on purpose

`tests/Modules/Subscription/Architecture/SubscriptionArchTest.php`: the Subscription module uses the Customer model (`CreateSubscriptionService`) and the Stripe SDK (`StripeAdapter`) directly, which its arch test forbids (F-A10.4). Fixing it means deciding the boundary rule, so it is left red rather than skipped.

## Waiting on a decision

- RLS bypass design and the webhook job under RLS (F-A4.1, F-A8.1, F-A8.3)
- Role matrix for invoices, credit notes, subscriptions, webhook config, audit log, and whether super admins manage users (F-A9.3)
- Wiring the billing workflow: listeners, outbox, commands, schedule (F-A10.1)
- Subdomain tenants: slug lookup or drop it; tenant status checks (F-A3.4, F-A8.4)
- Module boundary rule (F-A10.4)
- Invoice PDFs: add the S3 adapter or default to the local disk (F-A2.2)
- Stripe SDK major bump, Docker setup, Redis client default (F-A7.2, F-A10.5, F-A2.5)
