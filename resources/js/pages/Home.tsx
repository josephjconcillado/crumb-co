import { useMemo, useState } from 'react';
import { Link, useNavigate } from 'react-router';
import { motion, useReducedMotion, useScroll, useTransform } from 'framer-motion';
import { BoxTray, type Slot } from '@/components/BoxTray';
import { CookieCounter, JourneyDemo } from '@/components/Rolling';
import { Failed, Skeleton, Stars } from '@/components/ui';
import { api } from '@/lib/api';
import { useStore } from '@/lib/store';
import type { Cart, Product } from '@/lib/types';
import { cx, day, money, small, useLoad, useTitle } from '@/lib/util';

type HomeData = { best: Product[]; seasonal: Product[]; special: { headline: string; ends_at: string; product: Product } | null; reviews: { id: number; rating: number; body: string; name: string; product: string }[] };
type BoxData = { boxes: { id: number; name: string; size: number; price_cents: number }[]; cookies: Product[] };

function Opening() {
  const { settings } = useStore();
  return (
    <section className="bg-pistachio">
      <div className="wrap pb-7 pt-6 lg:pb-10 lg:pt-10">
        <h1 className="t-mega">{settings.hero.headline.split(/(?<=\.)\s+/).map((l) => <span key={l} className="block">{l}</span>)}</h1>
        <div className="mt-5 flex flex-col gap-5 lg:mt-8 lg:flex-row lg:items-end lg:justify-between lg:gap-12"><p className="max-w-[35em] text-lg leading-snug lg:text-xl">{settings.hero.intro}</p>
          <div className="flex shrink-0 gap-2.5"><Link to="/shop" className="btn btn-dark max-[350px]:px-4">Shop cookies</Link><Link to="/box" className="btn btn-line max-[350px]:px-4">Build your box</Link></div></div>
      </div>
      <CookieCounter />
    </section>
  );
}

const COLS: Record<number, number> = { 4: 2, 6: 3, 12: 4, 24: 6 };
const Mini = ({ n }: { n: number }) => <span className="grid w-9 gap-[2px]" style={{ gridTemplateColumns: `repeat(${COLS[n] ?? 4}, 1fr)` }} aria-hidden>{Array.from({ length: n }, (_, i) => <span key={i} className="aspect-square rounded-full bg-current" />)}</span>;

