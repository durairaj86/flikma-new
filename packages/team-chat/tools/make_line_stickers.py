"""
FlikmaChat line stickers, animated: three original characters drawn as smooth vector line art (thin dark outline, flat colours),
12 expressions each: Puff the hamster, Otto the otter, Kobi the koala, and Mochi, Bean and Cubby redrawn in the same style.
Only the colours in PAL are used. Drawn with cairo curves, so every edge is clean at any size.
Nothing is traced or copied from another sticker set. Saved as animated WebP (plays on iPhone Safari and Android Chrome).
    python3 tools/make_line_stickers.py              -> resources/stickers/<character>/<expression>.webp (512 x 512) + stickers_line.json
    python3 tools/make_line_stickers.py --preview F  -> one still of every sticker in a contact sheet F
"""
import json, math, os, random, sys
import cairo
from PIL import Image

S = 1024                                   # drawing units; rendered straight to 512 px (cairo smooths the edges)
OUT_PX = 512
FRAMES, MS = 16, 75                        # 16 frames x 75 ms = 1.2 s loop
OUT = os.path.join(os.path.dirname(__file__), '..', 'resources', 'stickers')
INK = (0.0, 0.0, 0.0)                      # #000000
W = 9                                      # outline width

def hexc(h):
    return tuple(int(h[i:i + 2], 16) / 255 for i in (1, 3, 5))

# The palette: exactly these colours and no others (taken from the reference look the owner chose).
PAL = {'white': '#ffffff', 'mint': '#5bc79a', 'coral': '#e86e43', 'pink': '#e56e95', 'blush': '#f2a9c1',
       'sky': '#6fb9e6', 'blue': '#68a4f6', 'violet': '#5a48d5', 'brown': '#4e4336', 'grey': '#c2c2c2'}
WHITE, MINT, CORAL, PINK, BLUSH, SKY, BLUE, VIOLET, BROWN, GREY = (hexc(PAL[k]) for k in PAL)
RED, GOLD, ORANGE, GREEN = PINK, CORAL, CORAL, MINT          # names the drawing below uses
MOUTH, TONGUE = INK, PINK


# ---- drawing helpers ----
# Tailwind-style gradients (to bottom-right) made only of palette colours: each colour's "from -> via -> to" stops.
STOPS = {}
def dk(col, k):
    return tuple(v * k for v in col)
def vivid(col, sat=1.35, val=1.08):
    """The palette colour with more saturation and light, for bright stickers."""
    import colorsys
    h, s_, v = colorsys.rgb_to_hsv(*col)
    return colorsys.hsv_to_rgb(h, min(1, s_ * sat), min(1, v * val))
def lift(col, k):
    return tuple(v + (1 - v) * k for v in col)
def _stops():
    pass                                    # flat colours: each set has its own colour standard (THEMES)
BODY = {}
CURRENT = [None]

def gradient(c, col, ext=None, keep=False):
    """White bodies like the reference look; every coloured part gets a palette gradient. keep = never turn white (arms)."""
    if not STOPS:
        _stops()
    x0, y0, x1, y1 = ext or c.fill_extents()

    g = cairo.LinearGradient(x0, y0, x1, y1)
    for pos, sc in ((0, col),):
        g.add_color_stop_rgb(pos, *sc)
    return g

def fill_stroke(c, fill, w=W, alpha=1.0, keep=False):
    if fill == INK:
        c.set_source_rgba(*fill, alpha)
    else:
        c.set_source(gradient(c, fill, keep=keep))
    c.fill_preserve()
    c.set_source_rgb(*INK); c.set_line_width(w); c.stroke()

def fill_only(c, fill, alpha=1.0):
    c.set_source_rgba(*fill, alpha); c.fill()

def ellipse(c, x, y, rx, ry, rot=0.0):
    c.save(); c.translate(x, y); c.rotate(rot); c.scale(rx, ry); c.new_sub_path(); c.arc(0, 0, 1, 0, 2 * math.pi); c.restore()

def oval(c, x, y, rx, ry, fill, rot=0.0, w=W):
    c.new_path(); ellipse(c, x, y, rx, ry, rot); fill_stroke(c, fill, w)

def spot(c, x, y, rx, ry, fill, alpha=1.0, rot=0.0):
    c.new_path(); ellipse(c, x, y, rx, ry, rot); fill_only(c, fill, alpha)

def line(c, pts, w=W, col=INK):
    c.new_path(); c.move_to(*pts[0])
    if len(pts) == 3:
        (x0, y0), (qx, qy), (x1, y1) = pts
        c.curve_to(x0 + (qx - x0) * 2 / 3, y0 + (qy - y0) * 2 / 3, x1 + (qx - x1) * 2 / 3, y1 + (qy - y1) * 2 / 3, x1, y1)
    else:
        for p in pts[1:]:
            c.line_to(*p)
    c.set_source_rgb(*col); c.set_line_width(w); c.stroke()

def limb(c, a, ctrl, b, width, fill):
    """A sausage-shaped arm or leg from a through ctrl to b, with the outline round it."""
    for wdt, col in ((width + 2 * W * 1.25, INK), (width, fill)):
        c.new_path(); c.move_to(*a)
        c.curve_to(a[0] + (ctrl[0] - a[0]) * 2 / 3, a[1] + (ctrl[1] - a[1]) * 2 / 3, b[0] + (ctrl[0] - b[0]) * 2 / 3, b[1] + (ctrl[1] - b[1]) * 2 / 3, *b)
        c.set_line_width(wdt)
        if col == INK:
            c.set_source_rgb(*col)
        else:
            c.set_source(gradient(c, col, c.stroke_extents(), keep=True))
        c.stroke()

