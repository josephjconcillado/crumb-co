# Driver guide

1. Open `/driver` on your phone and log in. Add it to your Home Screen.
2. Switch to **Online**. New deliveries appear with area, distance and pay. You see the full address after you accept.
3. **Accept**, then **Navigate** to the bakery.
4. Tap **I am at the bakery**, then **I have the order**. This works once the kitchen has finished.
5. Tap **Start sharing** and allow location. Then **Start delivery**.
6. At the door, collect cash if it says so. Ask for the PIN and tap **Complete delivery**.

**Your privacy.** Your position is recorded only while you share it during a delivery. The customer sees it from collection to delivery. It is deleted later, normally after 48 hours. Going online does not share it.

**Keep the page open and the screen on.** The app keeps the screen awake where the phone allows it. Phones stop browsers from using GPS when the screen locks or you switch apps, so the customer's map pauses while you are in another navigation app. It continues when you return. Use a phone holder, and never touch the phone while driving.

## For the owner: a native app later

Updates that continue in the background need a native app. Capacitor can wrap this same website and add a background location plugin that sends to `/api/driver/deliveries/{id}/location`. Expect app store accounts, a review, and a written reason for using background location.
