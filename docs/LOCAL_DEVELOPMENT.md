# Local development

## Database

```sql
CREATE DATABASE crumb; CREATE DATABASE crumb_test;
CREATE USER 'crumb'@'127.0.0.1' IDENTIFIED BY 'choose-one';
GRANT ALL ON crumb.* TO 'crumb'@'127.0.0.1'; GRANT ALL ON crumb_test.* TO 'crumb'@'127.0.0.1';
```

Put the password in `.env`, then follow the README.

## Every day

```bash
npm run dev                 # live reload; keep php artisan serve running too
php artisan schedule:work   # emails and timed jobs
php artisan migrate:fresh --seed   # erase the local database and start over
npm run typecheck
```

On Windows, run `scripts/package.sh` from Git Bash or WSL.

Emails go to `storage/logs/laravel-DATE.log` while `MAIL_MAILER=log`.

## Try the full journey

1. Order as a guest in a private window. If address lookup fails, tap the map.
2. In a second browser, log in as the administrator. Open the order: Start baking, Start packing, Mark ready.
3. In a third, log in as the driver. Go online, accept, and follow the buttons. In Chrome developer tools, Sensors lets you fake a position.
4. The PIN is on the customer's tracking page.

Phones only share location over HTTPS. `localhost` is allowed on the same computer. To test on a real phone, use a tunnel such as `cloudflared tunnel --url http://localhost:8000`.

## Add an endpoint

Validate in a controller, put the rule in a service, add the route, add a test. New routes under `admin` and `driver` are covered automatically by the test that checks outsiders are refused.