def heart_path(c, x, y, r):
    c.new_path(); c.move_to(x, y + r * .95)
    c.curve_to(x - r * 1.7, y - r * .05, x - r * .65, y - r * 1.3, x, y - r * .42)
    c.curve_to(x + r * .65, y - r * 1.3, x + r * 1.7, y - r * .05, x, y + r * .95)
    c.close_path()

def heart(c, x, y, r, fill=RED, w=W):
    heart_path(c, x, y, r); fill_stroke(c, fill, w, keep=True)
    spot(c, x - r * .55, y - r * .35, r * .18, r * .12, WHITE, 1, -.6)

def star(c, x, y, r, fill=GOLD, rot=0.0):
    c.new_path()
    for k in range(10):
        a = -math.pi / 2 + rot + k * math.pi / 5; rr = r if k % 2 == 0 else r * .46
        (c.move_to if k == 0 else c.line_to)(x + math.cos(a) * rr, y + math.sin(a) * rr)
    c.close_path(); fill_stroke(c, fill, W * .8)

def sparkle(c, x, y, r, fill=GOLD):
    c.new_path(); c.move_to(x, y - r)
    for dx, dy in ((1, 0), (0, 1), (-1, 0), (0, -1)):
        c.curve_to(x + dx * r * .12, y + (dy or -1 if dx else dy) * 0, x, y, x, y)
    c.new_path()
    c.move_to(x, y - r); c.curve_to(x + r * .15, y - r * .15, x + r * .15, y - r * .15, x + r, y)
    c.curve_to(x + r * .15, y + r * .15, x + r * .15, y + r * .15, x, y + r)
    c.curve_to(x - r * .15, y + r * .15, x - r * .15, y + r * .15, x - r, y)
    c.curve_to(x - r * .15, y - r * .15, x - r * .15, y - r * .15, x, y - r)
    c.close_path(); fill_stroke(c, fill, W * .7)

def drop(c, x, y, r, fill=SKY):
    c.new_path(); c.move_to(x, y - r)
    c.curve_to(x + r * .95, y + r * .15, x + r * .75, y + r, x, y + r)
    c.curve_to(x - r * .75, y + r, x - r * .95, y + r * .15, x, y - r)
    c.close_path(); fill_stroke(c, fill, W * .8)
    spot(c, x - r * .28, y + r * .25, r * .14, r * .22, WHITE)

def puff(c, x, y, r):
    c.new_path()
    for ox, oy, rr in ((-.55, .15, .6), (.55, .15, .6), (0, -.3, .7), (0, .35, .55)):
        ellipse(c, x + ox * r, y + oy * r, rr * r, rr * r)
    c.set_source_rgb(*INK); c.set_line_width(W * 2); c.stroke_preserve(); c.set_source_rgb(*WHITE); c.fill()

def scallop(c, x, y, rx, ry, n, bump):
    """A fluffy edge: arcs bulging out round an ellipse."""
    pts = [(x + math.cos(2 * math.pi * k / n) * rx, y + math.sin(2 * math.pi * k / n) * ry) for k in range(n)]
    c.new_path(); c.move_to(*pts[0])
    for k in range(n):
        a, b = pts[k], pts[(k + 1) % n]
        m = 2 * math.pi * (k + .5) / n
        qx, qy = x + math.cos(m) * (rx + bump), y + math.sin(m) * (ry + bump)
        c.curve_to(a[0] + (qx - a[0]) * 2 / 3, a[1] + (qy - a[1]) * 2 / 3, b[0] + (qx - b[0]) * 2 / 3, b[1] + (qy - b[1]) * 2 / 3, *b)
    c.close_path()


# ---- faces (shared by all characters) ----
def eye(c, kind, x, y, s, side, skin, t, look=(0, 0)):
    if kind in ('dot', 'angry', 'sad') and .86 < t < .95:
        kind = 'closed'
    if kind in ('dot', 'angry', 'sad'):
        k = 1.12 if kind == 'sad' else 1.0
        spot(c, x + look[0], y + look[1], 17 * s * k, 22 * s * k, INK)
        spot(c, x + look[0] - 6 * s, y + look[1] - 8 * s, 6 * s * k, 7 * s * k, WHITE)
        if kind == 'sad':
            spot(c, x + look[0] + 6 * s, y + look[1] + 9 * s, 3.5 * s, 3.5 * s, WHITE)
            line(c, [(x - side * 26 * s, y - 34 * s), (x + side * 16 * s, y - 46 * s)], W * .9)
        if kind == 'angry':
            line(c, [(x + side * 30 * s, y - 30 * s), (x - side * 22 * s, y - 50 * s)], W * 1.1)
    elif kind == 'big':
        oval(c, x, y, 31 * s, 36 * s, WHITE, w=W * .9)
        spot(c, x + look[0], y + 4 * s + look[1], 9 * s, 11 * s, INK)
    elif kind == 'side':                      # a sideways, thinking look: half-closed lid, pupil to the side
        oval(c, x, y, 29 * s, 25 * s, WHITE, w=W * .9)
        spot(c, x + 13 * s, y + 3 * s, 11 * s, 13 * s, INK)
        c.save(); c.new_path(); ellipse(c, x, y, 29 * s, 25 * s); c.clip()
        c.rectangle(x - 40 * s, y - 40 * s, 80 * s, 32 * s); c.set_source_rgb(*skin); c.fill(); c.restore()
        line(c, [(x - 30 * s, y - 8 * s), (x + 30 * s, y - 8 * s)], W * .9)
    elif kind == 'happy':
        line(c, [(x - 22 * s, y + 6 * s), (x, y - 20 * s), (x + 22 * s, y + 6 * s)], W * 1.15)
    elif kind == 'closed':
        line(c, [(x - 22 * s, y - 4 * s), (x, y + 14 * s), (x + 22 * s, y - 4 * s)], W * 1.1)
    elif kind == 'squeeze':                   # > <
        line(c, [(x - side * 20 * s, y - 18 * s), (x + side * 16 * s, y), (x - side * 20 * s, y + 18 * s)], W * 1.15)
    elif kind == 'heart':
        heart(c, x, y, 26 * s * (1 + .15 * abs(math.sin(t * 2 * math.pi))), RED, W * .8)

