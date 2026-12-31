# Architecture

## What the hosting allows

Checked on the Hostinger Business account on 31 December 2026.

| Question | Finding | Effect |
|---|---|---|
| PHP | 7.3 to 8.5 available, 8.3 in use | Laravel 13 runs |
| Limits | 512 MB memory, 256 MB uploads, 300 s | Plenty |
| Blocked functions | `exec`, `proc_open`, `symlink`, `popen` and others are off by default | Scheduled jobs run inside PHP. `storage:link` is not used |
| Database | MySQL, 3 GB per database | Fits |
| SSH | Available, off | Optional. Steps without it are included |
| Cron | Available, already used by other sites | One entry runs everything |
| Node.js | Seven Node sites already share 120 processes. Hostinger says a Next.js app uses 10 to 11 | An eighth would risk 503 errors on all of them |
| WebSockets | Incoming connections are not supported | Polling |

## Decisions

**Laravel, not Next.js.** PHP needs no permanent process, so this shop cannot starve your other sites or be starved by them.

**React as static files.** Vite builds it on your computer. The server only sends files, and Laravel fills in titles and descriptions for link previews.

**Polling, not WebSockets or server-sent events.** Tracking asks for a small update every 5 seconds while the driver is moving and every 12 seconds otherwise. It stops while the tab is hidden. An open event stream would hold one of the plan's 60 entry processes per viewer. If you outgrow this, replace `usePoll` in `resources/js/pages/Track.tsx` with a hosted service such as Pusher or Ably. Nothing else changes.

**Stripe Checkout, not card fields on the site.** Card numbers never touch this server, and Apple Pay and Google Pay come with it.

**Prices only on the server.** `CartService::price()` is the single place totals are calculated. The cart, the quote and the order all use it.

**One door for order changes.** `OrderFlow` and `Dispatch` write status, history, stock, points and messages together.

## Map of the code

```
app/Services/        the business rules
  CartService        carts, prices, promo codes
  Checkout           address, slot, stock, order creation
  Payments, StripeGateway
  OrderFlow          kitchen steps, cancellation, messages
  Dispatch           drivers, GPS, PIN, suggestions, arrival time
  Loyalty            points, tiers, passport
  Geo, Schedule, Settings, Images
app/Http/Controllers thin: validate, call a service, return JSON
app/Notifications    emails and in-app messages
routes/web.php       shop, account and driver API, plus the page shell
routes/admin.php     admin API
routes/console.php   scheduled jobs
resources/js/pages   shop, account, driver
resources/js/admin   admin panel
resources/js/components, lib
```

## An order's life

```
card: pending_payment -> payment_confirmed -> baking -> packing -> ready
cash: received ------------------------------^
ready -> driver_assigned -> picked_up -> on_the_way -> arriving -> delivered
any open state -> cancelled
```

A driver may accept while the order is baking. The delivery then has a driver, but the order's own status stays with the kitchen until it is ready.
