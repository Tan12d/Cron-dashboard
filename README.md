# Cron Dashboard

Self-hosted dashboard for running allowlisted scripts on your machines on a cron schedule.
A Python agent on each machine (Week 2) polls this dashboard, runs scripts and reports results.

## Requirements

- PHP 8.4 with `pdo_mysql` and `intl`
- Composer 2, Node 20+
- MySQL 8

## Setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Create two databases, `cron_dashboard` and `cron_dashboard_test` (utf8mb4), and set the `DB_*` values in `.env`.
Quote the password if it contains `#`.

```bash
php artisan migrate
npm run build
php artisan serve
```

Open http://127.0.0.1:8000 and register. **Only the first user can register**; after that `/register` returns 404.

For demo data: `php artisan migrate:fresh --seed` (wipes everything) and log in as `test@example.com` / `password`.

## Tests

```bash
php artisan test
```

Tests use the `cron_dashboard_test` database (see `phpunit.xml`).

## How scripts work

A script's **key** (e.g. `backup.sh`) is a name, not a command or a path. The dashboard only stores the key;
each agent has its own local allowlist that maps keys to real files. The agent refuses any key not in its list,
so the dashboard can never make a machine run arbitrary commands.

Keys may contain only letters, digits, `.`, `_` and `-`.

## Agent tokens

Creating an agent shows its token **once**. Only a SHA-256 hash is stored. Lost it? Delete the agent and create a new one.
Revoke an agent to stop it without deleting its history.

## Schedules

Cron expressions are evaluated in the schedule's own timezone; all times are stored in UTC.