# Features

Each section answers: what, why, how, files, tables, settings, tests, problems, changes. Run one test file with `php artisan test --filter=NAME`.

## Catalogue
- **What and why:** Products with sizes, pictures, allergens and stock, so customers can find and trust what they buy.
- **How:** Stock is counted in cookies per product. A single, a dozen and a custom box all draw from the same number.
- **Files:** `CatalogController`, `Admin/CatalogAdminController`, `Models/Product`, `pages/Shop.tsx`, `pages/Product.tsx`, `admin/Products.tsx`
- **Tables:** `products`, `product_variants`, `product_images`, `product_categories`, `inventory`
- **Configure:** Admin, Products.
- **Test:** `--filter=ShopTest`
- **Troubleshoot:** Product missing? Check "Show in the shop". Sold out with stock left? The size needs more pieces than remain.
- **Change:** Add a column in a new migration, then to `Product::card()`, `types.ts` and the admin form.

## Custom boxes
- **What and why:** Customers fill a tray and see it from above. It raises order size and makes gifts easy.
- **How:** The browser sends product numbers and quantities. The server checks the box is exactly full, everything is allowed in a box and in stock, then prices it: box price plus each cookie's extra charge.
- **Files:** `CartService::addBox`, `pages/Box.tsx`, `components/BoxTray.tsx`
- **Tables:** `cookie_boxes`, `cookie_box_items`
- **Configure:** Admin, Products, Custom box sizes.
- **Test:** `--filter=test_box_must_be_full`
- **Troubleshoot:** A cookie is not listed? Turn on "Allowed in custom boxes".
- **Change:** Grid columns per size are in `COLS` in `BoxTray.tsx`.

## Cart and promo codes
- **What and why:** Keeps choices for 60 days for guests, and for good once logged in.
- **How:** Guests get a random 48-character cookie. Only its hash is stored. Logging in merges the guest cart.
- **Files:** `CartService`, `CartController`, `components/Layout.tsx`, `pages/Simple.tsx`
- **Tables:** `carts`, `cart_items`, `discount_codes`
- **Configure:** Admin, Promotions.
- **Test:** `--filter=ShopTest`
- **Troubleshoot:** The error under the code box says which rule failed.
- **Change:** Add rules in `CartService::codeProblem()`.

## Checkout
- **What and why:** Turns a cart into one order, once.
- **How:** Address to point, point to zone, zone to fee. Inside one database transaction it locks the slot, the code and the stock, calculates the price and creates the order. The browser sends a unique key, so a double click returns the first order.
- **Files:** `Services/Checkout`, `Schedule`, `Geo`, `pages/Checkout.tsx`
- **Tables:** `orders`, `order_items`, `order_sequences`, `gift_messages`, `delivery_zones`, `delivery_slots`
- **Configure:** Admin, Delivery setup and Settings.
- **Test:** `--filter=CheckoutTest`
- **Troubleshoot:** "We do not deliver here yet": check zone centres and radius. No soonest delivery: the shop is closed or closes within the baking time.
- **Change:** Order number format is in `Checkout::place()`.

## Payments
- **What and why:** Takes card payments safely and never trusts the browser about them.
- **How:** An unpaid order holds its stock while the customer is on Stripe. Stripe's signed message confirms it. If the customer returns first, the server asks Stripe directly. After 35 minutes unpaid, the order is cancelled and stock returns. A payment that lands after that is refunded automatically.
- **Files:** `Payments`, `StripeGateway`, `StripeWebhookController`
- **Tables:** `payments`, `payment_transactions`
- **Configure:** [STRIPE_SETUP](STRIPE_SETUP.md)
- **Test:** `--filter=CheckoutTest`
- **Troubleshoot:** Orders stuck on Unpaid: the webhook secret is wrong. See [TROUBLESHOOTING](TROUBLESHOOTING.md).
- **Change:** Another provider needs a class with the same methods as `StripeGateway`.

## Kitchen and Freshness Promise
- **What and why:** Three buttons move an order through baking, packing and ready. The customer sees each step with its time.
- **How:** Steps only move forward. Starting to bake also offers the delivery to online drivers.
- **Files:** `OrderFlow::kitchen`, `admin/Orders.tsx`, `pages/Track.tsx`
- **Tables:** `orders`, `delivery_status_history`
- **Configure:** Baking time in Delivery setup.
- **Test:** `--filter=DeliveryTest`
- **Troubleshoot:** Button missing? The order is unpaid, cancelled or already past that step.
- **Change:** Steps are in `Order::STEPS`, and their wording in `Track.tsx`.