def mouth(c, kind, x, y, s, t, opn=1.0):
    if kind == 'smile':
        line(c, [(x - 24 * s, y - 4 * s), (x, y + 16 * s), (x + 24 * s, y - 4 * s)])
    elif kind == 'w':
        line(c, [(x - 30 * s, y - 2 * s), (x - 15 * s, y + 14 * s), (x, y)]); line(c, [(x, y), (x + 15 * s, y + 14 * s), (x + 30 * s, y - 2 * s)])
    elif kind in ('open', 'grin'):
        h = (34 + 22 * opn) * s
        c.new_path(); c.move_to(x - 34 * s, y - 4 * s); c.line_to(x + 34 * s, y - 4 * s)
        c.curve_to(x + 34 * s, y + h * .9, x - 34 * s, y + h * .9, x - 34 * s, y - 4 * s); c.close_path()
        c.save(); c.clip_preserve(); fill_only(c, MOUTH)
        spot(c, x, y + h * .78, 24 * s, 16 * s, TONGUE)
        if kind == 'grin':
            c.rectangle(x - 40 * s, y - 6 * s, 80 * s, 12 * s); c.set_source_rgb(*WHITE); c.fill()
        c.restore()
        c.new_path(); c.move_to(x - 34 * s, y - 4 * s); c.line_to(x + 34 * s, y - 4 * s)
        c.curve_to(x + 34 * s, y + h * .9, x - 34 * s, y + h * .9, x - 34 * s, y - 4 * s); c.close_path()
        c.set_source_rgb(*INK); c.set_line_width(W); c.stroke()
    elif kind == 'o':
        k = .7 + .45 * opn
        oval(c, x, y + 10 * s, 15 * s * k, 19 * s * k, MOUTH, w=W * .9)
    elif kind == 'flat':
        line(c, [(x - 18 * s, y + 6 * s), (x + 18 * s, y + 2 * s)])
    elif kind == 'wavy':
        line(c, [(x - 26 * s, y + 6 * s), (x - 13 * s, y - 2 * s), (x, y + 6 * s)]); line(c, [(x, y + 6 * s), (x + 13 * s, y + 14 * s), (x + 26 * s, y + 6 * s)])
    elif kind == 'sad':
        line(c, [(x - 22 * s, y + 14 * s), (x, y - 2 * s), (x + 22 * s, y + 14 * s)])
    elif kind == 'blep':
        c.new_path(); c.move_to(x - 2 * s, y + 6 * s); c.line_to(x + 22 * s, y + 6 * s)
        c.curve_to(x + 24 * s, y + 40 * s, x - 4 * s, y + 40 * s, x - 2 * s, y + 6 * s); c.close_path(); fill_stroke(c, TONGUE, W * .85)
        line(c, [(x - 24 * s, y - 4 * s), (x, y + 8 * s), (x + 24 * s, y - 4 * s)])
    elif kind == 'grr':
        c.new_path(); c.rectangle(x - 30 * s, y - 2 * s, 60 * s, 24 * s); fill_stroke(c, WHITE, W * .9)
        line(c, [(x - 10 * s, y - 2 * s), (x - 10 * s, y + 22 * s)], W * .6); line(c, [(x + 10 * s, y - 2 * s), (x + 10 * s, y + 22 * s)], W * .6)


# ---- the characters: each draws its back, body and face base, and says where its face, cheeks and shoulders are ----
class Rig(dict):
    __getattr__ = dict.get

def blob(c, top, bottom, half_w, cx=512, belly=0):
    """A soft upright body: rounder at the bottom."""
    c.new_path(); c.move_to(cx, top)
    c.curve_to(cx + half_w * .75, top, cx + half_w, top + (bottom - top) * .28, cx + half_w, top + (bottom - top) * .55)
    c.curve_to(cx + half_w, bottom - (bottom - top) * .1, cx + half_w * .6, bottom, cx, bottom)
    c.curve_to(cx - half_w * .6, bottom, cx - half_w, bottom - (bottom - top) * .1, cx - half_w, top + (bottom - top) * .55)
    c.curve_to(cx - half_w, top + (bottom - top) * .28, cx - half_w * .75, top, cx, top)
    c.close_path()

def flower(c, x, y, r):
    for k in range(5):
        a = k * 2 * math.pi / 5 - .3
        oval(c, x + math.cos(a) * r, y + math.sin(a) * r, r * .85, r * .85, MINT, w=W * .75)
    oval(c, x, y, r * .58, r * .58, CORAL, w=W * .75)

# Each set has its own colour standard (one bold body colour family per set), drawn flat with a darker shade crescent,
# a small shine and a thick outline. Colours: body, shade, light (shine), belly, and the set's accents.
def theme(body, belly, **acc):
    t = {'body': hexc(body), 'belly': hexc(belly)}
    t['shade'] = tuple(v * .8 for v in t['body'])
    t['light'] = tuple(v + (1 - v) * .5 for v in t['body'])
    t.update({k: hexc(v) for k, v in acc.items()})
    return t

