import { useState } from 'react';
import { Link } from 'react-router';
import { Plus } from 'lucide-react';
import { api } from '@/lib/api';
import { useStore } from '@/lib/store';
import type { Cart, Product } from '@/lib/types';
import { cx, money } from '@/lib/util';
import { Stars, TONE } from './ui';

/** Hovering, or adding to the cart, takes a bite out of the cookie. */
export function ProductCard({ p, big = false }: { p: Product; big?: boolean }) {
  const { setCart, toast } = useStore(); const [bitten, setBitten] = useState(false); const [busy, setBusy] = useState(false);
  const v = p.variants[0]; const sold = p.available < (v?.pieces ?? 1); const dark = p.tone === 'chocolate';
  const add = async () => {
    setBusy(true);
    try { setCart(await api<Cart>('/cart/items', { body: { variant_id: v.id, quantity: 1 } })); setBitten(true); setTimeout(() => setBitten(false), 1800); toast(`${p.name} is in your cart`); } catch (e: any) { toast(e.message, true); } finally { setBusy(false); }
  };
  const tag = sold ? 'Sold out today' : p.percent_off ? `${p.percent_off}% off this week` : p.season ? `${p.season} only` : p.low_stock ? `${p.available} left` : null;
  return (
    <article className={cx('group flex flex-col', big && 'col-span-2 lg:row-span-2')}>
      <div className={cx('relative flex-1 overflow-hidden rounded-card', TONE[p.tone], big ? 'min-h-[340px]' : 'aspect-[4/4.4]')}>
        <Link to={`/shop/${p.slug}`} className="absolute inset-0 grid place-items-center" aria-label={p.name}>
          <img src={p.images[0]?.url} alt={p.images[0]?.alt} loading="lazy" width={900} height={900} className={cx('cookie absolute transition-opacity duration-150', big ? 'w-[88%] max-w-[620px]' : 'w-[84%]', p.images[1] && (bitten ? 'opacity-0' : 'group-hover:opacity-0'))} />
          {p.images[1] && <img src={p.images[1].url} alt="" loading="lazy" width={900} height={900} className={cx('cookie absolute transition-opacity duration-150', big ? 'w-[88%] max-w-[620px]' : 'w-[84%]', bitten ? 'opacity-100' : 'opacity-0 group-hover:opacity-100')} />}
        </Link>
        {tag && <span className="absolute left-3 top-3 rounded-control bg-vanilla px-2.5 py-1 text-sm font-semibold">{tag}</span>}
        <button onClick={add} disabled={sold || busy || !v} className={cx('absolute bottom-3 right-3 grid h-12 w-12 place-items-center rounded-full transition-colors disabled:hidden', dark ? 'bg-vanilla text-chocolate hover:bg-cream' : 'bg-chocolate text-vanilla hover:bg-cookie-deep')} aria-label={`Add ${p.name}, ${v?.name}, to cart`}><Plus /></button>
      </div>
      <div className="flex flex-col gap-1 pt-3 sm:flex-row sm:items-start sm:justify-between sm:gap-3">
        <div><h3 className={big ? 't-mid' : 'text-[1.22rem] leading-tight'}><Link to={`/shop/${p.slug}`}>{p.name}</Link></h3><p className="mt-1 text-[15px] leading-snug text-cookie-deep">{p.tagline}</p></div>
        <div className="shrink-0 sm:text-right"><span className="font-semibold tabular-nums">{v && money(v.price)}</span>{v && v.full_price > v.price && <s className="block text-sm text-cookie-deep">{money(v.full_price)}</s>}{p.rating && <div><Stars value={p.rating} /></div>}</div>
      </div>
    </article>
  );
}
