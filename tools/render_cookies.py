"""Renders the CRUMB & CO. product images (top-down, transparent WebP).

Usage: python3 tools/render_cookies.py [name ...]     needs numpy, scipy, pillow
Every cookie is a height map that is lit, shadowed and coloured, so a new flavour
is only a new entry in FLAVOURS. Replace the files with real photography any time.
"""
import sys, os, numpy as np
from scipy.ndimage import gaussian_filter as G, map_coordinates, distance_transform_edt as edt
from PIL import Image
N = 1300
OUT = os.path.join(os.path.dirname(__file__), '..', 'public', 'img', 'cookies')
yy, xx = np.mgrid[-1.12:1.12:N*1j, -1.12:1.12:N*1j]
rr, th = np.hypot(xx, yy), np.arctan2(yy, xx)
hexc = lambda h: np.array([int(h[i:i+2], 16)/255 for i in (1, 3, 5)])**2.2
smooth = lambda a, b, x: (lambda t: t*t*(3-2*t))(np.clip((x-a)/(b-a), 0, 1))

def noise(rng, s):                      # unit-variance smooth noise, s = blur in px
    k = max(1, int(s/2.5)); n = N//k+4
    a = G(rng.standard_normal((n, n)), s/k, mode='wrap'); a /= a.std()
    if k == 1: return a[:N, :N]
    c = np.linspace(0, n-3, N); return map_coordinates(a, np.meshgrid(c, c, indexing='ij'), order=1)

def cells(rng, n):                      # crack field: 0 on a crack, grows away from it
    p = rng.uniform(-1.1, 1.1, (n, 2)); wx, wy = xx+noise(rng, 26)*.022, yy+noise(rng, 26)*.022
    d = np.sort(np.stack([np.hypot(wx-a, wy-b) for a, b in p]), axis=0)[:2]; return d[1]-d[0]

