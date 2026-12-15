# OmniBill audit summary

Audit of `main` at `d6b52e6`, December 2026. Full evidence for each ID is in `FINDINGS.md`; the plan is in `PLAN.md`.

## Where it stands

The code is tidy (PHPStan level 9 clean, Pint clean, 119 of 119 suite tests pass on PostgreSQL), but the app does not work end to end:

- Nobody can log in: every token request fails on a wrong table name (F-A3.1).
- Stripe webhooks are rejected (wrong config key, F-A2.1), and even with that fixed, payment events are dropped under RLS (F-A8.3).
- The billing workflow (renewals, invoices, payment collection, dunning, e-mails, PDFs, outbound webhooks) is written but never wired up (F-A10.1).
- The tests miss all of this because they skip login, bypass RLS for the whole suite, and leave 19 tests out of the run (F-A5.1, F-A5.2, F-A8.1).

Some overlap between steps: F-A4.3 = F-A8.5, F-A3.2 = F-A9.6, F-A2.6 = F-A9.10, F-A2.3/F-A2.4 are part of F-A10.5. Each is counted once below.

## Ranked

### Blocker
1. **F-A3.1** Login and all token auth fail (`Token` model points at `tokens`, table is `personal_access_tokens`).

### High
2. **F-A1.2 / F-A7.1** 78 dependency advisories, 2 critical (one is a Laravel token-guard auth bypass); a `composer update` within existing constraints clears most.
3. **F-A2.1** Stripe webhook secret read from the wrong config key; every webhook fails signature check.
4. **F-A8.3** Webhook job finds no payment under RLS and still marks the event processed.
5. **F-A9.1** No rate limiting anywhere, including login.
6. **F-A9.2** Any user of any tenant can create global plans.
7. **F-A9.3** No role checks on invoices, credit notes, subscriptions, webhook config, audit log.
8. **F-A9.4** Tenant admin can create a super admin.
9. **F-A3.3 / F-A3.6** `POST /users` and `POST /subscriptions` always 500 (tenant read in the constructor).
10. **F-A3.2** Unauthenticated requests return 500 instead of 401.
11. **F-A3.4** Subdomain tenant resolution passes a slug where a UUID is needed.
12. **F-A2.2** Invoice PDFs go to S3 but the S3 adapter is not installed.
13. **F-A2.3** README Docker steps cannot work as written.
14. **F-A4.1** RLS can be switched off by any SQL that sets `omnibill.bypass_rls`.
15. **F-A5.1** 19 tests never run; 6 of them fail.
16. **F-A5.2** No test for real login or real webhook config.
17. **F-A8.1** Test suite runs with RLS bypassed.
18. **F-A10.1** Billing workflow not connected (listeners, outbox, commands, schedule).

### Medium
F-A0.1 CI only on `main`; F-A1.1 lock file out of sync; F-A2.4 Docker DB user is a superuser (RLS off); F-A2.5 `phpredis` default without the extension; F-A4.2 health migration has no `down()`; F-A4.3 three child tables without `tenant_id`/RLS; F-A5.3 a test calls the real Stripe API; F-A5.4 RLS test skipped locally; F-A8.2 `SET` built by string from a header; F-A8.4 tenant id not checked against `tenants`; F-A9.5 outbound webhook SSRF once wired; F-A9.7 tokens never expire; F-A10.2 tenant API not routed; F-A10.3 "Production Ready" claim; F-A10.4 19 module-boundary breaks; F-A10.5 Docker gaps.

### Low
F-A1.3, F-A1.4, F-A2.6, F-A2.7, F-A3.5, F-A4.4, F-A5.5, F-A6.1, F-A6.2, F-A7.2, F-A8.6, F-A8.7, F-A9.8, F-A9.9, F-A9.11, F-A10.6, F-A10.7, F-A10.8.

## Fix order (fixes branch)

Small commits, each with a test that fails before and passes after:

1. Make it run: F-A3.1 (with a real login test), F-A3.2, F-A3.3, F-A3.6, F-A2.1, F-A4.2, F-A1.1.
2. Make the tests honest: F-A5.1 (add `tests/Arch`, `tests/Modules` to the suite and fix the failing ones without weakening them), F-A5.3, F-A5.5.
3. Close the security holes that need no design choice: F-A9.1 (apply the limiter, tighter on login), F-A9.2, F-A9.4, F-A8.2 (validate UUID, bind the value), F-A1.2/F-A7.1 (`composer update` within constraints).
4. Small config fixes: F-A2.5, F-A3.5, F-A2.2 (add the adapter or default to local disk).

## Needs a decision from you

- **RLS bypass design** (F-A4.1, F-A8.1, F-A8.3): keep the session-variable bypass, or move system jobs to a separate DB role. This also decides how the webhook job should find a payment.
- **Role matrix** (F-A9.3): what `tenant_user` and `tenant_billing_manager` may do on invoices, credit notes, subscriptions and webhook config.
- **Wiring the billing workflow** (F-A10.1): which events and jobs to connect first, and the schedule.
- **Subdomain tenants** (F-A3.4, F-A8.4): look up by slug, or drop subdomain resolution.
- **Module boundaries** (F-A10.4): enforce the rule or relax it.
- **Stripe SDK major bump** (F-A7.2) and **Docker** (F-A10.5): separate changes.