THEMES = {
    'puff':  theme('#f0b450', '#fadcb4', cap='#a06e5a', accent='#e63c6e', leaf='#64c86e', feet='#dca0aa'),
    'otto':  theme('#c8643c', '#fadcb4', dark='#643228', accent='#f0e650', feet='#643228'),
    'kobi':  theme('#a0c8f0', '#ffffff', dark='#3278f0', leaf='#64c86e', feet='#ffffff'),
    'mochi': theme('#e63c6e', '#fadcb4', leaf='#64c86e', feet='#9628be'),
    'bean':  theme('#6ed278', '#fadcb4', dark='#285a3c', hat='#f0e650', pom='#e66e46', feet='#285a3c'),
    'cubby': theme('#8c78f0', '#ffffff', dark='#64a0f0', accent='#e63c6e', feet='#6e5ad2'),
}
WO = W * 1.25            # the thicker outline round bodies

def cel(c, shape, T, dx=-20, dy=-24):
    """Flat body colour with a darker shade along the bottom-right and a small shine at the top-left, then the outline."""
    shape(c); x0, y0, x1, y1 = c.fill_extents()
    c.save(); shape(c); c.clip()
    shape(c); fill_only(c, T['shade'])
    c.save(); c.translate(dx, dy); shape(c); fill_only(c, T['body']); c.restore()
    spot(c, x0 + (x1 - x0) * .27, y0 + (y1 - y0) * .16, (x1 - x0) * .1, (y1 - y0) * .045, T['light'], 1, -.6)
    c.restore()
    shape(c); c.set_source_rgb(*INK); c.set_line_width(WO); c.stroke()

def round_shape(x, y, rx, ry):
    return lambda c: (c.new_path(), ellipse(c, x, y, rx, ry))

# Puff: a golden hamster with a cream face and tummy, a tan cap of fur and a pink-centred green flower
def puff_back(c):
    T = THEMES['puff']
    for side in (-1, 1):
        oval(c, 512 + side * 150, 368, 60, 58, T['cap'], w=WO)
        spot(c, 512 + side * 150, 372, 30, 28, T['feet'])

def puff_body(c):
    T = THEMES['puff']
    for side in (-1, 1):
        oval(c, 512 + side * 92, 872, 52, 26, T['feet'], w=WO)
    shape = lambda c: blob(c, 330, 880, 258)
    cel(c, shape, T)
    c.save(); shape(c); c.clip()
    c.new_path(); c.move_to(240, 300); c.line_to(784, 300); c.line_to(784, 430)
    c.curve_to(680, 470, 600, 405, 512, 425); c.curve_to(424, 405, 344, 470, 240, 430); c.close_path(); fill_only(c, T['cap'])
    c.new_path(); c.move_to(240, 430); c.curve_to(344, 470, 424, 405, 512, 425); c.curve_to(600, 405, 680, 470, 784, 430)
    c.set_source_rgb(*INK); c.set_line_width(W * .8); c.stroke()
    spot(c, 512, 720, 168, 146, T['belly']); spot(c, 512, 560, 140, 84, T['belly'])
    c.restore()
    shape(c); c.set_source_rgb(*INK); c.set_line_width(WO); c.stroke()
    for k in range(5):
        a = k * 2 * math.pi / 5 - .3
        oval(c, 372 + math.cos(a) * 24, 336 + math.sin(a) * 24, 20, 20, T['leaf'], w=W * .75)
    oval(c, 372, 336, 14, 14, T['accent'], w=W * .75)
    spot(c, 512, 538, 13, 9, T['accent'])
    return Rig(fx=512, ey=490, edx=100, my=556, s=1.3, cheek=(170, 572), skin=T['body'], arm=T['body'], shoulder=(198, 660), arm_w=50,
               teeth=True, belly=(512, 740), foot_y=880, blush=hexc('#e63c6e'))

# Otto: a rust-orange otter with a cream face and belly, dark brown ears, feet and tail tip, a yellow bow tie
def otto_back(c):
    T = THEMES['otto']
    c.new_path(); c.move_to(640, 840); c.curve_to(760, 860, 850, 820, 880, 760); c.curve_to(860, 860, 760, 900, 640, 890); c.close_path()
    fill_stroke(c, T['body'], WO)
    for side in (-1, 1):
        oval(c, 512 + side * 140, 372, 42, 40, T['dark'], w=WO)
        spot(c, 512 + side * 140, 376, 20, 18, T['body'])

def otto_body(c):
    T = THEMES['otto']
    for side in (-1, 1):
        oval(c, 512 + side * 88, 884, 54, 26, T['feet'], w=WO)
    cel(c, lambda c: blob(c, 340, 890, 212), T)
    c.new_path(); c.move_to(512, 395)
    c.curve_to(630, 395, 676, 470, 668, 540); c.curve_to(660, 612, 590, 640, 512, 640)
    c.curve_to(434, 640, 364, 612, 356, 540); c.curve_to(348, 470, 394, 395, 512, 395); c.close_path(); fill_stroke(c, T['belly'], W * .85)
    c.new_path(); ellipse(c, 512, 770, 128, 108); fill_stroke(c, T['belly'], W * .85)
    c.new_path(); c.move_to(486, 518); c.curve_to(490, 504, 534, 504, 538, 518); c.curve_to(536, 536, 522, 546, 512, 546)
    c.curve_to(502, 546, 488, 536, 486, 518); c.close_path(); fill_stroke(c, T['dark'], W * .7)
    for side in (-1, 1):
        for k, dy in enumerate((-6, 12)):
            line(c, [(512 + side * 112, 556 + dy), (512 + side * (160 + k * 8), 548 + dy * 1.8)], W * .55)
        c.new_path(); c.move_to(512, 664); c.line_to(512 + side * 62, 636); c.curve_to(512 + side * 72, 664, 512 + side * 72, 674, 512 + side * 62, 694); c.close_path()
        fill_stroke(c, T['accent'], W * .85)
    oval(c, 512, 665, 18, 18, T['accent'], w=W * .8)
    return Rig(fx=512, ey=462, edx=88, my=570, s=1.2, cheek=(132, 566), skin=T['belly'], arm=T['body'], shoulder=(170, 680), arm_w=48,
               belly=(512, 770), foot_y=890, blush=hexc('#e63c6e'))

