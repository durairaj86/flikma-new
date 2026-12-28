"""
FlikmaChat 3D stickers, animated: three original characters (Kiko the kitten, Pip the penguin, Bruno the puppy), 12 expressions each.
Rendered in real 3D here (no outlines): every part is an ellipsoid or a raised shape with a depth and a surface direction, lit by a
key light, a soft fill, a rim light and glossy highlights, with soft shadows where parts meet. White die-cut edge like the other sets.
All shapes are drawn by this script; nothing is copied from any other sticker or emoji set.
    python3 tools/make_3d_stickers.py              -> resources/stickers/<character>/<expression>.webp (512 x 512) + stickers3d.json
    python3 tools/make_3d_stickers.py --preview F  -> one still of every sticker in a contact sheet F (to check the drawing)
"""
import json, math, os, random, sys
import numpy as np
from PIL import Image, ImageDraw, ImageFont
from scipy.ndimage import gaussian_filter

S = 1024                                   # drawn at 2x, saved at 512
FRAMES, MS = 14, 85                        # 14 frames x 85 ms ~ 1.2 s loop
OUT = os.path.join(os.path.dirname(__file__), '..', 'resources', 'stickers')
FONT = '/usr/share/fonts/truetype/noto/NotoSans-Bold.ttf'
FRONT = 1000                               # depth of the props that float in front of the character

def unit(v):
    v = np.asarray(v, np.float32); return v / np.linalg.norm(v)
KEY, FILL, HALF = unit([-0.45, -0.7, 0.62]), unit([0.7, 0.35, 0.45]), unit(unit([-0.45, -0.7, 0.62]) + unit([0, 0, 1]))

RED, PINK, GOLD, SKY, MINT, VIOLET, ORANGE, GREEN = (240, 52, 82), (255, 120, 170), (255, 200, 40), (90, 180, 255), (40, 210, 170), (150, 110, 255), (255, 140, 40), (52, 199, 89)


