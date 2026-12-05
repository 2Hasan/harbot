# Harbot

A self-hosted Laravel and Filament panel for running several Telegram bots from one codebase. Bot features come from plugins uploaded as ZIP files and enabled per bot.

**Status:** in development. The full specification is in [docs/SPEC.md](docs/SPEC.md).

## Running in production

- **Scheduler.** Run `php artisan schedule:run` every minute from cron. It prunes old messages, checks webhooks every five minutes, and makes the daily backup.
- **Queues.** Run `php artisan horizon` as a service. Horizon has one supervisor per queue (`updates`, `default`, `broadcasts`, `exports`), so a long job never delays a reply. The dashboard is at `/{PANEL_PATH}/horizon`, behind the admin login.
- **Retry window.** `REDIS_QUEUE_RETRY_AFTER` must stay longer than the longest job timeout (600 seconds for exports). The default is 660.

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
