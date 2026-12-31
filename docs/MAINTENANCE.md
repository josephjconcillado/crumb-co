# Maintenance

| When | Do |
|---|---|
| Daily | Check stock, late orders and problems on the Today page |
| Weekly | Back up. Schedule the next Cookie of the Week. Approve reviews |
| Monthly | `composer audit`, `npm audit`, `php artisan queue:failed`. Compare Stripe payouts with orders |
| Quarterly | Update packages, practise a restore, remove staff who left |
| Yearly | Review prices, tax, policies and allergens |

## Update packages

```bash
composer update && npm update
php artisan test && npm run build
git add composer.lock package-lock.json && git commit -m "Update packages"
```

Then package and deploy. Read the upgrade guide before moving to a new major version of Laravel, Stripe or MapLibre.

## Scheduled jobs

`php artisan schedule:list` shows them. They are in `routes/console.php`.

| Job | Every |
|---|---|
| Send queued email | Minute |
| Cancel unpaid orders, warn about late ones | 5 minutes |
| Delete old GPS points | Hour |
| Birthday points | Day, 8:05 |
| Remove old carts and sessions | Day, 4:10 |

## Emergency

```bash
php artisan down --secret=choose-a-word   # you can still enter at /choose-a-word
php artisan up
```

To stop orders without closing the site, clear the opening hours and turn off every scheduled time.
