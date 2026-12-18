# Smart Itinerary Planner

Smart Itinerary Planner is a Laravel 12 web application for planning practical trips in Nepal.

## Requirements

- PHP 8.2+
- Composer
- Node.js and npm
- MariaDB/MySQL

## Setup

```powershell
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm run build
```

Configure the database and mail settings in `.env` before running the application.

## Run locally

```powershell
php artisan serve
npm run dev
```

For a production-style frontend build:

```powershell
npm run build
```

## Local demo accounts

Create an administrator and traveler after running migrations:

```powershell
php artisan db:seed --class=DemoUserSeeder
```

Defaults are `admin@smarttrip.test` and `traveler@smarttrip.test`. New accounts receive random passwords printed once by the seeder. Optionally set `SEED_ADMIN_EMAIL`, `SEED_ADMIN_PASSWORD`, `SEED_TRAVELER_EMAIL`, and `SEED_TRAVELER_PASSWORD` in `.env` before the first run. Passwords must have at least eight characters. If configuration is cached, refresh it after changing these values.

Rerunning preserves existing accounts, passwords, roles, activity status, and preferences; it never promotes an existing email address. The default `php artisan db:seed` also calls this seeder in local/testing environments. Demo seeding is disabled elsewhere.

## Test

```powershell
php artisan test
```

Run the navigation behavior tests (Node.js built-in runner, no browser required):

```powershell
npm run test:ui
```

The frontend uses Tailwind CSS v4 with Vite and vanilla JavaScript. Build assets with `npm run build`. These JavaScript tests cover menu state and event handling; visual responsive checks still require a browser.

## Project scope

`design.md` is the master specification. The application is a trip-planning tool; it does not provide bookings or payments.