## Dispatch
- **What and why:** Shows bakery, orders and drivers on one map, and suggests who should go.
- **How:** Score = kilometres to the bakery + 5 per open delivery + 3 if the driver's home zone differs. Lowest wins. The administrator can pick anyone. Locking the delivery row means two drivers cannot both accept it.
- **Files:** `Services/Dispatch`, `Admin/DispatchController`, `admin/Dispatch.tsx`
- **Tables:** `deliveries`, `delivery_assignments`, `driver_profiles`
- **Configure:** Driver home zones and pay per zone.
- **Test:** `--filter=test_admin_assigns`
- **Troubleshoot:** No suggestions? No approved driver is online.
- **Change:** Weights are in `Dispatch::suggest()`.

## Live tracking
- **What and why:** The customer follows the box and knows when to be at the door.
- **How:** The driver's browser sends a point about every 5 seconds. The server measures what is left along the route and works out the arrival time. Within 400 m the status becomes "arriving". The customer sees the driver only from collection to delivery.
- **Files:** `Dispatch::locate`, `Dispatch::progress`, `Geo::remaining`, `TrackController`, `components/LiveMap.tsx`
- **Tables:** `driver_locations`, `deliveries`
- **Configure:** [MAP_SETUP](MAP_SETUP.md), and GPS retention in Delivery setup.
- **Test:** `--filter=DeliveryTest`, and the browser test.
- **Troubleshoot:** Marker not moving? The driver must tap Start sharing, keep the page open and allow location.
- **Change:** Timing is in `usePoll` calls. The 400 m is `Dispatch::NEARBY_M`.

## Delivery PIN
- **What and why:** Proves the right person received the box.
- **How:** Four random digits per order. Five wrong tries lock it until an administrator clears it.
- **Files:** `Dispatch::advance`, `pages/Driver.tsx`
- **Tables:** `orders.delivery_pin`, `deliveries.pin_attempts`
- **Configure:** Nothing.
- **Test:** `--filter=test_wrong_pins`
- **Troubleshoot:** Locked? Dispatch, select the delivery, Unlock PIN. An administrator can also complete it, and that is logged.
- **Change:** The limit is in `Dispatch::advance()`.

## Rewards and Cookie Passport
- **What and why:** A stamp for every flavour tried, plus points and badges, to bring people back.
- **How:** Points arrive on delivery. Each award has a unique key, so repeats do nothing. The passport is worked out from delivered orders, so it cannot drift.
- **Files:** `Services/Loyalty`, `pages/Account.tsx`
- **Tables:** `loyalty_accounts`, `loyalty_transactions`, `customer_profiles`
- **Configure:** Admin, Settings, Rewards.
- **Test:** `--filter=test_birthday`, `--filter=test_gift_order_with_points`
- **Troubleshoot:** No points? The order is not delivered yet, or it was placed as a guest.
- **Change:** Add badges in `Loyalty::passport()`.

## Gifts and Surprise Six
- **What and why:** Send cookies to someone else, or let the bakers choose.
- **How:** A gift adds a recipient, card, packaging and optional hidden sender. Surprise products show an allergy warning on the product page and again before payment.
- **Files:** `pages/Checkout.tsx`, `Services/Checkout`
- **Tables:** `gift_messages`, `products.is_surprise`
- **Configure:** Packaging in Settings.
- **Test:** `--filter=test_gift_order_with_points`
- **Troubleshoot:** Hidden sender: the name is hidden from the card only. The kitchen must leave it off.
- **Change:** Add packaging in the `packaging` setting.

## Cookie of the Week
- **What and why:** One discounted cookie with a countdown on the homepage.
- **How:** The special running now is found by date, and its discount applies everywhere that product is priced.
- **Files:** `Models/WeeklySpecial`, `pages/Home.tsx`, `admin/Settings.tsx`
- **Tables:** `weekly_specials`
- **Configure:** Admin, Promotions. Schedule several ahead.
- **Test:** `--filter=test_cart_totals`
- **Troubleshoot:** Not showing? Check its dates.
- **Change:** Custom boxes ignore this discount. That is in `CartService::price()`.

## Notifications
- **What and why:** Tells customers, drivers and administrators what changed.
- **How:** In-app messages are saved at once. Email waits for the scheduled job, up to a minute.
- **Files:** `Notifications/*`, `resources/views/mail/order.blade.php`
- **Tables:** `notifications`, `jobs`, `failed_jobs`
- **Configure:** [SMTP_SETUP](SMTP_SETUP.md). Which events send email is in `OrderUpdate::COPY`.
- **Test:** `--filter=test_cash_order`
- **Troubleshoot:** `php artisan queue:failed`
- **Change:** Edit `OrderUpdate::COPY`.