class Scene:
    """A depth buffer of coloured, lit surfaces. Later parts win where they are nearer (or always, for raised decals)."""

    def __init__(self):
        self.z = np.full((S, S), -1e9, np.float32)
        self.col = np.zeros((S, S, 3), np.float32)
        self.n = np.zeros((S, S, 3), np.float32); self.n[..., 2] = 1
        self.gloss = np.zeros((S, S), np.float32)
        self.id = np.zeros((S, S), np.int16)
        self.ids = 0

    def _put(self, y0, x0, zz, n3, mask, color, gloss, force=False):
        h, w = zz.shape
        sl = (slice(y0, y0 + h), slice(x0, x0 + w))
        Z = self.z[sl]
        m = mask if force else mask & (zz > Z)
        Z[m] = zz[m]
        C = self.col[sl]
        C[m] = color[sl][m] if isinstance(color, np.ndarray) else color
        self.n[sl][m] = n3[m]
        self.gloss[sl][m] = gloss
        self.ids += 1
        self.id[sl][m] = self.ids
        return self.ids

    def ellipsoid(self, cx, cy, cz, rx, ry, rz, color, rot=0.0, gloss=1.0, clip=None):
        R = max(rx, ry) + 2
        x0, x1, y0, y1 = max(0, int(cx - R)), min(S, int(cx + R) + 1), max(0, int(cy - R)), min(S, int(cy + R) + 1)
        if x0 >= x1 or y0 >= y1:
            return 0
        ys, xs = np.mgrid[y0:y1, x0:x1].astype(np.float32)
        dx, dy = xs - cx, ys - cy
        c, s = math.cos(rot), math.sin(rot)
        u, v = dx * c + dy * s, -dx * s + dy * c
        q = 1 - (u / rx) ** 2 - (v / ry) ** 2
        mask = q > 0
        if clip is not None:
            mask &= clip(u, v)
        dz = rz * np.sqrt(np.clip(q, 0, None))
        nu, nv, nz = u / rx ** 2, v / ry ** 2, dz / rz ** 2
        n3 = np.dstack([nu * c - nv * s, nu * s + nv * c, nz])
        n3 /= np.linalg.norm(n3, axis=2, keepdims=True) + 1e-9
        return self._put(y0, x0, cz + dz, n3, mask, color, gloss)

    def sphere(self, x, y, z, r, color, gloss=1.0):
        return self.ellipsoid(x, y, z, r, r, r, color, gloss=gloss)

    def tube(self, pts, r, color, gloss=1.0):
        """A round tube along points (x, y, z): spheres close together."""
        for (ax, ay, az), (bx, by, bz) in zip(pts, pts[1:]):
            n = max(1, int(math.dist((ax, ay), (bx, by)) / (r * .25)))
            for k in range(n + 1):
                f = k / n
                self.sphere(ax + (bx - ax) * f, ay + (by - ay) * f, az + (bz - az) * f, r, color, gloss)

    def raised(self, mask, height, color, base=None, blur=6.0, gloss=1.0, on=None):
        """A 2D shape given depth: a rounded bump of `height` (negative = pressed in). base=None puts it on the surface already
        there (a decal that follows the face); a number floats it at that depth. on = only over these part ids."""
        bb = mask.getbbox()
        if not bb:
            return 0
        pad = int(blur * 3) + 2
        x0, y0, x1, y1 = max(0, bb[0] - pad), max(0, bb[1] - pad), min(S, bb[2] + pad), min(S, bb[3] + pad)
        a = np.asarray(mask.crop((x0, y0, x1, y1)), np.float32) / 255
        m = a > .5
        hgt = np.sqrt(np.clip(gaussian_filter(a, blur), 0, 1)) * height
        gy, gx = np.gradient(hgt)
        sl = (slice(y0, y1), slice(x0, x1))
        if base is None:
            m &= self.z[sl] > -1e8
            if on is not None:
                m &= np.isin(self.id[sl], on)
            zz = self.z[sl] + hgt + .5
            n3 = self.n[sl] + np.dstack([-gx, -gy, np.zeros_like(gx)])
        else:
            zz = base + hgt
            n3 = np.dstack([-gx, -gy, np.ones_like(gx)])
        n3 = n3 / (np.linalg.norm(n3, axis=2, keepdims=True) + 1e-9)
        return self._put(y0, x0, zz, n3, m, color, gloss, force=base is None)

    def blush(self, x, y, rx, ry, color, strength, on):
        """Soft colour on the skin (cheeks); no depth."""
        ys, xs = np.mgrid[0:S, 0:S].astype(np.float32)
        a = np.clip(1 - ((xs - x) / rx) ** 2 - ((ys - y) / ry) ** 2, 0, 1) ** 1.2 * strength
        a *= np.isin(self.id, on)
        self.col += (np.asarray(color, np.float32) - self.col) * a[..., None]

    def surf(self, x, y):
        return float(self.z[int(y), int(x)])

    def render(self):
        alpha = self.z > -1e8
        n, col, g = self.n, self.col / 255, self.gloss
        diff = np.clip((n @ KEY + .3) / 1.3, 0, 1)
        dark = col * col * .55
        c = dark + (col - dark) * diff[..., None] + col * (np.clip(n @ FILL, 0, 1) * .16)[..., None]
        nh = np.clip(n @ HALF, 0, 1)
        c += ((nh ** 80) * .7 * g + (nh ** 9) * .1 * g)[..., None]
        c += (((1 - np.clip(n[..., 2], 0, 1)) ** 3) * .22)[..., None] * np.array([.85, .92, 1.0])
        # soft shadow where a part sits lower than what is around it (eyes in the face, the head over the body)
        D = np.where(alpha, self.z, 0)
        w = gaussian_filter(alpha.astype(np.float32), 16)
        Db = gaussian_filter(D, 16) / (w + 1e-6)
        c *= (1 - .5 * np.clip((Db - self.z) / 55, 0, 1))[..., None]
        rgba = np.dstack([np.clip(c, 0, 1) * 255, alpha * 255]).astype(np.uint8)
        return Image.fromarray(rgba, 'RGBA')


def mask_of(draw_fn):
    m = Image.new('L', (S, S), 0); draw_fn(ImageDraw.Draw(m)); return m

def rgb_of(draw_fn, bg=(0, 0, 0)):
    im = Image.new('RGB', (S, S), bg); draw_fn(ImageDraw.Draw(im)); return np.asarray(im, np.float32)

# ---- props that float in front ----
def heart_shape(d, x, y, r):
    for sx in (-1, 1):
        d.ellipse([x + sx * r * .5 - r * .56, y - r * .15 - r * .56, x + sx * r * .5 + r * .56, y - r * .15 + r * .56], fill=255)
    d.polygon([(x - r * 1.04, y + r * .02), (x + r * 1.04, y + r * .02), (x, y + r * 1.08)], fill=255)

def heart(sc, x, y, r, color=RED, base=FRONT):
    sc.raised(mask_of(lambda d: heart_shape(d, x, y, r)), r * .7, color, base=base, blur=r * .3)

