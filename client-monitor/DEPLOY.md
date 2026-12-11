# Deploying the Client Website Monitor on Digital Pacific (cPanel)

This guide sets the monitor up at a subdomain such as `monitor.digitalmovement.com.au`.
Replace these placeholders everywhere below:

| Placeholder | Example |
| --- | --- |
| `CPANELUSER` | your cPanel username (shown top right in cPanel) |
| `monitor.digitalmovement.com.au` | the subdomain you choose |
| `digitalmovement.com.au` | your main domain |

The app lives in `/home/CPANELUSER/monitor` (outside `public_html`), and the subdomain serves only its `public/` folder. That keeps `.env`, the code and the logs out of the web root.

---

## 1. Check PHP and SSH / Terminal access

1. In cPanel, open **Select PHP Version** (or **MultiPHP Manager**). Set the PHP version for the subdomain (after step 2) to **8.2 or newer** (8.3 recommended).
2. Under **Select PHP Version → Extensions**, make sure these are ticked: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `zip`.
3. Open **Terminal** in cPanel (under *Advanced*). If there is no Terminal icon, ask Digital Pacific support to enable SSH/shell access, or use the [fallback in section 10](#10-fallback-composer-cannot-run-on-the-server).
4. In Terminal, check the command-line PHP version:

   ```bash
   php -v
   ```

   If this shows a version below 8.2, find a newer binary (the cron job in step 8 must use it too):

   ```bash
   ls /opt/cpanel/ea-php*/root/usr/bin/php /opt/alt/php*/usr/bin/php 2>/dev/null
   ```

   Then use the full path, e.g. `/opt/cpanel/ea-php83/root/usr/bin/php`, wherever this guide says `php`. To make it the default in Terminal:

   ```bash
   echo 'alias php=/opt/cpanel/ea-php83/root/usr/bin/php' >> ~/.bashrc && source ~/.bashrc
   ```

5. Check Composer is available:

   ```bash
   composer --version
   ```

   If it is missing, install it into your home folder:

   ```bash
   cd ~ && curl -sS https://getcomposer.org/installer | php && mkdir -p ~/bin && mv composer.phar ~/bin/composer && export PATH="$HOME/bin:$PATH"
   ```

## 2. Create the subdomain

1. cPanel → **Domains** (or **Subdomains**) → **Create a New Domain**.
2. Domain: `monitor.digitalmovement.com.au`.
3. Untick *Share document root*, and set the **Document Root** to:

   ```
   monitor/public
   ```

   (i.e. `/home/CPANELUSER/monitor/public`). cPanel may create an empty folder there; that is fine.
4. cPanel → **SSL/TLS Status** → tick the new subdomain → **Run AutoSSL**, so it gets a free certificate. The login page must be served over HTTPS.

## 3. Create the MySQL database

1. cPanel → **MySQL Database Wizard**.
2. Database name: `monitor` (cPanel prefixes it, e.g. `CPANELUSER_monitor`).
3. User: `monitor` (becomes `CPANELUSER_monitor`), with a long generated password. Save it for step 5.
4. Privileges: **ALL PRIVILEGES**.

## 4. Create the alerts mailbox

1. cPanel → **Email Accounts** → **Create**: `monitor@digitalmovement.com.au`, with a strong password.
2. Open the account's **Connect Devices** page and note the **outgoing (SMTP) server** settings. On Digital Pacific this is usually:
   - Host: `mail.digitalmovement.com.au` (or the server hostname shown on that page)
   - Port: `465` with SSL (or `587` with STARTTLS)
   - Username: the full address `monitor@digitalmovement.com.au`

## 5. Upload the code and fill in `.env`

In Terminal:

```bash
cd ~
git clone https://github.com/OWNER/REPO.git monitor-src
```

The Laravel app is the `client-monitor/` folder of the repository. Move it into place (if cPanel created an empty `monitor` folder in step 2, remove it first):

```bash
rm -rf ~/monitor && mv ~/monitor-src/client-monitor ~/monitor && rm -rf ~/monitor-src
```

No Git access? Upload a ZIP of the `client-monitor` folder with **File Manager** to `/home/CPANELUSER/`, extract it, and rename the folder to `monitor`.

Create the settings file:

```bash
cd ~/monitor
cp .env.example .env
```

Edit `.env` (File Manager → right-click → **Edit**, or `nano .env`) and set:

```dotenv
APP_NAME="Client Website Monitor"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://monitor.digitalmovement.com.au
APP_TIMEZONE=Asia/Manila

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=CPANELUSER_monitor
DB_USERNAME=CPANELUSER_monitor
DB_PASSWORD="the database password from step 3"

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=sync

MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=mail.digitalmovement.com.au
MAIL_PORT=465
MAIL_USERNAME=monitor@digitalmovement.com.au
MAIL_PASSWORD="the mailbox password from step 4"
MAIL_FROM_ADDRESS=monitor@digitalmovement.com.au
MAIL_FROM_NAME="Website Monitor"

# Optional: extra people/lists that get every alert, comma separated
ALERT_EMAILS=support@digitalmovement.com.au
```

Notes:

- For port **587** use `MAIL_SCHEME=smtp` instead of `smtps`.
- Keep `QUEUE_CONNECTION=sync`: there is no queue worker on shared hosting, so emails are sent straight away.
- `APP_TIMEZONE` is the timezone the app shows times in. The daily summary is sent at `MONITOR_SUMMARY_TIME` in `MONITOR_SUMMARY_TIMEZONE` (default 08:00 Asia/Manila), whatever `APP_TIMEZONE` is.
- All monitor settings (`MONITOR_*`, e.g. check interval, timeout, failures before "down", SSL warning days) are listed with their defaults at the bottom of `.env.example`.

## 6. Install and set up the database

```bash
cd ~/monitor
composer install --no-dev --optimize-autoloader
php artisan key:generate --force
php artisan migrate --seed --force
php artisan filament:assets
php artisan optimize
```

- `migrate --seed` creates the tables and imports the 65 client sites. Running the seeder again later only adds missing sites; it never overwrites edits made in the app.
- `filament:assets` publishes the admin panel's CSS/JS into `public/`.
- `optimize` caches config, routes and views. **Run `php artisan optimize` again after every `.env` change**, or the change will not be picked up.

Make sure the web server can write to the storage and cache folders:

```bash
chmod -R ug+rwX storage bootstrap/cache
```

## 7. Create the first admin

```bash
php artisan monitor:admin
```

It asks for name, email and password (at least 8 characters). The admin has "Receives alerts" switched on. You can also pass everything in one line:

```bash
php artisan monitor:admin --name="Your Name" --email=you@digitalmovement.com.au
```

Open `https://monitor.digitalmovement.com.au`, log in, and add the rest of the team under **Team** (Admin or Staff, and whether they receive alerts).

## 8. Add the cron job

cPanel → **Cron Jobs** → *Add New Cron Job*:

- Common settings: **Once Per Minute** (`* * * * *`)
- Command:

  ```
  /usr/local/bin/php /home/CPANELUSER/monitor/artisan schedule:run >> /dev/null 2>&1
  ```

**Check the PHP path.** Cron does not use your Terminal alias, and on some servers `/usr/local/bin/php` is an older version or the CGI binary. In Terminal, run `which php` and `php -v`; if the version is below 8.2, use the full path found in step 1, e.g.:

```
/opt/cpanel/ea-php83/root/usr/bin/php /home/CPANELUSER/monitor/artisan schedule:run >> /dev/null 2>&1
```

Also set the **Cron Email** at the top of that page to blank (or your address while testing) so you do not get an email every minute.

That single cron line runs everything:

| What | When |
| --- | --- |
| Uptime check of every active site | every 5 minutes (`MONITOR_INTERVAL_MINUTES`) |
| SSL certificate expiry check | 06:00 and 18:00 Asia/Manila |
| Daily summary email | 08:00 Asia/Manila (`MONITOR_SUMMARY_TIME`) |
| Delete check history older than 90 days | 02:30 every night (`MONITOR_HISTORY_DAYS`) |

## 9. Check it works

```bash
cd ~/monitor
php artisan schedule:list           # shows the four jobs above
php artisan monitor:check -v        # runs a check round now and prints every site
php artisan monitor:ssl             # reads all SSL certificates now
php artisan monitor:summary         # sends the daily summary now (tests email)
```

If `monitor:summary` fails, the mail settings are wrong: see `storage/logs/laravel.log`, fix `.env`, run `php artisan optimize`, and try again.

After a few minutes the dashboard's "Not checked yet" count should drop to zero, and every site should show a last-checked time.

If **all** sites show as failing at once, the server itself probably cannot make outbound requests (some hosts block them). In that case the app ignores the round instead of emailing 64 alerts, and logs a warning; contact Digital Pacific support and ask them to allow outbound HTTP/HTTPS (ports 80 and 443) from your account.

## 10. Fallback: Composer cannot run on the server

If there is no Terminal, or `composer install` fails (memory limits, no `proc_open`, etc.), build the app on your own computer and upload it with `vendor/` included.

On your computer (PHP 8.2+ and Composer installed):

```bash
cd client-monitor
composer install --no-dev --optimize-autoloader
php artisan filament:assets
```

Zip the whole `client-monitor` folder **including `vendor/` and `public/css`, `public/js`** (but without `.env`, `node_modules/` or `database/database.sqlite`), then:

1. cPanel → **File Manager** → upload the ZIP to `/home/CPANELUSER/`, extract it, and rename the folder to `monitor`.
2. Copy `.env.example` to `.env` and fill it in as in step 5. Generate an `APP_KEY` on your computer with `php artisan key:generate --show` and paste the value (`base64:...`) into the server's `.env`.
3. Set permissions in File Manager: `storage/` and `bootstrap/cache/` (and everything inside) to `775`.
4. Run the setup commands without a terminal by adding **temporary** cron jobs that run once a minute, one at a time, then deleting each after it has run:

   ```
   /usr/local/bin/php /home/CPANELUSER/monitor/artisan migrate --seed --force >> /home/CPANELUSER/monitor/storage/logs/setup.log 2>&1
   /usr/local/bin/php /home/CPANELUSER/monitor/artisan monitor:admin --name="Your Name" --email=you@digitalmovement.com.au --password="choose-a-password" >> /home/CPANELUSER/monitor/storage/logs/setup.log 2>&1
   /usr/local/bin/php /home/CPANELUSER/monitor/artisan optimize >> /home/CPANELUSER/monitor/storage/logs/setup.log 2>&1
   ```

   Check `storage/logs/setup.log` in File Manager after each one. **Delete the admin cron job as soon as it has run**, since it contains a password, then change the password from the profile page once logged in.
5. Add the permanent `schedule:run` cron job from step 8.

## Updating later

```bash
cd ~/monitor
git pull                     # or upload the new files
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan filament:assets
php artisan optimize
```

(With the fallback method: rebuild `vendor/` locally, upload the changed files, and run `migrate` and `optimize` with temporary cron jobs.)

## Troubleshooting

| Problem | Fix |
| --- | --- |
| "500 Server Error" page | Set `APP_DEBUG=true` briefly, run `php artisan optimize`, reload to see the error, then set it back to `false`. Also see `storage/logs/laravel.log`. |
| Page has no styling | Run `php artisan filament:assets`, and check `APP_URL` uses `https://`. |
| `.env` changes ignored | Run `php artisan optimize` (config is cached). |
| Nothing is being checked | Check the cron job's PHP path and that `php artisan schedule:list` works with that exact binary. |
| No emails | Run `php artisan monitor:summary` and read the error in `storage/logs/laravel.log`. Make sure at least one user has "Receives alerts" on, or `ALERT_EMAILS` is set. |
| Site down but it loads in your browser | It may block the server's IP or take longer than 20s. Open the site's page in the monitor to see the exact error. 401/403/429 already count as up. |
