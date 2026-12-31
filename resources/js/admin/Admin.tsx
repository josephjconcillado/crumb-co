import { useState } from 'react';
import { Link, NavLink, Route, Routes } from 'react-router';
import { Bell, Menu } from 'lucide-react';
import { Logo, Sheet } from '@/components/ui';
import { api } from '@/lib/api';
import { useStore } from '@/lib/store';
import { cx, day, time, useLoad, usePoll } from '@/lib/util';
import { Dashboard, OrderPage, Orders } from './Orders';
import { Dispatch } from './Dispatch';
import { Products, Reviews } from './Products';
import { Customers, Drivers } from './People';
import { Audit, DeliverySetup, Promotions, SettingsPage } from './Settings';

const NAV = [['/admin', 'Today'], ['/admin/orders', 'Orders'], ['/admin/dispatch', 'Dispatch'], ['/admin/products', 'Products'], ['/admin/promotions', 'Promotions'], ['/admin/customers', 'Customers'], ['/admin/drivers', 'Drivers'], ['/admin/reviews', 'Reviews'], ['/admin/delivery', 'Delivery setup'], ['/admin/settings', 'Settings'], ['/admin/audit', 'Activity log']] as const;
export default function Admin() {
  const { setUser } = useStore(); const [menu, setMenu] = useState(false); const [bell, setBell] = useState(false); const { data, reload } = useLoad<any>('/account/notifications'); usePoll(reload, 15000);
  const logout = () => api('/auth/logout', { method: 'POST' }).then(() => { setUser(null); location.href = '/login'; });
  const links = <nav className="grid gap-0.5" aria-label="Admin">{NAV.map(([to, l]) => <NavLink key={to} to={to} end={to === '/admin'} onClick={() => setMenu(false)} className={({ isActive }) => cx('flex min-h-11 items-center rounded-control px-3 font-semibold', isActive ? 'bg-caramel text-chocolate' : 'hover:bg-white/10 max-lg:hover:bg-cream')}>{l}</NavLink>)}<Link to="/" className="mt-4 flex min-h-11 items-center px-3">View the shop</Link><button onClick={logout} className="flex min-h-11 items-center px-3 text-left">Log out</button></nav>;
  return (
    <div className="min-h-dvh bg-[#FBF3E6] text-[16px] lg:grid lg:grid-cols-[228px_1fr]">
      <aside className="on-dark no-print sticky top-0 hidden h-dvh overflow-y-auto bg-chocolate p-4 text-vanilla lg:block" style={{ '--chip': '#35231C' } as React.CSSProperties}><Logo className="mb-7 px-2" />{links}</aside>
      <div className="min-w-0">
        <header className="no-print sticky top-0 z-30 flex h-16 items-center justify-between border-b border-cream-deep bg-[#FBF3E6] px-4 lg:justify-end lg:px-8"><button className="grid h-11 w-11 place-items-center lg:hidden" onClick={() => setMenu(true)} aria-label="Menu"><Menu /></button><Logo className="lg:hidden" /><button className="relative grid h-11 w-11 place-items-center" onClick={() => setBell(true)} aria-label={`Notifications, ${data?.unread ?? 0} unread`}><Bell size={22} />{data?.unread > 0 && <span className="absolute right-0 top-0.5 grid h-5 min-w-5 place-items-center rounded-full bg-berry px-1 text-xs font-bold text-vanilla">{data.unread}</span>}</button></header>
        <main className="px-4 py-7 lg:px-8"><Routes><Route index element={<Dashboard />} /><Route path="orders" element={<Orders />} /><Route path="orders/:id" element={<OrderPage />} /><Route path="dispatch" element={<Dispatch />} /><Route path="products" element={<Products />} /><Route path="promotions" element={<Promotions />} /><Route path="customers" element={<Customers />} /><Route path="drivers" element={<Drivers />} /><Route path="reviews" element={<Reviews />} /><Route path="delivery" element={<DeliverySetup />} /><Route path="settings" element={<SettingsPage />} /><Route path="audit" element={<Audit />} /></Routes></main>
      </div>
      <Sheet open={menu} onClose={() => setMenu(false)} title="Menu"><div className="p-4">{links}</div></Sheet>
      <Sheet open={bell} onClose={() => setBell(false)} title="Notifications"><div className="overflow-y-auto p-5">{data?.unread > 0 && <button className="btn btn-line btn-sm mb-3" onClick={() => api('/account/notifications/read', { method: 'POST' }).then(reload)}>Mark all as read</button>}<ul className="divide-y divide-cream-deep">{data?.items.map((n: any) => <li key={n.id} className="py-3"><Link to={n.link} onClick={() => setBell(false)} className={cx('link', !n.read && 'font-bold')}>{n.title}</Link><p>{n.body}</p><p className="text-sm text-cookie-deep">{day(n.at)}, {time(n.at)}</p></li>)}</ul>{!data?.items.length && <p>New orders and delivery problems show up here.</p>}</div></Sheet>
    </div>
  );
}