def star(sc, x, y, r, color=GOLD, rot=0.0):
    pts = [(x + math.cos(-math.pi / 2 + rot + k * math.pi / 5) * (r if k % 2 == 0 else r * .48),
            y + math.sin(-math.pi / 2 + rot + k * math.pi / 5) * (r if k % 2 == 0 else r * .48)) for k in range(10)]
    sc.raised(mask_of(lambda d: d.polygon(pts, fill=255)), r * .45, color, base=FRONT, blur=r * .18)

def drop(sc, x, y, r, color=SKY):
    def f(d):
        d.ellipse([x - r * .62, y - r * .1, x + r * .62, y + r * 1.1], fill=255)
        d.polygon([(x, y - r), (x - r * .55, y + r * .3), (x + r * .55, y + r * .3)], fill=255)
    sc.raised(mask_of(f), r * .6, color, base=FRONT, blur=r * .25, gloss=1.4)

def text3d(sc, x, y, s, size, color):
    fnt = ImageFont.truetype(FONT, int(size))
    sc.raised(mask_of(lambda d: d.text((x, y), s, font=fnt, fill=255, anchor='mm')), size * .14, color, base=FRONT, blur=size * .05)

def badge_check(sc, x, y, r):
    sc.raised(mask_of(lambda d: d.ellipse([x - r, y - r, x + r, y + r], fill=255)), r * .5, GREEN, base=FRONT, blur=r * .25)
    sc.raised(mask_of(lambda d: d.line([(x - r * .45, y + r * .02), (x - r * .1, y + r * .38), (x + r * .5, y - r * .35)], fill=255, width=int(r * .26), joint='curve')),
              r * .12, (255, 255, 255), blur=r * .05)

def puff(sc, x, y, r):
    sc.raised(mask_of(lambda d: [d.ellipse([x + ox * r - r * .6, y + oy * r - r * .6, x + ox * r + r * .6, y + oy * r + r * .6], fill=255)
                                 for ox, oy in ((-.5, .1), (.5, .1), (0, -.35), (0, .3))]), r * .6, (244, 246, 252), base=FRONT, blur=r * .3, gloss=.5)


class Rig:
    """Where a character's face sits, so every expression can be drawn on any character."""
    def __init__(self, **kw):
        self.__dict__.update(kw)


# ---- eyes and mouths (shared) ----
def eye(sc, rig, x, y, kind, look=(0, 0), k=1.0):
    zs = sc.surf(x, y)
    rx, ry = rig.erx * k, rig.ery * k
    if rig.sclera:
        rz = rx * .45
        sc.ellipsoid(x, y, zs - rz * .35, rx, ry, rz, (250, 250, 252), gloss=1.2)
        front = zs + rz * .65
        ir = (rx * .74, ry * .74) if kind != 'big' else (rx * .5, ry * .5)
        ix, iy = x + look[0], y + ry * .08 + look[1]
        sc.ellipsoid(ix, iy, front - 10, ir[0], ir[1], 14, rig.iris, gloss=1.4)
        pr = (ir[0] * .55, ir[1] * .8) if rig.slit else (ir[0] * .55, ir[1] * .55)
        sc.ellipsoid(ix, iy, front - 4, pr[0], pr[1], 10, (22, 18, 26), gloss=1.6)
        sc.sphere(ix - ir[0] * .35, iy - ir[1] * .42, front + 8, ir[0] * .26, (255, 255, 255), gloss=.3)
        sc.sphere(ix + ir[0] * .35, iy + ir[1] * .35, front + 8, ir[0] * .11, (255, 255, 255), gloss=.3)
    else:
        rz = rx * .55
        if kind == 'big':
            rx, ry = rx * 1.15, ry * 1.15
        ex, ey = x + look[0] * .5, y + look[1] * .5
        sc.ellipsoid(ex, ey, zs - rz * .3, rx, ry, rz, (26, 22, 30), gloss=1.6)
        f = zs + rz * .7
        sc.sphere(ex - rx * .3, ey - ry * .38, f + 4, rx * .3, (255, 255, 255), gloss=.3)
        sc.sphere(ex + rx * .32, ey + ry * .3, f + 4, rx * .13, (255, 255, 255), gloss=.3)

