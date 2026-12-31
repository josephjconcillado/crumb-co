# Backup and restore

Three things matter: the database, `app/.env` and `public_html/uploads`. The code can be rebuilt from Git.

Hostinger makes its own backups (hPanel, Files, Backups). Keep your own as well, somewhere else.

## Back up

```bash
cd ~/domains/shop.example.com
D=$(date +%F)
mysqldump --single-transaction --no-tablespaces -h 127.0.0.1 -u u123456789_crumb -p u123456789_crumb | gzip > ~/crumb-$D.sql.gz
tar czf ~/crumb-files-$D.tar.gz app/.env public_html/uploads
```

Download both and delete them from the server. They hold customer details and secrets. Without SSH, use phpMyAdmin, Export, and download the files in File Manager.

Do this weekly, and before every update.

## Restore

```bash
cd ~/domains/shop.example.com/app
php artisan down
gunzip < ~/crumb-2026-01-31.sql.gz | mysql -h 127.0.0.1 -u u123456789_crumb -p u123456789_crumb
tar xzf ~/crumb-files-2026-01-31.tar.gz -C ..
php artisan migrate --force && php artisan cache:clear && php artisan config:cache
php artisan up
```

This replaces every order made since the backup. Compare with Stripe afterwards.

Practise a restore on your own computer before you need one.