/** A working box. Tap a cookie to add it, tap a full space to empty it. */
function BoxCounter() {
  const { data } = useLoad<BoxData>('/boxes'); const go = useNavigate(); const [size, setSize] = useState(6); const [own, setOwn] = useState<(number | null)[] | null>(null);
  const cookies = useMemo(() => data?.cookies.filter((c) => c.available > 0) ?? [], [data]); const by = useMemo(() => new Map(cookies.map((c) => [c.id, c])), [cookies]);
  const picks = own ?? [cookies[0]?.id ?? null, cookies[5]?.id ?? null, cookies[2]?.id ?? null, null, null, null];
  const slots: Slot[] = picks.map((id) => { const c = id === null ? null : by.get(id); return c ? { id: c.id, name: c.name, image: c.images[0].url } : null; });
  const free = picks.indexOf(null), n = picks.filter((p) => p !== null).length, box = data?.boxes.find((b) => b.size === size); const extra = picks.reduce<number>((s, id) => s + (id === null ? 0 : by.get(id)?.box_surcharge ?? 0), 0);
  const resize = (to: number) => { const keep = picks.filter((p) => p !== null).slice(0, to); setSize(to); setOwn([...keep, ...Array(to - keep.length).fill(null)]); };
  const fill = () => { let k = 0; const fresh = cookies.filter((c) => !picks.includes(c.id)); const pool = fresh.length ? [...fresh, ...cookies] : cookies; setOwn(picks.map((p) => p ?? pool[k++ % pool.length].id)); };
  return (
    <section className="on-dark bg-chocolate text-vanilla"><div className="wrap grid gap-x-16 gap-y-7 py-16 lg:grid-cols-[1.12fr_1fr] lg:items-center lg:py-28">
      <div className="lg:order-2 lg:self-end"><h2 className="t-big">Fill a box your way</h2><p className="mt-4 max-w-md text-lg">Tap a cookie to drop it in. Tap a full space to take it out.</p>
        <div className="mt-6 grid grid-cols-4 gap-2 sm:max-w-md" role="group" aria-label="Box size">{(data?.boxes ?? []).map((b) => <button key={b.id} type="button" aria-pressed={b.size === size} aria-label={`${b.size} cookies`} onClick={() => resize(b.size)} className={cx('flex min-h-[92px] flex-col items-center justify-between rounded-card p-3 font-semibold', b.size === size ? 'bg-vanilla text-chocolate' : 'bg-white/10 hover:bg-white/20')}><Mini n={b.size} />{b.size}</button>)}</div></div>
      <div className="lg:order-1 lg:row-span-2">{data ? <BoxTray slots={slots} hint={free} onSlot={(i) => { if (picks[i] !== null) setOwn(picks.map((p, k) => (k === i ? null : p))); else if (cookies.length) setOwn(picks.map((p, k) => (k === i ? cookies.find((c) => !picks.includes(c.id))?.id ?? cookies[0].id : p))); }} /> : <Skeleton className="aspect-[3/2]" />}</div>
      <div className="lg:order-3 lg:self-start"><ul className="grid grid-cols-4 gap-x-2 gap-y-4 sm:grid-cols-6">{cookies.slice(0, 12).map((c) => <li key={c.id}><button type="button" disabled={free < 0} onClick={() => setOwn(picks.map((p, k) => (k === free ? c.id : p)))} aria-label={`Add ${c.name} to the box`} className="group block w-full text-center disabled:opacity-45"><img src={small(c.images[0].url)} alt="" className="mx-auto aspect-square w-full max-w-[84px] transition-transform duration-200 group-enabled:group-hover:-translate-y-1 group-enabled:group-active:scale-90" /><span className="mt-1.5 block text-sm leading-tight">{c.name}</span></button></li>)}</ul>
        <div className="mt-7 flex flex-wrap items-center gap-x-5 gap-y-3"><button type="button" className="btn btn-light" disabled={!n} onClick={() => go(`/box?size=${size}&pick=${picks.filter((p) => p !== null).join(',')}`)}>{free < 0 ? 'Take this box' : 'Finish this box'}</button>{free >= 0 && <button type="button" className="link min-h-11" onClick={fill}>Fill the rest for me</button>}
          <p aria-live="polite" className="w-full">{n} of {size} chosen{box && `. Box price ${money(box.price_cents + extra)}`}</p></div></div>
    </div></section>
  );
}

/** Best sellers as a bakery menu: names first, one cookie shown large. */
function Menu({ items }: { items?: Product[] }) {
  const { setCart, toast } = useStore(); const [on, setOn] = useState(0); const [busy, setBusy] = useState(0); const list = items?.slice(0, 5) ?? []; const p = list[on];
  const add = async (c: Product) => { setBusy(c.id); try { setCart(await api<Cart>('/cart/items', { body: { variant_id: c.variants[0].id, quantity: 1 } })); toast(`${c.name} is in your cart`); } catch (e: any) { toast(e.message, true); } finally { setBusy(0); } };
  if (!items) return <section className="wrap py-20"><Skeleton className="h-[60vh]" /></section>;
  return (
    <section className="wrap grid gap-10 py-20 lg:grid-cols-[1fr_1.15fr] lg:items-center lg:gap-20 lg:py-32">
      <div className="relative hidden aspect-square lg:block">{list.map((c, i) => <img key={c.id} src={c.images[0].url} alt="" loading="lazy" className={cx('cookie absolute inset-0 h-full w-full transition-[opacity,transform] duration-300', i === on ? 'opacity-100' : '-rotate-45 scale-90 opacity-0')} />)}</div>
      <div className="min-w-0"><h2 className="t-mid">Best sellers</h2>
        <ul className="mt-6 grid grid-cols-1 gap-7 lg:mt-8 lg:gap-6">{list.map((c, i) => { const v = c.variants[0], sold = c.available < (v?.pieces ?? 1); return (
          <li key={c.id} onMouseEnter={() => setOn(i)} onFocus={() => setOn(i)} className="flex flex-wrap items-center gap-3.5"><Link to={`/shop/${c.slug}`} tabIndex={-1} aria-hidden className="w-[92px] shrink-0 lg:hidden"><img src={small(c.images[0].url)} alt="" className="cookie w-full" /></Link>
            <div className="min-w-0 flex-1 basis-32"><h3 className={cx('t-row transition-colors', p && i !== on && 'lg:text-cookie')}><Link to={`/shop/${c.slug}`}>{c.name}</Link></h3><p className="mt-1.5 leading-snug text-cookie-deep">{c.tagline}</p><p className="mt-1 font-semibold tabular-nums">{v && money(v.price)}{c.rating && <span className="ml-3 font-normal"><Stars value={c.rating} /></span>}</p></div>
            <button className="btn btn-line btn-sm shrink-0 max-[359px]:ml-[106px]" disabled={sold || busy === c.id} onClick={() => add(c)} aria-label={`Add ${c.name}, ${v?.name}, to cart`}>{sold ? 'Sold out' : 'Add'}</button></li>); })}</ul>
        <Link to="/shop" className="link mt-9 inline-block font-semibold">See all cookies</Link></div>
    </section>
  );
}