def lids(sc, rig, x, y, side, kind):
    """Angry: the skin comes down over the top of the eye; sad: the inner brow lifts."""
    rx, ry = rig.erx * 1.25, rig.ery * 1.25
    if kind == 'angry' and not rig.sclera:     # bead eyes: a slanted brow only (a lid would look like a box)
        a, b = (x - side * rx * 1.0, y - ry * 1.25), (x + side * rx * .9, y - ry * 1.85)
        sc.raised(mask_of(lambda d: d.line([b, a], fill=255, width=22)), 8, rig.line if rig.skin != (40, 62, 112) else (20, 30, 60), blur=4)
    elif kind == 'angry':
        pts = [(x - rx, y - ry * 1.4), (x + rx, y - ry * 1.4), (x + rx, y - ry * (.55 if side < 0 else -.05)), (x - rx, y - ry * (-.05 if side < 0 else .55))]
        sc.raised(mask_of(lambda d: d.polygon(pts, fill=255)), 10, rig.skin, blur=4)
        sc.raised(mask_of(lambda d: d.line([pts[3], pts[2]], fill=255, width=20)), 8, rig.line, blur=4)
    else:
        a, b = (x - side * rx * .9, y - ry * 1.15), (x + side * rx * .5, y - ry * 1.6)
        sc.raised(mask_of(lambda d: d.line([a, b], fill=255, width=18)), 7, rig.line, blur=4)

def arc_eye(sc, rig, x, y, up=True):
    w = rig.erx * 1.05
    box = [x - w, y - w * .25, x + w, y + w * 1.4] if up else [x - w, y - w * 1.2, x + w, y + w * .4]
    sc.raised(mask_of(lambda d: d.arc(box, 200 if up else 20, 340 if up else 160, fill=255, width=20)), 8, rig.line, blur=4)

def eyes(sc, rig, kind, t=0.0, look=(0, 0)):
    blink = .86 < t < .95
    for side, x in ((-1, rig.cx - rig.edx), (1, rig.cx + rig.edx)):
        k = kind
        if k == 'wink':
            k = 'happy' if side > 0 else 'open'
        if k in ('open', 'up', 'sad', 'angry') and blink:
            k = 'closed'
        if k in ('open', 'big', 'up', 'sad', 'angry'):
            eye(sc, rig, x, rig.ey, k, look=(look if k != 'up' else (rig.erx * .2, -rig.ery * .3)), k=1.05 if k == 'sad' else 1.0)
            if k in ('sad', 'angry'):
                lids(sc, rig, x, rig.ey, side, k)
        elif k == 'happy':
            arc_eye(sc, rig, x, rig.ey, True)
        elif k == 'closed':
            arc_eye(sc, rig, x, rig.ey + rig.ery * .3, False)
        elif k == 'heart':
            pulse = 1 + .14 * abs(math.sin(t * 2 * math.pi))
            heart(sc, x, rig.ey - rig.ery * .25, rig.erx * 1.15 * pulse, RED, base=sc.surf(x, rig.ey) + 4)

def mouth(sc, rig, kind, t=0.0, open_=1.0):
    x, y = rig.cx, rig.my
    if rig.beak:
        return beak(sc, rig, kind, open_)
    if kind == 'smile':
        line = lambda d: (d.arc([x - 70, y - 60, x + 70, y + 40], 25, 155, fill=255, width=16))
        sc.raised(mask_of(line), 6, rig.line, blur=4)
    elif kind == 'cat':              # the little "w" of a kitten
        def line(d):
            d.arc([x - 64, y - 30, x + 2, y + 30], 10, 170, fill=255, width=15)
            d.arc([x - 2, y - 30, x + 64, y + 30], 10, 170, fill=255, width=15)
        sc.raised(mask_of(line), 6, rig.line, blur=4)
    elif kind in ('grin', 'o', 'angry'):
        h = (70 + 50 * open_) if kind == 'grin' else 0
        if kind == 'grin':
            shape = lambda d: d.chord([x - 95, y - 40 - h * .2, x + 95, y + h], 0, 180, fill=255)
            tongue = lambda d: d.ellipse([x - 52, y + h * .35, x + 52, y + h + 20], fill=255)
        elif kind == 'o':
            s = .7 + .45 * open_
            shape = lambda d: d.ellipse([x - 36 * s, y - 10 * s, x + 36 * s, y + 70 * s], fill=255)
            tongue = lambda d: d.ellipse([x - 22 * s, y + 34 * s, x + 22 * s, y + 66 * s], fill=255)
        else:
            shape = lambda d: d.chord([x - 70, y, x + 70, y + 100], 180, 360, fill=255)
            tongue = None
        mid = sc.raised(mask_of(shape), -14, (96, 24, 40), blur=5, gloss=.6)
        if tongue:
            sc.raised(mask_of(tongue), 6, (246, 110, 130), blur=6, on=[mid])
        if kind == 'angry':
            sc.raised(mask_of(lambda d: d.rectangle([x - 48, y + 22, x + 48, y + 34], fill=255)), 4, (250, 250, 250), blur=2, on=[mid])
    elif kind == 'sad':
        sc.raised(mask_of(lambda d: d.arc([x - 55, y + 10, x + 55, y + 90], 205, 335, fill=255, width=16)), 6, rig.line, blur=4)
    elif kind == 'flat':
        sc.raised(mask_of(lambda d: d.line([(x - 40, y + 20), (x + 40, y + 14)], fill=255, width=16)), 6, rig.line, blur=4)
    elif kind == 'small':
        sc.raised(mask_of(lambda d: d.arc([x - 30, y - 12, x + 30, y + 26], 20, 160, fill=255, width=14)), 6, rig.line, blur=4)

