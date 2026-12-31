import { useEffect, useMemo, useState } from 'react';
import { Link, useNavigate } from 'react-router';
import { motion, useReducedMotion, useScroll, useTransform } from 'framer-motion';
import { BoxTray, type Slot } from '@/components/BoxTray';
import { ProductCard } from '@/components/ProductCard';
import { Failed, Skeleton, Stars, TONE } from '@/components/ui';
import { useStore } from '@/lib/store';
import type { Product } from '@/lib/types';
import { cx, day, money, useLoad, useTitle } from '@/lib/util';

type HomeData = { best: Product[]; seasonal: Product[]; special: { headline: string; ends_at: string; product: Product } | null; reviews: { id: number; rating: number; body: string; name: string; product: string }[] };

function Hero({ cookies }: { cookies: Product[] }) {
  const { settings } = useStore(); const go = useNavigate(); const pool = useMemo(() => cookies.filter((c) => c.is_box_eligible), [cookies]);
  const [picks, setPicks] = useState<(number | null)[]>([0, 1, null, 2, null, 5]); const chosen = picks.filter((p) => p !== null).length;
  const slots: Slot[] = picks.map((p) => { const c = p === null ? null : pool[p % pool.length]; return c ? { id: c.id, name: c.name, image: c.images[0].url } : null; });
  const tap = (i: number) => setPicks((s) => s.map((p, k) => (k !== i ? p : p === null ? (Math.max(-1, ...s.filter((x): x is number => x !== null)) + 1) % pool.length : (p + 1) % pool.length)));
  const finish = () => go(`/box?size=6&pick=${slots.filter(Boolean).map((s) => s!.id).join(',')}`);
  return (
    <section className="bg-caramel">
      <div className="wrap grid items-center gap-10 pb-16 pt-8 lg:grid-cols-[1.02fr_1fr] lg:gap-14 lg:pb-24 lg:pt-12">
        <div><h1 className="t-hero">{settings.hero.headline}</h1><p className="mt-6 max-w-[34em] text-lg sm:text-xl">{settings.hero.intro}</p>
          <div className="mt-8 flex flex-wrap gap-3"><Link to="/shop" className="btn btn-dark">Shop cookies</Link><Link to="/box" className="btn btn-line">Build your box</Link></div></div>
        <div>{pool.length ? <BoxTray slots={slots} onSlot={tap} hint={picks.indexOf(null)} /> : <Skeleton className="aspect-[3/2]" />}
          <div className="mt-5 flex flex-wrap items-center justify-between gap-3"><p className="text-lg" aria-live="polite">{chosen < 6 ? `${chosen} of 6 chosen. Tap a space to fill it.` : 'Your box is full. Tap a cookie to swap it.'}</p><button className="btn btn-light btn-sm" onClick={finish}>{chosen < 6 ? 'Finish this box' : 'Take this box'}</button></div></div>
      </div>
    </section>
  );
}

function Countdown({ to }: { to: string }) {
  const [now, setNow] = useState(Date.now()); useEffect(() => { const t = setInterval(() => setNow(Date.now()), 1000); return () => clearInterval(t); }, []);
  const s = Math.max(0, Math.floor((+new Date(to) - now) / 1000));
  return <dl className="flex gap-6">{[[Math.floor(s / 86400), 'days'], [Math.floor(s / 3600) % 24, 'hours'], [Math.floor(s / 60) % 60, 'min'], [s % 60, 'sec']].map(([n, l]) => <div key={l}><dd className="font-display text-4xl tabular-nums">{String(n).padStart(2, '0')}</dd><dt>{l}</dt></div>)}</dl>;
}

function Week({ s }: { s: NonNullable<HomeData['special']> }) {
  const p = s.product, v = p.variants[0];
  return (
    <section className="overflow-hidden bg-strawberry"><div className="wrap grid items-center gap-8 py-14 md:grid-cols-2 md:py-0">
      <div className="relative mx-auto aspect-square w-full max-w-[420px] md:max-w-none md:-ml-[18%] md:-my-[6%] md:w-[112%]"><img src={p.images[0].url} alt={p.name} loading="lazy" className="cookie h-full w-full" /></div>
      <div className="md:py-24"><p className="text-lg font-semibold">Cookie of the Week</p><h2 className="t-big mt-2">{s.headline}</h2><p className="mt-4 max-w-md text-lg">{p.tagline} {p.available > 0 ? `${p.available} left in this batch.` : 'Today’s batch is gone.'}</p>
        <div className="mt-6"><Countdown to={s.ends_at} /></div><Link to={`/shop/${p.slug}`} className="btn btn-dark mt-7">Get one for {money(v.price)}</Link></div>
    </div></section>
  );
}

const PARTS = [['Edges first', 'Every tray is turned halfway so the rim goes crisp all the way round.'], ['Proper butter', 'Real butter, whole eggs, chocolate you would eat on its own.'], ['Shaped by hand', 'Each ball of dough is weighed and rolled by a person, so no two look alike.'], ['Out the door warm', 'We start baking when your order comes in. Your driver collects it from the rack.']];
function Anatomy() {
  const { scrollYProgress } = useScroll(); const still = useReducedMotion(); const rotate = useTransform(scrollYProgress, [0, 1], [0, still ? 0 : 90]);
  return (
    <section className="overflow-hidden"><div className="wrap py-20 lg:py-28"><h2 className="t-big max-w-3xl">What makes one of ours</h2>
      <div className="mt-10 grid items-center gap-8 lg:grid-cols-[1fr_1.25fr_1fr]">
        <div className="grid gap-10 sm:grid-cols-2 lg:grid-cols-1 lg:gap-24">{PARTS.slice(0, 2).map(([t, d]) => <div key={t} className="border-t-2 border-chocolate pt-3"><h3 className="text-2xl">{t}</h3><p className="mt-2">{d}</p></div>)}</div>
        <motion.img style={{ rotate }} src="/img/photos/hazelnut-core.webp" alt="A hazelnut stuffed cookie seen from above" loading="lazy" className="cookie order-first mx-auto w-full max-w-[520px] lg:order-none" />
        <div className="grid gap-10 sm:grid-cols-2 lg:grid-cols-1 lg:gap-24">{PARTS.slice(2).map(([t, d]) => <div key={t} className="border-t-2 border-chocolate pt-3"><h3 className="text-2xl">{t}</h3><p className="mt-2">{d}</p></div>)}</div>
      </div></div></section>
  );
}

