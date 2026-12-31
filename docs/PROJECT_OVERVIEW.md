# Project overview

One Laravel application serves three experiences: the shop, the driver app at `/driver`, and the admin panel at `/admin`.

## Built and tested

Catalogue, search and filters; product pages; custom box builder; cart (guest and account); checkout with zones, slots, promo codes, points and gifts; cash on delivery; order emails; kitchen workflow; dispatch map, driver suggestions, assign, reassign, unassign; driver app with GPS; customer tracking; PIN delivery; Cookie Passport; rewards; reviews with moderation; Cookie of the Week; admin management of all of it.

## Built, but needs your accounts to prove

| Part | What was tested | What was not |
|---|---|---|
| Stripe | Signature checks, duplicate events, wrong amounts, late payments, refunds, with a stand-in for Stripe's servers | A real payment. Do one in test mode first: [STRIPE_SETUP](STRIPE_SETUP.md) |
| Address lookup | Parsing and caching, with a stand-in response | A live lookup |
| Road routes | The straight-line estimate | OpenRouteService and OSRM calls |
| Email | Which messages are sent, and to whom | Delivery through your mailbox |
| Hostinger | A production build with `exec`, `proc_open` and `symlink` blocked | The real account |
| Driver GPS | Simulated positions in Chrome | A phone on the road |

## Not built

- **Browser push notifications.** Marked optional in the brief. In-app and email messages are in place.
- **Background GPS.** Browsers stop location when the screen locks. This needs a native app. See [DRIVER_GUIDE](DRIVER_GUIDE.md).
- **Editing SMTP and Stripe keys in the admin panel.** Left out on purpose: secrets stay in `.env`. The panel shows whether each is connected.
- **Customer refund request form.** Customers contact the shop, and an administrator refunds from the order page.
- **Saving a gift recipient from checkout.** Recipients are saved under Account, Addresses, and can be picked at checkout.

## Check before you sell

1. Recipes, ingredients, allergens and prices are examples in `database/seeders/MenuSeeder.php`. Replace every one with your own. Allergen errors can hurt people.
2. The product pictures are photographs of similar cookies by other bakers, not yours. Replace them in Admin, Products. When none are left, remove the photo credits page and its footer link.
3. The policy pages and the claims on the homepage and Our Story are drafts. Make them true for your bakery, and have the policies reviewed.
4. The bakery location, zones, fees and hours are examples around downtown Toronto.
5. Tax is one rate on the whole order. In Canada, packs of six or more baked goods can be taxed differently from smaller ones. Ask your accountant.
