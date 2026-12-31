"""Cuts cookies out of photographs and saves them as transparent WebP for the shop.

Usage: python3 tools/cut_out_photos.py SOURCE_FOLDER     needs opencv-python, numpy, pillow
SOURCE_FOLDER holds one JPG per cookie, named as in SHAPES. Each outline is a rough hand
tracing; GrabCut then finds the exact edge. Sources and licences: docs/PHOTO_CREDITS.md
"""
import os, sys
import cv2, numpy as np
from PIL import Image

OUT = os.path.join(os.path.dirname(__file__), '..', 'public', 'img', 'photos')
SHAPES = {  # name: (outline, vertical stretch to correct a low camera angle, brightness)
 'brown-butter-classic': ([(5,540),(40,400),(100,290),(160,180),(250,90),(360,30),(480,10),(600,15),(700,50),(800,110),(880,180),(930,250),(975,330),(1005,400),(1030,520),(1025,640),(1010,770),(960,870),(880,940),(760,995),(600,1030),(430,1040),(290,1015),(220,960),(130,900),(75,820),(65,760),(15,680)], 1, 1.08),
 'midnight-fudge': ([(8,620),(30,530),(70,430),(130,320),(165,250),(190,215),(240,150),(300,80),(380,30),(480,10),(560,20),(605,70),(700,90),(820,115),(880,170),(940,220),(1010,290),(1060,370),(1080,440),(1055,540),(1030,640),(990,720),(930,830),(860,920),(790,1010),(690,1070),(560,1098),(430,1080),(310,1020),(190,950),(110,880),(60,800),(35,700)], 1, 1),
 'triple-chip': ([(15,460),(40,310),(100,190),(190,90),(300,35),(480,12),(620,35),(720,90),(810,160),(890,240),(960,330),(1000,450),(990,560),(940,700),(850,820),(740,900),(600,945),(450,955),(310,900),(190,810),(100,720),(40,600)], 1, 1.1),
 'hazelnut-core': ([(15,440),(50,380),(45,310),(90,260),(110,200),(180,130),(310,80),(400,50),(520,18),(740,14),(860,40),(960,90),(1060,160),(1160,240),(1200,330),(1235,470),(1215,590),(1120,700),(1000,800),(930,855),(880,910),(800,940),(700,925),(560,945),(430,925),(300,860),(215,780),(130,700),(60,610),(20,520)], 1.12, 1),
 'strawberry-cheesecake': ([(10,640),(10,500),(40,350),(110,250),(170,150),(290,75),(400,60),(470,28),(530,45),(590,60),(680,100),(780,115),(830,150),(870,230),(930,290),(960,370),(1000,550),(975,590),(1005,670),(985,790),(930,900),(870,970),(750,1050),(650,1070),(590,1130),(500,1172),(390,1165),(290,1110),(240,1130),(170,1070),(110,960),(50,860),(35,740)], .93, .97),
 'pistachio-rose': ([(15,640),(45,520),(20,430),(50,340),(90,230),(170,150),(290,70),(380,30),(500,14),(650,40),(780,90),(880,160),(910,215),(980,250),(1040,320),(1060,400),(1090,520),(1085,640),(1040,760),(1000,850),(940,930),(860,1000),(740,1035),(600,1062),(500,1060),(400,1035),(290,990),(160,890),(80,790),(30,710)], 1, 1.5),
 'earl-grey-glaze': ([(15,440),(40,340),(150,260),(230,150),(330,90),(500,50),(720,30),(900,28),(1060,70),(1190,140),(1260,210),(1270,280),(1220,400),(1160,490),(1050,580),(900,635),(700,650),(480,650),(280,640),(130,585),(60,530)], 1.6, 1.1),
 'caramel-pecan': ([(15,400),(25,290),(70,160),(140,80),(230,30),(340,12),(480,30),(600,50),(700,110),(790,210),(850,300),(875,420),(850,530),(790,650),(690,720),(560,780),(480,798),(390,770),(260,750),(170,730),(90,620),(40,510)], 1, 1.05),
 'lemon-crackle': ([(18,480),(30,330),(70,220),(150,150),(250,125),(370,70),(480,35),(580,30),(680,60),(780,110),(840,190),(880,300),(905,440),(905,560),(870,680),(790,770),(700,840),(600,870),(480,890),(330,865),(200,810),(110,730),(45,610)], 1, 1.18),
 'ginger-crackle': ([(12,470),(30,300),(90,170),(180,80),(300,30),(450,12),(590,45),(700,110),(800,190),(880,300),(930,430),(940,540),(900,640),(870,700),(820,770),(700,840),(580,900),(480,900),(350,880),(250,820),(130,750),(60,660),(25,560)], 1, 1),
 'red-velvet': ([(15,580),(40,420),(90,320),(130,230),(210,160),(310,100),(370,65),(480,35),(600,15),(720,30),(830,60),(890,110),(960,180),(1030,270),(1070,350),(1085,450),(1085,580),(1050,720),(1000,830),(910,940),(820,1010),(750,1050),(600,1062),(460,1050),(320,985),(180,890),(80,770),(30,670)], 1, 1.1),
 'salted-maple-oat': ([(30,380),(60,250),(110,160),(210,90),(330,45),(390,30),(470,65),(550,110),(585,42),(650,85),(760,120),(850,190),(940,220),(980,270),(985,380),(960,430),(880,470),(850,560),(780,610),(650,650),(560,690),(420,690),(310,650),(170,610),(155,540),(170,480),(90,460),(35,420)], 1.2, 1.12),
}

