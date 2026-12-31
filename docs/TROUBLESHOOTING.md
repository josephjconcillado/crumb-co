# Troubleshooting

Look in `app/storage/logs/laravel-DATE.log` first.

| Problem | Likely cause | Fix |
|---|---|---|
| Error 500 on every page | `.env` missing, no `APP_KEY`, or wrong PHP version | Check all three, then `php artisan config:cache` |
| Error 500 after an update | Migrations not run | `php artisan migrate --force` |
| Page loads without styling | `public_html/build` not uploaded | Upload it again |
| `.env` change ignored | Settings are cached | `php artisan config:cache` |
| Paid order stays Unpaid | Webhook secret wrong, or endpoint missing | Stripe, Webhooks: read the response. 400 means the secret is wrong |
| Paid order was refunded automatically | The payment finished after the order had expired | Expected. Ask the customer to order again |
| No emails | Cron job missing, or SMTP wrong | [SMTP_SETUP](SMTP_SETUP.md) |
| "We could not find that address" for all | The address service refuses or is down | Customers can place the pin. Check the log and `GEOCODER_EMAIL` |
| Map is plain beige | Map style did not load | Open `MAP_STYLE_URL` in a browser. Pins still work |
| Dashed straight line | No route service | [MAP_SETUP](MAP_SETUP.md) |
| Driver not on the map | Sharing off, screen locked, or permission blocked | Driver: Start sharing, keep the page open |
| "Location is blocked" | Permission refused | Phone settings, browser, location, allow. The site must use HTTPS |
| Soonest delivery not offered | Closed, or closing within the baking time | Delivery setup, Opening hours |
| Error 419 | Session expired | Reload. If constant, check `APP_URL` and `SESSION_SECURE_COOKIE` |
| Error 503 | The plan's process limit, shared with your Node.js sites | hPanel, Resources usage |
| Picture will not upload | Over 10 MB or not JPG, PNG or WebP | Export it again |
| `proc_open` error | Hostinger blocks it | Do not use `Schedule::command()`. Use `Schedule::call()` |
