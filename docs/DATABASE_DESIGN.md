# Database design

MySQL or MariaDB with InnoDB. The migrations in `database/migrations` are the source of truth. See [ERD](ERD.md) for relationships.

## Rules

- Money is whole cents, never decimals.
- Orders copy names and prices, so later menu changes never alter history.
- Products are hidden, not erased (`deleted_at`), because orders refer to them.
- Business settings are JSON rows in `business_settings`. Defaults are in `Settings::DEFAULTS`.

## Uniqueness that prevents mistakes

| Constraint | Prevents |
|---|---|
| `orders.idempotency_key` | Two orders from one checkout |
| `payment_transactions.provider_ref` | Recording a Stripe event twice |
| `payments.order_id`, `deliveries.order_id` | Two payments or deliveries for an order |
| `loyalty_transactions.unique_key` | Awarding points twice |
| `carts.user_id` | Two carts for a customer |
| `reviews (product_id, user_id)` | Several reviews of one cookie |

## Indexes

| Index | Used by |
|---|---|
| `orders(status)`, `orders(created_at, status)` | Admin lists, scheduled jobs |
| `orders(delivery_slot_id, window_start)` | Counting places left in a slot |
| `orders(email)` | Code limits, tracking link |
| `deliveries(driver_id, status)` | Driver app, dispatch |
| `driver_locations(delivery_id, id)` | Latest position |
| `driver_locations(recorded_at)` | Deleting old GPS |
| `products(is_active, category_id)` | Shop |

## Locks

Checkout locks in this order: cart, slot, discount code, stock rows by product number, order sequence. Keep that order in new code to avoid deadlocks. Accepting a delivery and changing its status lock the `deliveries` row.

## Retention

GPS points: 48 hours, adjustable. Guest carts: 60 days. Sessions: 8 days. Orders: kept.