def cookie(name, seed, dough, brown, bits=(), cracks=0, crack_w=.05, crack_d=.05, sugar=0, drizzle=None, glaze=None,
           salt=0, rough=1., bite=False, size=1., crumb=None, core=None):
    rng = np.random.default_rng(seed)
    ph = rng.uniform(0, 6.28, 9)
    edge = size*(.93 + sum(np.sin(k*th+ph[k])*.017/k**.6 for k in range(2, 8)) + noise(rng, 34)*.006 + noise(rng, 9)*.0018)
    q = rr/edge
    h = .30*np.clip(1-np.clip(q, 0, 1)**3.4, 0, 1)**.55
    h += (noise(rng, 60)*.013 + noise(rng, 22)*.009*rough + noise(rng, 8)*.0042*rough + noise(rng, 2.6)*.0017*rough)*smooth(1, .9, q)
    lo, hi = hexc(dough), hexc(brown)
    tone = np.clip(smooth(.35, 1.0, q)*.95 + noise(rng, 45)*.12 + noise(rng, 9)*.06, 0, 1)[..., None]
    col = lo*(1-tone) + hi*tone
    cav = np.zeros((N, N))
    if cracks:
        c = cells(rng, cracks); w = crack_w*(1+.35*noise(rng, 40)); m = smooth(w, 0, c)*smooth(1.0, .8, q)
        h -= m*crack_d; cav = m
        col = col*(1-m[..., None]*.65) + (hexc(crumb) if crumb else lo*1.15)*m[..., None]*.65
    if core:                            # soft filling showing through a split top
        a, b = rng.uniform(0, 3.1), 0
        u, v = xx*np.cos(a)+yy*np.sin(a), -xx*np.sin(a)+yy*np.cos(a)
        d = np.hypot(u/.50, (v+.06*np.sin(u*5))/.27)+noise(rng, 30)*.09
        m = smooth(1.0, .82, d); h = h*(1-m)+(h-.085+.05*(1-np.clip(d, 0, 1)**2)+noise(rng, 30)*.008)*m
        col = col*(1-m[..., None])+hexc(core)*m[..., None]; coremask = m
    else: coremask = np.zeros((N, N))
    gloss = coremask*.55
    if glaze:
        c, al, reach = glaze; e = reach+.035*np.sin(9*th+ph[1])+.03*np.sin(5*th+ph[2])+noise(rng, 30)*.012
        m = smooth(e, e-.05, q); hs = G(h, 13)+.02
        h = h*(1-m)+hs*m; col = col*(1-m[..., None]*al)+hexc(c)*m[..., None]*al; gloss = np.maximum(gloss, m*.45)
    pts = []
    for b in bits:                      # inclusions: chunks, chips, nuts, oats, petals
        n, (s0, s1), c, kind = b[:4]; g = b[4] if len(b) > 4 else .35
        for _ in range(n):
            for _t in range(40):
                r, t = .82*size*np.sqrt(rng.uniform()), rng.uniform(0, 6.28); px, py = r*np.cos(t), r*np.sin(t); s = rng.uniform(s0, s1)
                if all(np.hypot(px-a, py-b2) > (s+s2)*.85 for a, b2, s2 in pts) or kind in ('oat', 'petal', 'dust'): break
            if kind not in ('oat', 'petal', 'dust'): pts.append((px, py, s))
            x0, x1 = [int(np.clip((v+1.12)/2.24*N, 0, N)) for v in (px-s*2, px+s*2)]; y0, y1 = [int(np.clip((v+1.12)/2.24*N, 0, N)) for v in (py-s*2, py+s*2)]
            S = (slice(y0, y1), slice(x0, x1)); a = rng.uniform(0, 6.28); X, Y = xx[S]-px, yy[S]-py
            u, v = X*np.cos(a)+Y*np.sin(a), -X*np.sin(a)+Y*np.cos(a); ang = np.arctan2(v, u); w = 1+.09*np.sin(3*ang+rng.uniform(0, 6))+.06*np.sin(5*ang+rng.uniform(0, 6))
            if kind == 'chunk':
                asp = rng.uniform(.65, 1); d = ((np.abs(u)/s)**3.2+(np.abs(v)/(s*asp))**3.2)**(1/3.2)/w; top = .055*(1-np.clip(d, 0, 1)**5)+(u*rng.uniform(-.25, .25)+v*rng.uniform(-.25, .25))
            elif kind == 'chip': d = np.hypot(u, v)/s/w; top = .075*np.clip(1-d**1.6, 0, 1)
            elif kind == 'nut': d = np.hypot(u/s, v/(s*.62))/w; top = .07*np.sqrt(np.clip(1-d**2, 0, 1))+.006*np.sin(u/s*9)
            elif kind == 'oat': d = np.hypot(u/s, v/(s*.55)); top = .022*(1-np.clip(d, 0, 1)**4)-.010*np.exp(-(v/(s*.09))**2)
            elif kind == 'petal': d = np.hypot(u/s, v/(s*.5))/w; top = .02+.02*np.abs(v/s)
            else: d = np.hypot(u, v)/s/w; top = .012*(1-np.clip(d, 0, 1)**2)
            m = smooth(1.0, .93 if kind != 'dust' else .8, d); base = h[S]
            if kind in ('chunk', 'chip', 'nut'): h[S] = base = base+.018*np.exp(-((d-1.12)/.16)**2)*(d > 1)-.012*np.exp(-((d-1.0)/.05)**2)
            ref = float(np.median(base)); h[S] = base*(1-m)+(ref*.55+base*.45+top)*m
            cc = hexc(c)*(1+rng.uniform(-.14, .14)); col[S] = col[S]*(1-m[..., None])+cc*m[..., None]; gloss[S] = gloss[S]*(1-m)+g*m
    if drizzle:
        c, k = drizzle; a = rng.uniform(.3, .8); u, v = xx*np.cos(a)+yy*np.sin(a), -xx*np.sin(a)+yy*np.cos(a)
        d = np.abs(((v*k+.42*np.sin(u*3.1+ph[3])+.15*np.sin(u*7)) % 1)-.5)/k; m = smooth(.021, .012, d+noise(rng, 20)*.0018)*smooth(.97, .92, q)
        h = h+m*.022; col = col*(1-m[..., None])+hexc(c)*m[..., None]; gloss = np.maximum(gloss*(1-m), m*.55)
    if sugar:
        m = np.clip(sugar*(1.25+.35*noise(rng, 30)+.35*noise(rng, 3))*(1-cav*1.35)*smooth(1.0, .86, q), 0, .96)
        col = col*(1-m[..., None])+np.array([.74, .71, .66])*m[..., None]; gloss *= 1-m; h += m*.0016*noise(rng, 2)
    if salt:
        for _ in range(salt):
            r, t = .72*np.sqrt(rng.uniform()), rng.uniform(0, 6.28); s = rng.uniform(.008, .021); X, Y = xx-r*np.cos(t), yy-r*np.sin(t); a = rng.uniform(0, 3)
            d = np.maximum(np.abs(X*np.cos(a)+Y*np.sin(a)), np.abs(-X*np.sin(a)+Y*np.cos(a)))/s; m = smooth(1.05, .8, d); h = h+m*.02; col = col*(1-m[..., None]*.9)+np.array([.95, .94, .92])*m[..., None]*.9
    alpha = smooth(1.0, .988, q)
    if bite:
        d = np.min([np.hypot(xx-a, yy-b)-c for a, b, c in [(.98, -.70, .30), (.66, -.92, .27), (1.0, -.36, .22)]], axis=0)+noise(rng, 7)*.007+noise(rng, 2.5)*.003
        alpha = alpha*smooth(0, .010, d); m = smooth(.085, .02, d)
        ic = (hexc(crumb) if crumb else lo*1.12)*(1+.16*noise(rng, 6)+.12*noise(rng, 2.5))[..., None]
        if core: ic = ic*(1-smooth(.05, .02, d)[..., None])+hexc(core)*smooth(.05, .02, d)[..., None]
        h = h*(1-m)+(h*np.clip(d/.085, 0, 1)**.55+noise(rng, 4)*.012)*m; col = col*(1-m[..., None])+ic*m[..., None]; gloss *= 1-m*.7
    px = N/2.24; Z = h*px; gy, gx = np.gradient(G(Z, .7)); nz = 1/np.sqrt(1+gx**2+gy**2); nx, ny = -gx*nz, -gy*nz
    L = np.array([-.50, -.62, .62]); L = L/np.linalg.norm(L)
    dif = np.clip(nx*L[0]+ny*L[1]+nz*L[2], 0, 1)
    sh = np.ones((N, N)); iy, ix = np.mgrid[0:N, 0:N].astype(float); step = np.linspace(2, 80, 26)
    lx, ly, lz = L[0]/np.hypot(L[0], L[1]), L[1]/np.hypot(L[0], L[1]), L[2]/np.hypot(L[0], L[1]); ZZ = Z*(alpha > .3)
    for s in step:
        zz = map_coordinates(ZZ, [iy+ly*s, ix+lx*s], order=1, mode='constant'); sh = np.minimum(sh, 1-np.clip((zz-Z-lz*s)/(2.5+s*.10), 0, 1))
    sh = G(sh, 1.6); ao = np.clip(1-.050*np.clip(G(Z, 7)-Z, 0, 99)-.020*np.clip(G(Z, 22)-Z, 0, 99), .35, 1)
    key, sky, warm = np.array([1.0, .93, .82])*2.15, np.array([.80, .88, 1.0])*.55, np.array([1, .72, .5])*.22
    lit = col*((dif*sh)[..., None]*key+(ao*(.6+.4*nz))[..., None]*sky+(ao*np.clip(nx*.5+ny*.5+.4, 0, 1))[..., None]*warm)
    H = L+np.array([0, 0, 1]); H /= np.linalg.norm(H); nh = np.clip(nx*H[0]+ny*H[1]+nz*H[2], 0, 1)
    lit += ((nh**42*gloss*.75+nh**9*.045)*sh)[..., None]*np.array([1, .96, .9])
    lit = lit*(1+.18*lit)/(1+.42*lit); img = np.clip(lit, 0, 1)**(1/2.2)
    rgba = (np.dstack([img, alpha])*255+.5).astype(np.uint8); os.makedirs(OUT, exist_ok=True)
    im = Image.fromarray(rgba, 'RGBA'); im.resize((900, 900), Image.LANCZOS).save(f'{OUT}/{name}.webp', quality=86, method=5); im.resize((360, 360), Image.LANCZOS).save(f'{OUT}/{name}-sm.webp', quality=84, method=5)
    print(name, flush=True)