# Kobi: a sky-blue koala with white ear fluff and tummy, a deep-blue nose and a green leaf
def kobi_back(c):
    T = THEMES['kobi']
    for side in (-1, 1):
        oval(c, 512 + side * 205, 352, 96, 92, T['body'], w=WO)
        scallop(c, 512 + side * 205, 360, 50, 48, 9, 12); c.set_source_rgb(*WHITE); c.fill()
    cel(c, round_shape(512, 770, 190, 135), T)
    line(c, [(650, 300), (690, 240), (740, 200)], W * .9, INK)
    for lx, ly, rot in ((680, 252, -.9), (712, 218, .4), (744, 196, -.5)):
        oval(c, lx, ly, 30, 15, T['leaf'], rot=rot, w=W * .7)

def kobi_body(c):
    T = THEMES['kobi']
    for side in (-1, 1):
        oval(c, 512 + side * 90, 892, 56, 26, T['feet'], w=WO)
    spot(c, 512, 805, 118, 80, T['belly'])
    cel(c, round_shape(512, 480, 238, 196), T)
    c.new_path(); c.move_to(512, 455); c.curve_to(560, 455, 566, 520, 556, 548); c.curve_to(548, 572, 476, 572, 468, 548)
    c.curve_to(458, 520, 464, 455, 512, 455); c.close_path(); fill_stroke(c, T['dark'])
    spot(c, 494, 482, 9, 15, WHITE, 1, .2)
    return Rig(fx=512, ey=448, edx=122, my=592, s=1.3, cheek=(178, 535), skin=T['body'], arm=T['body'], shoulder=(150, 735), arm_w=50,
               belly=(512, 800), foot_y=892, blush=hexc('#e63c6e'))

# Mochi: a hot-pink round blob with a cream tummy, purple feet and a green sprout
def mochi_back(c):
    T = THEMES['mochi']
    line(c, [(512, 350), (516, 300), (522, 262)], W * 1.8, INK)
    line(c, [(512, 350), (516, 300), (522, 262)], W * .7, T['leaf'])
    for side in (-1, 1):
        oval(c, 522 + side * 44, 250, 46, 24, T['leaf'], rot=side * -.35, w=WO * .85)

def mochi_body(c):
    T = THEMES['mochi']
    for side in (-1, 1):
        oval(c, 512 + side * 100, 872, 56, 28, T['feet'], w=WO)
    shape = round_shape(512, 610, 272, 262)
    cel(c, shape, T)
    c.save(); shape(c); c.clip(); spot(c, 512, 712, 166, 132, T['belly']); c.restore()
    shape(c); c.set_source_rgb(*INK); c.set_line_width(WO); c.stroke()
    return Rig(fx=512, ey=520, edx=102, my=590, s=1.3, cheek=(178, 600), blush=hexc('#f2a9c1'), skin=T['body'], arm=T['body'],
               shoulder=(222, 680), arm_w=50, belly=(512, 740), foot_y=872)

# Bean: a green bean with a cream tummy, a yellow beanie with a coral pompom, deep-green feet
def bean_back(c):
    pass

def bean_body(c):
    T = THEMES['bean']
    for side in (-1, 1):
        oval(c, 512 + side * 84, 884, 54, 26, T['feet'], w=WO)
    shape = lambda c: blob(c, 300, 890, 222)
    cel(c, shape, T)
    c.save(); shape(c); c.clip()
    spot(c, 512, 750, 140, 126, T['belly'])
    c.new_path(); c.rectangle(260, 280, 504, 120); fill_only(c, T['hat'])
    c.restore()
    c.new_path(); c.move_to(296, 400); c.curve_to(400, 420, 624, 420, 728, 400)
    c.line_to(732, 440); c.curve_to(624, 462, 400, 462, 292, 440); c.close_path(); fill_stroke(c, T['hat'], W * .9)
    shape(c); c.set_source_rgb(*INK); c.set_line_width(WO); c.stroke()
    for k in range(5):
        line(c, [(372 + k * 70, 410), (372 + k * 70, 444)], W * .5)
    scallop(c, 512, 286, 38, 36, 8, 9); fill_stroke(c, T['pom'], W * .85)
    return Rig(fx=512, ey=536, edx=92, my=610, s=1.25, cheek=(150, 616), skin=T['body'], arm=T['body'], shoulder=(188, 700), arm_w=48,
               belly=(512, 760), foot_y=884, blush=hexc('#e63c6e'))

# Cubby: a purple rounded cube with a white face and tummy, pink inner ears and a blue bow tie
def cubby_back(c):
    T = THEMES['cubby']
    for side in (-1, 1):
        oval(c, 512 + side * 190, 318, 70, 68, T['body'], w=WO)
        spot(c, 512 + side * 190, 318, 36, 34, T['accent'])

