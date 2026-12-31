import { lazy, Suspense, useEffect, useState } from 'react';
import { useParams, useSearchParams } from 'react-router';
import { Check as Tick } from 'lucide-react';
import type { Pin } from '@/components/LiveMap';
import { Empty, Failed, Field, Skeleton } from '@/components/ui';
import { api } from '@/lib/api';
import { useStore } from '@/lib/store';
import { cx, day, km, money, small, time, useLoad, usePoll, useTitle } from '@/lib/util';
const LiveMap = lazy(() => import('@/components/LiveMap'));

type Live = { delivery_status: string; distance_m: number; eta: string; driver: { name: string; photo: string | null; vehicle: string; plate: string | null } | null; position: { lat: number; lng: number; heading: number | null; at: string } | null } | null;
type Data = { number: string; status: string; payment_method: string; payment_status: string; is_scheduled: boolean; window_start: string; window_end: string; steps: { key: string; at: string | null }[]; lines: any[]; totals: Record<string, number>; pin: string | null; address: string; gift: { recipient: string; message: string | null } | null; bakery: { lat: number; lng: number }; destination: { lat: number; lng: number }; route: [number, number][] | null; route_is_estimate: boolean; live: Live };
const COPY: Record<string, [string, string]> = {
  pending_payment: ['Waiting for your payment', 'This page updates as soon as your bank confirms.'], received: ['We have your order', 'The kitchen will start your batch shortly.'], payment_confirmed: ['Paid, and on our list', 'The kitchen will start your batch shortly.'], baking: ['Your cookies are in the oven', 'This is the part where our street smells wonderful.'], packing: ['Packing your box', 'Each cookie goes in by hand.'], ready: ['Boxed and ready', 'Waiting for your driver to collect it.'],
  driver_assigned: ['Your driver is on the way to us', 'They will collect your box from the bakery.'], picked_up: ['Your driver has the box', 'They are about to set off.'], on_the_way: ['On the way to you', 'Watch the map. It moves when they do.'], arriving: ['Nearly at your door', 'Have your PIN ready.'], delivered: ['Delivered. Enjoy.', 'Best today. Ten seconds in the microwave brings tomorrow’s back to life.'], cancelled: ['This order was cancelled', 'If you paid by card, the refund goes back to the same card.'],
};
const STEP: Record<string, string> = { received: 'Order received', payment_confirmed: 'Payment confirmed', baking: 'Baking', packing: 'Packing your box', ready: 'Ready for pickup', driver_assigned: 'Driver assigned', picked_up: 'Collected by driver', on_the_way: 'On the way', arriving: 'Arriving soon', delivered: 'Delivered' };

function Lookup() {
  useTitle('Track order'); const [done, setDone] = useState(''); const [err, setErr] = useState('');
  const send = (e: React.FormEvent<HTMLFormElement>) => { e.preventDefault(); api('/track/resend', { body: Object.fromEntries(new FormData(e.currentTarget)) }).then((r) => setDone(r.message)).catch((x) => setErr(x.message)); };
  return <div className="wrap max-w-[560px] py-16"><h1 className="t-big">Track your order</h1><p className="mt-3 text-lg">Your confirmation email has a private tracking link. Lost it? We will send it again.</p>{done ? <p className="mt-6 rounded-control bg-pistachio p-4 font-semibold">{done}</p> : <form onSubmit={send} className="mt-7 grid gap-4"><Field label="Order number" name="number" placeholder="CRUMB-2026-000001" required /><Field label="Email used for the order" name="email" type="email" required error={err} /><button className="btn btn-dark">Email my tracking link</button></form>}</div>;
}
export default function Track() { const { number } = useParams(); const [q] = useSearchParams(); return number ? <Tracker number={number} token={q.get('t') ?? ''} /> : <Lookup />; }

