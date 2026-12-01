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

## Test

```powershell
php artisan test
```

## Project scope

`design.md` is the master specification. The application is a trip-planning tool; it does not provide bookings or payments.