TINT = {'caramel-pecan': (1.10, .95, 1.05), 'brown-butter-classic': (1.05, .98, .93)}  # white balance

def cut(name, src):
    poly, stretch, light = SHAPES[name]
    im = cv2.imread(os.path.join(src, name + '.jpg')); h, w = im.shape[:2]
    shape = np.zeros((h, w), np.uint8); cv2.fillPoly(shape, [np.array(poly, np.int32)], 1)
    k = lambda r: cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (2*r+1, 2*r+1))
    pad = cv2.copyMakeBorder(shape, 40, 40, 40, 40, cv2.BORDER_CONSTANT)
    core, wide = cv2.erode(pad, k(20))[40:-40, 40:-40], cv2.dilate(pad, k(12))[40:-40, 40:-40]
    m = np.where(core, cv2.GC_FGD, np.where(shape, cv2.GC_PR_FGD, np.where(wide, cv2.GC_PR_BGD, cv2.GC_BGD))).astype(np.uint8)
    cv2.grabCut(im, m, None, np.zeros((1, 65)), np.zeros((1, 65)), 4, cv2.GC_INIT_WITH_MASK)
    a = np.isin(m, (1, 3)).astype(np.uint8); a = cv2.morphologyEx(cv2.morphologyEx(a, cv2.MORPH_OPEN, k(7)), cv2.MORPH_CLOSE, k(9))
    n, lab, st, _ = cv2.connectedComponentsWithStats(a); a = (lab == 1 + st[1:, 4].argmax()).astype(np.uint8)
    a = cv2.erode(cv2.copyMakeBorder(a, 3, 3, 3, 3, cv2.BORDER_CONSTANT), k(2))[3:-3, 3:-3]
    a = cv2.GaussianBlur((cv2.GaussianBlur(a.astype(np.float32), (0, 0), 3) > .5).astype(np.float32), (0, 0), 1.1)
    y, x = np.where(a > .05); im, a = im[y.min():y.max()+1, x.min():x.max()+1], a[y.min():y.max()+1, x.min():x.max()+1]
    rgb = np.clip(im[..., ::-1].astype(np.float32)/255, 0, 1)**(1/light)*np.array(TINT.get(name, (1, 1, 1)), np.float32)
    s = 872/max(rgb.shape[1], rgb.shape[0]*stretch); size = (round(rgb.shape[1]*s), round(rgb.shape[0]*stretch*s))
    rgb, a = cv2.resize(rgb, size, interpolation=cv2.INTER_AREA if s < 1 else cv2.INTER_CUBIC), cv2.resize(a, size, interpolation=cv2.INTER_AREA)
    C = np.zeros((900, 900, 4), np.float32); oy, ox = (900-size[1])//2, (900-size[0])//2
    C[oy:oy+size[1], ox:ox+size[0]] = np.dstack([rgb, a]); return np.clip(C, 0, 1)

def bite(C, seed):
    """Takes a bite from the top right corner, with a crumbly inner edge."""
    rng = np.random.default_rng(seed); yy, xx = np.mgrid[:900, :900].astype(np.float32); ns = lambda s: (lambda v: v/v.std())(cv2.GaussianBlur(rng.standard_normal((900, 900)).astype(np.float32), (0, 0), s))
    d = np.min([np.hypot(xx-a, yy-b)-r for a, b, r in [(842, 168, 128), (712, 78, 118), (866, 318, 96)]], axis=0) + ns(9)*3.5 + ns(3)*1.5
    rim = np.clip(1-d/34, 0, 1)[..., None]; crumb = np.median(C[..., :3][C[..., 3] > .9], axis=0)*1.12*(1+.10*ns(5)+.09*ns(2))[..., None]*(0.72+0.28*np.clip(d/26, 0, 1))[..., None]
    out = C.copy(); t = np.clip(rim*2.2, 0, 1); out[..., :3] = C[..., :3]*(1-t)+crumb*t; out[..., 3] = C[..., 3]*np.clip(d/2.5, 0, 1); return np.clip(out, 0, 1)

def save(C, name):
    im = Image.fromarray((C*255+.5).astype(np.uint8), 'RGBA'); im.save(f'{OUT}/{name}.webp', quality=86, method=5); im.resize((360, 360), Image.LANCZOS).save(f'{OUT}/{name}-sm.webp', quality=84, method=5)

if __name__ == '__main__':
    os.makedirs(OUT, exist_ok=True)
    for i, n in enumerate(SHAPES):
        C = cut(n, sys.argv[1]); save(C, n); save(bite(C, i), n + '-bite')
