# Phase 1: existing-project audit

Inspection date: 2026-12-01 (Asia/Kathmandu). Scope: inspection, existing checks, and design documentation only. Application implementation is awaiting approval.

## 1. Evidence and limits

Reviewed the product specification, `design.md` v2.1, both existing database proposals, Composer/npm manifests and installed packages, all application models/controllers/middleware/commands, routes, migrations, seeders, factory, Blade layouts/components/pages, frontend entry points, configuration, and the five existing feature-test classes. No applicable `AGENTS.md` was found in the repository or checked parent directories. The working tree was clean at the start.

This is a code and configuration assessment, not a completed security audit or browser accessibility assessment. Existing passing tests establish only their covered behavior. Live database access failed; statements about schema below refer to migration source unless explicitly stated otherwise. No account data, credentials, tokens, or connection strings are included.

## 2. Directory structure

```text
app/
  Console/Commands/PromoteUserToAdmin.php
  Http/Controllers/{Auth,Traveler,Admin}/
  Http/Middleware/EnsureUserHasRole.php
  Models/{User,UserPreference,Trip}.php
  Providers/AppServiceProvider.php
bootstrap/{app.php,providers.php}
config/                       Laravel configuration
database/
  factories/UserFactory.php
  migrations/                 24 migration files
  seeders/DatabaseSeeder.php   Empty run method
  final-schema-design.md      Unimplemented alternative proposal
public/images/destinations/   Two credited Nepal photographs
resources/
  css/app.css                 Bootstrap import and custom design tokens/styles
  js/app.js                   Bootstrap bundle and password visibility control
  views/{layouts,components,pages,auth,traveler,admin}/
routes/{web.php,console.php}
tests/{TestCase.php,Feature/}  Five PHPUnit feature-test files
vendor/                       Already installed
node_modules/                 Already installed
```

No application Services, Algorithms, Integrations, Jobs, Policies, or Http/Requests directories currently exist. There is no application API route file or unit-test suite configured.

## 3. Versions and dependency analysis

| Component | Declared | Observed installed/runtime |
|---|---|---|
| PHP | `^8.2` | CLI 8.5.13, `D:\php85\php.exe`; Apache PHP was not inspected |
| Laravel | `^12.0` | 12.74.0 |
| Composer | No project pin | 2.11.3 |
| Node / npm | No project engine pin | 20.10.0 / 10.9.2 |
| Vite | `^6.0.11` | 6.4.6 |
| Laravel Vite plugin | `^1.2.0` | 1.3.0 |
| Bootstrap | `5.3` | 5.3.9 |
| Inter variable font | `^5.3.0` | 5.3.0 |
| PHPUnit | `^11.5.3` | 11.5.58 |
| Pint / Sail / Pail / Tinker | Already declared | 1.30.4 / 1.71.0 / 1.3.0 / 2.11.1 |
| Faker / Mockery / Collision | Already declared | 1.24.1 / 1.6.15 / 8.9.6 |

Composer runtime dependencies are Laravel and Tinker; development dependencies supply tests and development tooling. Lockfiles already exist. `minimum-stability` is `dev` with `prefer-stable: true`; tightening this is a future dependency-maintenance decision, not a reason to reinstall packages now. Composer scripts include original scaffolding hooks and a development command for server, queue, Pail, and Vite. Do not rerun project-creation hooks. The `composer dev` command was not exercised on Windows.

The frontend is Blade with Bootstrap/custom CSS and vanilla JS. Tailwind, Alpine, Leaflet, Fortify, Breeze, Jetstream, Sanctum, a PDF renderer, and an AI SDK are not direct installed dependencies. Vue, React, Inertia, and PostGIS are not part of the application. Standard unused PostgreSQL configuration entries in Laravel's config file do not mean PostgreSQL is in use.

## 4. Database and environment check

Application bootstrap reports:

| Setting | Observed value |
|---|---|
| Environment / debug | `local` / enabled |
| Application timezone / locale | `UTC` / `en` |
| Default database connection | `mysql` |
| Database URL | Not configured |
| Database credentials | Configured; values suppressed |
| PDO drivers | `mysql`, `sqlite` |
| Cache / session / queue | `database` / `database` / `database` |
| Mail | `log` |
| Configuration cached | No |

A read-only `SELECT VERSION()` using the application's configured connection failed with SQLSTATE `HY000`, driver error **1045** (access denied). Connection authentication must be corrected before validating the live server, migration ledger, tables, data volume, indexes, and database-specific constraints. No configuration was changed and no alternate account was tried.

`database/final-schema-design.md` records an earlier observation of MariaDB 10.4.32, 40 tables, and 24 applied migrations. Those are historical document claims, not verified results of this inspection. Current source has **24 migration files creating 39 tables**, plus Laravel's migration ledger when migrations run: expected **40 physical tables**, comprising 32 application tables (including users) and eight framework support tables. That expected structure is not evidence that the live database is in that state.

SQLite is used only by the existing tests. The production application target remains MySQL-compatible storage; no SQLite application migration is proposed.

