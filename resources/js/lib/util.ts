import { useCallback, useEffect, useRef, useState } from 'react';
import { api, ApiError } from './api';

let currency = 'CAD';
export const setCurrency = (c: string) => { currency = c; };
export const money = (c: number) => new Intl.NumberFormat('en-CA', { style: 'currency', currency, currencyDisplay: 'narrowSymbol' }).format(c / 100);
export const time = (s: string) => new Date(s).toLocaleTimeString('en-CA', { hour: 'numeric', minute: '2-digit' }).replace(/([ap])\.m\./, '$1m');
export const day = (s: string, long = false) => new Date(s.length === 10 ? s + 'T12:00' : s).toLocaleDateString('en-CA', { weekday: long ? 'long' : 'short', month: 'short', day: 'numeric' });
export const km = (m: number) => (m < 950 ? `${Math.max(50, Math.round(m / 50) * 50)} m` : `${(m / 1000).toFixed(1)} km`);
export const cx = (...a: (string | false | null | undefined)[]) => a.filter(Boolean).join(' ');
export const small = (u?: string | null) => (u?.startsWith('/img/cookies/') ? u.replace('.webp', '-sm.webp') : (u ?? ''));

/** Loads data once per path, with loading and error states. */
export function useLoad<T>(path: string | null, headers?: Record<string, string>) {
  const [data, setData] = useState<T | null>(null); const [error, setError] = useState<ApiError | null>(null); const [n, setN] = useState(0); const h = useRef(headers); h.current = headers;
  useEffect(() => {
    if (!path) return; let live = true; setError(null);
    api<T>(path, { headers: h.current }).then((d) => live && setData(d)).catch((e) => live && setError(e));
    return () => { live = false; };
  }, [path, n]);
  return { data, setData, error, reload: useCallback(() => setN((x) => x + 1), []) };
}

/** Runs fn on a timer, and stops while the tab is hidden. */
export function usePoll(fn: () => void, ms: number | null) {
  const f = useRef(fn); f.current = fn;
  useEffect(() => {
    if (!ms) return; const t = setInterval(() => { if (!document.hidden) f.current(); }, ms); const v = () => { if (!document.hidden) f.current(); };
    document.addEventListener('visibilitychange', v); return () => { clearInterval(t); document.removeEventListener('visibilitychange', v); };
  }, [ms]);
}

export function useTitle(t: string) { useEffect(() => { document.title = t ? `${t} | CRUMB & CO.` : 'CRUMB & CO. | Baked with love. Delivered with delight.'; }, [t]); }
