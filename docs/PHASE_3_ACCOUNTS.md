# Phase 3: accounts, preferences and authorization

Completed: 2026-12-01 (Asia/Kathmandu). Authorization: **"start phase 3"**. Phase 4 and all later phases remain unstarted.

## 1. Objectives and implementation

Retain the working session authentication, traveler/admin boundaries and profile workflow while completing account security, travel defaults and the authorization foundation.

Implemented in this order: inspect current flows/configuration/tests; extract validation into six Form Requests; add focused transactional profile/security services; introduce current-resource policies and preference relationships; add forms/routes using existing styles; add behavioral and MySQL coverage; verify a private backup in an isolated restore database; apply the single additive preference migration; update the maintained documents.

No Fortify/starter kit or other package was installed. Existing Laravel authentication remains the backend. The current Bootstrap/custom-CSS presentation is retained; the dedicated Tailwind conversion is Phase 4. Optional avatars were not included, so there is no upload code, image dependency or profile-image migration.

## 2. Completed behavior

### Validated account boundaries

- Login, registration, password-reset request/reset, profile update and authenticated password change use dedicated Form Requests.
- Controllers use validated fields, named routes and focused services. Public registration still creates only a traveler; role, activity and account-owner fields cannot be assigned through profile payloads.
- UserPolicy permits active travelers to view/update their own profile. Active travelers and admins may update only their own password. Admins retain their separate workspace and cannot enter the traveler profile/dashboard.
- TripPolicy defines active traveler creation/list capabilities and owner-only view/update/delete for existing, non-deleted trips. The dashboard invokes its list policy; actual trip CRUD endpoints remain Phase 7.

### Profile and travel defaults

- Supported currency choices are NPR, INR, USD, EUR and GBP, declared in config/travel.php. Lowercase input normalizes to uppercase. No exchange conversion or implied cross-currency fare calculation was added.
- ProfileService saves profile, authoritative user currency and the preference currency mirror atomically. Existing user_preferences remains the one-to-one preference record.
- Preferred transport references an active transport_modes record through its existing FK. UserPreference.defaultTransportMode supplies the relationship.
- User.defaultInterests uses a new relational pivot carrying a weight from 0 to 1 with up to four decimal places. Duplicate/inactive/missing tags, invalid weights, excess precision and unexpected nested fields are rejected.
- Optional selection fields omitted by older clients preserve their values. Explicit empty transport clears it; explicit empty interests replace the selection with none. In the HTML form, a blank weight means unselected while numeric zero remains a valid stored weight.
- Profile output escapes catalog names. Current currency/pace/indoor-outdoor defaults and available active reference choices are server-rendered.

The current live catalog has no interest/transport reference rows. The form displays honest empty states; administrators' curated choices arrive in Phase 5. No catalog seeding or management UI was pulled into Phase 3. Persistence and populated states are verified with isolated fixtures.

### Sensitive email changes

Changing an email requires the current password on that request. Ordinary name/phone/preference changes do not. The service locks/reloads the account and rechecks its password and policy, so a password changed after request validation cannot authorize a stale email update.

An accepted email change clears email_verified_at, rotates the remember token and deletes pending reset tokens associated with the old email. Email uniqueness and safe field validation remain in place. Email verification delivery itself is not enabled by this phase.

### Password security

Two new named routes support both active roles:

| Method | Path | Name |
|---|---|---|
| GET | /account/password | account.password.edit |
| PUT | /account/password | account.password.update |

The page is linked from both workspace layouts and from the traveler profile. It requires current password, confirmed new password, at least eight characters, and a different value from the current password. The service rechecks current credentials against a locked row, hashes literal input, rotates the remember token, clears pending reset tokens and removes other database sessions for that user. The current session is regenerated and kept authenticated. Other users' sessions are untouched.

Existing password reset still uses Laravel's broker and generic request feedback. Successful reset rotates credentials, revokes all existing database sessions and emits PasswordReset with the updated account. Invalid, expired and reused tokens cannot change the password.

