import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { CartLines } from '@/components/Layout';
import { Empty, Skeleton } from '@/components/ui';
import { api } from '@/lib/api';
import { useStore } from '@/lib/store';
import type { Cart } from '@/lib/types';
import { money, useTitle } from '@/lib/util';

export function Totals({ c, tax }: { c: Cart; tax: string }) {
  const rows: [string, number | null][] = [['Subtotal', c.subtotal], [c.code ? `Code ${c.code}` : 'Discount', -c.discount], [`${c.points_used} points`, -c.points_discount], ['Gift packaging', c.packaging], ['Delivery', c.delivery_fee], [tax, c.tax]];
  return <dl className="grid gap-1.5">{rows.filter(([l, v]) => v !== 0 || l === 'Delivery').map(([l, v]) => <div key={l} className="flex justify-between"><dt>{l}</dt><dd className="tabular-nums">{v === null ? 'Added at checkout' : l === 'Delivery' && v === 0 ? 'Free' : v < 0 ? `-${money(-v)}` : money(v)}</dd></div>)}<div className="mt-2 flex justify-between border-t border-cookie/40 pt-3 font-display text-2xl"><dt>Total</dt><dd className="tabular-nums">{money(c.total)}</dd></div></dl>;
}

export function PromoCode() {
  const { cart, setCart, toast } = useStore(); const [code, setCode] = useState(''); const [err, setErr] = useState('');
  const send = (c: string | null) => api<Cart>('/cart/code', { body: { code: c } }).then((x) => { setCart(x); setErr(''); setCode(''); toast(c ? 'Code applied' : 'Code removed'); }).catch((e) => setErr(e.message));
  if (cart?.code) return <p className="flex justify-between"><span>Code <b>{cart.code}</b>{cart.code_error && <span className="block text-berry">{cart.code_error}</span>}</span><button type="button" className="link" onClick={() => send(null)}>Remove</button></p>;
  return <div><div className="flex gap-2"><input aria-label="Promo code" placeholder="Promo code" className="field uppercase placeholder:normal-case" value={code} onChange={(e) => setCode(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); code && send(code); } }} /><button type="button" className="btn btn-line btn-sm !min-h-12" disabled={!code} onClick={() => send(code)}>Apply</button></div>{err && <p className="mt-1 text-sm font-semibold text-berry" role="alert">{err}</p>}</div>;
}

export function CartPage() {
  useTitle('Your cart'); const { cart, settings } = useStore();
  if (!cart) return <div className="wrap py-12"><Skeleton className="h-80" /></div>;
  if (!cart.items.length) return <Empty title="Nothing in here yet"><p>Pick a few favourites, or fill a box your own way.</p><Link to="/shop" className="btn btn-dark mt-5">Shop cookies</Link></Empty>;
  return <div className="wrap grid gap-10 py-10 lg:grid-cols-[1.5fr_1fr] lg:items-start"><div><h1 className="t-big mb-4">Your cart</h1><CartLines items={cart.items} /><Link to="/shop" className="link mt-4 inline-block font-semibold">Keep shopping</Link></div><aside className="grid gap-5 rounded-card bg-cream p-6 lg:sticky lg:top-24"><PromoCode /><Totals c={cart} tax={settings.tax_name} /><Link to="/checkout" className="btn btn-dark">Check out</Link><p className="text-[15px] text-cookie-deep">Enter your address at checkout to see the delivery fee and time.</p></aside></div>;
}

export function Story() {
  useTitle('Our story');
  return (
    <><section className="bg-pistachio"><div className="wrap grid items-center gap-8 py-14 lg:grid-cols-2 lg:py-20"><h1 className="t-hero">A little bite of something extraordinary</h1><img src="/img/photos/pistachio-rose-bite.webp" alt="A pistachio rose cookie with a bite taken out" className="cookie mx-auto w-full max-w-[520px]" /></div></section>
      <div className="wrap max-w-[46rem] py-16 text-xl leading-relaxed [&>p]:mb-6"><p>Most cookies are made to last. Ours are made for today. We mix in small batches, rest the dough until it tastes of something, and put trays in the oven when orders come in.</p><p>That is why we deliver ourselves. A cookie is at its best for a short while after baking, and we want you to be holding it then. You can follow your box from the oven to your street, and hand your driver a PIN when it lands.</p><p>We keep the menu short and change it when the seasons do. If something sells out, we would rather bake it again tomorrow than sell you yesterday’s.</p>
        <Link to="/shop" className="btn btn-dark text-base">See today’s cookies</Link></div></>
  );
}

