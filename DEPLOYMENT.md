# Deploying Larafile

This procedure assumes a single PHP host, persistent local storage and a
separate release directory per version. Rehearse it on staging before
opening traffic. Keep the previous release and its asset manifest.

## Prepare a release

Run the [regression suite](readme.md#regression-tests) in CI with development
dependencies. Build the candidate from the same commit using the checked-in
lock files. Use the production PHP version and extensions. Run Composer as
the release user. Node is only required during the asset build.

```sh
composer validate --strict
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer check-platform-reqs --no-dev
npm ci
npm run build
```

Ship the application, `vendor/` and `public/build/` together. Confirm
`public/build/manifest.json` exists. Exclude `public/hot`, development
environments, local uploads, test data, logs, node_modules and local caches.
Build Laravel caches on the target after injecting its settings.

## Configure the host

- Set the web root to **public/** only. Enable HTTPS and route unknown
  paths to `public/index.php` (Apache requires rewrite support for the
  bundled .htaccess). Block access through any parent XAMPP document root.
  Never expose the project root or serve production with Artisan.
- Allow the PHP process to write to `storage/` and `bootstrap/cache/`.
  Persist `storage/app/private/uploads/` across releases. Keep it outside
  the web root without a public symlink. Preserve any legacy media disks
  still referenced by the database. Keep compiled views release-specific.
- File cache and sessions need persistent directories for rate limits
  and logins to survive release switches. Multiple hosts require shared
  state and shared private media. The default synchronous queue needs
  no worker.
- The app accepts up to 10 files of 10 MiB each per batch. Set
  `upload_max_filesize` to at least 10M, `max_file_uploads` to at least 10
  and both PHP and proxy request limits above 100 MiB including multipart
  overhead (for example 110M). Check free disk space and PHP temp access.

## Set production configuration

Supply secrets through the hosting environment or a restricted, untracked
`.env`. Keep cached configuration private as it contains resolved secrets.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://files.example.com
LOG_LEVEL=warning
SESSION_SECURE_COOKIE=true
SESSION_DRIVER=file
CACHE_DRIVER=file
QUEUE_CONNECTION=sync
MEDIA_DISK=private_uploads
MAIL_MAILER=smtp
MAIL_ENCRYPTION=tls
```

Replace the URL. For a new installation generate `APP_KEY` once with
`php artisan key:generate --show` in a private terminal and store it securely.
Reuse the same key for all subsequent releases. Never print keys in CI logs.

Set `DB_CONNECTION=mysql` and the correct `DB_HOST`, `DB_PORT`,
`DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD`. Check for a conflicting
`DATABASE_URL`. Use a restricted application account and grant schema
privileges only for migrations. Configure SMTP host, port, credentials
and verified sender (`MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME`). Match TLS
settings to your provider.

For billing, set `PUB_STRIPE_API_KEY` and `STRIPE_API_KEY` for the same
Stripe account and mode. Each paid role needs an active monthly USD
Stripe price ID in `stripe_plan_id` matching its local price. Validate
checkout and cancellation with test keys on staging before enabling live
billing. Never copy test price IDs into live plans.

## Switch releases

1. Verify the target database and `php artisan migrate:status` on existing
   installations. Review pending migrations on a staging copy, including
   duplicate emails, invoice IDs and role foreign keys. Verify roles 1
   and 2 mean administrator and default member respectively.
2. Drain requests and block traffic at the web server for the entire
   switch. Back up the database, media and application key securely.
   Verify that the backups can be restored together.
3. From the new release run `php artisan migrate --force` once. On a
   **new empty installation only**, run `php artisan db:seed --force`
   followed by `php artisan db:seed --class=UserSeed --force` in a private
   interactive terminal. Never reset or reseed an existing deployment.
   If a legacy seeded admin exists, rotate its credentials and invalidate
   its existing sessions before launch.
4. Run `php artisan optimize`, `php artisan migrate:status` and
   `php artisan route:list`. Stop on errors or pending migrations.
   Switch the web root to the new release's public directory and reload
   PHP workers to refresh OPcache. Keep external traffic blocked for checks.

## Verify and recover

Check HTTPS login, secure session cookies, static assets, role access and
password reset delivery to a controlled mailbox. Use disposable accounts
to upload, download, trash and restore a file. Verify a second member cannot
download it. Confirm that /.env and /vendor/autoload.php are inaccessible.
Review application and web server logs before reopening traffic.

If checks fail, keep traffic blocked. Switch back to the previous release
only if its schema is compatible. Otherwise restore the verified database
and media snapshot together with the matching key before switching back.
Rebuild caches, reload PHP and repeat smoke checks. If writes resumed,
reconcile new records and Stripe activity before restoring any snapshot.
Avoid blind migration rollbacks or payment retries.

Permanent folder deletion removes media after the database commit. If disk
cleanup fails, investigate logs and reconcile orphaned media against backups.
There is no automatic cleanup retry. Monitor disk usage, HTTP errors, failed
mail and billing errors after launch.
