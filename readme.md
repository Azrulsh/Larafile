# Larafile

Built on Laravel 13, Larafile manages private uploads, folders, trash and downloads. Administrators
manage users and roles. Members can subscribe to paid plans through Stripe.

## Local installation

Use PHP 8.4, Composer 2, Node.js 24 with npm and MySQL or MariaDB (tested
with MariaDB 10.11). Composer requires PHP 8.3 or newer within the 8.x
series. Enable PDO MySQL, fileinfo and the extensions reported by Composer.
On XAMPP check both the CLI and Apache PHP configurations.

From the project root in a new checkout, copy `.env.example` to `.env`
(PowerShell `Copy-Item .env.example .env`). Never overwrite an existing
environment. Create an empty database and a dedicated database user.
Set `DB_*` and `APP_URL=http://127.0.0.1:8000`. Then run the following.

```sh
composer install
composer check-platform-reqs
php artisan key:generate
npm ci
npm run build
php artisan migrate
php artisan db:seed
php artisan db:seed --class=UserSeed
php artisan serve --host=127.0.0.1 --port=8000
```

The default seed creates missing roles only. ID 1 is the administrator and
ID 2 is the registration default, as configured in `config/quickadmin.php`.
Run UserSeed once in an interactive terminal. Enter the administrator's
name, email and a unique password of at least 12 characters. Password
input is hidden. The command refuses to run if an administrator exists.

Open [login](http://127.0.0.1:8000/login). Use `npm run dev` in a second
terminal for live asset changes. Local mail goes to the configured log.
Keep logs private because reset links can appear there. See the
[deployment guide](DEPLOYMENT.md) for mail, storage, billing and upgrades.

## Local demo

After migration, run the following in a private terminal on a local database.
This command includes the base roles and creates its own demo administrator.
Skip the separate UserSeed step for a demo installation.

```sh
php artisan db:seed --class=DemoSeeder
```

Save the random passwords printed for new accounts. Rerunning skips existing
emails, preserves passwords and leaves changes to demo content intact.

| Login | Scenario |
| --- | --- |
| admin@larafile.test | Administration and team reports |
| member@larafile.test | Basic quota, project briefs and meeting notes |
| plus@larafile.test | Unlimited files and simulated payment history |

Each account has downloadable private documents and a folder in Trash.
Demo Plus has no Stripe price ID. No external payments are made.
Use only on a private demo instance. This creates a privileged account
and is restricted to the local and testing environments. Keep demo data
out of production and the regression database.

## Regression tests

Build assets first. In a **separate test checkout** with no cached config,
copy `.env.example` to `.env.testing`. Set the following values and provide
credentials restricted to a new, empty test database. Remove any inherited
`DATABASE_URL` or other environment overrides that point elsewhere.

```dotenv
APP_ENV=testing
DB_CONNECTION=mysql
DB_DATABASE=larafile_r2_ci
CACHE_DRIVER=array
SESSION_DRIVER=array
QUEUE_CONNECTION=sync
MAIL_MAILER=array
```

Confirm the actual host, port and database before migrating. Use a name
matching `^larafile_r2_[a-z0-9]+$`. Do **not** seed this database.
Database tests supply their own roles and roll back their changes.

```sh
php artisan key:generate --env=testing
php artisan migrate --env=testing
php vendor/phpunit/phpunit/phpunit --fail-on-skipped --fail-on-warning --fail-on-risky --fail-on-deprecation
```

A skipped database suite is an incomplete run. Billing tests simulate
Stripe responses and do not validate real credentials.

## Project history

The project originated from the [Laravel 5.5 file storage application](https://projectworlds.in/free-projects/php-projects/php-online-file-storage-project-mini-dropbox-or-google-drive/)
and the [Laravel 9 update by oretrnom23](https://sourcecodester.com/php-laravel-file-management-system-source-code).