## 5. Authentication and authorization

Already implemented:

- Session guard with Eloquent `User` provider and Laravel password broker.
- Traveler registration: validation, accepted terms, hashed password cast, explicit safe attributes, fixed traveler default, login, session regeneration.
- Login: email/password validation, active-account condition, optional remember session, role-dependent dashboard redirect, session regeneration.
- Logout: authentication middleware, POST with CSRF token in forms, session invalidation and CSRF token renewal.
- Password reset request and reset forms, generic request feedback, broker tokens, confirmed password validation, remember-token rotation and password-reset event.
- Throttled login, registration, reset request, and reset submission routes.
- Traveler/admin middleware that also blocks inactive accounts, including existing sessions accessing workspace routes.
- CLI promotion of an existing active account to administrator; no public admin signup.
- Profile and scalar preferences saved together in a database transaction.
- User-owned dashboard trip queries; role and activity flags excluded from public mass assignment.

Not implemented or not fully established:

- Resource policies and nested-resource ownership checks; there are no trip CRUD endpoints yet.
- Form Request classes; current controllers validate inline.
- Email verification, account password-change screen, avatar upload, saved default interests, and default transport editing. Email verification/2FA are not baseline requirements in the supplied request; do not silently add them.
- Production reset-email delivery: `log` mailer does not establish delivery to a mailbox.
- Authenticated account-security actions need a documented reauthentication policy before adding password/email-sensitive workflows.

Fortify is absent. Keep the working session authentication; the authentication skill does not justify adding Fortify or replacing these controllers.

## 6. Routes and views

`php artisan route:list --except-vendor` returned 15 routes: landing/privacy; login/register; forgot/reset password; logout; traveler dashboard/profile GET/profile PUT; admin dashboard. Framework/vendor routes are outside this count.

The landing page has Nepal photographs with creator/license links, how-it-works content, destination teasers, FAQ, illustrative itinerary, schematic route preview, and a green footer. These previews are explicitly labelled; they are not real discovery, maps, routing, or generated plans. Authentication forms have labels, validation messages, and password visibility controls. Four reusable layouts and four navigation/footer components exist.

Traveler dashboard reads upcoming, ongoing, recent, and count queries from the signed-in user's trips. Admin dashboard reads user/traveler/trip counts. Planning buttons and saved-place sections are placeholders. Admin management links are disabled. Traveler navigation hardcodes Dashboard as current even on Profile. Product naming varies between Smart Trip Planner, Smart Travel Planner, and Smart Itinerary Planner. Responsive CSS and reduced-motion rules exist; behavior at all target widths has not been visually verified.

## 7. Requirements implementation matrix

Status meanings: **working foundation** = code with relevant passing tests; **partial** = some data/UI exists but the requested workflow is absent; **missing** = no application implementation found. Schema-only support does not count as a finished feature.

| Requirement / design IDs | Status | Evidence / remaining work | Roadmap phase |
|---|---|---|---|
| Initialization and tooling | Working foundation | Existing Laravel app, installed packages, successful build | Reuse |
| FR-AUTH-01–05, 08 | Working foundation | Auth tests and role middleware; real mail delivery unverified | 3 |
| FR-AUTH-06–07 | Partial | Profile, pace, currency, indoor/outdoor; interests/transport absent | 3 |
| Resource authorization | Missing | No Policies or Form Requests | 3 onward |
| Public design and dashboards | Partial | Reusable Blade shells; Bootstrap instead of requested Tailwind | 4 |
| FR-DEST-01–08 | Partial | Catalog migrations and static marketing teasers only | 5 |
| FR-ADM-01–04 | Partial | Dashboard and schema only; CRUD absent | 5 |
| Nepal demonstration dataset | Missing | Seeder run method empty; photos are not catalog records | 5 |
| FR-MAP-01–08, geocoding, nearby search | Missing | No Leaflet or integration adapters | 6 |
| FR-TRIP-01–10 | Partial | Basic Trip model/dashboard and richer migrations; no creation flow | 7 |
| Accommodation/transport estimates | Partial | Transport/reference schema exists; no management or cost service | 7 |
| Content filtering, cosine, weighted ranking | Missing | No scoring classes or algorithm tests | 8 |
| Knapsack, Haversine, grouping, NN, 2-opt, Dijkstra | Missing | Schema concepts only | 8 |
| FR-ITI-01–09, 12: generation and validation | Missing | No orchestration, jobs, scheduling, or validator | 9 |
| FR-ITI-10–11, FR-CAL-01–08 | Missing | No editing, calendar, version UI, or occasions management | 10 |
| FR-PROG-01–10 and trekking workflow | Partial | Visit/disruption/trekking migrations only | 11 |
| Open-Meteo / weather alternatives | Missing | Explicit later extension over design.md | 12 |
| Natural-language and optional AI assistant | Missing | Explicit later extension over design.md | 13 |
| FR-COST-01–08, expense visualization/export | Partial | Estimate/record migrations; no workflows or PDF exporter | 14 |
| FR-ADM-05–10 | Partial | Schema only; management delivered with owning module | 7, 10, 11, 15 |
| Algorithm/integration/security/performance validation | Missing | Existing suite covers account/public/workspace foundation only | 8–15 |
| Installation/user/admin/deployment documentation | Partial | Short README and design proposals; operational manuals absent | 16 |

