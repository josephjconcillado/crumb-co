import { lazy, Suspense, useEffect, useRef, useState, type ReactNode } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { Area, Check, Empty, Field, Skeleton } from '@/components/ui';
import { api, type ApiError } from '@/lib/api';
import { useStore } from '@/lib/store';
import type { Cart } from '@/lib/types';
import { cx, day, km, money, time, useTitle } from '@/lib/util';
import { PromoCode, Totals } from './Simple';
const LiveMap = lazy(() => import('@/components/LiveMap'));

type Quote = { found: boolean; covered: boolean; lat: number | null; lng: number | null; zone: string | null; min_order: number | null; free_over: number | null; distance_m: number | null; asap: { start: string; end: string } | null; slots: { date: string; slots: { id: number; start: string; end: string; left: number }[] }[]; cart: Cart };
const Step = ({ n, title, children }: { n: number; title: string; children: ReactNode }) => <section className="min-w-0 border-t-2 border-chocolate pt-5"><h2 className="t-mid mb-5 flex gap-3"><span className="text-cookie">{n}</span>{title}</h2>{children}</section>;
const EMPTY = { name: '', email: '', phone: '', line1: '', unit: '', city: '', province: 'ON', postal_code: '', instructions: '', is_gift: false, recipient_name: '', gift_message: '', is_anonymous: false, packaging: 'classic', payment_method: '', points: 0, accept_allergens: false };
const uuid = () => crypto.randomUUID?.() ?? '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) => (+c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (+c / 4)))).toString(16));

