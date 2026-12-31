import { useEffect, useMemo, useState } from 'react';
import { useSearchParams } from 'react-router';
import { Minus, Plus } from 'lucide-react';
import { BoxTray, type Slot } from '@/components/BoxTray';
import { Area, Failed, Skeleton, TONE } from '@/components/ui';
import { api } from '@/lib/api';
import { useStore } from '@/lib/store';
import type { Cart, Product } from '@/lib/types';
import { cx, money, small, useLoad, useTitle } from '@/lib/util';

type Data = { boxes: { id: number; name: string; size: number; price_cents: number }[]; cookies: Product[] };
export default function Box() {
  useTitle('Build your box'); const { data, error, reload } = useLoad<Data>('/boxes'); const [q] = useSearchParams(); const { setCart, setDrawer, toast } = useStore();
  const [size, setSize] = useState(+(q.get('size') ?? 6)); const [picks, setPicks] = useState<number[]>([]); const [note, setNote] = useState(''); const [busy, setBusy] = useState(false);
  useEffect(() => { if (data) { const ok = (q.get('pick') ?? '').split(',').map(Number).filter((id) => data.cookies.some((c) => c.id === id && c.available > 0)); setPicks(ok.slice(0, size)); if (!data.boxes.some((b) => b.size === size)) setSize(data.boxes[0]?.size ?? 6); } }, [data]);
  const by = useMemo(() => new Map(data?.cookies.map((c) => [c.id, c])), [data]);
  if (error) return <Failed message={error.message} retry={reload} />;
  const box = data?.boxes.find((b) => b.size === size);
  if (!data || !box) return <div className="wrap grid gap-8 py-12 lg:grid-cols-2"><Skeleton className="aspect-[3/2]" /><Skeleton className="h-96" /></div>;
  const count = (id: number) => picks.filter((p) => p === id).length; const left = size - picks.length; const extra = picks.reduce((s, id) => s + (by.get(id)?.box_surcharge ?? 0), 0);
  const slots: Slot[] = Array.from({ length: size }, (_, i) => { const c = by.get(picks[i]); return c ? { id: c.id, name: c.name, image: c.images[0].url } : null; });
  const resize = (n: number) => { setSize(n); if (picks.length > n) { setPicks(picks.slice(0, n)); toast(`We kept your first ${n} cookies`); } };
  const drop = (id: number) => { const i = picks.lastIndexOf(id); setPicks(picks.filter((_, k) => k !== i)); };
  const add = async () => {
    setBusy(true); const contents = [...new Set(picks)].map((id) => ({ product_id: id, quantity: count(id) }));
    try { setCart(await api<Cart>('/cart/boxes', { body: { box_id: box.id, contents, gift_note: note || null } })); setPicks([]); setNote(''); setDrawer(true); } catch (e: any) { toast(e.message, true); } finally { setBusy(false); }
  };
  const action = <button className="btn btn-dark w-full" disabled={left > 0 || busy} onClick={add}>{left > 0 ? `${left} more to go` : `Add to cart, ${money(box.price_cents + extra)}`}</button>;
  return (
    <div className="wrap pb-32 pt-10 lg:pb-20"><h1 className="t-big">Build your box</h1>
      <fieldset className="mt-6 flex flex-wrap gap-2"><legend className="sr-only">Box size</legend>{data.boxes.map((b) => <button key={b.id} type="button" aria-pressed={b.size === size} onClick={() => resize(b.size)} className={cx('rounded-control border-2 px-4 py-2.5 text-left', b.size === size ? 'border-chocolate bg-chocolate text-vanilla' : 'border-cookie/40 hover:border-chocolate')}><span className="font-semibold">{b.size} cookies</span> <span className="tabular-nums">{money(b.price_cents)}</span></button>)}</fieldset>
      <div className="mt-8 grid gap-10 lg:grid-cols-[1fr_1.05fr] lg:items-start">
        <div className="lg:sticky lg:top-24"><BoxTray slots={slots} />
          <div className="mt-5"><div className="flex justify-between text-lg"><p aria-live="polite" className="font-semibold">{left ? `${picks.length} of ${size} spaces filled` : 'Your box is full'}</p>{picks.length > 0 && <button className="link" onClick={() => setPicks([])}>Empty the box</button>}</div>
            <div className="mt-2 flex h-3 gap-[3px]" role="progressbar" aria-valuenow={picks.length} aria-valuemax={size} aria-label="Spaces filled">{slots.map((s, i) => <span key={i} className={cx('flex-1 rounded-[2px] transition-colors', s ? 'bg-chocolate' : 'bg-cream-deep')} />)}</div></div>
          <div className="mt-5 hidden gap-4 lg:grid"><Area label="Card message (optional)" maxLength={240} placeholder="Happy birthday, Mina. Save me one." value={note} onChange={(e) => setNote(e.target.value)} />{action}{extra > 0 && <p className="text-[15px] text-cookie-deep">Includes {money(extra)} for signature and stuffed cookies.</p>}</div></div>
        <ul className="divide-y divide-cream-deep border-y border-cream-deep">{data.cookies.map((c) => { const n = count(c.id), out = c.available - n < 1; return (
          <li key={c.id} className="flex items-center gap-4 py-3.5"><div className={cx('grid h-20 w-20 shrink-0 place-items-center rounded-[10px]', TONE[c.tone])}><img src={small(c.images[0].url)} alt="" loading="lazy" className="cookie w-[88%]" /></div>
            <div className="min-w-0 flex-1"><h2 className="text-xl leading-tight">{c.name}</h2><p className="text-[15px] leading-snug text-cookie-deep">{c.available ? `${c.available - n} available` : 'Sold out today'}{c.box_surcharge > 0 && `, adds ${money(c.box_surcharge)}`}</p><p className="text-sm text-cookie-deep">Contains {c.allergens.join(', ').toLowerCase()}</p></div>
            <div className="flex shrink-0 items-center">{n > 0 && <><button className="grid h-12 w-11 place-items-center" onClick={() => drop(c.id)} aria-label={`Remove one ${c.name}`}><Minus /></button><span className="w-6 text-center font-display text-xl tabular-nums">{n}</span></>}<button className="grid h-12 w-12 place-items-center rounded-full bg-chocolate text-vanilla disabled:opacity-30" disabled={left < 1 || out} onClick={() => setPicks([...picks, c.id])} aria-label={`Add ${c.name}`}><Plus /></button></div></li>); })}</ul>
        <div className="lg:hidden"><Area label="Card message (optional)" maxLength={240} value={note} onChange={(e) => setNote(e.target.value)} /></div>
      </div>
      <div className="fixed inset-x-0 bottom-0 z-30 border-t border-cream-deep bg-vanilla p-4 pb-[max(1rem,env(safe-area-inset-bottom))] lg:hidden">{action}</div>
    </div>
  );
}