def beak(sc, rig, kind, open_):
    x, y, z = rig.cx, rig.my, sc.surf(rig.cx, rig.my)
    o = {'grin': 26 + 22 * open_, 'o': 22 + 20 * open_, 'angry': 14}.get(kind, 0)
    up = -10 if kind == 'sad' else 0
    if o:
        sc.ellipsoid(x, y + o * .4, z - 10, 50, 22 + o * .6, 30, (110, 26, 40), gloss=.6)
        sc.ellipsoid(x, y + o * .7, z + 2, 30, 14, 16, (246, 110, 130))
    sc.ellipsoid(x, y - o * .35 + up, z + 4, 66, 30, 52, (255, 156, 40))
    sc.ellipsoid(x, y + 26 + o * .9 + up, z - 4, 50, 20, 40, (240, 128, 24))


# ---- the three characters ----
def kiko(sc, expr, t):
    """Kiko: an orange kitten with green eyes, a cream muzzle and forehead stripes."""
    fur, cream, dark, pink = (255, 150, 60), (255, 238, 218), (226, 104, 34), (255, 140, 160)
    cx, hy = 512, 470
    for side in (-1, 1):                    # ears behind the head
        tip = (cx + side * 225, 140)
        tri = [(cx + side * 90, 300), tip, (cx + side * 300, 380)]
        sc.raised(mask_of(lambda d: (d.polygon(tri, fill=255), d.line(tri + [tri[0]], fill=255, width=40, joint='curve'))), 80, fur, base=-40, blur=22)
        inner = [(cx + side * 125, 300), (cx + side * 220, 190), (cx + side * 270, 345)]
        sc.raised(mask_of(lambda d: d.polygon(inner, fill=255)), 10, pink, blur=10)
    body = sc.ellipsoid(cx, 800, -60, 230, 140, 170, fur)
    head = sc.ellipsoid(cx, hy, 0, 300, 262, 250, fur)
    for k, ox in enumerate((-48, 0, 48)):    # forehead stripes
        sc.raised(mask_of(lambda d: d.line([(cx + ox, 232 + abs(ox) * .3), (cx + ox * .8, 300 + (0 if ox else 14))], fill=255, width=22)), 5, dark, blur=6, on=[head])
    zs = sc.surf(cx, 590)
    m1 = sc.ellipsoid(cx - 56, 592, zs - 40, 98, 78, 64, cream)
    m2 = sc.ellipsoid(cx + 56, 592, zs - 40, 98, 78, 64, cream)
    sc.ellipsoid(cx, 548, sc.surf(cx, 548) - 8, 32, 22, 20, pink)
    rig = Rig(cx=cx, edx=120, ey=420, erx=58, ery=66, sclera=True, slit=True, iris=(120, 200, 70), my=592, beak=False, line=(96, 46, 40), skin=fur)
    paws = [(cx - 95, 905), (cx + 95, 905)]
    return rig, [head], [body], paws, cream, fur

def pip(sc, expr, t):
    """Pip: a round navy penguin with a white face, an orange beak and orange feet."""
    navy, white = (40, 62, 112), (248, 249, 252)
    cx = 512
    for side in (-1, 1):
        sc.ellipsoid(cx + side * 150, 905, 60, 86, 36, 60, (255, 150, 40))
    body = sc.ellipsoid(cx, 540, 0, 285, 345, 245, navy)
    def face(d):
        for side in (-1, 1):
            d.ellipse([cx + side * 100 - 132, 300, cx + side * 100 + 132, 560], fill=255)
        d.ellipse([cx - 205, 470, cx + 205, 880], fill=255)
    sc.raised(mask_of(face), 6, white, blur=8, on=[body])
    rig = Rig(cx=cx, edx=100, ey=420, erx=38, ery=48, sclera=False, slit=False, iris=None, my=520, beak=True, line=(30, 40, 70), skin=navy)
    return rig, [body, body + 1], [body], None, None, navy