DK, MK, WH = '#2b1710', '#5f3420', '#f0dfc0'
FLAVOURS = {
 'brown-butter-classic': dict(seed=3, dough='#d9a566', brown='#9a5c2b', bits=[(13, (.085, .15), DK, 'chunk', .5), (9, (.03, .05), DK, 'chip', .45)], cracks=26, crack_w=.03, crack_d=.022, salt=16),
 'salted-maple-oat': dict(seed=8, dough='#cf9c5c', brown='#8f5a2b', bits=[(95, (.045, .075), '#dcb981', 'oat', .06), (9, (.05, .08), '#8a5a35', 'nut', .15)], rough=1.7, salt=20),
 'midnight-fudge': dict(seed=12, dough='#47291c', brown='#2c1811', bits=[(12, (.08, .14), '#1f100b', 'chunk', .75), (8, (.035, .06), '#1f100b', 'chip', .6)], cracks=22, crack_w=.045, crack_d=.04, crumb='#5a3423', salt=26),
 'triple-chip': dict(seed=21, dough='#c68d52', brown='#8a5227', bits=[(12, (.055, .085), DK, 'chip', .55), (11, (.055, .085), MK, 'chip', .5), (11, (.055, .085), WH, 'chip', .4)], cracks=20, crack_w=.025, crack_d=.02),
 'hazelnut-core': dict(seed=33, dough='#c28a4f', brown='#854e25', core='#4a2716', bits=[(17, (.05, .075), '#b67a45', 'nut', .2), (6, (.03, .045), DK, 'chip', .5)], cracks=16, crack_w=.03, crack_d=.03),
 'strawberry-cheesecake': dict(seed=41, dough='#eccb9b', brown='#c08a50', core='#f6ead6', bits=[(15, (.045, .08), '#c23f48', 'chunk', .5), (40, (.018, .035), '#d9a566', 'dust', .1)], cracks=14, crack_w=.03, crack_d=.025),
 'pistachio-rose': dict(seed=52, dough='#c3bd7d', brown='#8f7c42', bits=[(21, (.04, .075), '#87994a', 'nut', .2), (10, (.045, .07), '#c9697a', 'petal', .1), (40, (.012, .025), '#a4b264', 'dust', .1)], cracks=18, crack_w=.03, crack_d=.025, drizzle=('#f4ead6', 3.2)),
 'earl-grey-glaze': dict(seed=60, dough='#e6c795', brown='#bd8c55', glaze=('#d9cdc0', .93, .80), bits=[(70, (.007, .015), '#4a4238', 'dust', .1), (7, (.035, .055), '#7d78a8', 'petal', .1)], rough=.8),
 'caramel-pecan': dict(seed=71, dough='#c98f50', brown='#8a4f24', bits=[(15, (.075, .115), '#7d4722', 'nut', .3), (8, (.03, .05), '#c47a2c', 'chip', .8)], cracks=18, crack_w=.03, crack_d=.025, drizzle=('#b5651f', 2.6), salt=20),
 'lemon-crackle': dict(seed=82, dough='#ecc95c', brown='#d0a03c', cracks=34, crack_w=.075, crack_d=.055, crumb='#e8bb3f', sugar=.86, rough=.7),
 'ginger-crackle': dict(seed=90, dough='#a9612c', brown='#74401d', cracks=40, crack_w=.06, crack_d=.055, crumb='#8a4a20', bits=[(120, (.008, .017), '#efe4cf', 'dust', .5)], rough=1.1),
 'red-velvet': dict(seed=97, dough='#8f2a2b', brown='#6a1c1f', cracks=18, crack_w=.04, crack_d=.03, crumb='#a83a38', bits=[(15, (.06, .10), WH, 'chunk', .4)]),
}
if __name__ == '__main__':
    want = sys.argv[1:] or list(FLAVOURS)
    for n in want:
        cookie(n, **FLAVOURS[n])
        if not sys.argv[1:]: cookie(n+'-bite', bite=True, **FLAVOURS[n])
