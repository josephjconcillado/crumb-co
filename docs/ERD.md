# Entity relationships

Taken from the foreign keys in the database. GitHub draws these diagrams. `||--o{` means one to many, `||--o|` one to one at most.

## People and rewards

```mermaid
erDiagram
  loyalty_accounts ||--o{ loyalty_transactions : loyalty_account_id
  orders ||--o{ loyalty_transactions : order_id
  orders ||--o{ reviews : order_id
  products ||--o{ favorites : product_id
  products ||--o{ reviews : product_id
  roles ||--o{ users : role_id
  users ||--o{ addresses : user_id
  users ||--o{ customer_profiles : referred_by
  users ||--o| customer_profiles : user_id
  users ||--o{ favorites : user_id
  users ||--o| loyalty_accounts : user_id
  users ||--o{ reviews : user_id
```

## Menu and cart

```mermaid
erDiagram
  carts ||--o{ cart_items : cart_id
  cart_items ||--o{ cookie_box_items : cart_item_id
  cookie_boxes ||--o{ cart_items : cookie_box_id
  discount_codes ||--o{ carts : discount_code_id
  order_items ||--o{ cookie_box_items : order_item_id
  products ||--o{ cookie_box_items : product_id
  products ||--o| inventory : product_id
  products ||--o{ product_images : product_id
  products ||--o{ product_variants : product_id
  products ||--o{ weekly_specials : product_id
  product_categories ||--o{ products : category_id
  product_variants ||--o{ cart_items : variant_id
  users ||--o| carts : user_id
  users ||--o{ discount_codes : user_id
```

## Orders and delivery

```mermaid
erDiagram
  carts ||--o{ orders : cart_id
  cookie_boxes ||--o{ order_items : cookie_box_id
  deliveries ||--o{ delivery_assignments : delivery_id
  deliveries ||--o{ driver_locations : delivery_id
  delivery_slots ||--o{ orders : delivery_slot_id
  delivery_zones ||--o{ driver_profiles : home_zone_id
  delivery_zones ||--o{ orders : delivery_zone_id
  discount_codes ||--o{ orders : discount_code_id
  orders ||--o| deliveries : order_id
  orders ||--o{ delivery_status_history : order_id
  orders ||--o| gift_messages : order_id
  orders ||--o{ order_items : order_id
  orders ||--o| payments : order_id
  payments ||--o{ payment_transactions : payment_id
  products ||--o{ order_items : product_id
  product_variants ||--o{ order_items : variant_id
  users ||--o{ deliveries : driver_id
  users ||--o{ delivery_assignments : assigned_by
  users ||--o{ delivery_assignments : driver_id
  users ||--o{ delivery_status_history : actor_id
  users ||--o{ driver_locations : driver_id
  users ||--o| driver_profiles : user_id
  users ||--o{ orders : user_id
```

Tables without foreign keys: `business_settings`, `order_sequences`, `newsletter_subscribers`, `notifications`, `sessions`, `cache`, `jobs`, `password_reset_tokens`. `audit_logs` links to `users`.