function Tracker({ number, token }: { number: string; token: string }) {
  useTitle(`Order ${number}`); const { refreshCart } = useStore(); const headers = { 'X-Track-Token': token };
  const { data, setData, error, reload } = useLoad<Data>(`/track/${number}`, headers); const [ok, setOk] = useState(true); const [checked, setChecked] = useState(Date.now()); const [, tick] = useState(0);
  const out = data && ['picked_up', 'on_the_way', 'arriving'].includes(data.status); const closed = data && ['delivered', 'cancelled'].includes(data.status);
  usePoll(() => api<{ status: string; live: Live }>(`/track/${number}/live`, { headers }).then((r) => { setOk(true); setChecked(Date.now()); if (data && r.status !== data.status) reload(); else setData((d) => d && { ...d, live: r.live }); }).catch(() => setOk(false)), closed || !data ? null : out ? 5000 : 12000);
  useEffect(() => { const t = setInterval(() => tick((x) => x + 1), 5000); return () => clearInterval(t); }, []); useEffect(() => { if (data && data.status !== 'pending_payment') refreshCart(); }, [data?.status]);
  if (error && !data) return error.status === 404 ? <Empty title="This tracking link does not work"><p>{error.message}</p></Empty> : <Failed message={error.message} retry={reload} />;
  if (!data) return <div className="wrap py-10"><Skeleton className="h-[60vh]" /></div>;
  const [title, sub] = COPY[data.status] ?? ['Your order', '']; const L = data.live, pos = L?.position; const age = pos ? Math.round((Date.now() - +new Date(pos.at)) / 1000) : 0; const now = data.steps.map((s) => s.key).indexOf(data.status); const mins = L ? Math.max(1, Math.round((+new Date(L.eta) - Date.now()) / 60000)) : 0;
  const pins: Pin[] = [{ id: 'bakery', kind: 'bakery', label: 'Bakery', lat: data.bakery.lat, lng: data.bakery.lng }, { id: 'home', kind: 'home', label: 'Delivery address', ...data.destination }, ...(pos ? [{ id: 'driver', kind: 'driver' as const, label: 'Your driver', lat: pos.lat, lng: pos.lng, heading: pos.heading }] : [])];
  const fact = 'font-display text-3xl leading-none tabular-nums';
  return (
    <div>
      <section className={cx(data.status === 'cancelled' ? 'bg-cream' : closed ? 'bg-pistachio' : 'bg-caramel')}><div className="wrap flex flex-wrap items-end justify-between gap-x-12 gap-y-6 py-9">
        <div aria-live="polite"><p className="font-semibold">Order {data.number}</p><h1 className="t-big mt-1">{title}</h1><p className="mt-2 text-lg">{sub}</p></div>
        {L && !closed && <dl className="flex gap-9"><div><dt>{out && L.position ? 'Arriving in' : 'Expected by'}</dt><dd className={fact}>{out && L.position ? `${mins} min` : time(data.window_end)}</dd>{!out && <dd className="mt-1 text-[15px]">{day(data.window_end)}</dd>}</div><div><dt>{out ? 'Distance left' : 'Distance'}</dt><dd className={fact}>{km(L.distance_m)}</dd></div></dl>}
      </div></section>
      <div className="wrap grid gap-8 py-8 lg:grid-cols-[1.6fr_1fr] lg:items-start">
        <div className="grid min-w-0 gap-8">
          {data.status !== 'cancelled' && data.route && <div><Suspense fallback={<Skeleton className="h-[52vh]" />}><LiveMap label="Delivery map" className="h-[52vh] min-h-[340px] overflow-hidden rounded-card border border-cream-deep lg:h-[62vh]" pins={pins} routes={[{ id: 'r', line: data.route, dashed: data.route_is_estimate }]} fitKey={`${data.status}${pos ? 1 : 0}`} /></Suspense>
            {!closed && <p className="mt-2 flex items-center gap-2 text-[15px]" role="status"><span className={cx('h-2.5 w-2.5 rounded-full', !ok || age > 90 ? 'bg-strawberry' : 'bg-leaf')} />{!ok ? 'Connection lost. Trying again.' : pos ? (age > 90 ? `Your driver's signal dropped. Last seen at ${time(pos.at)}.` : `Driver position updated ${age < 8 ? 'just now' : `${age} seconds ago`}`) : `Connected. Last checked at ${time(new Date(checked).toISOString())}`}</p>}</div>}
          <section><h2 className="t-mid mb-4">What is inside</h2><ul className="divide-y divide-cream-deep border-y border-cream-deep">{data.lines.map((l) => <li key={l.id} className="flex items-center gap-4 py-3">{l.image && <img src={small(l.image)} alt="" className="cookie h-14 w-14 object-contain" />}<div className="flex-1"><b>{l.quantity} x {l.name}</b><p className="text-[15px] text-cookie-deep">{l.variant}{l.contents.length > 0 && `: ${l.contents.map((c: any) => `${c.quantity} ${c.name}`).join(', ')}`}</p></div><span className="tabular-nums">{money(l.total)}</span></li>)}</ul><p className="mt-3 flex justify-between font-display text-2xl"><span>Total</span><span>{money(data.totals.total)}</span></p>{data.payment_status === 'due' && <p>Pay the driver in cash.</p>}</section>
        </div>
        <aside className="grid gap-6">
          {data.pin && data.status !== 'pending_payment' && <div className="on-dark rounded-card bg-chocolate p-6 text-vanilla"><p className="font-semibold">Your delivery PIN</p><p className="mt-1 font-display text-6xl tracking-[.12em]" data-testid="pin">{data.pin}</p><p className="mt-2 text-cream-deep">Give it to the driver once the box is in your hands.</p></div>}
          {L?.driver && !closed && <div className="panel flex items-center gap-4 p-5">{L.driver.photo ? <img src={L.driver.photo} alt="" className="h-16 w-16 rounded-full object-cover" /> : <span className="grid h-16 w-16 place-items-center rounded-full bg-pistachio font-display text-2xl">{L.driver.name[0]}</span>}<div><p className="font-display text-xl">{L.driver.name}</p><p className="text-cookie-deep">{[L.driver.vehicle, L.driver.plate].filter(Boolean).join(', ') || 'Your driver'}</p></div></div>}
          {data.status !== 'cancelled' && <ol className="panel p-6">{data.steps.map((s, i) => { const done = !!s.at || i < now, here = s.key === data.status; const cash = s.key === 'payment_confirmed' && data.payment_method === 'cod'; return <li key={s.key} aria-current={here ? 'step' : undefined} className="relative flex gap-4 pb-5 last:pb-0">{i < 9 && <span className={cx('absolute left-[13px] top-7 h-[calc(100%-22px)] w-0.5', i < now ? 'bg-chocolate' : 'bg-cream-deep')} />}<span className={cx('grid h-7 w-7 shrink-0 place-items-center rounded-full border-2', here ? 'border-chocolate bg-caramel' : done ? 'border-chocolate bg-chocolate text-vanilla' : 'border-cream-deep')}>{done && !here && <Tick size={15} strokeWidth={3} />}</span><span className={cx('flex-1', here ? 'font-bold' : !done && 'text-cookie')}>{cash ? 'Cash on delivery' : STEP[s.key]}</span>{s.at && <time className="text-[15px] tabular-nums text-cookie-deep">{time(s.at)}</time>}</li>; })}</ol>}
          <div className="panel p-5"><p className="font-semibold">{data.gift ? `For ${data.gift.recipient}` : 'Delivering to'}</p><p>{data.address}</p>{data.gift?.message && <p className="mt-2 text-cookie-deep">Card: {data.gift.message}</p>}</div>
        </aside>
      </div>
    </div>
  );
}
