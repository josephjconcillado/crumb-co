import { useEffect, useId, useRef, type InputHTMLAttributes, type ReactNode, type SelectHTMLAttributes, type TextareaHTMLAttributes } from 'react';
import { Minus, Plus, Star, X } from 'lucide-react';
import { cx } from '@/lib/util';
import type { Tone } from '@/lib/types';

export const TONE: Record<Tone, string> = { cream: 'bg-cream-deep', caramel: 'bg-caramel', strawberry: 'bg-strawberry', pistachio: 'bg-pistachio', chocolate: 'bg-chocolate' };

export const Logo = ({ className = '' }: { className?: string }) => (
  <span className={cx('inline-flex items-center gap-[min(.625rem,10px)] whitespace-nowrap font-display text-[min(1.25rem,5.7vw)] sm:text-[1.45rem] leading-none', className)}>
    <svg viewBox="0 0 64 64" className="h-[32px] w-[32px] shrink-0 sm:h-9 sm:w-9" aria-hidden><path fill="currentColor" d="M32 4a28 28 0 1 0 27.6 32.8A9 9 0 0 1 49 27.5 9.500 9.500 0 0 1 40 15.200 9 9 0 0 1 40.500 5.300 28 28 0 0 0 32 4Z" /><g fill="var(--chip, #C58B52)"><circle cx="22" cy="24" r="4" /><circle cx="36" cy="33" r="4.500" /><circle cx="23" cy="43" r="3.500" /><circle cx="42" cy="47" r="3" /></g></svg>
    Crumb &amp; Co.
  </span>
);

type Base = { label: string; error?: string; hint?: string; wide?: boolean };
const Shell = ({ id, label, error, hint, wide, children }: Base & { id: string; children: ReactNode }) => (
  <div className={wide ? 'sm:col-span-2' : ''}>
    <label htmlFor={id} className="mb-1.5 block text-[15px] font-semibold">{label}</label>{children}
    {hint && !error && <p className="mt-1 text-sm text-cookie-deep">{hint}</p>}
    {error && <p id={id + 'e'} className="mt-1 text-sm font-semibold text-berry">{error}</p>}
  </div>
);
export function Field({ label, error, hint, wide, ...p }: Base & InputHTMLAttributes<HTMLInputElement>) { const id = useId(); return <Shell {...{ id, label, error, hint, wide }}><input id={id} className="field" aria-invalid={!!error} aria-describedby={error ? id + 'e' : undefined} {...p} /></Shell>; }
export function Area({ label, error, hint, wide, ...p }: Base & TextareaHTMLAttributes<HTMLTextAreaElement>) { const id = useId(); return <Shell {...{ id, label, error, hint, wide }}><textarea id={id} rows={3} className="field" aria-invalid={!!error} {...p} /></Shell>; }
export function Select({ label, error, hint, wide, children, ...p }: Base & SelectHTMLAttributes<HTMLSelectElement>) { const id = useId(); return <Shell {...{ id, label, error, hint, wide }}><select id={id} className="field" aria-invalid={!!error} {...p}>{children}</select></Shell>; }
export const Check = ({ children, ...p }: { children: ReactNode } & InputHTMLAttributes<HTMLInputElement>) => (
  <label className="flex min-h-11 cursor-pointer items-start gap-3 py-1.5"><input type="checkbox" className="mt-1 h-5 w-5 shrink-0 accent-chocolate" {...p} /><span>{children}</span></label>
);

export const Stepper = ({ value, onChange, min = 0, max = 50, label }: { value: number; onChange: (n: number) => void; min?: number; max?: number; label: string }) => (
  <div className="inline-flex items-center rounded-control border border-cookie/60 bg-white" role="group" aria-label={label}>
    <button type="button" className="grid h-11 w-11 place-items-center disabled:opacity-35" disabled={value <= min} onClick={() => onChange(value - 1)} aria-label={`One less ${label}`}><Minus size={17} /></button>
    <span className="w-8 text-center font-semibold tabular-nums" aria-live="polite">{value}</span>
    <button type="button" className="grid h-11 w-11 place-items-center disabled:opacity-35" disabled={value >= max} onClick={() => onChange(value + 1)} aria-label={`One more ${label}`}><Plus size={17} /></button>
  </div>
);

export const Stars = ({ value, count }: { value: number; count?: number }) => (
  <span className="inline-flex items-center gap-1 text-[15px]" aria-label={`${value} out of 5${count ? `, ${count} reviews` : ''}`}><Star size={16} className="fill-caramel text-caramel" aria-hidden /><b className="font-semibold">{value}</b>{count ? <span className="text-cookie-deep">({count})</span> : null}</span>
);

export const Skeleton = ({ className = '' }: { className?: string }) => <div className={cx('skeleton rounded-card', className)} aria-hidden />;
export const Empty = ({ title, children, image = '/img/photos/brown-butter-classic-bite-sm.webp' }: { title: string; children?: ReactNode; image?: string }) => (
  <div className="flex flex-col items-center gap-3 px-6 py-14 text-center"><img src={image} alt="" className="cookie h-32 w-32" /><h2 className="t-mid">{title}</h2><div className="max-w-md">{children}</div></div>
);
export const Failed = ({ message, retry }: { message: string; retry?: () => void }) => <Empty title="This did not load"><p>{message}</p>{retry && <button className="btn btn-dark mt-5" onClick={retry}>Try again</button>}</Empty>;

/** Side sheet or centred dialog. Traps focus through the native dialog element. */
export function Sheet({ open, onClose, title, children, side = true }: { open: boolean; onClose: () => void; title: string; children: ReactNode; side?: boolean }) {
  const ref = useRef<HTMLDialogElement>(null);
  useEffect(() => { const d = ref.current!; if (open && !d.open) { d.showModal(); document.body.style.overflow = 'hidden'; } if (!open && d.open) d.close(); if (!open) document.body.style.overflow = ''; return () => { document.body.style.overflow = ''; }; }, [open]);
  return (
    <dialog ref={ref} onClose={onClose} onClick={(e) => e.target === ref.current && onClose()} aria-label={title} className={cx('bg-vanilla text-chocolate backdrop:bg-chocolate/60', side ? 'ml-auto mr-0 h-dvh max-h-none w-full max-w-[460px]' : 'm-auto max-h-[92dvh] w-[min(720px,94vw)] rounded-card')}>
      {open && <div className={cx('flex flex-col', side ? 'h-full' : '')}><div className="flex items-center justify-between border-b border-cream-deep px-5 py-3.5"><h2 className="text-2xl">{title}</h2><button className="grid h-11 w-11 place-items-center" onClick={onClose} aria-label="Close"><X /></button></div>{children}</div>}
    </dialog>
  );
}