Workspace/security routes now include auth.session. Login and registration immediately initialize its password-hash evidence, including before the first workspace visit; stale password hashes are rejected. This supplements explicit database-session revocation and supports session-hash checks when using another backend. Password/current-password/confirmation values are excluded from flashed validation input by Laravel's existing exception handler.

The password update route is limited to six requests per minute; profile updates to ten. Existing login/register/reset throttles remain. The live session backend remains database. Session cleanup respects its configured table/connection; a future separate session database would need its own operational consistency assessment.

## 3. Files created and modified

Created:

```text
app/Http/Controllers/Auth/PasswordController.php
app/Http/Requests/Auth/LoginRequest.php
app/Http/Requests/Auth/RegisterRequest.php
app/Http/Requests/Auth/RequestPasswordResetRequest.php
app/Http/Requests/Auth/ResetPasswordRequest.php
app/Http/Requests/Auth/UpdatePasswordRequest.php
app/Http/Requests/Traveler/UpdateProfileRequest.php
app/Models/InterestTag.php
app/Models/TransportMode.php
app/Policies/UserPolicy.php
app/Policies/TripPolicy.php
app/Services/ProfileService.php
app/Services/AccountSecurityService.php
config/travel.php
database/migrations/2026_12_01_093253_create_user_interest_preferences_table.php
resources/views/auth/change-password.blade.php
tests/Feature/AccountAuthorizationTest.php
tests/Feature/AccountPreferencesTest.php
tests/Feature/AccountSecurityTest.php
tests/Integration/MySqlAccountPreferencesTest.php
docs/PHASE_3_ACCOUNTS.md
```

Modified:

```text
app/Http/Controllers/Auth/AuthenticatedSessionController.php
app/Http/Controllers/Auth/RegisteredUserController.php
app/Http/Controllers/Auth/PasswordResetLinkController.php
app/Http/Controllers/Auth/NewPasswordController.php
app/Http/Controllers/Traveler/ProfileController.php
app/Http/Controllers/Traveler/DashboardController.php
app/Models/User.php
app/Models/UserPreference.php
routes/web.php
resources/views/traveler/profile.blade.php
resources/views/layouts/traveler.blade.php
resources/views/layouts/admin.blade.php
tests/Feature/ProfileTest.php
tests/Integration/MySqlPlanningFoundationTest.php
docs/ARCHITECTURE.md
docs/DATABASE_DESIGN.md
docs/ALGORITHMS.md
docs/DEVELOPMENT_PLAN.md
docs/PROGRESS.md
```

The existing successful profile-email test now supplies current_password to match the approved reauthentication behavior. Its original persistence assertions remain. The Phase 2 MySQL fixture is pinned to its 26-migration boundary so later migrations cannot accidentally become part of its legacy baseline/rollback exercise. No existing test was removed. No prior migration, dependency lockfile, credential or existing configuration file was rewritten.

## 4. Database changes and preservation

Added user_interest_preferences with user_id/tag_id composite primary key, DECIMAL(6,4) weight, timestamps, user cascade and tag restrict FKs. MySQL enforces user_interest_weight_check (weight BETWEEN 0 AND 1); both application validation and database constraints protect values. No other domain table was added or merged.

| Live metadata | Before | After |
|---|---:|---:|
| MySQL version | 8.0.46 | 8.0.46 |
| Tables | 40 | 41 |
| Columns | 423 | 428 |
| Applied migrations | 26 | 27 |
| Existing users | 1 | 1, unchanged |
| New default-interest rows | Table absent | 0 |

Before migration, all 40 tables were backed up with the installed MySQL 8 client and restored into a new smart_trip_planner_phase3_restore_924e0d373a0a database. Restored row digests and column metadata matched the baseline. Before applying the migration the live rows were rechecked against the backup; afterward all original non-ledger row digests remained identical. No existing user password, role, preferences, sessions or other data was changed by the migration; no sample account or catalog value was seeded.

