import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router';
import { Search } from 'lucide-react';
import { ProductCard } from '@/components/ProductCard';
import { Empty, Failed, Skeleton } from '@/components/ui';
import { useStore } from '@/lib/store';
import type { Product } from '@/lib/types';
import { cx, money, useLoad, useTitle } from '@/lib/util';

export default function Shop() {
  useTitle('Shop cookies'); const { categories } = useStore(); const [q, setQ] = useSearchParams(); const [text, setText] = useState(q.get('q') ?? '');
  const set = (k: string, v: string | null) => setQ((p) => { v ? p.set(k, v) : p.delete(k); return p; }, { replace: true });
  useEffect(() => { const t = setTimeout(() => { if ((q.get('q') ?? '') !== text) set('q', text || null); }, 300); return () => clearTimeout(t); }, [text]);
  const { data, error, reload } = useLoad<{ products: Product[] }>(`/products?${q}`); const cat = categories.find((c) => c.slug === q.get('category'));
  const chip = (on: boolean) => cx('min-h-11 shrink-0 rounded-full border-2 px-4 font-semibold', on ? 'border-chocolate bg-chocolate text-vanilla' : 'border-cookie/40 hover:border-chocolate');
  return (
    <div className="wrap py-10 lg:py-14">
      <h1 className="t-hero">{cat?.name ?? 'All cookies'}</h1><p className="mt-3 text-lg">{cat?.description ?? 'Baked to order, today or on the day you choose.'}</p>
      <div className="-mx-5 mt-7 flex gap-2 overflow-x-auto px-5 pb-2 sm:mx-0 sm:flex-wrap sm:px-0"><button className={chip(!cat)} onClick={() => set('category', null)}>Everything</button>{categories.map((c) => <button key={c.id} className={chip(cat?.id === c.id)} onClick={() => set('category', c.slug)}>{c.name}</button>)}</div>
      <div className="mt-5 grid grid-cols-2 gap-3 lg:grid-cols-[1fr_auto_auto_auto_auto]">
        <label className="relative col-span-2 lg:col-span-1"><span className="sr-only">Search cookies</span><Search size={18} className="absolute left-3.5 top-[15px] text-cookie" /><input className="field pl-10" type="search" placeholder="Search by name or ingredient" value={text} onChange={(e) => setText(e.target.value)} /></label>
        <select className="field" aria-label="Show" value={q.get('tag') ?? ''} onChange={(e) => set('tag', e.target.value)}><option value="">All kinds</option><option value="best">Best sellers</option><option value="new">New arrivals</option><option value="seasonal">Seasonal</option></select>
        <select className="field" aria-label="Price" value={q.get('max') ?? ''} onChange={(e) => set('max', e.target.value)}><option value="">Any price</option>{[500, 600, 1500, 2500].map((m) => <option key={m} value={m}>Up to {money(m)}</option>)}</select>
        <select className="field" aria-label="Sort by" value={q.get('sort') ?? ''} onChange={(e) => set('sort', e.target.value)}><option value="">Our picks first</option><option value="price_asc">Price, low to high</option><option value="price_desc">Price, high to low</option><option value="newest">Newest</option><option value="rating">Top rated</option></select>
        <label className="flex min-h-12 items-center gap-2.5 px-1"><input type="checkbox" className="h-5 w-5 accent-chocolate" checked={q.get('available') === '1'} onChange={(e) => set('available', e.target.checked ? '1' : null)} />In stock</label>
      </div>
      {error ? <Failed message={error.message} retry={reload} /> : !data ? <div className="mt-9 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">{Array.from({ length: 8 }, (_, i) => <Skeleton key={i} className="aspect-[4/5]" />)}</div>
        : data.products.length ? <div className="mt-9 grid grid-cols-2 gap-x-4 gap-y-10 sm:gap-x-8 lg:grid-cols-4 lg:gap-x-12 lg:gap-y-16">{data.products.map((p) => <ProductCard key={p.id} p={p} />)}</div>
        : <Empty title="No cookies match that"><p>Loosen a filter, or start again.</p><button className="btn btn-dark mt-5" onClick={() => { setText(''); setQ({}); }}>Clear filters</button></Empty>}
    </div>
  );
}
