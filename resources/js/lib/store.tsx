import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { api } from './api';
import { setCurrency } from './util';
import type { Cart, Category, Settings, User } from './types';

type Store = { ready: boolean; failed: boolean; settings: Settings; categories: Category[]; user: User | null; setUser: (u: User | null) => void; cart: Cart | null; setCart: (c: Cart) => void; refreshCart: () => void; drawer: boolean; setDrawer: (b: boolean) => void; toast: (m: string, bad?: boolean) => void; reloadBoot: () => Promise<void> };
const Ctx = createContext<Store>(null!);
export const useStore = () => useContext(Ctx);

export function StoreProvider({ children }: { children: ReactNode }) {
  const [boot, setBoot] = useState<{ settings: Settings; categories: Category[] } | null>(null); const [failed, setFailed] = useState(false);
  const [user, setUser] = useState<User | null>(null); const [cart, setCart] = useState<Cart | null>(null); const [drawer, setDrawer] = useState(false);
  const [msg, setMsg] = useState<{ m: string; bad?: boolean } | null>(null); const timer = useRef(0);
  const toast = useCallback((m: string, bad?: boolean) => { setMsg({ m, bad }); clearTimeout(timer.current); timer.current = window.setTimeout(() => setMsg(null), bad ? 7000 : 4000); }, []);
  const refreshCart = useCallback(() => { api<Cart>('/cart').then(setCart).catch(() => {}); }, []);
  const reloadBoot = useCallback(async () => { try { const b = await api('/boot'); setCurrency(b.settings.currency); setBoot(b); setUser(b.user); setFailed(false); } catch { setFailed(true); } }, []);
  useEffect(() => { reloadBoot().then(refreshCart); }, [reloadBoot, refreshCart]);
  const v = useMemo(() => ({ ready: !!boot, failed, settings: boot?.settings as Settings, categories: boot?.categories ?? [], user, setUser, cart, setCart, refreshCart, drawer, setDrawer, toast, reloadBoot }), [boot, failed, user, cart, drawer, refreshCart, toast, reloadBoot]);
  return (
    <Ctx.Provider value={v}>
      {children}
      <div role="status" aria-live="polite" className="pointer-events-none fixed inset-x-0 bottom-24 z-[80] lg:bottom-6 flex justify-center px-4">
        {msg && <p className={`pointer-events-auto max-w-md rounded-control px-5 py-3 font-semibold text-vanilla shadow-lg ${msg.bad ? 'bg-berry' : 'bg-chocolate'}`}>{msg.m}</p>}
      </div>
    </Ctx.Provider>
  );
}
