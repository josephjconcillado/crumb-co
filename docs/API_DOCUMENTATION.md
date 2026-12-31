# API

JSON over HTTPS under `/api`. Made for this site's own pages: login is a session cookie, not a token.

- Send `Accept: application/json`.
- For POST, PUT, PATCH and DELETE, copy the `XSRF-TOKEN` cookie, decoded, into an `X-XSRF-TOKEN` header. `GET /api/boot` sets it.
- Money is in cents. Dates are ISO 8601.
- Errors: `{"message": "...", "errors": {"field": ["..."]}}`. 401 log in, 403 wrong role, 404 not found, 419 token expired, 422 invalid, 429 slow down.
- Limits per minute: 240 in general, 30 for quotes, 12 for checkout, codes and account forms, 6 logins per email.

## Shop

| Method | Path | Notes |
|---|---|---|
| GET | `/api/boot` | Settings, categories, current user |
| GET | `/api/boxes` | Box sizes and cookies |
| GET | `/api/cart` | Current cart |
| POST | `/api/cart/boxes` | Add a box: box_id, contents[{product_id, quantity}], gift_note |
| POST | `/api/cart/code` | Apply a code, or null to remove |
| POST | `/api/cart/items` | Add: variant_id, quantity |
| PATCH | `/api/cart/items/{item}` | Change quantity. 0 removes |
| POST | `/api/checkout` | Place the order. Needs idempotency_key (UUID) |
| POST | `/api/checkout/quote` | Address to zone, fee, times and price |
| GET | `/api/home` | Homepage data |
| POST | `/api/newsletter` |  |
| GET | `/api/products` | List. Query: q, category, max, available, tag, sort |
| POST | `/api/products/{product}/favorite` |  |
| POST | `/api/products/{product}/reviews` |  |
| GET | `/api/products/{slug}` | One product with reviews |
| POST | `/api/track/resend` | Email the link: number, email |
| GET | `/api/track/{number}` | Full tracking data. Header X-Track-Token |
| GET | `/api/track/{number}/live` | Small update for polling. Header X-Track-Token |

## Log in

| Method | Path | Notes |
|---|---|---|
| POST | `/api/auth/forgot` |  |
| POST | `/api/auth/login` |  |
| POST | `/api/auth/logout` |  |
| POST | `/api/auth/register` |  |
| POST | `/api/auth/reset` |  |
| POST | `/api/auth/verify` |  |

## Customer account

| Method | Path | Notes |
|---|---|---|
| GET | `/api/account` |  |
| POST | `/api/account/addresses` |  |
| PUT | `/api/account/addresses/{id}` |  |
| DELETE | `/api/account/addresses/{id}` |  |
| GET | `/api/account/notifications` |  |
| POST | `/api/account/notifications/read` |  |
| POST | `/api/account/orders/{number}/reorder` |  |
| PUT | `/api/account/password` |  |
| PUT | `/api/account/profile` |  |

## Driver (role: driver)

| Method | Path | Notes |
|---|---|---|
| GET | `/api/driver` |  |
| POST | `/api/driver/deliveries/{id}/accept` |  |
| POST | `/api/driver/deliveries/{id}/decline` |  |
| POST | `/api/driver/deliveries/{id}/location` |  |
| POST | `/api/driver/deliveries/{id}/problem` |  |
| POST | `/api/driver/deliveries/{id}/step` |  |
| POST | `/api/driver/online` |  |
| POST | `/api/driver/profile` |  |

`step` takes `status`: at_pickup, picked_up, on_the_way, arriving or delivered (with `pin`).
`location` takes `lat`, `lng`, and optionally `heading` and `accuracy`. It answers 409 when the delivery is not active.

## Admin (role: admin)

| Method | Path | Notes |
|---|---|---|
| GET | `/api/admin/audit` |  |
| GET | `/api/admin/customers` |  |
| GET | `/api/admin/customers/{user}` |  |
| PUT | `/api/admin/customers/{user}` |  |
| POST | `/api/admin/customers/{user}/points` |  |
| GET | `/api/admin/dashboard` |  |
| GET | `/api/admin/deliveries` |  |
| POST | `/api/admin/deliveries/{delivery}/assign` |  |
| POST | `/api/admin/deliveries/{delivery}/resolve` |  |
| POST | `/api/admin/deliveries/{delivery}/status` |  |
| GET | `/api/admin/deliveries/{delivery}/suggestions` |  |
| POST | `/api/admin/deliveries/{delivery}/unassign` |  |
| GET | `/api/admin/dispatch` |  |
| GET | `/api/admin/drivers` |  |
| POST | `/api/admin/drivers` |  |
| PUT | `/api/admin/drivers/{id}` |  |
| DELETE | `/api/admin/images/{image}` |  |
| POST | `/api/admin/images/{image}/first` |  |
| GET | `/api/admin/lists/{type}` |  |
| POST | `/api/admin/lists/{type}` |  |
| PUT | `/api/admin/lists/{type}/{id}` |  |
| DELETE | `/api/admin/lists/{type}/{id}` |  |
| GET | `/api/admin/orders` |  |
| GET | `/api/admin/orders/{order}` |  |
| POST | `/api/admin/orders/{order}/cancel` |  |
| POST | `/api/admin/orders/{order}/refund` |  |
| POST | `/api/admin/orders/{order}/step` |  |
| GET | `/api/admin/products` |  |
| POST | `/api/admin/products` |  |
| PUT | `/api/admin/products/{id}` |  |
| DELETE | `/api/admin/products/{product}` |  |
| POST | `/api/admin/products/{product}/images` |  |
| GET | `/api/admin/reviews` |  |
| POST | `/api/admin/reviews/{review}` |  |
| GET | `/api/admin/settings` |  |
| PUT | `/api/admin/settings` |  |
| POST | `/api/admin/settings/logo` |  |

`lists/{type}` is one of categories, boxes, zones, slots, codes, specials. Fields and rules: `ShopSettingsController::types()`.

## Stripe

| Method | Path | Notes |
|---|---|---|
| POST | `/webhooks/stripe` |  |

No login. Stripe's signature is the proof.

## Example

```bash
curl -c jar -s https://shop.example.com/api/boot > /dev/null
T=$(grep XSRF jar | awk '{print $7}' | python3 -c "import sys,urllib.parse;print(urllib.parse.unquote(sys.stdin.read().strip()))")
curl -b jar -c jar -H "X-XSRF-TOKEN: $T" -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"variant_id":1,"quantity":2}' https://shop.example.com/api/cart/items
```
