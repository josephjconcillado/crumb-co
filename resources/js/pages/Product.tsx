import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { Heart } from 'lucide-react';
import { ProductCard } from '@/components/ProductCard';
import { Area, Empty, Failed, Skeleton, Stars, Stepper, TONE } from '@/components/ui';
import { api } from '@/lib/api';
import { useStore } from '@/lib/store';
import type { Cart, Product } from '@/lib/types';
import { cx, day, money, useLoad, useTitle } from '@/lib/util';

type Data = { product: Product; reviews: { id: number; rating: number; body: string; name: string; date: string }[]; related: Product[]; favorite: boolean; can_review: boolean };
export default function ProductPage() {
  const { slug } = useParams(); const { data, setData, error, reload } = useLoad<Data>(`/products/${slug}`); const { setCart, setDrawer, toast, user } = useStore(); const go = useNavigate();
  const [vi, setVi] = useState(0); const [qty, setQty] = useState(1); const [img, setImg] = useState(0); const [busy, setBusy] = useState(false); const [rev, setRev] = useState({ rating: 5, body: '' });
  useEffect(() => { setVi(0); setQty(1); setImg(0); }, [slug]); useTitle(data?.product.name ?? 'Cookie');
  if (error) return error.status === 404 ? <Empty title="We no longer bake this one"><Link className="btn btn-dark mt-2" to="/shop">See what is in the oven</Link></Empty> : <Failed message={error.message} retry={reload} />;
  if (!data) return <div className="wrap grid gap-10 py-10 lg:grid-cols-2"><Skeleton className="aspect-square" /><div className="grid content-start gap-4"><Skeleton className="h-16" /><Skeleton className="h-28" /><Skeleton className="h-14" /></div></div>;
  const p = data.product, v = p.variants[vi] ?? p.variants[0]; const fits = Math.floor(p.available / v.pieces); const sold = fits < 1;
  const add = async () => { setBusy(true); try { setCart(await api<Cart>('/cart/items', { body: { variant_id: v.id, quantity: qty } })); setDrawer(true); } catch (e: any) { toast(e.message, true); } finally { setBusy(false); } };
  const fav = async () => { if (!user) return go(`/login?next=/shop/${slug}`); const r = await api(`/products/${p.id}/favorite`, { method: 'POST' }); setData({ ...data, favorite: r.favorite }); toast(r.favorite ? 'Saved to your favourites' : 'Removed from your favourites'); };
  const review = (e: React.FormEvent) => { e.preventDefault(); api(`/products/${p.id}/reviews`, { body: rev }).then((r) => { toast(r.message); setData({ ...data, can_review: false }); }).catch((x) => toast(x.message, true)); };
  return (
    <>
      <div className="grid lg:grid-cols-2">
        <div className={cx('px-5 pb-6 pt-4 lg:p-10', TONE[p.tone])}><div className="lg:sticky lg:top-24"><div className="mx-auto grid aspect-square place-items-center max-lg:max-w-[460px] lg:max-w-[74svh]"><img src={p.images[img]?.url} alt={p.images[img]?.alt} width={900} height={900} className="cookie w-full" /></div>
          {p.images.length > 1 && <div className="mt-3 flex justify-center gap-3">{p.images.map((x, i) => <button key={x.id} onClick={() => setImg(i)} aria-label={`Picture ${i + 1}`} aria-pressed={i === img} className={cx('grid h-20 w-20 place-items-center rounded-full border-2', i === img ? 'border-chocolate' : 'border-transparent')}><img src={x.url} alt="" className="cookie w-[84%]" /></button>)}</div>}</div></div>
        <div className="px-5 py-10 sm:px-8 lg:max-w-[660px] lg:px-14 lg:py-14"><Link to={`/shop?category=${p.category.slug}`} className="link font-semibold">{p.category.name}</Link><h1 className="t-hero mt-3">{p.name}</h1>
          <div className="mt-3 flex items-center gap-4">{p.rating ? <Stars value={p.rating} count={p.reviews_count} /> : <span className="text-cookie-deep">No reviews yet</span>}{p.season && <span className="font-semibold">{p.season} only</span>}</div>
          <p className="mt-5 text-lg">{p.description}</p>
          <fieldset className="mt-7"><legend className="mb-2 font-semibold">Size</legend><div className="grid gap-2 sm:grid-cols-3">{p.variants.map((x, i) => <label key={x.id} className={cx('cursor-pointer rounded-control border-2 px-4 py-3 has-[:focus-visible]:outline-3 has-[:focus-visible]:outline-chocolate', i === vi ? 'border-chocolate bg-white' : 'border-cookie/35')}><input type="radio" name="size" className="sr-only" checked={i === vi} onChange={() => { setVi(i); setQty(1); }} /><span className="block font-semibold">{x.name}</span><span className="tabular-nums">{money(x.price)} {x.full_price > x.price && <s className="text-cookie-deep">{money(x.full_price)}</s>}</span></label>)}</div></fieldset>
          <p className="mt-4">{sold ? 'Sold out in this size today. We bake again tomorrow.' : p.low_stock ? `Only ${p.available} left today.` : 'In stock. Baked when you order.'}</p>
          <div className="mt-4 flex flex-wrap gap-3"><Stepper label={p.name} value={qty} min={1} max={Math.max(1, Math.min(fits, 50))} onChange={setQty} /><button className="btn btn-dark flex-1 whitespace-nowrap max-sm:order-last max-sm:basis-full" disabled={sold || busy} onClick={add}>{sold ? 'Sold out' : `Add to cart, ${money(v.price * qty)}`}</button><button className="btn btn-line !px-4" onClick={fav} aria-pressed={data.favorite} aria-label={data.favorite ? 'Remove from favourites' : 'Save to favourites'}><Heart className={data.favorite ? 'fill-current' : ''} /></button></div>
          {p.is_surprise && <p className="mt-5 rounded-control bg-strawberry p-4 font-semibold">Not suitable for anyone with a food allergy. Any cookie on our menu can be inside.</p>}
          <dl className="mt-8 divide-y divide-cream-deep border-y border-cream-deep">{([['Contains', p.allergens.join(', ') || 'Ask us before ordering'], ['Dietary', p.dietary.join(', ')], ['Ingredients', p.ingredients]] as const).filter(([, x]) => x).map(([k, x]) => <div key={k} className="grid gap-1 py-4 sm:grid-cols-[130px_1fr]"><dt className="font-semibold">{k}</dt><dd>{x}</dd></div>)}</dl>
          <p className="mt-3 text-[15px] text-cookie-deep">Everything is made in one kitchen, so traces of other allergens are possible.{p.images[0]?.url.startsWith('/img/photos/') && ' The photo shows a similar cookie, so go by the ingredients, not the picture.'}</p></div>
      </div>
      <section className="wrap grid gap-10 py-12 lg:grid-cols-[1fr_1.4fr]"><h2 className="t-mid">Reviews</h2><div>
        {data.can_review && <form onSubmit={review} className="panel mb-8 grid gap-4 p-5"><p className="font-semibold">You have had this one. How was it?</p><Stepper label="stars out of 5" value={rev.rating} min={1} max={5} onChange={(rating) => setRev({ ...rev, rating })} /><Area label="Your review" value={rev.body} maxLength={1000} onChange={(e) => setRev({ ...rev, body: e.target.value })} /><button className="btn btn-dark w-fit">Post review</button></form>}
        {data.reviews.length ? <ul className="grid gap-7">{data.reviews.map((r) => <li key={r.id}><Stars value={r.rating} /><p className="mt-1 text-lg">{r.body}</p><p className="mt-1 text-cookie-deep">{r.name}, {day(r.date)}</p></li>)}</ul> : <p className="text-lg">Nobody has reviewed this cookie yet. Customers can leave a review once their order is delivered.</p>}</div></section>
      <section className="wrap pb-20 pt-6"><h2 className="t-mid mb-6">Goes well with</h2><div className="grid grid-cols-2 gap-x-4 gap-y-10 sm:gap-x-8 lg:grid-cols-4 lg:gap-x-12">{data.related.map((r) => <ProductCard key={r.id} p={r} />)}</div></section>
    </>
  );
}
