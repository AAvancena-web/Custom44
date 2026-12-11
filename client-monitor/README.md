# Client Website Monitor

Internal "air traffic control" for the agency's client websites: one place to see the health of every site, with email alerts when one goes down or comes back, SSL expiry warnings and a daily summary.

Laravel 12 · Filament 3 · MySQL. Built for cPanel shared hosting: one cron job, no queue worker. **Deployment: see [DEPLOY.md](DEPLOY.md).**

**Visual preview** with demo data, no server needed: open [`preview/index.html`](preview/index.html) in a browser.

## What it does

- **Uptime checks** every 5 minutes for every site with monitoring on. Sites are requested concurrently (batches of 10, `Http::pool`), 20s timeout, redirects followed, browser-like User-Agent.
  - Up: 2xx/3xx, plus 401/403/429 (the server answered, e.g. a firewall blocking bots).
  - A failed site is retried once in the same round. It is marked **down** only after 2 consecutive failed rounds.
  - If every site fails to connect in the same round, the round is ignored and logged: that means this server lost its connection, not that 64 client sites went down at once.
  - Each round's result (status code, response time, error, time) goes into `site_checks`. History older than 90 days is deleted nightly.
- **Email alerts** when a site goes down and when it recovers (with downtime). Recipients: users with "Receives alerts" on, plus `ALERT_EMAILS`. Mail is sent synchronously; a mail failure is logged and never stops the checks.
- **SSL monitoring** twice a day (06:00 and 18:00 Asia/Manila). One warning email lists certificates expiring within 14 days, sent once per certificate.
- **Daily summary** at 08:00 Asia/Manila: sites up/down, certificates expiring soon, slowest sites.
- **Dashboard**: stat cards, a status board of every site (down first, refreshes every 60s), and the slowest sites table.
- **Sites admin**: search, filters, "Check now" (row, bulk and on the site page), check history per site, SEO status, client contact and notes.
- **Team admin** (admins only), roles:
  - **Admin**: everything, including adding/deleting sites and managing users.
  - **Staff**: view sites, edit SEO / contacts / notes, run checks.

There are no public pages: every route needs a team login.

## Commands

| Command | What it does |
| --- | --- |
| `php artisan monitor:admin` | Create an admin (or promote an existing user). |
| `php artisan monitor:check [-v] [id ...]` | Run a check round now (all monitored sites, or the given IDs). |
| `php artisan monitor:ssl [id ...]` | Read SSL certificates now. |
| `php artisan monitor:summary` | Send the daily summary now. |
| `php artisan db:seed` | Import the 65 client sites (adds missing ones only). |
| `php artisan schedule:list` | Show the scheduled jobs. |

## Settings

All in `.env` (defaults in `.env.example`, explained in `config/monitor.php`): `MONITOR_INTERVAL_MINUTES`, `MONITOR_TIMEOUT`, `MONITOR_CONCURRENCY`, `MONITOR_FAILURES_BEFORE_DOWN`, `MONITOR_UP_STATUS_CODES`, `MONITOR_SSL_WARNING_DAYS`, `MONITOR_HISTORY_DAYS`, `MONITOR_SUMMARY_TIME`, `MONITOR_SUMMARY_TIMEZONE`, `MONITOR_SLOW_THRESHOLD_MS`, `ALERT_EMAILS`.

## Local development

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite        # or set DB_* for MySQL
php artisan migrate --seed
php artisan monitor:admin
php artisan serve                     # http://127.0.0.1:8000
php artisan schedule:work             # runs the scheduler locally
```

`MAIL_MAILER=log` (the default) writes emails to `storage/logs/laravel.log` instead of sending them.

## Tests

```bash
php artisan test
```

The suite fakes HTTP and mail. It covers the up/down rules, retry, the 2-round threshold, alerts, the all-fail guard, SSL warnings, the daily summary, pruning, the schedule, roles and the Filament pages. It passes on SQLite and MySQL/MariaDB.

## Where things are

| Path | What |
| --- | --- |
| `app/Services/SiteChecker.php` | Check rounds, retry, status changes |
| `app/Services/SslChecker.php`, `SslCertificateFetcher.php` | SSL expiry |
| `app/Services/AlertService.php` | Recipients and sending |
| `app/Services/MonitorStats.php` | Numbers for the dashboard and summary |
| `app/Filament/` | Dashboard, widgets, Sites and Team screens |
| `app/Policies/` | Admin / Staff permissions |
| `routes/console.php` | The schedule |
| `database/seeders/SiteSeeder.php` | The client list |
