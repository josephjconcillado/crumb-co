import { useEffect, useState } from 'react';
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router';
import { Menu, ShoppingBag, User as UserIcon } from 'lucide-react';
import { api } from '@/lib/api';
import { useStore } from '@/lib/store';
import type { Cart, Line } from '@/lib/types';
import { cx, money, small } from '@/lib/util';
import { Empty, Logo, Sheet, Stepper, TONE } from './ui';

const NAV = [['/', 'Home'], ['/shop', 'Shop'], ['/box', 'Build your box'], ['/story', 'Our story'], ['/track', 'Track order']] as const;

export function CartLines({ items }: { items: Line[] }) {
  const { setCart, toast } = useStore();
  const change = (id: number, quantity: number) => api<Cart>(`/cart/items/${id}`, { method: 'PATCH', body: { quantity } }).then(setCart).catch((e) => toast(e.message, true));
  return (
    <ul className="divide-y divide-cream-deep">
      {items.map((l) => (
        <li key={l.id} className="flex gap-4 py-4">
          <div className={cx('grid h-20 w-20 shrink-0 place-items-center rounded-[10px]', TONE[l.tone])}>{l.image && <img src={small(l.image)} alt="" className="cookie w-[86%]" />}</div>
          <div className="min-w-0 flex-1">
            <div className="flex justify-between gap-3"><h3 className="text-lg leading-tight">{l.slug ? <Link to={`/shop/${l.slug}`}>{l.name}</Link> : `${l.name} box`}</h3><span className="font-semibold tabular-nums">{money(l.total)}</span></div>
            <p className="text-[15px] text-cookie-deep">{l.variant}{l.contents.length > 0 && `: ${l.contents.map((c) => `${c.quantity} ${c.name}`).join(', ')}`}</p>
            {l.gift_note && <p className="mt-1 text-[15px]">Card: {l.gift_note}</p>}
            <div className="mt-2 flex items-center gap-4 max-[350px]:gap-2"><Stepper label={l.name} value={l.quantity} min={1} onChange={(q) => change(l.id, q)} /><button className="link min-h-11 text-[15px]" onClick={() => change(l.id, 0)}>Remove</button></div>
          </div>
        </li>
      ))}
    </ul>
  );
}

function CartDrawer() {
  const { cart, drawer, setDrawer } = useStore(); const go = useNavigate(); const to = (p: string) => { setDrawer(false); go(p); };
  return (
    <Sheet open={drawer} onClose={() => setDrawer(false)} title="Your cart">
      {!cart?.items.length ? <Empty title="Nothing in here yet"><p>Pick a few favourites, or fill a box your own way.</p><button className="btn btn-dark mt-5" onClick={() => to('/shop')}>Shop cookies</button></Empty> : <>
        <div className="flex-1 overflow-y-auto px-5"><CartLines items={cart.items} /></div>
        <div className="border-t border-cream-deep bg-cream px-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] pt-4"><div className="flex justify-between text-lg font-semibold"><span>Subtotal</span><span className="tabular-nums">{money(cart.subtotal - cart.discount)}</span></div><p className="mb-4 text-[15px] text-cookie-deep">Delivery and tax are added at checkout.</p><div className="grid grid-cols-2 gap-3"><button className="btn btn-line" onClick={() => to('/cart')}>View cart</button><button className="btn btn-dark" onClick={() => to('/checkout')}>Check out</button></div></div>
      </>}
    </Sheet>
  );
}

