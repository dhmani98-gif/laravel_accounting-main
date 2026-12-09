# Launch Plan — Laravel Accounting SaaS

## Scope and delivery strategy

This repository is an existing Laravel 12 accounting application. Delivery will be incremental on branch `feature/launch`, with one focused commit per phase and a pull request per phase. The existing Gulf behavior (Saudi VAT 15%, GOSI, ZATCA-oriented paths, and Arabic UI) remains available as an isolated country pack; it is not deleted or silently rewritten.

Phase 1 is the foundation hardening pass. It will be implemented first because later website, billing, AI, and deployment work depends on tenant isolation, immutable accounting records, localized copy, and configurable tax/currency behavior. No payment provider, AI provider, tax authority connector, or legal entity data will be invented in the repository.

## Current implementation approach

- Keep Laravel Blade, Vite, and the existing server-rendered application for the initial launch rather than replacing the accounting UI with a new SPA.
- Introduce small application services and focused controllers around the existing `AccountingPageController`, preserving route names and behavior while reducing its responsibility.
- Use Eloquent model scopes and a company context service for tenant isolation. Every company-owned query must be scoped by `company_id`; cross-company records must return not-found behavior rather than leak data.
- Treat posted journal entries as immutable. Corrections will be reversal entries, and every posting/reversal action will emit an audit record with actor, time, action, and before/after metadata.
- Move user-facing copy from controllers and Blade templates into `resources/lang/en` and `resources/lang/de`. Arabic remains frozen and will be preserved while the localization structure is introduced.
- Replace hard-coded tax assumptions with company tax profiles/rules containing country, region, tax type, rate, effective dates, and account mapping. The already-present tax form/mapping tables remain the basis for future US and German filing adapters.
- Normalize supported currencies around USD and EUR while retaining existing company currency storage and validating configured currencies at the application boundary.

## Target structure

- `app/Http/Controllers/`: focused page/API controllers; no large domain workflows.
- `app/Services/Accounting/`: posting, reversal, invoice, purchase, inventory, and report orchestration.
- `app/Services/Tax/`: country-pack selection, tax-rate resolution, and future export adapters.
- `app/Models/Scopes/`: reusable company/tenant scopes.
- `app/Support/`: small pure helpers and existing infrastructure services.
- `app/Http/Middleware/`: company context and access control.
- `resources/lang/{en,de,ar}/`: localized strings with Arabic compatibility preserved.
- `database/migrations/`: tenant, audit, tax rule, and integrity constraints.
- `tests/Feature` and `tests/Unit`: behavior and isolation coverage.
- `docs/`: deployment, legal-review placeholders, backup/restore, billing, and integration notes.

## Phased product roadmap

### Phase 1 — Foundation

Remove root debug/delete scripts and the seeded SQL dump from the tracked product surface. Split the accounting controller into focused controllers/services. Lock posted journal entries and implement reversal-based corrections with audit logging. Add global company scoping, English/German language files while preserving Arabic, configurable tax rules with effective dates, and USD/EUR support. Update `.env.example` with names only.

### Phase 2 — Website and account experience

Build English/German public pages: Home, Features, Pricing, FAQ, Contact, and a blog scaffold. Add signup/login/onboarding/account/billing pages. Add metadata, sitemap, hreflang, cookie consent, and legal placeholder pages. All legal copy will be marked for lawyer review and will contain placeholders for company details.

### Phase 3 — Payments

Create a provider abstraction. Implement a Merchant of Record provider first after the user supplies account/API setup, with Stripe as an alternative. Add monthly and annual plan configuration, checkout, subscription states, cancellation, grace periods, signed/idempotent webhooks, and sandbox-first behavior. Never store or log card data or provider secrets.

### Phase 4 — Growth Studio

Add content calendar, platform-specific drafts, human approval queue, configurable AI provider, monthly cost cap, signed n8n webhooks, generation audit logs, and policy guardrails. Publishing remains disabled until the user connects official platform accounts.

### Phase 5 — Database and verification

Complete foreign keys, unique/index/check constraints, transactional posting, demo-only seeders, nightly integrity command, admin health page, public `/health` and `/ready`, and backup/restore documentation.

### Phase 6 — Quality gates

Add accounting, tax, payment-webhook, and tenant-isolation tests. Configure Larastan level 6+, Pint, GitHub Actions, optional error tracking, and removal or explicit tracking of TODOs.

### Phase 7 — Railway deployment

Add a production container/Nixpacks path, safe migration start command, queue worker, scheduler, required environment variable list, health checks, and the Railway-generated domain launch path.

## Product and safety constraints

Payment accounts, AI provider keys, platform credentials, legal entity details, and production domain decisions require user input. Destructive database operations require explicit confirmation. Tax filing and legal text remain subject to professional review; the application must not present generated content as legal or tax advice.
