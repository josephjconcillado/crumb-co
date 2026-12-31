# Stripe setup

Without a key, the shop hides card payments and offers cash on delivery only.

1. In the Stripe Dashboard, stay in **test mode**. Developers, API keys: copy the secret key (`sk_test_...`).
2. Developers, Webhooks, Add endpoint: `https://shop.example.com/webhooks/stripe`. Select:
   - `checkout.session.completed`
   - `checkout.session.async_payment_succeeded`
   - `checkout.session.async_payment_failed`
   - `checkout.session.expired`
   - `charge.refunded`
3. Copy the signing secret (`whsec_...`).
4. In `app/.env`:

```dotenv
STRIPE_SECRET=sk_test_...
STRIPE_WEBHOOK_SECRET=whsec_...
```

5. Run `php artisan config:cache`. Admin, Settings, Connections should say Connected twice.

**Apple Pay and Google Pay:** turn them on under Settings, Payment methods. They appear on Stripe's page on devices that support them.

**Test cards:** `4242 4242 4242 4242` succeeds, `4000 0000 0000 9995` is declined. Any future date and CVC.

**On your computer:**

```bash
stripe listen --forward-to localhost:8000/webhooks/stripe   # prints a whsec_ for .env
```

**Go live:** repeat steps 1 to 5 with live mode on. Live mode has its own keys and its own webhook secret.

Refund from the order page in the admin panel. Refunds made in the Stripe Dashboard are picked up too.
