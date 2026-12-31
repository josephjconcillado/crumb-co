# CRUMB & CO.

Cookie shop, checkout, delivery dispatch, driver app and live tracking. Laravel 13 (PHP 8.3), MySQL or MariaDB, React 19 with TypeScript, Tailwind CSS 4 and MapLibre.

## Start locally

You need PHP 8.3+, Composer 2, Node 22+, and MySQL 8 or MariaDB 10.6+.

```bash
composer install
npm install
cp .env.example .env          # then set DB_PASSWORD
php artisan key:generate
php artisan migrate --seed
npm run build
php artisan serve             # http://localhost:8000
php artisan schedule:work     # second terminal: emails, unpaid orders, clean-up
```

| Test login | Password | Opens |
|---|---|---|
| admin@crumb.test | cookies-local | /admin |
| driver@crumb.test | cookies-local | /driver |
| customer@crumb.test | cookies-local | /account |

These accounts exist only after `migrate --seed` on a development machine. The seeder refuses to create them when `APP_ENV=production`.

## Ship it

```bash
php artisan test
bash scripts/package.sh       # creates release/crumb-release.zip
```

Then follow [docs/HOSTINGER_DEPLOYMENT.md](docs/HOSTINGER_DEPLOYMENT.md). There are no GitHub Actions. On the live server, a cron job picks up every push to `main`: see Automatic updates in that guide.

## Documentation

| Read this | For |
|---|---|
| [PROJECT_OVERVIEW](docs/PROJECT_OVERVIEW.md) | What is built, what is not, what to check before launch |
| [ARCHITECTURE](docs/ARCHITECTURE.md) | How it fits together and why |
| [FEATURES](docs/FEATURES.md) | Each feature: purpose, files, tables, settings, tests, fixes |
| [BRAND](docs/BRAND.md) | Colours, type, images, voice |
| [DATABASE_DESIGN](docs/DATABASE_DESIGN.md), [ERD](docs/ERD.md) | Tables and relationships |
| [API_DOCUMENTATION](docs/API_DOCUMENTATION.md) | Every endpoint |
| [USER](docs/USER_GUIDE.md), [ADMIN](docs/ADMIN_GUIDE.md), [DRIVER](docs/DRIVER_GUIDE.md) guides | People using the site |
| [LOCAL_DEVELOPMENT](docs/LOCAL_DEVELOPMENT.md), [TESTING](docs/TESTING.md) | Working on the code |
| [HOSTINGER](docs/HOSTINGER_DEPLOYMENT.md), [STRIPE](docs/STRIPE_SETUP.md), [MAPS](docs/MAP_SETUP.md), [SMTP](docs/SMTP_SETUP.md) | Going live |
| [SECURITY](docs/SECURITY.md), [BACKUP](docs/BACKUP_AND_RESTORE.md), [MAINTENANCE](docs/MAINTENANCE.md), [TROUBLESHOOTING](docs/TROUBLESHOOTING.md) | Keeping it healthy |