def bruno(sc, expr, t):
    """Bruno: a brown puppy with floppy ears, a patch over one eye, a cream muzzle and a big black nose."""
    fur, cream, ear = (198, 134, 84), (255, 236, 210), (122, 76, 46)
    cx, hy = 512, 470
    body = sc.ellipsoid(cx, 800, -60, 230, 140, 170, fur)
    head = sc.ellipsoid(cx, hy, 0, 292, 262, 248, fur)
    sc.raised(mask_of(lambda d: d.ellipse([cx + 40, 330, cx + 220, 500], fill=255)), 4, (150, 96, 58), blur=10, on=[head])
    for side in (-1, 1):
        sc.ellipsoid(cx + side * 262, 500, 30, 92, 200, 70, ear, rot=-side * .28)
    zs = sc.surf(cx, 600)
    sc.ellipsoid(cx, 610, zs - 50, 158, 108, 80, cream)
    sc.ellipsoid(cx, 560, sc.surf(cx, 560) - 14, 56, 38, 34, (30, 24, 28), gloss=1.6)
    rig = Rig(cx=cx, edx=118, ey=420, erx=42, ery=50, sclera=False, slit=False, iris=None, my=622, beak=False, line=(70, 40, 34), skin=fur)
    paws = [(cx - 95, 905), (cx + 95, 905)]
    return rig, [head], [body], paws, cream, fur

CHARS = {'kiko': kiko, 'pip': pip, 'bruno': bruno}
EXPR = [('hi', 'Hi'), ('lol', 'LOL'), ('love', 'Love'), ('cry', 'Crying'), ('angry', 'Angry'), ('yes', 'Yes'),
        ('sleepy', 'Sleepy'), ('shocked', 'Shocked'), ('party', 'Party'), ('thinking', 'Thinking'), ('wink', 'Wink'), ('thanks', 'Thank you')]


def limb(sc, name, shoulder, ang, length, fur, paw):
    sx, sy = shoulder
    ex, ey = sx + math.cos(ang) * length, sy + math.sin(ang) * length
    if name == 'pip':                       # a flipper
        sc.ellipsoid((sx + ex) / 2, (sy + ey) / 2, 150, 52, length * .62, 40, fur, rot=ang - math.pi / 2)
        return
    sc.tube([(sx, sy, 90), (ex, ey, 150)], 50, fur)
    sc.sphere(ex, ey, 160, 62, paw)