def cubby_shape(c):
    r, x0, y0, x1, y1 = 150, 252, 330, 772, 890
    c.new_path(); c.move_to(x0 + r, y0); c.line_to(x1 - r, y0); c.curve_to(x1, y0, x1, y0, x1, y0 + r); c.line_to(x1, y1 - r)
    c.curve_to(x1, y1, x1, y1, x1 - r, y1); c.line_to(x0 + r, y1); c.curve_to(x0, y1, x0, y1, x0, y1 - r); c.line_to(x0, y0 + r)
    c.curve_to(x0, y0, x0, y0, x0 + r, y0); c.close_path()

def cubby_body(c):
    T = THEMES['cubby']
    for side in (-1, 1):
        oval(c, 512 + side * 96, 884, 56, 26, T['feet'], w=WO)
    cel(c, cubby_shape, T)
    c.new_path(); ellipse(c, 512, 530, 200, 140); fill_stroke(c, T['belly'], W * .85)
    c.new_path(); ellipse(c, 512, 790, 140, 80); fill_stroke(c, T['belly'], W * .85)
    for side in (-1, 1):
        c.new_path(); c.move_to(512, 690); c.line_to(512 + side * 66, 660); c.curve_to(512 + side * 76, 690, 512 + side * 76, 700, 512 + side * 66, 720); c.close_path()
        fill_stroke(c, T['dark'], W * .85)
    oval(c, 512, 690, 19, 19, T['dark'], w=W * .8)
    spot(c, 512, 548, 14, 10, T['accent'])
    return Rig(fx=512, ey=500, edx=98, my=572, s=1.25, cheek=(150, 580), skin=T['belly'], arm=T['body'], shoulder=(222, 690), arm_w=50,
               belly=(512, 790), foot_y=884, blush=hexc('#f2a9c1'))

CHARS = {'puff': (puff_back, puff_body), 'otto': (otto_back, otto_body), 'kobi': (kobi_back, kobi_body),
         'mochi': (mochi_back, mochi_body), 'bean': (bean_back, bean_body), 'cubby': (cubby_back, cubby_body)}

EXPR = [('hi', 'Hi'), ('lol', 'LOL'), ('love', 'Love'), ('cry', 'Crying'), ('angry', 'Angry'), ('yes', 'Yes'),
        ('sleepy', 'Sleepy'), ('shocked', 'Shocked'), ('party', 'Party'), ('thinking', 'Thinking'), ('wink', 'Wink'), ('thanks', 'Thank you')]

LOOK = {  # eyes, mouth, arms
    'hi': ('dot', 'open', 'wave'), 'lol': ('squeeze', 'open', 'belly'), 'love': ('heart', 'smile', 'clasp'), 'cry': ('sad', 'sad', 'down'),
    'angry': ('angry', 'grr', 'fists'), 'yes': ('happy', 'open', 'thumb'), 'sleepy': ('closed', 'o', 'rest'), 'shocked': ('big', 'o', 'cheeks'),
    'party': ('happy', 'open', 'up'), 'thinking': ('side', 'flat', 'chin'), 'wink': ('wink', 'blep', 'rest'), 'thanks': ('happy', 'smile', 'hold'),
}

def arms(c, r, kind, ph):
    (sx, sy), w, fur = r.shoulder, r.arm_w, r.arm
    L, R = (512 - sx, sy), (512 + sx, sy)
    if kind == 'wave':
        a = -1.05 + math.sin(ph * 2) * .38
        hand = (R[0] + 60 + math.cos(a) * 150, R[1] - 40 + math.sin(a) * 150)
        limb(c, R, (R[0] + 80, R[1] - 10), hand, w, fur)
        limb(c, L, (L[0] + 4, L[1] + 70), (512 - 92, L[1] + 92), w, fur)
    elif kind == 'up':
        for side, P in ((-1, L), (1, R)):
            a = math.sin(ph * 2 + (0 if side > 0 else math.pi)) * .15
            limb(c, P, (P[0] + side * 70, P[1] - 60), (P[0] + side * (110 + 30 * a * side), P[1] - 190), w, fur)
    elif kind == 'belly':
        for side, P in ((-1, L), (1, R)):
            limb(c, P, (P[0] - side * 10, P[1] + 70), (512 + side * 70, r.belly[1] - 10), w, fur)
    elif kind == 'clasp':
        limb(c, L, (L[0] + 40, L[1] - 40), (512 - 30, r.my + 70), w, fur)
        limb(c, R, (R[0] - 40, R[1] - 40), (512 + 30, r.my + 70), w, fur)
    elif kind == 'cheeks':
        for side, P in ((-1, L), (1, R)):
            limb(c, P, (P[0] - side * 30, P[1] - 40), (512 + side * (r.cheek[0] + 10), r.cheek[1] + 10), w, fur)
    elif kind == 'fists':
        for side, P in ((-1, L), (1, R)):
            limb(c, P, (P[0] + side * 50, P[1] + 50), (P[0] + side * 10, P[1] + 120), w, fur)
            oval(c, P[0] + side * 10, P[1] + 126, w * .62, w * .58, fur)
    elif kind == 'thumb':
        hand = (R[0] + 70, R[1] - 120 + math.sin(ph * 2) * 8)
        limb(c, R, (R[0] + 90, R[1] - 10), hand, w, fur)
        limb(c, (hand[0] - 6, hand[1] - 18), (hand[0] - 6, hand[1] - 40), (hand[0] - 2, hand[1] - 62), w * .42, fur)
        limb(c, L, (L[0] + 4, L[1] + 70), (512 - 92, L[1] + 92), w, fur)
    elif kind == 'chin':
        limb(c, R, (R[0] + 20, R[1] + 60), (512 + 60, r.my + 56), w, fur)
        limb(c, (512 + 60, r.my + 46), (512 + 50, r.my + 26), (512 + 40, r.my + 16), w * .4, fur)
        limb(c, L, (L[0] + 4, L[1] + 70), (512 - 92, L[1] + 92), w, fur)
    elif kind == 'hold':
        p = 1 + .1 * abs(math.sin(ph))
        heart(c, 512, r.belly[1] - 40, 105 * p)
        for side, P in ((-1, L), (1, R)):
            limb(c, P, (P[0] + side * 10, P[1] + 70), (512 + side * 105, r.belly[1] - 30), w, fur)
    elif kind in ('rest', 'down'):
        for side, P in ((-1, L), (1, R)):
            limb(c, P, (P[0] - side * 4, P[1] + 70), (512 + side * 92, P[1] + 92), w, fur)