function Week({ s }: { s: NonNullable<HomeData['special']> }) {
  const p = s.product, v = p.variants[0]; const still = useReducedMotion(); const { scrollYProgress } = useScroll(); const rotate = useTransform(scrollYProgress, [0, 1], [-60, still ? -60 : 60]);
  return (
    <section className="overflow-hidden bg-strawberry"><div className="wrap flex flex-col items-center pt-16 text-center lg:pt-24"><h2 className="t-hero max-w-[13em]">{s.headline}</h2>
      <p className="mt-5 max-w-lg text-balance text-lg"><b className="font-semibold">Our cookie of the week.</b> {p.tagline} {p.available > 0 ? `${p.available} left in this batch.` : 'Today’s batch is gone.'} Until {day(s.ends_at)}.</p><Link to={`/shop/${p.slug}`} className="btn btn-dark mt-7">Get one for {money(v.price)}</Link></div>
      <div className="mx-auto mt-10 aspect-[1/.62] w-[118%] max-w-[980px] max-lg:-ml-[9%]"><motion.img style={{ rotate }} src={p.images[0].url} alt={p.name} loading="lazy" className="aspect-square w-full" /></div>
    </section>
  );
}

const PARTS = [['Edges first', 'Every tray is turned halfway so the rim goes crisp all the way round.'], ['Proper butter', 'Real butter, whole eggs, chocolate you would eat on its own.'], ['Shaped by hand', 'Each ball of dough is weighed and rolled by a person, so no two look alike.'], ['Out the door warm', 'We start baking when your order comes in. Your driver collects it from the rack.']];
const Made = () => (
  <section className="overflow-hidden"><div className="wrap grid gap-10 py-20 lg:grid-cols-[1.25fr_1fr] lg:items-center lg:gap-20 lg:py-32">
    <div><h2 className="t-big">What makes one of ours</h2><dl className="mt-9 grid gap-x-10 gap-y-8 sm:grid-cols-2 lg:mt-14 lg:gap-y-12">{PARTS.map(([t, d]) => <div key={t}><dt className="font-display text-2xl">{t}</dt><dd className="mt-2 max-w-[24em]">{d}</dd></div>)}</dl></div>
    <img src="/img/photos/hazelnut-core-bite.webp" alt="A stuffed cookie with a bite taken out" loading="lazy" className="cookie w-full max-lg:order-first max-lg:mx-auto max-lg:max-w-[420px] lg:w-[128%] lg:max-w-none" />
  </div></section>
);

function Seasonal({ items }: { items: Product[] }) {
  const line = (p: Product) => <p className="mt-1.5 text-lg">{p.tagline} <span className="font-semibold">From {money(p.variants[0].price)}</span></p>;
  if (items.length === 1) { const p = items[0]; return (
    <section className="wrap grid items-center gap-8 py-20 lg:grid-cols-[1.35fr_1fr] lg:gap-20 lg:py-32"><Link to={`/shop/${p.slug}`} tabIndex={-1} aria-hidden><img src={p.images[0].url} alt="" loading="lazy" className="cookie w-full transition-transform duration-500 hover:rotate-12" /></Link>
      <div><h2 className="t-big">Only while it is cold out</h2><h3 className="t-mid mt-6 lg:mt-10">{p.name}</h3>{line(p)}<Link to={`/shop/${p.slug}`} className="btn btn-dark mt-6">See this cookie</Link></div></section>); }
  return (
    <section className="wrap py-20 lg:py-32"><h2 className="t-big">Only while it is cold out</h2>
      <div className="mt-8 grid grid-cols-6 gap-x-5 gap-y-12 lg:mt-4 lg:grid-cols-12">{items.slice(0, 2).map((p, i) => <Link key={p.id} to={`/shop/${p.slug}`} className={cx('group block', i ? 'col-span-4 col-start-3 lg:col-span-4 lg:col-start-9 lg:mt-52' : 'col-span-6 lg:col-span-7')}><img src={p.images[0].url} alt="" loading="lazy" className="cookie w-full transition-transform duration-500 group-hover:rotate-12" /><h3 className={cx('mt-4', i ? 't-mid' : 't-big')}>{p.name}</h3>{line(p)}</Link>)}</div></section>
  );
}