const POLICY: Record<string, [string, [string, string][]]> = {
  delivery: ['Delivery and refunds', [['Where we deliver', 'Enter your address at checkout to see whether we reach you, the fee and the minimum order. Fees depend on distance from the bakery.'], ['When it arrives', 'Choose the soonest delivery during opening hours, or book a two-hour window up to a week ahead.'], ['Your delivery PIN', 'Each order has a four-digit PIN on its tracking page and in the confirmation email. Give it to the driver once you have the box.'], ['Changes and cancellations', 'Contact us before baking starts and we will cancel the order and refund it in full.'], ['If something is wrong', 'Tell us the same day, with a photo if you can. We will replace the cookies or refund them.']]],
  allergens: ['Allergens', [['Every product page lists its allergens', 'Check the page of each cookie before you order, including the ones in a custom box.'], ['One shared kitchen', 'We bake with wheat, milk, egg, soy, oats and several kinds of nuts in the same room. We cannot promise that any cookie is free from traces.'], ['Surprise boxes', 'Any cookie on the menu can be inside. Please do not order one for somebody with a food allergy.']]],
  privacy: ['Privacy', [['What we keep', 'Your name, contact details, addresses and orders, so we can deliver and support them. Card details go directly to Stripe and never reach our servers.'], ['Location', 'We use your address to find a delivery area and draw a route. Driver location is recorded only during an active delivery and deleted after a short period.'], ['Email', 'You receive messages about your orders. Newsletters are sent only if you sign up.'], ['Your choices', 'Ask us for a copy of your data, or to delete your account, at the email address below.']]],
  terms: ['Terms', [['Orders', 'An order is accepted when you receive a confirmation. If we cannot make it, we refund you in full.'], ['Prices', 'Prices are in the currency shown. Tax and delivery appear before you pay.'], ['Rewards', 'Points have no cash value and are returned if an order that used them is cancelled.'], ['Promo codes', 'Each code has its own conditions, such as a minimum spend, a limit or an end date.']]],
};
const CREDITS: [string, string, string, string, string][] = [
  ['Brown Butter Classic', 'Chocolate chip cookies on cutting board.jpg', 'Mshuang2', 'CC0', 'publicdomain/zero/1.0'], ['Salted Maple Oat', 'Oatmeal cookies on a plate.jpg', 'Evan Prodromou', 'CC0', 'publicdomain/zero/1.0'],
  ['Midnight Fudge', "Reverse Chocolate Chunk Cookie - GAIL's 2025-07-14.jpg", 'Andy Li', 'CC0', 'publicdomain/zero/1.0'], ['Triple Chip Riot', 'Cranberry & white chocolate cookie - Milfey Patisserie 2026-11-30.jpg', 'Andy Li', 'CC0', 'publicdomain/zero/1.0'],
  ['Hazelnut Core', "Biscoff Stuffed Cookie - Max'd Out Cookies 2025-11-13.jpg", 'Andy Li', 'CC0', 'publicdomain/zero/1.0'], ['Strawberry Cheesecake', 'Strawberry Thumbprint Anzac Cookies (5837666279).jpg', 'Veganbaking.net', 'CC BY-SA 2.0', 'licenses/by-sa/2.0'],
  ['Pistachio Rose', 'Pistachio cookie - Caccia and Tails 2025-08-28.jpg', 'Andy Li', 'CC0', 'publicdomain/zero/1.0'], ['Earl Grey Glaze', 'Lavender Shortbread Cookies (6203043766).jpg', 'Turku Gingerbread', 'CC BY 2.0', 'licenses/by/2.0'],
  ['Burnt Caramel Pecan', 'Lemon pecan sandies.jpg', 'torbakhopper', 'CC BY 2.0', 'licenses/by/2.0'], ['Lemon Crackle', 'Butter Cake Crinkles Cookies.jpg', 'HeatherMarieKosur', 'CC BY-SA 4.0', 'licenses/by-sa/4.0'],
  ['Winter Ginger Crackle', 'Spiced Orange Crinkles Cookies.jpg', 'HeatherMarieKosur', 'CC BY-SA 4.0', 'licenses/by-sa/4.0'], ['Red Velvet Snowdrift', 'Red Velvet Cookies.jpg', 'Umasoyee', 'CC BY 4.0', 'licenses/by/4.0'],
];
export function PhotoCredits() {
  useTitle('Photo credits');
  return <div className="wrap max-w-[50rem] py-14"><h1 className="t-big">Photo credits</h1><p className="mt-4 text-lg">These photographs show similar cookies, not our own bakes, until our photos are ready. Each one was cut out from its background, with small changes to colour and shape. Some versions have a bite removed. Our edited versions carry the same licence as the original.</p><ul className="mt-8 divide-y divide-cream-deep border-y border-cream-deep">{CREDITS.map(([n, f, by, l, u]) => <li key={n} className="py-3"><b>{n}</b><p><a className="link" href={`https://commons.wikimedia.org/wiki/File:${encodeURIComponent(f.replaceAll(' ', '_'))}`} rel="noreferrer" target="_blank">{f.replace(/\.jpg$/, '')}</a> by {by}, <a className="link" href={`https://creativecommons.org/${u}/`} rel="noreferrer" target="_blank">{l}</a></p></li>)}</ul></div>;
}
export function Policies() {
  const { page = '' } = useParams(); const p = POLICY[page]; useTitle(p?.[0] ?? 'Policies'); if (!p) return <Empty title="We do not have that page" />;
  return <div className="wrap max-w-[50rem] py-14"><h1 className="t-big">{p[0]}</h1>{p[1].map(([t, b]) => <section key={t} className="mt-9"><h2 className="text-2xl">{t}</h2><p className="mt-2 text-lg">{b}</p></section>)}</div>;
}