def frame(name, expr, t):
    sc = Scene()
    ph = t * 2 * math.pi
    rig, face_ids, body_ids, paws, paw, fur = CHARS[name](sc, expr, t)
    cheeks = expr not in ('angry', 'cry', 'shocked')
    look = (math.sin(ph) * 8, 0)
    e, m, o = {'hi': ('open', 'grin', .6), 'lol': ('happy', 'grin', .6 + .4 * abs(math.sin(ph))), 'love': ('heart', 'smile', 1),
               'cry': ('sad', 'sad', 1), 'angry': ('angry', 'angry', 1), 'yes': ('happy', 'grin', .5),
               'sleepy': ('closed', 'small', 1), 'shocked': ('big', 'o', abs(math.sin(ph * 2))), 'party': ('happy', 'grin', .9),
               'thinking': ('up', 'flat', 1), 'wink': ('wink', 'smile', 1), 'thanks': ('happy', 'smile', 1)}[expr]
    if name == 'kiko' and m == 'smile':
        m = 'cat'
    eyes(sc, rig, e, t, look)
    mouth(sc, rig, m, t, o)
    if name == 'bruno' and expr in ('hi', 'lol', 'party', 'yes'):    # tongue out
        sc.ellipsoid(rig.cx, rig.my + 84, sc.surf(rig.cx, rig.my + 40) + 6, 36, 46, 26, (246, 110, 130))
    if cheeks:
        for side in (-1, 1):
            sc.blush(rig.cx + side * 200, rig.ey + 110, 62, 38, (255, 120, 150), .55, face_ids)
    # paws / flippers
    if expr == 'hi':
        limb(sc, name, (rig.cx + 200, 780), -1.1 + math.sin(ph * 2) * .35, 230, fur, paw)
    elif expr == 'yes':
        limb(sc, name, (rig.cx + 200, 790), -1.35, 190, fur, paw)
    if paws and expr not in ('thanks',):
        for (px, py) in paws:
            if expr in ('hi', 'yes') and px > rig.cx:
                continue
            sc.ellipsoid(px, py, 130, 66, 46, 52, paw)
    elif name == 'pip' and expr not in ('hi', 'yes'):
        for side in (-1, 1):
            sc.ellipsoid(rig.cx + side * 285, 620, -10, 58, 170, 50, fur, rot=-side * (.35 + math.sin(ph) * .06))
    if name == 'pip' and expr in ('hi', 'yes'):
        sc.ellipsoid(rig.cx - 285, 620, -10, 58, 170, 50, fur, rot=.35)

    # what floats around the character
    if expr == 'lol':
        for side in (-1, 1):
            drop(sc, rig.cx + side * 290, 400 + (t * 160) % 160, 34)
    elif expr == 'love':
        for k, (hx, r, col) in enumerate(((800, 58, RED), (215, 44, PINK), (690, 34, (255, 150, 200)))):
            heart(sc, hx, 260 - ((t + k * .33) % 1) * 190, r, col)
    elif expr == 'cry':
        for side in (-1, 1):
            for k in range(2):
                drop(sc, rig.cx + side * rig.edx, rig.ey + 70 + ((t + k * .5) % 1) * 240, 30)
    elif expr == 'angry':
        for side in (-1, 1):
            for k in range(2):
                p = (t + k / 2) % 1
                puff(sc, rig.cx + side * (300 + p * 70), 260 - p * 170, 34 + 26 * p)
        sc.raised(mask_of(lambda d: [d.arc([rig.cx + 150 + ox, 210, rig.cx + 210 + ox, 270], a, a + 90, fill=255, width=14) for ox, a in ((0, 0), (40, 90))]), 8, RED, blur=3, on=face_ids)
    elif expr == 'yes':
        p = 1 + .12 * abs(math.sin(ph))
        badge_check(sc, 830, 230, 70 * p)
    elif expr == 'sleepy':
        b = .6 + .4 * abs(math.sin(ph))
        sc.sphere(rig.cx + 70, rig.my + 50, sc.surf(rig.cx + 40, rig.my + 20) + 30, 26 + 26 * b, (190, 228, 255), gloss=1.6)
        for k in range(3):
            p = (t + k / 3) % 1
            text3d(sc, 770 + p * 110, 300 - p * 210, 'z', 70 + p * 60, VIOLET)
    elif expr == 'shocked':
        for side in (-1, 1):
            off = math.sin(ph * 4) * 8
            sc.raised(mask_of(lambda d: (d.line([(rig.cx + side * 330, 220 + off), (rig.cx + side * 380, 160 + off)], fill=255, width=18),
                                         d.line([(rig.cx + side * 360, 300 + off), (rig.cx + side * 425, 280 + off)], fill=255, width=18))), 10, GOLD, base=FRONT, blur=4)
        drop(sc, rig.cx + 250, 250, 30, (170, 215, 255))
    elif expr == 'party':
        hx, hy = rig.cx + 30, 190
        stripes = rgb_of(lambda d: (d.polygon([(hx, hy - 220), (hx - 120, hy + 40), (hx + 130, hy + 40)], fill=VIOLET),
                                    d.line([(hx - 80, hy - 30), (hx + 90, hy - 30)], fill=GOLD, width=26), d.line([(hx - 40, hy - 120), (hx + 50, hy - 120)], fill=MINT, width=22)))
        sc.raised(mask_of(lambda d: d.polygon([(hx, hy - 220), (hx - 120, hy + 40), (hx + 130, hy + 40)], fill=255)), 70, stripes, base=200, blur=24)
        sc.sphere(hx, hy - 228, 300, 34, GOLD)
        random.seed(5)
        for k in range(16):
            x0 = random.choice([random.randint(60, 230), random.randint(800, 960)])
            y = int(70 + (random.randint(0, 640) + t * 640) % 640)
            col = random.choice([RED, GOLD, SKY, PINK, MINT, ORANGE])
            sc.raised(mask_of(lambda d: d.rounded_rectangle([x0 - 22, y - 9, x0 + 22, y + 9], radius=8, fill=255) if k % 2 else d.ellipse([x0 - 13, y - 13, x0 + 13, y + 13], fill=255)),
                      10, col, base=FRONT, blur=4)
    elif expr == 'thinking':
        for k, r in enumerate((20, 30, 44)):
            if (t * 3) % 3 >= k:
                sc.sphere(770 + k * 50, 300 - k * 70, FRONT, r, (250, 250, 252), gloss=.6)
        if (t * 3) % 3 >= 2:
            text3d(sc, 880, 110, '?', 110, VIOLET)
    elif expr == 'wink':
        star(sc, 830, 230, 46 + 14 * abs(math.sin(ph)), GOLD, ph)
        star(sc, 200, 300, 28 + 8 * abs(math.cos(ph)), (255, 226, 120), -ph)
    elif expr == 'thanks':
        p = 1 + .12 * abs(math.sin(ph))
        heart(sc, rig.cx, 760, 130 * p, RED, base=320)
        if paw:
            for side in (-1, 1):
                sc.ellipsoid(rig.cx + side * 120, 800, 470, 60, 50, 48, paw)
        else:
            for side in (-1, 1):
                sc.ellipsoid(rig.cx + side * 150, 740, 420, 50, 120, 40, fur, rot=side * .9)
        star(sc, 200, 260, 30 + 10 * abs(math.sin(ph)), GOLD, ph)
        star(sc, 830, 200, 34 + 10 * abs(math.cos(ph)), GOLD, -ph)
    img = sc.render()

    # the whole character moves: bounce, squash, shake, tilt (pivot at the feet)
    bounce = {'lol': abs(math.sin(ph)) * -36, 'party': abs(math.sin(ph)) * -42, 'yes': math.sin(ph * 2) * 10,
              'thanks': abs(math.sin(ph)) * 14}.get(expr, math.sin(ph) * -6)
    sq = {'lol': 1 + math.sin(ph * 2) * .04, 'party': 1 + math.sin(ph * 2) * .04, 'sleepy': 1 + math.sin(ph) * .025,
          'shocked': 1.03 + math.sin(ph * 4) * .015}.get(expr, 1.0)
    shake = math.sin(ph * 6) * 9 if expr in ('angry', 'cry') else 0
    tilt = {'thinking': 7, 'love': math.sin(ph) * 4, 'wink': math.sin(ph) * 3}.get(expr, 0)
    return move(img, shake, bounce, .86 / sq ** .5, .86 * sq, tilt)

