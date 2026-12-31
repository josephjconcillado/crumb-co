# Email setup

For a Hostinger mailbox:

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=hello@example.com
MAIL_PASSWORD="mailbox password"
MAIL_FROM_ADDRESS=hello@example.com
MAIL_FROM_NAME="CRUMB & CO."
```

For another provider on port 587, use `MAIL_SCHEME=smtp`. The From address must be one your provider lets you send from.

Test it:

```bash
php artisan config:cache
php artisan tinker --execute="Mail::raw('It works', fn (\$m) => \$m->to('you@example.com')->subject('Test'));"
```

Nothing arriving for orders, but this test works? The cron job is missing. In spam? Set up SPF, DKIM and DMARC under hPanel, Emails, and check your mailbox's daily sending limit.

Failed messages: `php artisan queue:failed`, then `php artisan queue:retry all`.
