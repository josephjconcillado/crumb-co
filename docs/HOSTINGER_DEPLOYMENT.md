# Hostinger deployment

For Business web hosting. Replace `u123456789` and `shop.example.com` with yours.

```
domains/shop.example.com/
  app/            private code and .env
  public_html/    the only folder visitors can reach
```

## 1. Build on your computer

```bash
php artisan test
bash scripts/package.sh
```

This creates `release/crumb-release.zip`.

## 2. Create the website

In hPanel: Websites, Add website, **Custom PHP/HTML website** (not Node.js). Choose your domain or a subdomain. Under PHP Configuration pick **8.3** or newer. Under SSL, install the free certificate and turn on Force HTTPS.

If the domain is registered elsewhere, point its nameservers or A record to the values hPanel shows.

## 3. Create the database

hPanel, Databases, MySQL Databases. Note the full names, such as `u123456789_crumb`. Use a long password without quotes or `#`.

## 4. Upload

In File Manager, open `domains/shop.example.com`, upload the zip **there, not inside public_html**, and extract it. It fills `app` and `public_html`. If hPanel left a `default.php` in `public_html`, delete it. Delete the zip.

## 5. Configure

Copy `app/.env.example` to `app/.env` and set:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://shop.example.com
APP_KEY=
DB_HOST=127.0.0.1
DB_DATABASE=u123456789_crumb
DB_USERNAME=u123456789_crumb
DB_PASSWORD="..."
SESSION_SECURE_COOKIE=true
MAIL_MAILER=smtp
ADMIN_EMAIL=you@example.com
ADMIN_PASSWORD="a long temporary password"
```

Create the key on your computer with `php artisan key:generate --show` and paste it in. Keep a copy: without it, sessions and encrypted data cannot be read. Then add [SMTP](SMTP_SETUP.md), [Stripe](STRIPE_SETUP.md) and [map](MAP_SETUP.md) values.

## 6. Set up the database

**With SSH** (hPanel, Advanced, SSH Access, Enable):

```bash
ssh -p 65002 u123456789@YOUR_SERVER_IP
cd ~/domains/shop.example.com/app
P=/opt/alt/php83/usr/bin/php     # plain "php" is 8.2 on this plan, which is too old
$P artisan migrate --force
$P artisan db:seed --class=ProductionSeeder --force
$P artisan config:cache && $P artisan route:cache && $P artisan view:cache
```

**Without SSH:** hPanel, Advanced, Cron Jobs. Create a job for each line below, run every minute, wait for its output, then **delete it** before creating the next.

```
/opt/alt/php83/usr/bin/php /home/u123456789/domains/shop.example.com/app/artisan migrate --force
/opt/alt/php83/usr/bin/php /home/u123456789/domains/shop.example.com/app/artisan db:seed --class=ProductionSeeder --force
/opt/alt/php83/usr/bin/php /home/u123456789/domains/shop.example.com/app/artisan config:cache
```

Want the sample menu to edit? Also run `db:seed --class=MenuSeeder --force`. Every recipe and allergen in it is an example.

Now remove `ADMIN_PASSWORD` from `.env`, run `config:cache` again, log in at `/login` and change your password at once: `/forgot-password` works once email does.

## 7. Add the one permanent cron job

Every minute (`* * * * *`):

```
/opt/alt/php83/usr/bin/php /home/u123456789/domains/shop.example.com/app/artisan schedule:run
```

Without it, no email is sent and unpaid orders keep their stock.

## 8. Check it live

- [ ] `https://shop.example.com/up` shows the application is up
- [ ] `https://shop.example.com/app/.env` and `/.env` show no settings
- [ ] Admin: bakery address, zone centres, hours, tax, contact details
- [ ] A Stripe **test** payment turns "New, paid" within a few seconds
- [ ] The confirmation email arrives, and its tracking link opens
- [ ] A driver on a real phone can share location
- [ ] Switch Stripe to live keys, place one small real order and refund it

## Automatic updates from GitHub

Every push to `main` goes live by itself, usually within two minutes. A cron job runs `auto-deploy.sh` each minute. It costs almost nothing when there is no new commit.

What it does with a new commit:

1. Downloads and builds it in `app-next`, beside the live site.
2. Runs database migrations.
3. Swaps it in, then asks the site for `/up` and the homepage data.
4. If any step fails, the previous version stays or comes back. It does not try that commit again.

Your `.env`, uploads and logs are kept. Tests do not run on the server, so run `php artisan test` before you push.

**See what happened:** open `deploy.log`, next to `app`, in File Manager.
**Try a failed commit again:** delete the file `.deploy-failed`.
**Pause it:** delete the auto-deploy cron job in hPanel.
**Undo an update:** `git revert HEAD && git push`. Migrations are not undone, so back up first if an update changes the database.
**Private repository:** create an SSH key on the server, add it to GitHub as a read-only deploy key, and set `REPO=git@github.com:owner/name.git` at the start of the cron command.

**Set it up on a new site:** put `scripts/auto-deploy.sh` next to `app` and `public_html`. `app` must be a Git clone. Add this cron job, every minute:

```
/bin/bash /home/u123456789/domains/shop.example.com/auto-deploy.sh
```

**If you rename the website in hPanel:** its folder moves too. Change the folder in both cron jobs to the new name. The updater then rebuilds the settings and `APP_URL` by itself within a minute. Until then every page shows error 500.

Anyone who can push to `main` can change the live site and run code on the server. Turn on two-factor login on GitHub, and give push access only to people you trust.

The built-in GitHub deployment in hPanel is not used. It copies the whole repository into `public_html`, which would publish the source code and overwrite `index.php`.

## Updating from a zip

Build, back up ([BACKUP_AND_RESTORE](BACKUP_AND_RESTORE.md)), then replace everything **except** `app/.env`, `app/storage` and `public_html/uploads`. Run `migrate --force`, then `config:cache`, `route:cache` and `view:cache`.

After any `.env` edit, run `config:cache` again or the change is ignored.
