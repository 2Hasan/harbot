# Harbot

A self-hosted Laravel and Filament panel for running several Telegram bots from one codebase. Bot features come from plugins uploaded as ZIP files and enabled per bot.

**Status:** in development. The full specification is in [docs/SPEC.md](docs/SPEC.md). Progress and decisions are in [docs/PROGRESS.md](docs/PROGRESS.md) and [docs/DECISIONS.md](docs/DECISIONS.md).

## Requirements

- Docker with Docker Compose (the project runs in containers: PHP 8.5, PostgreSQL 19, Redis).
- Node.js and npm, to build the panel's assets once.
- Git.

## Local setup

The `sail` shell script does not run under Git Bash on Windows, so these commands use `docker compose` directly.

1. Copy the environment file and set its values:

   ```powershell
   Copy-Item .env.example .env
   ```

   Set `APP_KEY` with `php artisan key:generate` and `PANEL_PATH` (the panel's address, for example `admin`). Set `WWWUSER` and `WWWGROUP` to 1000 on Windows, as in `.env.example`.

2. Start the containers and install the dependencies:

   ```powershell
   docker compose up -d
   docker compose exec laravel.test composer install
   docker compose exec laravel.test php artisan migrate
   docker compose exec laravel.test php artisan storage:link
   npm install
   npm run build
   ```

3. Open `http://localhost/install` and finish the installation: the interface language, the default time zone for new bots, and the owner account. The installer stays open until the owner account exists.

   `docker compose up -d` also starts Horizon, which runs the queued jobs, and the scheduler. After changing PHP code, run `docker compose restart horizon`, since a worker keeps the code it started with.

   A local machine has no public address, so Telegram cannot reach a webhook there. To let a bot answer anyway, set `COMPOSE_PROFILES=polling` and `POLL_BOT` (the bot's Telegram id) in `.env`, then run `docker compose up -d`. While editing code, also set `OPCACHE_REVALIDATE_SECONDS=0`, so each change shows at once.

   The same owner account can be created in the terminal instead. The command asks for the name, email, and password:

   ```powershell
   docker compose exec laravel.test php artisan admin:create
   ```

4. Open `http://localhost/{PANEL_PATH}` and sign in. If the panel asks for two-factor sign-in, follow its steps.

Every page of the panel is behind the admin login. Horizon is at `/{PANEL_PATH}/horizon`, behind the same login.

## Testing a bot locally

Telegram cannot reach `localhost`, so there are two options during development:

- **Long polling.** `php artisan bot:poll @your_bot` receives updates directly from Telegram and runs them through the same pipeline as the webhook. Stop it with Ctrl+C.
- **A tunnel.** Point `APP_URL` at a public HTTPS address, then run `php artisan bot:sync` so Telegram calls the new webhook.

Webhooks are built from `APP_URL`. After changing the domain, run `php artisan bot:sync` again.

The simulator (on each bot's page) runs commands and buttons through the bot's plugins without contacting Telegram. Use it to try a plugin before connecting a real chat.

## Tests and static analysis

Run these one at a time. The tests share one database, so two runs at once interfere with each other.

```powershell
docker compose exec laravel.test vendor/bin/pest
docker compose exec laravel.test vendor/bin/pint --test
docker compose exec laravel.test vendor/bin/phpstan analyse
```

Pest runs offline. Telegram is replaced by a fake transport in every test.

## Writing plugins

[docs/plugins.md](docs/plugins.md) is the developer guide: the folder layout, `plugin.json`, commands and callbacks, free text, `/start` payloads, settings, scheduled tasks, tags, the simulator, and packaging. Start from a skeleton:

```powershell
docker compose exec laravel.test php artisan plugin:make myplugin --name="اسم الإضافة"
docker compose exec laravel.test php artisan plugin:build myplugin
```

## Running in production

- **Scheduler.** Run `php artisan schedule:run` every minute from cron. It prunes old messages, updates, exports, and task runs, checks the system every five minutes, rebuilds the statistics each morning, starts scheduled broadcasts, runs plugin tasks, and makes the daily backup. In development, `php artisan schedule:work` does the same.
- **Queues.** Run `php artisan horizon` as a service. Horizon has one supervisor per queue (`updates`, `default`, `broadcasts`, `exports`), so a long job never delays a reply. The dashboard is at `/{PANEL_PATH}/horizon`.
- **Retry window.** `REDIS_QUEUE_RETRY_AFTER` must stay longer than the longest job timeout (600 seconds for exports). The default is 660.
- **Deploy.** Run `php artisan migrate --force`, then `php artisan optimize`, then `php artisan horizon:terminate`, so the workers reload the new code. Then reload PHP-FPM, as described under OPcache below.

## Single VPS

The app runs as four services on one server: PHP-FPM behind Nginx, Horizon under Supervisor, the scheduler from cron, and Redis with PostgreSQL. The steps below assume Ubuntu with PHP 8.5 from a PHP package repository; adjust the paths for another system.

- **Nginx and HTTPS.** Point the document root at `public/`, and set `APP_URL` to the HTTPS address. Add the certificate lines that your certificate tool (for example Certbot) writes.

  ```nginx
  server {
      listen 443 ssl http2;
      server_name bot.example.com;
      root /var/www/harbot/public;
      index index.php;
      client_max_body_size 6M;

      location / {
          try_files $uri $uri/ /index.php?$query_string;
      }

      location ~ \.php$ {
          include fastcgi_params;
          fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
          fastcgi_pass unix:/run/php/php8.5-fpm.sock;
      }
  }
  ```

- **Upload limits.** A plugin package may be up to 5 MB (`max_upload_kilobytes` in `config/plugins.php`). Nginx allows 6 MB above. In `php.ini`, set `upload_max_filesize = 6M` and `post_max_size = 8M`, because the post limit must be larger than the file limit.
- **OPcache.** In production, set `opcache.enable=1`, `opcache.memory_consumption=256`, and `opcache.validate_timestamps=0`. With timestamps off, PHP-FPM only sees new code after a reload, so run `sudo systemctl reload php8.5-fpm` on every deploy. Horizon's workers are separate long-running processes, and `horizon:terminate` restarts them.
- **Horizon under Supervisor.** Keep Horizon running and restart it on failure. The long stop wait lets running jobs finish before a restart.

  ```ini
  [program:harbot-horizon]
  command=php /var/www/harbot/artisan horizon
  user=www-data
  autostart=true
  autorestart=true
  redirect_stderr=true
  stdout_logfile=/var/www/harbot/storage/logs/horizon.log
  stopwaitsecs=3600
  ```

- **Scheduler.** Add this to the crontab of the app user, `www-data`:

  ```cron
  * * * * * cd /var/www/harbot && php artisan schedule:run >> /dev/null 2>&1
  ```

- **Deploy order.** Run these in order, so the new code is loaded everywhere without stopping the bot:

  ```bash
  php artisan migrate --force
  php artisan optimize
  php artisan horizon:terminate
  sudo systemctl reload php8.5-fpm
  ```

## Backups and restore

Backups use `spatie/laravel-backup`. Each night the app dumps the PostgreSQL database and copies `storage/plugins`, then keeps seven daily backups and four weekly ones. Backups are stored in `storage/app/private/<APP_NAME>/`. Optionally, set `BACKUP_S3_BUCKET` and the related `BACKUP_S3_*` keys to keep a copy in an S3-compatible bucket. That needs `composer require league/flysystem-aws-s3-v3`.

**`APP_KEY` is required to restore.** Bot tokens and plugin secrets are encrypted with it. A backup without the key cannot be decrypted. Store `APP_KEY` safely outside the server, in a password manager, and never inside the backup.

To restore on a new server:

1. Put the application in maintenance mode, or stop the web server and Horizon.
2. Restore the `.env` file, with the same `APP_KEY` as when the backup was made.
3. Unzip the backup. It holds a database dump and the plugin folder.
4. Load the database dump into an empty PostgreSQL database, with `psql` (the dump is plain SQL).
5. Copy the plugin folder into `storage/plugins`.
6. Run `php artisan migrate --force`, then `php artisan optimize:clear`, then `php artisan horizon:terminate`.
7. Check the bots on the panel. Run `php artisan bot:sync` once to set each webhook again.

## License

Released under the MIT License. See [LICENSE](LICENSE).