const SIZES: [number, number][] = [[4, 2], [6, 3], [12, 4], [24, 6]];
function Sizes() {
  return (
    <section className="bg-pistachio py-20"><div className="wrap"><h2 className="t-big max-w-2xl">Your box, your rules</h2><p className="mt-4 max-w-xl text-lg">Mix any cookies on the menu, watch the box fill, and tuck in a card. Pick a size to begin.</p>
      <div className="mt-10 grid grid-cols-2 items-end gap-5 lg:grid-cols-4">{SIZES.map(([n, c]) => <Link key={n} to={`/box?size=${n}`} className="group"><div className="tray rounded-[14px] p-4 transition-transform group-hover:-translate-y-1"><div className="grid gap-1.5" style={{ gridTemplateColumns: `repeat(${c}, 1fr)` }}>{Array.from({ length: n }, (_, i) => <span key={i} className="well aspect-square rounded-[5px]" />)}</div></div><p className="mt-3 font-display text-2xl">{n} cookies</p></Link>)}</div></div></section>
  );
}

const SHOTS = ['pistachio-rose', 'midnight-fudge', 'lemon-crackle', 'strawberry-cheesecake', 'caramel-pecan', 'earl-grey-glaze'];
const SHOT_TONE = ['pistachio', 'strawberry', 'caramel', 'cream', 'chocolate', 'pistachio'] as const;

export default function Home() {
  useTitle(''); const { data, error, reload } = useLoad<HomeData>('/home'); const { settings } = useStore(); const insta = settings.social.instagram;
  if (error) return <Failed message={error.message} retry={reload} />;
  return (
    <>
      <Hero cookies={data?.best ?? []} />
      <section className="wrap py-20"><div className="mb-8 flex items-end justify-between gap-4"><h2 className="t-big">Best sellers</h2><Link to="/shop" className="link shrink-0 pb-2 font-semibold">See all cookies</Link></div>
        <div className="grid grid-cols-2 gap-x-4 gap-y-8 sm:gap-x-5 lg:grid-cols-4">{data ? data.best.slice(0, 5).map((p, i) => <ProductCard key={p.id} p={p} big={i === 0} />) : Array.from({ length: 4 }, (_, i) => <Skeleton key={i} className="aspect-[4/5]" />)}</div></section>
      {data?.special && <Week s={data.special} />}
      <Anatomy />
      <Sizes />
      {!!data?.seasonal.length && <section className="wrap py-20"><h2 className="t-big">Only while it is cold out</h2><div className="mt-8 grid gap-5 md:grid-cols-2">{data.seasonal.slice(0, 2).map((p) => <Link key={p.id} to={`/shop/${p.slug}`} className={cx('group relative flex min-h-[300px] items-end overflow-hidden rounded-card p-6', TONE[p.tone])}><img src={p.images[0].url} alt="" loading="lazy" className="cookie absolute -right-[12%] -top-[18%] w-[74%] transition-transform duration-500 group-hover:rotate-12" /><div className="relative max-w-[60%]"><h3 className="t-mid">{p.name}</h3><p className="mt-1 font-semibold">From {money(p.variants[0].price)}</p></div></Link>)}</div></section>}
      {!!data?.reviews.length && <section className="bg-cream py-20"><div className="wrap"><h2 className="t-big">What people say</h2><div className="mt-8 grid gap-x-10 gap-y-9 md:grid-cols-2 lg:grid-cols-3">{data.reviews.map((r) => <blockquote key={r.id}><Stars value={r.rating} /><p className="mt-2 text-xl leading-snug">{r.body}</p><footer className="mt-3 text-cookie-deep">{r.name}, on {r.product}</footer></blockquote>)}</div></div></section>}
      <section aria-label="Gallery" className="pb-0"><div className="wrap mb-6 flex items-end justify-between gap-4"><h2 className="t-mid">Seen from above</h2>{insta && <a className="link font-semibold" href={insta} target="_blank" rel="noreferrer">Follow us on Instagram</a>}</div>
        <div className="grid grid-cols-3 lg:grid-cols-6">{SHOTS.map((s, i) => <Link to={`/shop/${s}`} key={s} aria-label={s.replaceAll('-', ' ')} className={cx('aspect-square overflow-hidden', TONE[SHOT_TONE[i]])}><img src={`/img/photos/${s}${i % 3 === 1 ? '-bite' : ''}.webp`} alt="" loading="lazy" className="cookie h-full w-full" style={{ transform: `scale(${1.55 - (i % 2) * 0.35}) translate(${[-14, 10, 0, 16, -8, 12][i]}%, ${[12, -8, 14, -6, 10, -12][i]}%)` }} /></Link>)}</div></section>
      <p className="sr-only">{data?.special && `Offer ends ${day(data.special.ends_at)}`}</p>
    </>
  );
}
