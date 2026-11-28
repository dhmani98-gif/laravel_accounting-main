# Launch TODO

## Phase 1 — Foundation

- [x] Remove root debug/delete utilities and the tracked seeded SQL dump from the product repository. Preserve any needed behavior as tested application code or documentation; do not delete user data.
- [ ] Split `AccountingPageController` into focused controllers and services while preserving existing route names and behavior.
- [ ] Prevent edits to posted journal entries. Corrections must use reversal entries and must record who performed the action, when it happened, what was reversed, and the replacement reference.
- [ ] Scope every company-owned query by `company_id` through reusable tenant/company scopes and verify cross-company access returns not-found behavior. **Foundation scope and middleware are in place; focused cross-company feature tests remain.**
- [ ] Add English and German language files and move new/existing user-facing strings out of controllers and views where touched. Preserve the existing Arabic UI as a frozen country-pack-compatible locale. **Core Phase 1 strings are added; existing hard-coded UI remains to be migrated.**
- [ ] Make tax configurable by rate, type, country, region, and effective dates. Preserve the Gulf pack and avoid hard-coded country assumptions in shared accounting flows. **Schema and effective-date query scope are added; full country-pack migration remains.**
- [ ] Validate and support USD and EUR at company and transaction boundaries without breaking existing stored currencies.
- [x] Expand `.env.example` with names only for future payment, AI, email, storage, queue, monitoring, and deployment configuration.
- [x] Run the existing PHPUnit suite plus focused foundation tests, PHP syntax checks, formatting/static checks available in the repository, and `git diff --check`. **PHPUnit: 63 passed / 349 assertions; Pint reports pre-existing repository-wide style issues and is not clean yet.**

### Phase 1 implementation note

The reusable `CompanyContext`, company global scope, audit-log schema/model/logger, journal reversal/lock columns, and tax jurisdiction/effective-date schema are implemented. Posted-entry enforcement and reversal-aware `AccountingService` behavior remain open because the current service still contains legacy resynchronization paths that must be migrated transaction-by-transaction without breaking existing accounting behavior.

## Phase 2 — Website and account experience

- [ ] Add English/German Home, Features, Pricing, FAQ, Contact, blog scaffold, signup, login, onboarding, account, and billing pages.
- [ ] Add SEO basics: initial HTML metadata, sitemap, hreflang, robots behavior, and cookie consent.
- [ ] Add Terms, Privacy, Refund, Impressum, Datenschutz, and AGB pages with explicit company-detail placeholders and lawyer-review notices.

## Phase 3 — Payments

- [ ] Define provider abstraction and sandbox-first subscription state machine.
- [ ] Implement Merchant of Record provider after account/API setup is supplied; keep Stripe as an alternative.
- [ ] Implement checkout, cancellation, failed-payment grace period, signed webhooks, and idempotency.

## Phase 4 — Growth Studio

- [ ] Add calendar, platform drafts, human approval queue, configurable AI provider/cost cap, signed n8n webhooks, audit trail, and no-spam/no-impersonation guardrails.

## Phase 5 — Verification and operations

- [ ] Complete database constraints, transactional posting, demo-only seeders, integrity command, admin health page, `/health`, `/ready`, and backup/restore documentation.

## Phase 6 — Quality gates

- [ ] Add domain, webhook, and tenant-isolation tests; configure Larastan 6+, Pint, and GitHub Actions.

## Phase 7 — Railway

- [ ] Add production build/startup, safe migrations, queue worker, scheduler, required env variable documentation, and staging health verification.

## User actions required later

- [ ] Supply legal entity/company details for legal pages.
- [ ] Review and approve legal text with a qualified lawyer.
- [ ] Provide payment-provider account setup/API credentials when Phase 3 begins.
- [ ] Provide AI/social platform accounts and credentials only when Growth Studio publishing is desired.
- [ ] Create/approve production domains and Railway account settings.
