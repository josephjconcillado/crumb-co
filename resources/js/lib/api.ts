export class ApiError extends Error {
  constructor(message: string, public status: number, public errors: Record<string, string> = {}) { super(message); }
}
const cookie = (n: string) => decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith(n + '='))?.slice(n.length + 1) ?? '');

export async function api<T = any>(path: string, opt: { method?: string; body?: unknown; headers?: Record<string, string> } = {}, retry = true): Promise<T> {
  const form = opt.body instanceof FormData; let res: Response;
  try {
    res = await fetch('/api' + path, {
      method: opt.method ?? (opt.body ? 'POST' : 'GET'), credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN'), ...(opt.body && !form ? { 'Content-Type': 'application/json' } : {}), ...opt.headers },
      body: form ? (opt.body as FormData) : opt.body ? JSON.stringify(opt.body) : undefined,
    });
  } catch { throw new ApiError('No connection. Check your internet and try again.', 0); }
  if (res.status === 419 && retry) { await fetch('/api/boot', { credentials: 'same-origin' }); return api(path, opt, false); }
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const errors = Object.fromEntries(Object.entries((data.errors ?? {}) as Record<string, string[]>).map(([k, v]) => [k, v[0]]));
    const generic = res.status === 429 ? 'Too many tries. Wait a minute and try again.' : res.status >= 500 ? 'Something broke on our side. Try again in a moment.' : 'That did not work. Try again.';
    throw new ApiError(Object.values(errors)[0] ?? (res.status >= 500 || res.status === 429 ? generic : data.message || generic), res.status, errors);
  }
  return data as T;
}