def move(img, dx, dy, sx, sy, deg, px=512, py=930):
    a = math.radians(deg); c, s = math.cos(a), math.sin(a)
    M = ((c / sx, s / sx), (-s / sy, c / sy))
    ox, oy = px + dx, py + dy
    data = (M[0][0], M[0][1], px - M[0][0] * ox - M[0][1] * oy, M[1][0], M[1][1], py - M[1][0] * ox - M[1][1] * oy)
    return img.transform((S, S), Image.AFFINE, data, resample=Image.BICUBIC)

def die_cut(img):
    from PIL import ImageFilter
    a = img.split()[-1].point(lambda v: 255 if v > 40 else 0)
    edge = a.filter(ImageFilter.GaussianBlur(15)).point(lambda v: 255 if v > 5 else 0).filter(ImageFilter.GaussianBlur(1.5))
    shadow = edge.filter(ImageFilter.GaussianBlur(14)).point(lambda v: int(v * .26))
    out = Image.new('RGBA', (S, S), (0, 0, 0, 0))
    out.paste((0, 0, 0, 255), (0, 12), shadow)
    out.paste((255, 255, 255, 255), (0, 0), edge)
    out.alpha_composite(img)
    return out

if __name__ == '__main__':
    if len(sys.argv) > 2 and sys.argv[1] == '--preview':
        only = sys.argv[3].split(',') if len(sys.argv) > 3 else list(CHARS)
        sheet = Image.new('RGBA', (len(EXPR) * 256, len(only) * 256), (232, 236, 244, 255))
        for r, name in enumerate(only):
            for c, (code, _) in enumerate(EXPR):
                sheet.alpha_composite(die_cut(frame(name, code, .3)).resize((256, 256), Image.LANCZOS), (c * 256, r * 256))
        sheet.save(sys.argv[2]); sys.exit()
    listing = {}
    for name in CHARS:
        os.makedirs(os.path.join(OUT, name), exist_ok=True)
        listing[name] = {}
        for code, label in EXPR:
            frames = [die_cut(frame(name, code, i / FRAMES)).resize((512, 512), Image.LANCZOS) for i in range(FRAMES)]
            frames[0].save(os.path.join(OUT, name, code + '.webp'), save_all=True, append_images=frames[1:], duration=MS, loop=0, quality=78, method=4)
            listing[name][code] = label
            print(name, code, flush=True)
    json.dump(listing, open(os.path.join(OUT, 'stickers3d.json'), 'w'), indent=1)
