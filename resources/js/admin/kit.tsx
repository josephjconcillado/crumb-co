import { useState, type FormEvent, type ReactNode } from 'react';
import { Check, Field, Select, Sheet } from '@/components/ui';
import { api, type ApiError } from '@/lib/api';
import { useStore } from '@/lib/store';
import { cx, money } from '@/lib/util';

export const LABEL: Record<string, string> = { pending_payment: 'Unpaid', received: 'New', payment_confirmed: 'New, paid', baking: 'Baking', packing: 'Packing', ready: 'Ready', driver_assigned: 'Ready, driver set', picked_up: 'Collected', on_the_way: 'On the way', arriving: 'Arriving', delivered: 'Delivered', cancelled: 'Cancelled', waiting: 'Needs a driver', assigned: 'Driver heading to shop', at_pickup: 'Driver at shop', paid: 'Paid', due: 'Cash due', pending: 'Pending', expired: 'Expired', refunded: 'Refunded', partially_refunded: 'Part refunded' };
const TINT: Record<string, string> = { received: 'bg-caramel', payment_confirmed: 'bg-caramel', waiting: 'bg-strawberry', baking: 'bg-cream-deep', packing: 'bg-cream-deep', ready: 'bg-pistachio', driver_assigned: 'bg-pistachio', picked_up: 'bg-chocolate text-vanilla', on_the_way: 'bg-chocolate text-vanilla', arriving: 'bg-chocolate text-vanilla', assigned: 'bg-pistachio', at_pickup: 'bg-pistachio', delivered: 'bg-leaf text-vanilla', cancelled: 'border border-cookie/50', due: 'bg-strawberry' };
export const Status = ({ s }: { s: string }) => <span className={cx('inline-block whitespace-nowrap rounded-[4px] px-2 py-0.5 text-sm font-semibold', TINT[s] ?? 'border border-cookie/50')}>{LABEL[s] ?? s}</span>;
export const Head = ({ title, children }: { title: string; children?: ReactNode }) => <div className="mb-6 flex flex-wrap items-center justify-between gap-3"><h1 className="text-[2.1rem]">{title}</h1><div className="flex flex-wrap gap-2">{children}</div></div>;

/** A table on wide screens, stacked rows on phones. */
export function Table({ head, rows, empty }: { head: string[]; rows: { key: string | number; cells: ReactNode[]; onClick?: () => void }[]; empty: string }) {
  if (!rows.length) return <p className="panel p-8 text-center">{empty}</p>;
  return <div className="panel overflow-hidden"><table className="w-full text-left max-md:block"><thead className="max-md:hidden"><tr className="border-b border-cream-deep">{head.map((h) => <th key={h} className="px-4 py-3 text-sm font-semibold text-cookie-deep">{h}</th>)}</tr></thead><tbody className="divide-y divide-cream-deep max-md:block">{rows.map((r) => <tr key={r.key} onClick={r.onClick} className={cx('max-md:block max-md:px-4 max-md:py-3', r.onClick && 'cursor-pointer hover:bg-cream/50')}>{r.cells.map((c, i) => <td key={i} className="px-4 py-3 align-middle max-md:flex max-md:justify-between max-md:gap-4 max-md:px-0 max-md:py-0.5"><span className="shrink-0 text-sm text-cookie-deep md:hidden">{head[i]}</span><span className="max-md:text-right">{c}</span></td>)}</tr>)}</tbody></table></div>;
}

