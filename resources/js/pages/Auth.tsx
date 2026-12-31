import { useState, type ReactNode } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { Check, Field } from '@/components/ui';
import { api, type ApiError } from '@/lib/api';
import { useStore } from '@/lib/store';
import { useTitle } from '@/lib/util';

function Frame({ title, children, image = 'brown-butter-classic' }: { title: string; children: ReactNode; image?: string }) {
  useTitle(title);
  return <div className="grid lg:min-h-[720px] lg:grid-cols-2"><div className="wrap flex max-w-[520px] flex-col justify-center py-12"><h1 className="t-big mb-7">{title}</h1>{children}</div><div className="hidden place-items-center overflow-hidden bg-caramel lg:grid"><img src={`/img/cookies/${image}.webp`} alt="" className="cookie w-[92%] max-w-[680px]" /></div></div>;
}
function useForm(send: (d: Record<string, any>) => Promise<void>) {
  const [err, setErr] = useState<ApiError | null>(null); const [busy, setBusy] = useState(false);
  const submit = async (e: React.FormEvent<HTMLFormElement>) => { e.preventDefault(); setBusy(true); setErr(null); try { await send(Object.fromEntries(new FormData(e.currentTarget))); } catch (x: any) { setErr(x); } finally { setBusy(false); } };
  return { submit, busy, e: err?.errors ?? {}, note: err && !Object.keys(err.errors).length ? err.message : '' };
}
const Note = ({ children }: { children: ReactNode }) => (children ? <p role="alert" className="rounded-control bg-berry px-4 py-3 font-semibold text-vanilla">{children}</p> : null);

export function Login() {
  const { setUser, refreshCart, toast } = useStore(); const go = useNavigate(); const [q] = useSearchParams(); const next = q.get('next');
  const f = useForm(async (d) => { const r = await api('/auth/login', { body: { ...d, remember: !!d.remember } }); setUser(r.user); refreshCart(); toast(`Welcome back, ${r.user.name.split(' ')[0]}`); go(next?.startsWith('/') && !next.startsWith('//') ? next : r.user.role === 'admin' ? '/admin' : r.user.role === 'driver' ? '/driver' : '/account'); });
  return <Frame title="Log in"><form onSubmit={f.submit} className="grid gap-4"><Note>{f.note}</Note><Field label="Email" name="email" type="email" autoComplete="email" required error={f.e.email} /><Field label="Password" name="password" type="password" autoComplete="current-password" required error={f.e.password} /><Check name="remember">Keep me logged in on this device</Check><button className="btn btn-dark" disabled={f.busy}>Log in</button><p className="flex justify-between"><Link className="link" to="/forgot-password">Forgot your password?</Link><Link className="link" to={`/register${next ? `?next=${encodeURIComponent(next)}` : ''}`}>Create an account</Link></p></form></Frame>;
}
export function Register() {
  const { setUser, refreshCart, toast, settings } = useStore(); const go = useNavigate(); const [q] = useSearchParams();
  const f = useForm(async (d) => { const r = await api('/auth/register', { body: { ...d, birthday: d.birthday || null, referral: d.referral || null, marketing: !!d.marketing } }); setUser(r.user); refreshCart(); toast('Your account is ready. Check your email to confirm it.'); const n = q.get('next'); go(n?.startsWith('/') && !n.startsWith('//') ? n : '/account'); });
  return <Frame title="Create an account" image="strawberry-cheesecake"><p className="mb-5 text-lg">Earn {settings.loyalty.points_per_dollar} points for every dollar and collect a stamp for each cookie you try.</p><form onSubmit={f.submit} className="grid gap-4"><Note>{f.note}</Note><Field label="Full name" name="name" autoComplete="name" required error={f.e.name} /><Field label="Email" name="email" type="email" autoComplete="email" required error={f.e.email} /><Field label="Password" name="password" type="password" autoComplete="new-password" minLength={10} required hint="At least 10 characters" error={f.e.password} /><Field label="Birthday (optional)" name="birthday" type="date" hint={`We add ${settings.loyalty.birthday_points} points on the day`} error={f.e.birthday} /><Field label="Friend's code (optional)" name="referral" defaultValue={q.get('ref') ?? ''} maxLength={12} error={f.e.referral} /><Check name="marketing">Email me about new cookies</Check><button className="btn btn-dark" disabled={f.busy}>Create account</button><p>Already have one? <Link className="link" to="/login">Log in</Link></p></form></Frame>;
}
export function Forgot() {
  const [done, setDone] = useState(''); const f = useForm(async (d) => setDone((await api('/auth/forgot', { body: d })).message));
  return <Frame title="Reset your password" image="midnight-fudge-bite">{done ? <p className="text-lg">{done}</p> : <form onSubmit={f.submit} className="grid gap-4"><Note>{f.note}</Note><Field label="Email" name="email" type="email" required error={f.e.email} /><button className="btn btn-dark" disabled={f.busy}>Send reset link</button></form>}</Frame>;
}
export function Reset() {
  const [q] = useSearchParams(); const go = useNavigate(); const { toast } = useStore();
  const f = useForm(async (d) => { const r = await api('/auth/reset', { body: { ...d, token: q.get('token'), email: q.get('email') } }); toast(r.message); go('/login'); });
  return <Frame title="Choose a new password" image="midnight-fudge"><form onSubmit={f.submit} className="grid gap-4"><Note>{f.note || f.e.email}</Note><Field label="New password" name="password" type="password" minLength={10} required autoComplete="new-password" hint="At least 10 characters" error={f.e.password} /><button className="btn btn-dark" disabled={f.busy}>Change password</button></form></Frame>;
}
