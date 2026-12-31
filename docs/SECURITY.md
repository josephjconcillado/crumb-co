# Security

| Risk | Protection | Where |
|---|---|---|
| Stolen passwords | bcrypt, 10-character minimum, 6 login tries a minute, other devices logged out on change | `AuthController`, `AppServiceProvider` |
| Wrong person in admin or driver | Role check on every route before any lookup, tested for all of them | `RequireRole` |
| Forged requests | CSRF token on every change | Laravel web middleware |
| SQL injection | Bound parameters everywhere | Eloquent |
| Script injection | React escapes text, plus a content security policy in production | `SecurityHeaders` |
| Changed prices | The server ignores any price from the browser | `CartService` |
| Fake payments | Stripe signature and exact amount checked | `StripeWebhookController`, `Payments` |
| Double charges | Unique keys at the order, Stripe and database level | `Checkout`, `StripeGateway` |
| Dangerous uploads | Size and type checked, picture redrawn as WebP, scripts blocked in the folder | `Images`, `scripts/package.sh` |
| Spying on orders | 48-character random token. A wrong one gives the same answer as a missing order | `TrackController` |
| Guessing a PIN | Locked after 5 tries | `Dispatch` |

## Location privacy

- A driver's position is accepted only for their own delivery while it is active. Anything else is refused.
- Customers see it only between collection and delivery.
- Idle drivers appear on the dispatch map at their home zone, never at a real position.
- Points are deleted after 48 hours by default.
- The driver starts sharing with a button and sees a clear banner while it is on.

## Secret scan, 31 December 2026

Every commit was searched for passwords, API keys, tokens and private keys. None were found. On the live site, `.env`, `.git` and logs could not be opened. Run your own scan with `gitleaks detect`.

## Know these limits

- A push to `main` runs on the server. Protect the GitHub account with two-factor login.
- Anyone with a tracking link can see that order's address and PIN. The emails and pages say to keep it private.
- Customers can move the map pin, which decides the zone and fee. Compare address and pin if something looks odd.
- Administrators have full access. There is no two-factor login. Use a long unique password.
- The activity log records admin changes. Administrators cannot edit it from the panel, but anyone with database access can.

## If something leaks

Change the key at its source (Stripe, mailbox, database), update `.env`, run `config:cache`. To log everyone out: `php artisan tinker --execute="DB::table('sessions')->truncate();"`

Never commit `.env`. It is in `.gitignore`.