export type FieldDef = { k: string; l: string; t?: 'text' | 'money' | 'int' | 'num' | 'bool' | 'select' | 'datetime' | 'time' | 'password' | 'email'; o?: [string | number, string][]; opt?: boolean; hint?: string; wide?: boolean };
const toLocal = (v: string) => { const d = new Date(v); return new Date(+d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16); };
const show = (d: FieldDef, v: any) => (v === null || v === undefined ? '' : d.t === 'money' ? (v / 100).toFixed(2) : d.t === 'datetime' ? toLocal(v) : d.t === 'time' ? String(v).slice(0, 5) : v);
export function readForm(defs: FieldDef[], fd: FormData) {
  return Object.fromEntries(defs.map((d) => { const v = fd.get(d.k); if (d.t === 'bool') return [d.k, v !== null]; if (v === '' || v === null) return [d.k, null]; if (d.t === 'money') return [d.k, Math.round(+v * 100)]; if (d.t === 'int' || d.t === 'num') return [d.k, +v]; if (d.t === 'datetime') return [d.k, new Date(String(v)).toISOString()]; return [d.k, v]; }));
}
export function FormFields({ defs, row, errors = {} }: { defs: FieldDef[]; row?: any; errors?: Record<string, string> }) {
  return <>{defs.map((d) => d.t === 'bool' ? <Check key={d.k} name={d.k} defaultChecked={row ? !!row[d.k] : true}>{d.l}</Check>
    : d.t === 'select' ? <Select key={d.k} label={d.l} name={d.k} defaultValue={row?.[d.k] ?? ''} error={errors[d.k]} required={!d.opt} wide={d.wide}>{d.opt && <option value="">None</option>}{d.o!.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</Select>
    : <Field key={d.k} label={d.l + (d.t === 'money' ? ' ($)' : '')} name={d.k} type={d.t === 'money' || d.t === 'int' || d.t === 'num' ? 'number' : d.t === 'datetime' ? 'datetime-local' : d.t ?? 'text'} step={d.t === 'money' ? '0.01' : d.t === 'num' ? 'any' : undefined} defaultValue={show(d, row?.[d.k])} required={!d.opt} error={errors[d.k]} hint={d.hint} wide={d.wide} />)}</>;
}
export function EditSheet({ title, defs, row, onClose, save, remove }: { title: string; defs: FieldDef[]; row: any | null; onClose: () => void; save: (d: any) => Promise<any>; remove?: () => Promise<any> }) {
  const { toast } = useStore(); const [err, setErr] = useState<Record<string, string>>({}); const run = async (p: Promise<any>, m: string) => { setErr({}); try { await p; toast(m); onClose(); } catch (e: any) { setErr((e as ApiError).errors ?? {}); toast(e.message, true); } };
  const submit = (e: FormEvent<HTMLFormElement>) => { e.preventDefault(); run(save(readForm(defs, new FormData(e.currentTarget))), 'Saved'); };
  return <Sheet open={!!row} onClose={onClose} title={title}><form onSubmit={submit} className="flex min-h-0 flex-1 flex-col"><div className="grid flex-1 content-start gap-4 overflow-y-auto p-5">{row && <FormFields defs={defs} row={row.id ? row : undefined} errors={err} />}</div><div className="flex gap-3 border-t border-cream-deep p-5"><button className="btn btn-dark flex-1">Save</button>{row?.id && remove && <button type="button" className="btn btn-line" onClick={() => confirm('Delete this for good?') && run(remove(), 'Deleted')}>Delete</button>}</div></form></Sheet>;
}
/** An editable list backed by /admin/lists/{type}. */
export function ListEditor({ type, title, add, defs, head, cells, rows, setRows, intro }: { type: string; title: string; add: string; defs: FieldDef[]; head: string[]; cells: (r: any) => ReactNode[]; rows: any[]; setRows: (r: any[]) => void; intro?: string }) {
  const [row, setRow] = useState<any>(null); const go = (path: string, method: string, body?: any) => api(`/admin/lists/${type}${path}`, { method, body }).then((r) => setRows(r.rows));
  return <section className="mb-10"><div className="mb-3 flex items-end justify-between gap-3"><div><h2 className="text-2xl">{title}</h2>{intro && <p className="mt-1 text-cookie-deep">{intro}</p>}</div><button className="btn btn-dark btn-sm shrink-0" onClick={() => setRow({})}>{add}</button></div><Table head={head} empty="Nothing here yet." rows={rows.map((r) => ({ key: r.id, cells: cells(r), onClick: () => setRow(r) }))} /><EditSheet title={row?.id ? 'Edit' : add} defs={defs} row={row} onClose={() => setRow(null)} save={(d) => go(row.id ? `/${row.id}` : '', row.id ? 'PUT' : 'POST', d)} remove={() => go(`/${row.id}`, 'DELETE')} /></section>;
}
export const OnOff = ({ on }: { on: boolean }) => <>{on ? 'On' : 'Off'}</>;
export { money };
