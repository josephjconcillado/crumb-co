# Testing

```bash
php artisan test                      # 48 tests, about 5 seconds
php artisan test --filter=CheckoutTest
npm run typecheck
```

These use the `crumb_test` database and erase it. They never touch `crumb`.

## Browser tests

```bash
npx playwright install chromium
php artisan migrate:fresh --seed
php artisan cache:clear
PHP_CLI_SERVER_WORKERS=6 php artisan serve --no-reload    # leave running
npm run test:e2e                                          # second terminal
```

Set `SHOTS=./shots` to save pictures along the way.

| File | Covers |
|---|---|
| `Unit/PricingTest` | Discounts, free delivery, points, distance left on a route |
| `Feature/ShopTest` | Catalogue, cart, stock, boxes, promo codes |
| `Feature/CheckoutTest` | Orders, Stripe messages, refunds, slots, gifts, points |
| `Feature/DeliveryTest` | Dispatch, GPS rules, PIN, tracking privacy, GPS deletion |
| `Feature/AccountAndAdminTest` | Accounts, permissions, admin work, reviews |
| `e2e/order.spec.ts` | One order through three browsers; no sideways scrolling at 320 to 1440 px, measured while scrolling each page; box builder by keyboard |

Stripe's servers are replaced by `tests/Support/FakeStripe.php`. Signature checking stays real.

## By hand before launch

A Stripe test payment, a real email, a real phone driving a real route, and a screen reader on checkout.