export default function Checkout() {
  useTitle('Checkout'); const { cart, user, settings, toast, refreshCart } = useStore(); const go = useNavigate(); const [sp] = useSearchParams();
  const [f, setF] = useState(() => ({ ...EMPTY, name: user?.name ?? '', email: user?.email ?? '', phone: user?.phone ?? '', payment_method: settings.card_enabled ? 'card' : settings.cod_enabled ? 'cod' : '' }));
  const [q, setQ] = useState<Quote | null>(null); const [pin, setPin] = useState<{ lat: number; lng: number } | null>(null); const [slot, setSlot] = useState<{ id: number; date: string } | 'asap' | null>(null); const [dayTab, setDayTab] = useState(0);
  const [err, setErr] = useState<Record<string, string>>({}); const [note, setNote] = useState(''); const [busy, setBusy] = useState(''); const key = useRef(uuid()); const [saved, setSaved] = useState<any[]>([]); const top = useRef<HTMLDivElement>(null);
  useEffect(() => { if (user?.role === 'customer') api('/account').then((a) => setSaved(a.addresses)).catch(() => {}); if (sp.get('cancelled')) toast('Payment was not completed. Your cart is still here.'); }, []);
  const set = (k: keyof typeof EMPTY, v: any) => setF((x) => ({ ...x, [k]: v })); const bind = (k: keyof typeof EMPTY) => ({ value: f[k] as string, error: err[k], onChange: (e: any) => set(k, e.target.value) });
  const place = (k: keyof typeof EMPTY) => ({ ...bind(k), onChange: (e: any) => { set(k, e.target.value); setQ(null); setPin(null); setSlot(null); } });
  const quote = async (at = pin, quiet = false) => {
    if (!quiet) setBusy('quote'); setErr({}); setNote('');
    try { const r = await api<Quote>('/checkout/quote', { body: { line1: f.line1, unit: f.unit, city: f.city, province: f.province, postal_code: f.postal_code, ...(at ?? {}), points: f.points, packaging: f.is_gift ? f.packaging : 'classic' } }); setQ(r); if (!quiet) setSlot(r.asap ? 'asap' : null); if (r.found && r.lat && !at) setPin({ lat: r.lat, lng: r.lng! }); }
    catch (e: any) { setErr((e as ApiError).errors); setNote(e.message); } finally { setBusy(''); }
  };
  const sig = JSON.stringify([cart?.subtotal, cart?.code, f.points, f.is_gift && f.packaging]); useEffect(() => { if (q?.covered) quote(pin, true); }, [sig]);
  const submit = async (e: React.FormEvent) => {
    e.preventDefault(); setErr({}); setNote('');
    if (!q?.covered) { setNote('Check your delivery address first.'); return top.current?.scrollIntoView(); }
    if (!slot) return setNote('Choose a delivery time.');
    setBusy('pay');
    try {
      const r = await api('/checkout', { body: { ...f, ...pin, idempotency_key: key.current, slot_id: slot === 'asap' ? null : slot.id, slot_date: slot === 'asap' ? null : slot.date } });
      if (r.redirect) { location.href = r.redirect; return; } refreshCart(); go(r.track);
    } catch (x: any) { setErr(x.errors ?? {}); setNote(x.message); key.current = x.status === 0 || x.status >= 500 ? key.current : uuid(); setBusy(''); }
  };
  if (!cart) return <div className="wrap py-12"><Skeleton className="h-96" /></div>;
  if (!cart.items.length) return <Empty title="Your cart is empty"><Link to="/shop" className="btn btn-dark mt-3">Shop cookies</Link></Empty>;
  const allergens = [...new Set(cart.items.flatMap((i) => i.allergens))]; const L = settings.loyalty; const blocks = user ? Math.min(Math.floor(user.points / L.redeem_points), Math.floor((cart.subtotal - cart.discount) / L.redeem_value_cents)) : 0; const shown = q?.covered ? q.cart : cart; const short = q?.min_order && cart.subtotal < q.min_order ? q.min_order - cart.subtotal : 0;
  const opt = (on: boolean) => cx('min-h-12 rounded-control border-2 px-4 py-2 text-left', on ? 'border-chocolate bg-chocolate text-vanilla' : 'border-cookie/40 bg-white hover:border-chocolate');
  return (
    <form onSubmit={submit} className="wrap grid grid-cols-1 gap-10 py-10 lg:grid-cols-[1.45fr_1fr] lg:items-start lg:gap-16" noValidate>
      <div className="grid min-w-0 grid-cols-1 gap-11"><h1 className="t-big">Checkout</h1>
        <Step n={1} title="Your details">{!user && <p className="mb-4">Have an account? <Link className="link" to="/login?next=/checkout">Log in</Link> to earn points. You can also order as a guest.</p>}<div className="grid gap-4 sm:grid-cols-2"><Field label="Full name" autoComplete="name" {...bind('name')} wide /><Field label="Email" type="email" autoComplete="email" {...bind('email')} /><Field label="Phone" type="tel" autoComplete="tel" hint="Your driver may call if they cannot find you" {...bind('phone')} /></div></Step>
        <Step n={2} title="Where to"><div ref={top} />
          <Check checked={f.is_gift} onChange={(e) => set('is_gift', e.target.checked)}><b>This is a gift.</b> Send it to somebody else.</Check>
          {saved.length > 0 && <div className="mb-4 mt-2 flex flex-wrap gap-2">{saved.map((a) => <button type="button" key={a.id} className="rounded-control border-2 border-cookie/40 bg-white px-3 py-2 text-left hover:border-chocolate" onClick={() => { setF({ ...f, line1: a.line1, unit: a.unit ?? '', city: a.city, province: a.province, postal_code: a.postal_code, instructions: a.instructions ?? '', ...(a.is_gift_recipient ? { is_gift: true, recipient_name: a.recipient_name ?? '' } : {}) }); setQ(null); setPin(null); setSlot(null); }}><b>{a.label || a.recipient_name || a.line1}</b><span className="block text-sm">{a.line1}</span></button>)}</div>}
          <div className="mt-3 grid gap-4 sm:grid-cols-2">{f.is_gift && <Field label="Recipient's name" {...bind('recipient_name')} wide />}<Field label="Street address" autoComplete="address-line1" {...place('line1')} wide /><Field label="Apartment or unit (optional)" autoComplete="address-line2" {...bind('unit')} /><Field label="City" autoComplete="address-level2" {...place('city')} /><Field label="Province" autoComplete="address-level1" {...place('province')} /><Field label="Postal code" autoComplete="postal-code" placeholder="M5T 2C7" {...place('postal_code')} /><Area label="Instructions for the driver (optional)" maxLength={500} placeholder="Buzz 204, leave with the front desk" {...bind('instructions')} wide /></div>
          <button type="button" className="btn btn-line mt-5" disabled={busy === 'quote' || !f.line1 || !f.city || !f.postal_code} onClick={() => quote()}>{busy === 'quote' ? 'Checking' : 'Check delivery'}</button>
          {q && <div className="mt-5" aria-live="polite">
            {!q.found && <p className="rounded-control bg-cream p-4 font-semibold">We could not find that address. Tap the map to show us where you are.</p>}
            {q.found && !q.covered && <p className="rounded-control bg-strawberry p-4 font-semibold">We do not deliver here yet. If the pin is in the wrong place, move it.</p>}
            {q.covered && <p className="rounded-control bg-pistachio p-4"><b>We deliver here.</b> {q.zone}, {km(q.distance_m!)} from the bakery.{q.free_over && shown.delivery_fee! > 0 ? ` Delivery is free from ${money(q.free_over)}.` : ''}{short > 0 && ` Add ${money(short)} to reach the minimum for this area.`}</p>}
            <Suspense fallback={<Skeleton className="mt-3 h-72" />}><LiveMap label="Delivery location. Tap to move the pin" className="mt-3 h-72 overflow-hidden rounded-card border border-cream-deep" pins={pin ? [{ id: 'home', kind: 'home', label: 'Delivery location', ...pin }] : []} fitKey={pin ? 'p' : ''} onPick={(p) => { setPin(p); quote(p); }} /></Suspense></div>}
        </Step>
        <Step n={3} title="When">{!q?.covered ? <p>Check your address to see the delivery times.</p> : <>
          <button type="button" disabled={!q.asap} className={cx(opt(slot === 'asap'), 'w-full disabled:cursor-not-allowed disabled:opacity-60')} onClick={() => setSlot('asap')}><b>As soon as it is baked</b><span className="block">{q.asap ? `Around ${time(q.asap.start)} to ${time(q.asap.end)}` : 'The kitchen is closed right now. Pick a time below.'}</span></button>
          {q.slots.length > 0 && <><p className="mb-2 mt-5 font-semibold">Or schedule it</p><div className="flex gap-2 overflow-x-auto pb-2">{q.slots.map((d, i) => <button type="button" key={d.date} className={cx('min-h-11 shrink-0 border-b-[3px] px-3 font-semibold', i === dayTab ? 'border-chocolate' : 'border-transparent text-cookie-deep')} onClick={() => setDayTab(i)}>{day(d.date)}</button>)}</div><div className="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">{(q.slots[dayTab] ?? q.slots[0]).slots.map((s) => { const d = (q.slots[dayTab] ?? q.slots[0]).date; return <button type="button" key={s.id} className={opt(typeof slot === 'object' && slot?.id === s.id && slot.date === d)} onClick={() => setSlot({ id: s.id, date: d })}>{time(s.start)} to {time(s.end)}{s.left < 4 && <span className="block text-sm">{s.left} left</span>}</button>; })}</div></>}</>}
          {(err.slot_id || err.slot_date) && <p className="mt-2 font-semibold text-berry">{err.slot_id}</p>}</Step>
        {f.is_gift && <Step n={4} title="Make it a gift"><div className="grid gap-5"><Area label="Card message" maxLength={500} {...bind('gift_message')} /><fieldset><legend className="mb-2 font-semibold">Packaging</legend><div className="grid gap-2 sm:grid-cols-3">{settings.packaging.map((p) => <button type="button" key={p.key} aria-pressed={f.packaging === p.key} className={opt(f.packaging === p.key)} onClick={() => set('packaging', p.key)}><b>{p.name}</b><span className="block">{p.price_cents ? money(p.price_cents) : 'Included'}</span></button>)}</div></fieldset><Check checked={f.is_anonymous} onChange={(e) => set('is_anonymous', e.target.checked)}>Keep my name off the card</Check></div></Step>}
        <Step n={f.is_gift ? 5 : 4} title="Payment"><div className="grid gap-2 sm:grid-cols-2">{settings.card_enabled && <button type="button" aria-pressed={f.payment_method === 'card'} className={opt(f.payment_method === 'card')} onClick={() => set('payment_method', 'card')}><b>Card, Apple Pay or Google Pay</b><span className="block">You pay on Stripe's secure page</span></button>}{settings.cod_enabled && <button type="button" aria-pressed={f.payment_method === 'cod'} className={opt(f.payment_method === 'cod')} onClick={() => set('payment_method', 'cod')}><b>Cash on delivery</b><span className="block">Pay the driver at the door</span></button>}</div>
          {!settings.card_enabled && !settings.cod_enabled && <p className="font-semibold text-berry">The shop is not taking payments right now.</p>}{err.payment_method && <p className="mt-2 font-semibold text-berry">{err.payment_method}</p>}</Step>
      </div>
      <aside className="grid gap-5 rounded-card bg-cream p-6 lg:sticky lg:top-24">
        <h2 className="t-mid">Your order</h2><ul className="grid gap-2">{cart.items.map((l) => <li key={l.id} className="flex justify-between gap-3"><span>{l.quantity} x {l.name}<span className="block text-[15px] text-cookie-deep">{l.variant}</span></span><span className="tabular-nums">{money(l.total)}</span></li>)}</ul>
        <PromoCode />
        {blocks > 0 && <label className="block"><span className="mb-1.5 block font-semibold">Use points ({user!.points} available)</span><select className="field" value={f.points} onChange={(e) => set('points', +e.target.value)}><option value={0}>Not this time</option>{Array.from({ length: Math.min(blocks, 10) }, (_, i) => <option key={i} value={(i + 1) * L.redeem_points}>{(i + 1) * L.redeem_points} points for {money((i + 1) * L.redeem_value_cents)} off</option>)}</select></label>}
        <Totals c={shown} tax={settings.tax_name} />
        <div className="border-t border-cookie/40 pt-4"><p><b>Contains:</b> {allergens.join(', ').toLowerCase() || 'see product pages'}. Traces of others are possible.</p>{cart.items.some((i) => i.is_surprise) && <p className="mt-2 rounded-control bg-strawberry p-3 font-semibold">Your cart has a surprise box. Any cookie on our menu can be inside.</p>}<Check checked={f.accept_allergens} onChange={(e) => set('accept_allergens', e.target.checked)}>I have read the allergen information</Check>{err.accept_allergens && <p className="text-sm font-semibold text-berry">{err.accept_allergens}</p>}</div>
        {note && <p role="alert" className="rounded-control bg-berry px-4 py-3 font-semibold text-vanilla">{note}</p>}
        <button className="btn btn-dark" disabled={!!busy || short > 0 || !f.payment_method}>{busy === 'pay' ? 'Placing your order' : f.payment_method === 'card' ? `Pay ${money(shown.total)}` : `Place order, ${money(shown.total)}`}</button>
      </aside>
    </form>
  );
}