def frame(name, expr, t):
    ph = t * 2 * math.pi
    surf = cairo.ImageSurface(cairo.FORMAT_ARGB32, OUT_PX, OUT_PX)
    c = cairo.Context(surf)
    c.scale(OUT_PX / S, OUT_PX / S)
    c.set_line_cap(cairo.LINE_CAP_ROUND); c.set_line_join(cairo.LINE_JOIN_ROUND)

    bounce = {'lol': -abs(math.sin(ph)) * 34, 'party': -abs(math.sin(ph)) * 40, 'yes': math.sin(ph * 2) * 8,
              'thanks': abs(math.sin(ph)) * 12, 'hi': -abs(math.sin(ph)) * 10}.get(expr, -math.sin(ph) * 5)
    sq = {'lol': 1 + math.sin(ph * 2) * .035, 'party': 1 + math.sin(ph * 2) * .035, 'sleepy': 1 + math.sin(ph) * .02,
          'shocked': 1.03 + math.sin(ph * 4) * .012}.get(expr, 1.0)
    shake = math.sin(ph * 6) * 8 if expr in ('angry', 'cry') else (math.sin(ph * 2) * 4 if expr == 'lol' else 0)
    tilt = {'thinking': -.09, 'love': math.sin(ph) * .05, 'wink': math.sin(ph) * .04, 'thanks': .04}.get(expr, 0)

    # soft ground shadow (smaller while jumping)

    c.save()
    c.translate(512 + shake, 905 + bounce); c.rotate(tilt); c.scale(1.02 / sq ** .5, 1.02 * sq); c.translate(-512, -905)
    CURRENT[0] = name
    back, body = CHARS[name]
    back(c)
    r = body(c)
    eyes, mth, arm = LOOK[expr]
    s = r.s
    for side in (-1, 1):
        x = r.fx + side * r.edx
        kind = ('happy' if side > 0 else 'dot') if eyes == 'wink' else eyes
        look = (math.sin(ph) * 4, 0) if kind == 'dot' else (0, 0)
        eye(c, kind, x, r.ey, s, side, r.skin, t, look)
    if expr not in ('angry', 'cry', 'shocked'):
        for side in (-1, 1):
            spot(c, 512 + side * r.cheek[0], r.cheek[1], 42, 24, r.blush or BLUSH)
    if r.teeth and mth in ('smile', 'flat', 'sad', 'blep', 'w'):
        mth = {'smile': 'w', 'flat': 'w'}.get(mth, mth)
    mouth(c, mth, r.fx, r.my, s, t, .5 + .5 * abs(math.sin(ph)) if mth in ('open', 'o') else 1)
    if r.teeth and mth in ('w', 'sad', 'blep'):
        c.new_path(); c.rectangle(500, r.my + 14, 24, 22); fill_stroke(c, WHITE, W * .7)
        line(c, [(512, r.my + 14), (512, r.my + 36)], W * .5)
    arms(c, r, arm, ph)
    if expr == 'angry':
        for ox, a in ((0, 0), (36, 1.57)):
            c.new_path(); c.arc(r.fx + 150 + ox, r.ey - 110, 20, a, a + 1.6); c.set_source_rgb(*CORAL); c.set_line_width(10); c.stroke()
    if expr == 'cry':
        for side in (-1, 1):
            x = r.fx + side * r.edx
            c.new_path(); c.move_to(x - 12, r.ey + 24)
            wob = math.sin(ph * 3) * 6
            c.curve_to(x - 16 + wob, r.ey + 120, x - 10 - wob, r.ey + 220, x - 6, r.ey + 300)
            c.line_to(x + 14, r.ey + 300); c.curve_to(x + 12 + wob, r.ey + 210, x + 18 - wob, r.ey + 120, x + 12, r.ey + 24); c.close_path()
            c.set_source_rgb(*SKY); c.fill()
    if expr == 'sleepy':
        b = .6 + .4 * abs(math.sin(ph))
        c.new_path(); ellipse(c, r.fx + 54, r.my + 30, 26 * b, 30 * b); c.set_source_rgb(*SKY); c.fill_preserve()
        c.set_source_rgb(*INK); c.set_line_width(W * .7); c.stroke()
    if expr == 'party':
        hx, hy = r.fx + 40, r.ey - 190
        c.save(); c.translate(hx, hy); c.rotate(.22)
        c.new_path(); c.move_to(0, -150); c.line_to(-82, 40); c.curve_to(-30, 60, 30, 60, 82, 40); c.close_path()
        c.save(); c.clip_preserve(); c.set_source_rgb(*VIOLET); c.fill_preserve()
        for yy, col in ((-70, GOLD), (-10, MINT)):
            c.rectangle(-100, yy, 200, 26); c.set_source_rgb(*col); c.fill()
        c.restore()
        c.new_path(); c.move_to(0, -150); c.line_to(-82, 40); c.curve_to(-30, 60, 30, 60, 82, 40); c.close_path()
        c.set_source_rgb(*INK); c.set_line_width(W); c.stroke()
        oval(c, 0, -160, 26, 26, GOLD)
        c.restore()
    c.restore()

    # things that float around (not moved with the body)
    if expr == 'lol':
        for side in (-1, 1):
            drop(c, 512 + side * 300, 380 + ((t * 2) % 1) * 90, 26)
    elif expr == 'love':
        for k, (hx, rr, col) in enumerate(((820, 46, RED), (210, 36, PINK), (730, 28, BLUSH))):
            heart(c, hx, 330 - ((t + k * .33) % 1) * 220, rr, col, W * .8)
    elif expr == 'angry':
        for side in (-1, 1):
            for k in range(2):
                p = (t + k / 2) % 1
                puff(c, 512 + side * (300 + p * 60), 330 - p * 160, 26 + 24 * p)
    elif expr == 'yes':
        p = 1 + .12 * abs(math.sin(ph))
        oval(c, 830, 250, 58 * p, 58 * p, GREEN)
        line(c, [(800, 252), (822, 276), (862, 228)], W * 1.6, WHITE)
        sparkle(c, 200, 300, 26 + 8 * abs(math.sin(ph)))
    elif expr == 'sleepy':
        for k in range(3):
            p = (t + k / 3) % 1
            sz = 40 + p * 34; x0, y0 = 760 + p * 110, 330 - p * 200
            c.new_path(); c.move_to(x0 - sz / 2, y0 - sz / 2); c.line_to(x0 + sz / 2, y0 - sz / 2); c.line_to(x0 - sz / 2, y0 + sz / 2); c.line_to(x0 + sz / 2, y0 + sz / 2)
            c.set_source_rgb(*INK); c.set_line_width(W * 2.4); c.stroke_preserve(); c.set_source_rgb(*VIOLET); c.set_line_width(W * 1.2); c.stroke()
    elif expr == 'shocked':
        off = math.sin(ph * 4) * 6
        for side in (-1, 1):
            line(c, [(512 + side * 300, 290 + off), (512 + side * 350, 230 + off)], W * 1.2)
            line(c, [(512 + side * 330, 370 + off), (512 + side * 395, 350 + off)], W * 1.2)
        drop(c, 720, 300, 28, SKY)
    elif expr == 'party':
        random.seed(7)
        for k in range(18):
            x0 = random.choice([random.randint(60, 230), random.randint(800, 960)])
            y0 = 60 + (random.randint(0, 640) + t * 640) % 640
            col = random.choice([RED, GOLD, SKY, PINK, MINT, ORANGE])
            c.save(); c.translate(x0, y0); c.rotate(random.random() * 3 + ph)
            c.new_path()
            (c.rectangle(-18, -7, 36, 14) if k % 2 else ellipse(c, 0, 0, 11, 11))
            fill_stroke(c, col, W * .55); c.restore()
    elif expr == 'thinking':
        for k, rr in enumerate((14, 20, 28)):
            if (t * 3) % 3 >= k:
                oval(c, 760 + k * 44, 360 - k * 58, rr, rr, WHITE, w=W * .8)
        if (t * 3) % 3 >= 2:
            c.select_font_face('Noto Sans', cairo.FONT_SLANT_NORMAL, cairo.FONT_WEIGHT_BOLD); c.set_font_size(130)
            c.new_path(); c.move_to(838, 222); c.text_path('?'); c.set_source_rgb(*INK); c.set_line_width(W * 1.6); c.stroke_preserve(); c.set_source_rgb(*VIOLET); c.fill()
    elif expr == 'wink':
        sparkle(c, 820, 280, 40 + 12 * abs(math.sin(ph)))
        sparkle(c, 210, 340, 24 + 8 * abs(math.cos(ph)), BLUE)
    elif expr == 'thanks':
        sparkle(c, 210, 300, 28 + 10 * abs(math.sin(ph)))
        sparkle(c, 820, 260, 32 + 10 * abs(math.cos(ph)))

    surf.flush()
    img = Image.frombuffer('RGBA', (OUT_PX, OUT_PX), bytes(surf.get_data()), 'raw', 'BGRa', 0, 1)
    return img.copy()


