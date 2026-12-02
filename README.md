# MUBAS Payment Claims System

A web application that lets lecturers at the Malawi University of Business and Applied Sciences (MUBAS) claim payment for teaching hours and related duties. Claims are built from the lecturer's timetable and move through Head of Department, Dean and Finance approval until they are paid.

## What it does

- **Lecturers** build a claim from their timetable, add extra duties, submit it, track it and revise it if it is rejected. A PDF claim form is generated for each claim.
- **Heads of Department** approve or reject claims from their department and onboard part-time lecturers.
- **Deans** approve or reject claims from their school.
- **Finance** marks Dean-approved claims as paid, singly or in bulk, with a payment reference.
- **Admins** manage hourly rates, semester numbers and public holidays.

Claim lifecycle: `draft` → `submitted` → `hod_approved` → `dean_approved` → `paid` (or `rejected` at any approval stage).

Timetable data comes from the MUBAS timetable API and is synced daily. Lecturers, HODs, Deans and Finance are notified by email at each stage.

## Stack

- PHP 8.3+ and Laravel 13
- MySQL in production, SQLite for local development and tests
- Blade, Tailwind CSS and Vite
- barryvdh/laravel-dompdf for PDF generation
- PHPUnit for tests

## Local setup

```bash
git clone https://github.com/SidMorrisMw/mubas-claims.git
cd mubas-claims
composer install
npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite   # if using SQLite
php artisan migrate --seed
npm run dev
php artisan serve
```

The seeder creates demo accounts for each role with a throwaway password. It is for local development only. Do not run it against a live database.

## Configuration

All settings live in `.env`, which is never committed. See `.env.example` for the available keys, including the database, the SMTP mailer and `TIMETABLE_API_URL`.

## Scheduled tasks

Add this cron entry on the server so the Laravel scheduler runs:

```
* * * * * php /path/to/project/artisan schedule:run >> /dev/null 2>&1
```

It runs the daily timetable sync and the claim reminder emails.

## Tests

```bash
php artisan test
```

## Documentation

- [`docs/PROJECT_OVERVIEW.md`](docs/PROJECT_OVERVIEW.md): roles, workflow and requirements
- [`SYSTEM_AS_BUILT.md`](SYSTEM_AS_BUILT.md): database design and data dictionary

## Context

Built as a final year project at MUBAS.
