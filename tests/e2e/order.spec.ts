import { expect, test, type Browser, type Page } from '@playwright/test';

const phone = { width: 390, height: 844 }, desk = { width: 1440, height: 900 }; const SHOTS = process.env.SHOTS;
const shot = async (p: Page, n: string) => { if (SHOTS) { await p.waitForTimeout(900); await p.screenshot({ path: `${SHOTS}/${n}.png` }); } };
async function login(b: Browser, who: string, viewport: { width: number; height: number }, extra = {}) {
  const c = await b.newContext({ viewport, ...extra }); const p = await c.newPage(); await p.goto('/login'); await p.getByLabel('Email', { exact: true }).fill(`${who}@crumb.test`); await p.getByLabel('Password').fill('cookies-local'); await p.locator('main').getByRole('button', { name: 'Log in' }).click();
  await p.waitForURL(who.startsWith('admin') ? '**/admin' : who.startsWith('driver') ? '**/driver' : '**/account'); return { c, p };
}

test('an order travels from the shop to the door', async ({ browser }) => {
  // 1. A guest buys cookies on a phone
  const guest = await browser.newContext({ viewport: phone }); const g = await guest.newPage(); const errors: string[] = []; g.on('pageerror', (e) => errors.push(String(e)));
  await g.goto('/shop/brown-butter-classic'); await g.getByRole('button', { name: 'One more Brown Butter Classic' }).click(); await g.getByRole('button', { name: /^Add to cart/ }).click(); await expect(g.getByRole('dialog')).toContainText('Brown Butter Classic'); await shot(g, 'cart');
  await g.goto('/box?size=6'); for (let i = 0; i < 6; i++) await g.getByRole('button', { name: 'Add Midnight Fudge' }).click(); await g.getByRole('button', { name: /^Add to cart/ }).last().click(); await g.getByRole('button', { name: 'Check out' }).click();
  await g.getByLabel('Full name').fill('Ana Reyes'); await g.getByLabel('Email', { exact: true }).fill('ana@example.com'); await g.getByLabel('Phone').fill('416-555-0199'); await g.getByLabel('Street address').fill('100 Queen St W'); await g.getByLabel('City').fill('Toronto'); await g.getByLabel('Postal code').fill('M5H 2N2'); await g.getByLabel(/Instructions/).fill('Buzz 204');
  await g.getByRole('button', { name: 'Check delivery' }).click();
  const map = g.getByRole('region', { name: /Delivery location/ }); await expect(map).toBeVisible({ timeout: 20_000 });
  if (await g.getByText('We could not find that address').isVisible()) { await g.waitForTimeout(1500); await map.click({ position: { x: 190, y: 120 } }); }
  await expect(g.getByText('We deliver here.')).toBeVisible({ timeout: 15_000 }); expect(await g.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBe(0); await shot(g, 'checkout');
  await g.getByRole('button', { name: /^\d.* to \d/ }).first().click(); await g.getByRole('button', { name: /Cash on delivery/ }).click(); await g.getByLabel(/allergen information/).check(); await g.getByRole('button', { name: /^Place order/ }).click();
  // 2. The confirmation page opens with a private link and a PIN
  await g.waitForURL(/\/track\/CRUMB-\d{4}-\d{6}\?t=/); await expect(g.getByRole('heading', { name: 'We have your order' })).toBeVisible(); const number = g.url().match(/CRUMB-\d{4}-\d{6}/)![0]; const pin = (await g.getByTestId('pin').textContent())!;
  // 3. The administrator sees it and runs the kitchen
  const { p: a } = await login(browser, 'admin', desk); await a.goto('/admin/orders'); await a.getByRole('link', { name: number }).click(); for (const s of ['Start baking', 'Start packing', 'Mark ready for pickup']) { await a.getByRole('button', { name: s }).click(); } await expect(a.getByText('Ready', { exact: true }).first()).toBeVisible(); await shot(a, 'admin-order');
  await expect(g.getByRole('heading', { name: 'Boxed and ready' })).toBeVisible({ timeout: 20_000 });
  // 4. A driver accepts and shares location
  const { c: dc, p: d } = await login(browser, 'driver', phone, { geolocation: { latitude: 43.6640, longitude: -79.4100 }, permissions: ['geolocation'] }); await d.getByRole('switch').click(); await expect(d.getByText(number)).toBeVisible(); await shot(d, 'driver-offer'); await d.getByRole('listitem').filter({ hasText: number }).getByRole('button', { name: 'Accept' }).click();
  await expect(d.getByRole('heading', { name: 'Go to the bakery' })).toBeVisible(); await d.getByRole('button', { name: 'I am at the bakery' }).click(); await d.getByRole('button', { name: 'I have the order' }).click(); await d.getByRole('button', { name: 'Start delivery' }).click(); await d.getByRole('button', { name: 'Start sharing' }).click(); await expect(d.getByText(/Last sent at/)).toBeVisible({ timeout: 15_000 });
  // 5. The customer watches the driver move
  await expect(g.getByRole('heading', { name: 'On the way to you' })).toBeVisible({ timeout: 20_000 }); await expect(g.getByRole('region', { name: 'Delivery map' }).getByLabel('Your driver')).toBeVisible({ timeout: 15_000 });
  const far = await g.getByText('Distance left').locator('xpath=following-sibling::dd').textContent(); await dc.setGeolocation({ latitude: 43.6600, longitude: -79.4050 }); await expect(g.getByText('Distance left').locator('xpath=following-sibling::dd')).not.toHaveText(far!, { timeout: 20_000 });
  expect(await g.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBe(0);
  if (SHOTS) { await g.waitForTimeout(4500); await shot(g, 'track-phone'); await a.goto('/admin/dispatch'); await a.getByText(number).first().click(); await a.waitForTimeout(1500); await shot(a, 'dispatch'); const w = await guest.newPage(); await w.setViewportSize(desk); await w.goto(g.url()); await w.waitForTimeout(3000); await shot(w, 'track-desk'); await shot(d, 'driver-job'); }
  // 6. The wrong PIN is refused, the right one completes the delivery
  await d.getByLabel(/delivery PIN/).fill(pin === '0000' ? '1111' : '0000'); await d.getByRole('button', { name: 'Complete delivery' }).click(); await expect(d.getByText(/does not match/)).toBeVisible(); await d.getByLabel(/delivery PIN/).fill(pin); await d.getByRole('button', { name: 'Complete delivery' }).click(); await expect(d.getByText('Your location is not being recorded.')).toBeVisible();
  await expect(g.getByRole('heading', { name: 'Delivered. Enjoy.' })).toBeVisible({ timeout: 20_000 }); await expect(g.getByRole('region', { name: 'Delivery map' }).getByLabel('Your driver')).toHaveCount(0); expect(errors).toEqual([]);
});

// Scrolls the whole page while measuring: some pictures turn as you scroll, so the top of the page alone proves nothing.
const widest = (p: Page) => p.evaluate(async () => { const d = document.documentElement; let max = 0; for (let y = 0; ; y += 300) { window.scrollTo({ top: y, behavior: 'instant' }); await new Promise((r) => setTimeout(r, 50)); max = Math.max(max, d.scrollWidth - d.clientWidth); if (y + innerHeight >= d.scrollHeight) return max; } });

test('no page scrolls sideways on any screen size', async ({ browser }) => {
  test.setTimeout(600_000);
  const { p: cust } = await login(browser, 'customer', phone); const { p: adm } = await login(browser, 'admin', phone); const bad: string[] = [];
  const check = async (p: Page, paths: string[]) => { for (const w of [320, 360, 390, 430, 768, 1024, 1440]) { await p.setViewportSize({ width: w, height: 850 }); for (const u of paths) { await p.goto(u); await p.waitForLoadState('networkidle'); const o = await widest(p); if (o > 0) bad.push(`${u} at ${w}px by ${o}px`); } } };
  await check(cust, ['/', '/shop', '/shop/pistachio-rose', '/box', '/story', '/cart', '/track', '/policies/allergens', '/account', '/account?tab=rewards', '/account?tab=addresses']); await check(adm, ['/admin', '/admin/orders', '/admin/products', '/admin/promotions', '/admin/customers', '/admin/drivers', '/admin/delivery', '/admin/settings']); expect(bad).toEqual([]);
});

test('the box can be filled with the keyboard alone', async ({ page }) => {
  await page.goto('/box?size=4'); const add = page.getByRole('button', { name: 'Add Lemon Crackle' }); await add.focus(); for (let i = 0; i < 4; i++) await page.keyboard.press('Enter'); await expect(page.getByText('Your box is full')).toBeVisible();
});