## 8. Architectural issues and technical debt

| Priority | Finding | Consequence / proposed treatment |
|---|---|---|
| High | Database access denied | Cannot certify live schema or operate DB-dependent pages against configured DB; restore access in approved foundation phase |
| High | Conflicting requirements/proposals | Resolve baseline explicitly in ARCHITECTURE before implementing |
| High | Missing owner policies for future resources | Add policies with each resource and cross-user tests before exposing endpoints |
| High | No hard feasibility/budget boundary | Build one validator shared by generation, edits, and replans; no successful plan bypasses it |
| High | Schema has no one-active-version database constraint | Add transaction/locking and a verified database backstop before activation endpoints |
| Medium | Existing money uses DECIMAL; algorithms require integer arithmetic | Preserve exact stored decimals; convert decimal strings to minor units without floats |
| Medium | Start text has no coordinate snapshot; no trip timezone | Add endpoint snapshots/timezone before routing and scheduling |
| Medium | Current route segments require two stop IDs | Model origin/final/day endpoint legs explicitly; never omit endpoint travel |
| Medium | Stops have no lock field or stable cross-version identity | Add before editing/replanning to preserve user intent and progress |
| Medium | Duplicated preference currency and source-verification representations | Choose precedence/mapping and prevent divergent writes |
| Medium | Profiles accept any three ASCII letters as currency | Add supported-currency validation; do not imply conversion |
| Medium | No generation lifecycle/idempotency/revision tracking | Design durable status, stale-input detection, and atomic acceptance |
| Medium | Reference FK deletion behavior can erase historical links | Use deactivation and immutable snapshots; review deletion paths before CRUD |
| Medium | Eloquent model layer covers only 3 of 32 application tables | Add only models needed by each approved phase, with relationships/casts |
| Medium | Existing tests use only SQLite | Add disposable MySQL/MariaDB integration checks for constraints and concurrency |
| Low | Inline validation, hardcoded active nav, inconsistent branding | Incremental Form Requests, route-aware navigation, unified product labels |
| Low | Several migration files start with whitespace before PHP | Leading output appears during suite execution; normalize only in an approved code phase |

No SQL injection, IDOR exploit, dependency advisory, or measured performance defect is claimed by this audit. Those require the dedicated checks planned later. Dashboard queries are already scoped/bounded; future eager loading, query budgets, and EXPLAIN should follow real access patterns.

## 9. Existing tests

Command: `php artisan test`, exit 0. Actual result: **19 passed, 87 assertions, 29.48 seconds**.

| Test class | Tests | Covered behavior |
|---|---:|---|
| AuthenticationTest | 5 | Registration/hash/role injection rejection, validation, session login/logout, admin redirect, inactive login rejection |
| PasswordResetTest | 3 | Forms, generic feedback/notification fake, valid reset token |
| ProfileTest | 3 | Profile rendering, successful update, invalid-input preservation |
| PublicLandingTest | 2 | Required public sections and auth navigation |
| WorkspaceAuthorizationTest | 6 | Guest/role/inactive access, admin promotion, user-owned dashboard records |

`phpunit.xml` forces `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:`; database tests use RefreshDatabase. No configured application database reset was run. Missing coverage includes invalid/expired reset tokens, throttling behavior, broader account validation boundaries, all planning algorithms, providers, CRUD ownership, MySQL constraints/concurrency, responsive interaction, and export. No tests were added or altered.

## 10. Frontend build

Command: `npm run build`, exit 0; Vite 6.4.6 built successfully in **1.51 seconds**. CSS: 260.12 kB (36.68 kB gzip); JS: 80.98 kB (24.61 kB gzip). These are build sizes, not page-load benchmarks. Only ignored `public/build` assets were regenerated; no dependency installation occurred.

## 11. Dependency and route checks

- `composer validate --no-check-publish`: valid, exit 0.
- `composer check-platform-reqs`: installed requirements satisfied on CLI PHP 8.5.13, exit 0.
- `composer show --direct` and `npm ls --depth=0`: installed packages inventoried; npm reported no missing top-level packages.
- Route enumeration: 15 non-vendor routes, exit 0.
- Live database metadata: blocked by authentication error 1045, not a passing check.
- Browser flows, production mail, provider connectivity, full security scan, dependency vulnerability scan, concurrency tests, and performance benchmarks: not run.

## 12. Phase outcome

The reusable account/public/workspace foundation works under its existing tests and frontend build. The planner itself remains unimplemented. The proposed architecture, additive schema plan, algorithm contracts, and gated roadmap are in the companion documents. Phase 1 implementation work is complete; architecture acceptance and authorization for Phase 2 remain with the user.