export function Layout() {
  const { settings, user, cart, setDrawer, toast } = useStore(); const [menu, setMenu] = useState(false); const loc = useLocation(); const [email, setEmail] = useState('');
  useEffect(() => { setMenu(false); setDrawer(false); if (!loc.hash) window.scrollTo({ top: 0, behavior: 'instant' as ScrollBehavior }); }, [loc.pathname]);
  const home = loc.pathname === '/'; const acct = user?.role === 'admin' ? '/admin' : user?.role === 'driver' ? '/driver' : '/account';
  const join = (e: React.FormEvent) => { e.preventDefault(); api('/newsletter', { body: { email } }).then((r) => { toast(r.message); setEmail(''); }).catch((x) => toast(x.message, true)); };
  const link = ({ isActive }: { isActive: boolean }) => cx('py-2 font-semibold underline-offset-8 decoration-2', isActive ? 'underline' : 'hover:underline');
  return (
    <>
      <a href="#main" className="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:bg-chocolate focus:p-4 focus:text-vanilla">Skip to content</a>
      {settings.announcements.length > 0 && <div className="on-dark bg-chocolate text-[15px] text-vanilla"><div className="wrap flex justify-center gap-12 py-2 text-center">{settings.announcements.map((a, i) => <span key={i} className={i ? 'hidden lg:inline' : ''}>{a}</span>)}</div></div>}
      <header className={cx('sticky top-0 z-40', home ? 'bg-pistachio' : 'border-b border-cream-deep bg-vanilla')} style={{ '--chip': home ? '#A6B58A' : '#FFF8EE' } as React.CSSProperties}>
        <div className="wrap flex h-[72px] items-center justify-between gap-2">
          <Link to="/" aria-label={`${settings.business_name} home`}>{settings.logo ? <img src={settings.logo} alt={settings.business_name} className="h-11" /> : <Logo />}</Link>
          <nav className="hidden items-center gap-7 lg:flex" aria-label="Main">{NAV.slice(1).map(([to, l]) => <NavLink key={to} to={to} className={link}>{l}</NavLink>)}</nav>
          <div className="flex items-center">
            <Link to={user ? acct : '/login'} className="grid h-12 w-[44px] place-items-center max-[350px]:w-[38px] sm:w-12" aria-label={user ? 'Your account' : 'Log in'}><UserIcon size={23} /></Link>
            <button onClick={() => setDrawer(true)} className="relative grid h-12 w-[44px] place-items-center max-[350px]:w-[38px] sm:w-12" aria-label={`Cart, ${cart?.count ?? 0} items`}><ShoppingBag size={23} />{!!cart?.count && <span className="absolute right-0.5 top-1 grid h-5 min-w-5 place-items-center rounded-full bg-chocolate px-1 text-xs font-bold text-vanilla">{cart.count}</span>}</button>
            <button className="grid h-12 w-[44px] place-items-center max-[350px]:w-[38px] sm:w-12 lg:hidden" onClick={() => setMenu(true)} aria-label="Menu"><Menu /></button>
          </div>
        </div>
      </header>
      <Sheet open={menu} onClose={() => setMenu(false)} title="Menu"><nav className="flex flex-col px-5 py-4" aria-label="Mobile">{[...NAV, [user ? acct : '/login', user ? 'Account' : 'Log in'] as const].map(([to, l]) => <Link key={to} to={to} onClick={() => setMenu(false)} className="border-b border-cream-deep py-4 font-display text-[1.9rem] leading-none">{l}</Link>)}</nav></Sheet>
      <CartDrawer />
      <main id="main" className="min-h-[60vh]"><Outlet /></main>
      <footer className="on-dark bg-chocolate text-vanilla" style={{ '--chip': '#35231C' } as React.CSSProperties}>
        <div className="wrap grid gap-12 py-16 md:grid-cols-[1.4fr_1fr_1fr]">
          <div><h2 className="t-mid max-w-md">First to know when a new cookie leaves the oven.</h2><form onSubmit={join} className="mt-5 flex max-w-md flex-col gap-2 sm:flex-row"><input type="email" required aria-label="Email address" placeholder="you@example.com" value={email} onChange={(e) => setEmail(e.target.value)} className="field text-chocolate" /><button className="btn btn-light shrink-0">Sign me up</button></form></div>
          <nav aria-label="Footer" className="flex flex-col gap-1.5">{[['/shop', 'All cookies'], ['/box', 'Build your box'], ['/track', 'Track order'], ['/policies/delivery', 'Delivery and refunds'], ['/policies/allergens', 'Allergens'], ['/policies/privacy', 'Privacy'], ['/policies/terms', 'Terms'], ['/photo-credits', 'Photo credits']].map(([t, l]) => <Link key={t} to={t} className="w-fit py-1 underline-offset-4 hover:underline">{l}</Link>)}</nav>
          <div className="flex flex-col gap-1.5"><Logo className="mb-3" />{settings.contact.address && <p>{settings.contact.address}</p>}{settings.contact.phone && <a href={`tel:${settings.contact.phone}`}>{settings.contact.phone}</a>}{settings.contact.email && <a href={`mailto:${settings.contact.email}`}>{settings.contact.email}</a>}{Object.entries(settings.social).filter(([, u]) => u).map(([n, u]) => <a key={n} href={u} rel="noreferrer" target="_blank" className="capitalize underline-offset-4 hover:underline">{n}</a>)}<p className="mt-4 text-cream-deep">© {new Date().getFullYear()} {settings.business_name}</p></div>
        </div>
      </footer>
    </>
  );
}