function Passport({ cookies }: { cookies: string[] }) {
  const { user } = useStore();
  return (
    <section className="bg-pistachio py-16 lg:py-28"><div className="wrap"><div className="booklet grid lg:grid-cols-2">
      <div className="flex flex-col items-start justify-between gap-8 p-7 sm:p-12"><div><h2 className="t-big">Cookie Passport</h2><p className="mt-5 max-w-md text-lg">Each new cookie you try stamps your passport. Orders also earn points you can spend on the next box.</p></div><Link to={user ? '/account' : '/register'} className="btn btn-dark">{user ? 'Open your passport' : 'Start your passport'}</Link></div>
      <div className="p-7 pt-0 sm:p-12 max-lg:sm:pt-0"><ul className="grid grid-cols-4 gap-3 sm:gap-4" aria-label="Example passport with four stamps">{cookies.slice(0, 12).map((s, i) => { const got = [0, 2, 5, 7].includes(i); return <li key={s} className={cx('grid aspect-square place-items-center rounded-full border-2', got ? 'border-chocolate bg-vanilla' : 'border-dashed border-chocolate/40')}>{got && <img src={`/img/photos/${s}-sm.webp`} alt="" loading="lazy" className="w-[84%]" style={{ transform: `rotate(${i * 31}deg)` }} />}</li>; })}</ul><p className="mt-5 text-cookie-deep">Example: 4 of 12 cookies tried</p></div>
    </div></div></section>
  );
}

const SHOTS = ['pistachio-rose', 'midnight-fudge', 'lemon-crackle', 'strawberry-cheesecake', 'caramel-pecan', 'brown-butter-classic'];
const FLAVOURS = ['brown-butter-classic', 'salted-maple-oat', 'midnight-fudge', 'triple-chip', 'hazelnut-core', 'strawberry-cheesecake', 'pistachio-rose', 'lemon-crackle', 'earl-grey-glaze', 'caramel-pecan', 'ginger-crackle', 'red-velvet'];

export default function Home() {
  useTitle(''); const { data, error, reload } = useLoad<HomeData>('/home'); const { settings } = useStore(); const insta = settings.social.instagram;
  const seasonal = data?.seasonal.filter((p) => p.id !== data.special?.product.id) ?? []; // the cookie of the week already has its own section
  if (error) return <Failed message={error.message} retry={reload} />;
  return (
    <>
      <Opening />
      <BoxCounter />
      <Menu items={data?.best} />
      {data?.special && <Week s={data.special} />}
      <Made />
      <section className="bg-cream"><div className="wrap py-20 lg:py-28"><h2 className="t-big max-w-[12em]">Follow your box to the door</h2><p className="mt-4 text-lg">An example order. Tap a step to see what you would see.</p><div className="mt-10 lg:mt-14"><JourneyDemo /></div></div></section>
      {!!seasonal.length && <Seasonal items={seasonal} />}
      {!!data?.reviews.length && <section className="wrap pb-20 lg:pb-32"><h2 className="t-mid">What people say</h2><div className="mt-8 grid gap-x-12 gap-y-10 md:grid-cols-2">{data.reviews.map((r, i) => <blockquote key={r.id} className={i ? '' : 'md:col-span-2'}><Stars value={r.rating} /><p className={cx('mt-2', i ? 'text-xl leading-snug' : 't-mid font-display leading-tight')}>{r.body}</p><footer className="mt-3 text-cookie-deep">{r.name}, on {r.product}</footer></blockquote>)}</div></section>}
      <Passport cookies={FLAVOURS} />
      <section aria-label="Close-up photographs"><div className="grid grid-cols-3 lg:grid-cols-6">{SHOTS.map((s, i) => <Link to={`/shop/${s}`} key={s} aria-label={s.replaceAll('-', ' ')} className="aspect-square overflow-hidden bg-cookie-deep"><img src={`/img/photos/${s}.webp`} alt="" loading="lazy" className="h-full w-full" style={{ transform: `scale(1.75) rotate(${i * 40}deg)` }} /></Link>)}</div>{insta && <p className="wrap py-6"><a className="link font-semibold" href={insta} target="_blank" rel="noreferrer">Follow us on Instagram</a></p>}</section>
    </>
  );
}