Private backup and evidence:

```text
storage/app/private/phase3/before-account-preferences.sql
67,613 bytes
SHA-256 b363be6fd7bdd05540d6ec121cd87a479ac3c84730a29d39f99eb7343d1bf166

storage/app/private/phase3/before-metadata.json
storage/app/private/phase3/restore-verification.json
storage/app/private/phase3/upgrade-verification.json
```

These artifacts contain private account/session backup data and remain in ignored private storage, outside the public directory. No secrets or account values were copied into documentation. The restored/test schemas are retained; no application reset, live rollback, truncation or database drop was run. Phase 2's scoped rollback/reapply regression still runs only in its generated disposable database.

## 5. Actual test and check results

### Feature suite

Command: php artisan test. Exit 0: **59 passed, 368 assertions, 10.43 seconds**. This includes the original account/public/workspace/planning foundation tests and 38 new account/policy/preference cases.

Coverage includes owner/role/inactive policy matrices, forged account/role/password fields, persisted defaults and currency mirror, omitted-versus-empty selection behavior, zero and fractional weights, duplicate and inactive references, invalid nested input, escaped names, required/stale email reauthentication, password hashing and literal hash-shaped input, current-session survival, other-session revocation, invalid/expired/reused reset tokens, updated reset event, no flashed secrets, first-visit session-hash protection, and login/password-change throttling.

An initial partial run failed one populated-profile rendering assertion (44 passed, 1 failed). Mixed inline/block Blade PHP directives left part of the form unrendered. The profile now uses consistent block directives; populated rendering and subsequent complete runs pass. No failing result is represented as a successful check.

### MySQL suite

Command: php vendor/bin/phpunit -c phpunit.mysql.xml. Exit 0: **15 passed, 104 assertions, 34.587 seconds** on MySQL 8.0.46.

The new integration test creates only a guarded, randomly named phase3 test database. It migrates the Phase 2 baseline, creates a synthetic existing account/preferences record, applies the new migration, confirms original account values remain identical, submits the actual profile endpoint, and verifies exact weight/transport relationships. It also verifies composite-PK duplicate rejection, negative/oversized weight CHECK rejection, missing-tag FK rejection, restricted deletion of referenced tags, and cascade removal of the fixture user's defaults while preserving shared tags.

The Phase 2 regression tests remain included. No MySQL RefreshDatabase/migrate:fresh runs against configured application storage. Synthetic fixture deletion is confined to the newly generated test schema.

### Rendering, routes and formatting

- php artisan view:cache: all Blade templates compiled successfully.
- php artisan route:list --except-vendor: 17 non-vendor routes, including the two new account/password routes.
- Pint: passed on changed/new PHP files.
- git diff --check: passed.
- Backup restore: 40 original tables' row/column comparisons passed; live upgrade preservation passed.
- Frontend package/build files were unchanged; no dependency installation or CSS-framework conversion occurred. Browser/responsive visual certification and production email delivery were not claimed.

## 6. Known issues, acceptance and next steps

Default-interest/transport pickers intentionally use only available active catalog rows; their curated data arrives in Phase 5. No fake interests, fares or attractions were inserted into the application database. Trip CRUD, copying defaults into trip constraints, algorithms and itinerary ownership on future nested endpoints remain their approved later phases.

No avatar upload, email-verification workflow, 2FA/passkeys or real mail transport was added. Existing log mail does not prove external delivery. This phase's security boundary tests do not replace the final security/dependency/performance audit. Comprehensive mobile/keyboard visual review accompanies Phase 4.

Phase 3 acceptance is met: existing session/role behavior passes; Form Requests/services keep controller boundaries focused; self-account and current-trip permissions are explicit and tested; supported/default travel preferences persist; sensitive account changes require reauthentication and protect sessions/tokens; the live additive migration preserves the existing account and data; all reported checks have actual passing evidence.

**Stop here for user review. Phase 4 — Tailwind Blade design-system conversion — requires approval before implementation.**