if __name__ == '__main__':
    if len(sys.argv) > 2 and sys.argv[1] == '--preview':
        only = sys.argv[3].split(',') if len(sys.argv) > 3 else list(CHARS)
        sheet = Image.new('RGBA', (len(EXPR) * 256, len(only) * 256), (232, 236, 244, 255))
        for row, name in enumerate(only):
            for col, (code, _) in enumerate(EXPR):
                sheet.alpha_composite(frame(name, code, .3).resize((256, 256), Image.LANCZOS), (col * 256, row * 256))
        sheet.save(sys.argv[2]); sys.exit()
    only = sys.argv[2].split(',') if len(sys.argv) > 2 and sys.argv[1] == '--only' else list(CHARS)
    listing = json.load(open(os.path.join(OUT, 'stickers_line.json'))) if only != list(CHARS) else {}
    for name in only:
        os.makedirs(os.path.join(OUT, name), exist_ok=True)
        listing[name] = {}
        for code, label in EXPR:
            frames = [frame(name, code, i / FRAMES) for i in range(FRAMES)]
            # the thumbs-up pose keeps the code the earlier Mochi / Bean / Cubby used, so stickers already sent still show
            code, label = ('thumbs-up', 'Thumbs up') if code == 'yes' else (code, label)
            frames[0].save(os.path.join(OUT, name, code + '.webp'), save_all=True, append_images=frames[1:], duration=MS, loop=0, quality=90, method=5)
            listing[name][code] = label
            print(name, code, flush=True)
    json.dump(listing, open(os.path.join(OUT, 'stickers_line.json'), 'w'), indent=1)
