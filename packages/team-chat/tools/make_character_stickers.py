"""
SUPERSEDED: Mochi, Bean and Cubby are now drawn by make_line_stickers.py (line style, fixed palette). Running this script would
put the old drawings back over them.

FlikmaChat character stickers, animated: three original characters (Mochi, Bean, Cubby), 12 expressions each.
Bold cartoon style, several colours per sticker (body, belly, feet, cheeks, accessory, props), white die-cut edge, no text.
Saved as animated WebP (plays on iPhone Safari and Android Chrome). All drawn here from simple shapes.
    python3 tools/make_character_stickers.py   -> resources/stickers/<character>/<expression>.webp (512 x 512) + characters.json
"""
import json, math, os, random
from PIL import Image, ImageDraw, ImageFilter, ImageFont

S = 1024                                   # drawn at 2x, saved at 512
FRAMES, MS = 14, 85                        # 14 frames x 85 ms ~ 1.2 s loop
OUT = os.path.join(os.path.dirname(__file__), '..', 'resources', 'stickers')
INK = (52, 36, 74)
W = 14
WHITE = (255, 255, 255)
RED, PINK, YELLOW, BLUE, ORANGE, MINT, PURPLE = (244, 63, 94), (251, 113, 179), (253, 210, 54), (80, 170, 255), (255, 140, 60), (45, 212, 170), (168, 120, 255)
FONT = '/usr/share/fonts/truetype/noto/NotoSans-Bold.ttf'

CHARS = {
    'mochi': {'body': (255, 175, 200), 'shade': (240, 130, 170), 'belly': (255, 240, 226), 'feet': (236, 112, 150), 'cheek': (255, 105, 140), 'shape': 'round', 'acc': 'sprout'},
    'bean':  {'body': (120, 214, 96),  'shade': (78, 176, 72),   'belly': (232, 255, 210), 'feet': (255, 140, 60),  'cheek': (255, 120, 120), 'shape': 'bean', 'acc': 'beanie'},
    'cubby': {'body': (140, 138, 255), 'shade': (104, 98, 232),  'belly': (232, 230, 255), 'feet': (92, 86, 214),   'cheek': (255, 130, 180), 'shape': 'cube', 'acc': 'bow'},
}
EXPR = [('hi', 'Hi'), ('lol', 'LOL'), ('love', 'Love'), ('cry', 'Crying'), ('angry', 'Angry'), ('thumbs-up', 'Thumbs up'),
        ('sleepy', 'Sleepy'), ('shocked', 'Shocked'), ('party', 'Party'), ('thinking', 'Thinking'), ('wink', 'Wink'), ('thanks', 'Thank you')]

def body_box(shape, cx, cy, sq=1.0):
    """sq < 1 squashes (wider, lower), > 1 stretches."""
    w, h = {'round': (300, 290), 'bean': (235, 330), 'cube': (290, 280)}[shape]
    w, h = w / sq ** .5, h * sq
    return [cx - w, cy - h, cx + w, cy + h]

def heart(d, x, y, r, col):
    d.ellipse([x - r, y - r * .6, x, y + r * .4], fill=col, outline=INK, width=6)
    d.ellipse([x, y - r * .6, x + r, y + r * .4], fill=col, outline=INK, width=6)
    d.polygon([(x - r * .95, y + 2), (x + r * .95, y + 2), (x, y + r * 1.1)], fill=col)
    d.line([(x - r * .95, y + 4), (x, y + r * 1.1), (x + r * .95, y + 4)], fill=INK, width=6)
    d.ellipse([x - r * .7, y - r * .4, x - r * .35, y - r * .1], fill=(255, 255, 255, 180))

def star(d, x, y, r, col, rot=0):
    pts = []
    for k in range(10):
        a = -math.pi / 2 + rot + k * math.pi / 5; rr = r if k % 2 == 0 else r * .45
        pts.append((x + math.cos(a) * rr, y + math.sin(a) * rr))
    d.polygon(pts, fill=col, outline=INK, width=5)

def tear(d, x, y, s=1.0):
    d.polygon([(x, y - 40 * s), (x + 24 * s, y + 4 * s), (x - 24 * s, y + 4 * s)], fill=BLUE)
    d.ellipse([x - 26 * s, y - 14 * s, x + 26 * s, y + 36 * s], fill=BLUE, outline=INK, width=6)
    d.ellipse([x - 10 * s, y - 4 * s, x, y + 8 * s], fill=WHITE)

def limb(d, c, x, y, ang, length, col=None):
    col = col or c['body']
    ex, ey = x + math.cos(ang) * length, y + math.sin(ang) * length
    d.line([(x, y), (ex, ey)], fill=INK, width=80, joint='curve')
    d.line([(x, y), (ex, ey)], fill=col, width=80 - 2 * W, joint='curve')
    d.ellipse([ex - 52, ey - 52, ex + 52, ey + 52], fill=col, outline=INK, width=W)
    return ex, ey

def eyes(d, kind, cx, ey, blink=0.0, look=(0, 0), dx=115):
    if kind in ('open', 'wink-l') and blink > .7:
        kind = 'closed'
    if kind in ('open', 'big', 'wink-l'):
        r = (52, 64) if kind != 'big' else (60, 74)
        for sx in (-1, 1):
            x = cx + sx * dx
            if kind == 'wink-l' and sx == 1:
                d.arc([x - 46, ey - 18, x + 46, ey + 58], 200, 340, fill=INK, width=W + 4); continue
            d.ellipse([x - r[0], ey - r[1], x + r[0], ey + r[1]], fill=WHITE, outline=INK, width=W)
            pr = 30 if kind != 'big' else 18
            px, py = x + look[0], ey + 10 + look[1]
            d.ellipse([px - pr, py - pr * 1.25, px + pr, py + pr * 1.25], fill=(40, 30, 60))
            d.ellipse([px - pr * .25 - 10, py - pr * .7 - 10, px - pr * .25 + 6, py - pr * .7 + 6], fill=WHITE)
    elif kind == 'happy':
        for sx in (-1, 1):
            x = cx + sx * dx
            d.arc([x - 48, ey - 20, x + 48, ey + 60], 200, 340, fill=INK, width=W + 4)
    elif kind == 'closed':
        for sx in (-1, 1):
            x = cx + sx * dx
            d.arc([x - 48, ey - 50, x + 48, ey + 20], 20, 160, fill=INK, width=W + 4)
    elif kind == 'heart':
        for sx in (-1, 1):
            heart(d, cx + sx * dx, ey - 6, 54 * (1 + blink * .18), RED)
    elif kind == 'angry':
        for sx in (-1, 1):
            x = cx + sx * dx
            d.ellipse([x - 42, ey - 30, x + 42, ey + 50], fill=WHITE, outline=INK, width=W)
            d.ellipse([x - 20, ey - 6, x + 20, ey + 38], fill=(40, 30, 60))
            d.line([(x - sx * 62, ey - 30), (x + sx * 56, ey - 80)], fill=INK, width=W + 8)
    elif kind == 'sad':
        for sx in (-1, 1):
            x = cx + sx * dx
            d.arc([x - 48, ey - 26, x + 48, ey + 56], 200, 340, fill=INK, width=W + 4)
            d.line([(x - sx * 58, ey - 56), (x + sx * 38, ey - 80)], fill=INK, width=W)

def mouth(d, kind, cx, my, open_=1.0):
    if kind == 'smile':
        d.arc([cx - 86, my - 76, cx + 86, my + 40], 20, 160, fill=INK, width=W + 4)
    elif kind == 'grin':
        h = 80 + 60 * open_
        d.chord([cx - 108, my - 50, cx + 108, my + h], 0, 180, fill=INK)
        d.chord([cx - 62, my + h * .35, cx + 62, my + h], 0, 180, fill=(250, 110, 130))
        d.rectangle([cx - 60, my - 2, cx + 60, my + 18], fill=WHITE)            # teeth
    elif kind == 'o':
        s = .7 + .5 * open_
        d.ellipse([cx - 34 * s, my - 10 * s, cx + 34 * s, my + 70 * s], fill=INK)
        d.ellipse([cx - 20 * s, my + 30 * s, cx + 20 * s, my + 64 * s], fill=(250, 110, 130))
    elif kind == 'sad':
        d.arc([cx - 64, my + 14, cx + 64, my + 104], 200, 340, fill=INK, width=W + 4)
    elif kind == 'flat':
        d.line([(cx - 44, my + 24), (cx + 44, my + 24)], fill=INK, width=W + 4)
    elif kind == 'small':
        d.arc([cx - 32, my - 14, cx + 32, my + 26], 20, 160, fill=INK, width=W)
    elif kind == 'angry':
        d.chord([cx - 70, my + 4, cx + 70, my + 100], 180, 360, fill=INK)
        d.rectangle([cx - 50, my + 40, cx + 50, my + 52], fill=WHITE)

def accessory(d, c, box, t, party=False):
    x1, y1, x2, y2 = box; cx = (x1 + x2) / 2
    if party:
        return
    if c['acc'] == 'sprout':          # a little sprout that sways
        sw = math.sin(t * 2 * math.pi) * 14
        d.line([(cx, y1 + 10), (cx + sw, y1 - 70)], fill=INK, width=20)
        d.line([(cx, y1 + 10), (cx + sw, y1 - 70)], fill=(76, 190, 90), width=8)
        for sx in (-1, 1):
            lx = cx + sw + sx * 42
            d.ellipse([lx - 44, y1 - 110, lx + 44, y1 - 60], fill=(110, 214, 120), outline=INK, width=W - 4)
    elif c['acc'] == 'beanie':        # orange beanie with a pom-pom
        d.chord([x1 + 40, y1 - 40, x2 - 40, y1 + 200], 180, 360, fill=ORANGE, outline=INK, width=W)
        d.rounded_rectangle([x1 + 30, y1 + 60, x2 - 30, y1 + 110], radius=24, fill=(255, 196, 120), outline=INK, width=W)
        d.ellipse([cx - 40, y1 - 90, cx + 40, y1 - 10], fill=(255, 226, 160), outline=INK, width=W)
    elif c['acc'] == 'bow':           # yellow bow tie under the face
        by = y2 - 46                     # at the bottom of the body, clear of the mouth
        d.polygon([(cx, by), (cx - 90, by - 50), (cx - 90, by + 50)], fill=YELLOW, outline=INK)
        d.polygon([(cx, by), (cx + 90, by - 50), (cx + 90, by + 50)], fill=YELLOW, outline=INK)
        d.line([(cx, by), (cx - 90, by - 50), (cx - 90, by + 50), (cx, by), (cx + 90, by - 50), (cx + 90, by + 50), (cx, by)], fill=INK, width=8)
        d.ellipse([cx - 26, by - 26, cx + 26, by + 26], fill=(255, 176, 30), outline=INK, width=8)

def frame(c, expr, t):
    """One frame (t from 0 to 1) of a sticker."""
    img = Image.new('RGBA', (S, S), (0, 0, 0, 0))
    d = ImageDraw.Draw(img)
    ph = t * 2 * math.pi
    bounce = {'lol': abs(math.sin(ph)) * -40, 'party': abs(math.sin(ph)) * -46, 'hi': math.sin(ph) * -8,
              'shocked': 0, 'love': math.sin(ph) * -10, 'thanks': math.sin(ph) * -8}.get(expr, math.sin(ph) * -6)
    sq = {'lol': 1 + math.sin(ph * 2) * .05, 'party': 1 + math.sin(ph * 2) * .05, 'sleepy': 1 + math.sin(ph) * .03}.get(expr, 1.0)
    shake = math.sin(ph * 6) * 10 if expr in ('shocked', 'angry') else 0
    cx, cy = S / 2 + shake, S / 2 + 70 + bounce
    box = body_box(c['shape'], cx, cy, sq)
    x1, y1, x2, y2 = box

    # feet
    for sx in (-1, 1):
        fx = cx + sx * (x2 - x1) * .24
        d.ellipse([fx - 74, y2 - 50, fx + 74, y2 + 36], fill=c['feet'], outline=INK, width=W)
    # arms behind the body
    if expr == 'hi':
        limb(d, c, x2 - 60, cy + 10, -1.15 + math.sin(ph * 2) * .35, 200)
    else:
        for sx in (-1, 1):
            if expr in ('thanks', 'thinking') or (expr == 'thumbs-up' and sx == 1):
                continue
            limb(d, c, cx + sx * (x2 - x1) * .42, cy + 40, math.pi / 2 + sx * (.75 + math.sin(ph) * .08), 130)
    if c['shape'] == 'cube':
        for sx in (-1, 1):
            ex = cx + sx * 180
            d.ellipse([ex - 74, y1 - 60, ex + 74, y1 + 90], fill=c['body'], outline=INK, width=W)
            d.ellipse([ex - 40, y1 - 28, ex + 40, y1 + 56], fill=(255, 170, 205))
    # body, shade, belly, shine, outline
    if c['shape'] == 'cube':
        d.rounded_rectangle(box, radius=150, fill=c['body'])
    else:
        d.ellipse(box, fill=c['body'])
    mask = Image.new('L', (S, S), 0); md = ImageDraw.Draw(mask)
    (md.rounded_rectangle(box, radius=150, fill=255) if c['shape'] == 'cube' else md.ellipse(box, fill=255))
    shade = Image.new('L', (S, S), 0)
    ImageDraw.Draw(shade).ellipse([x1 + 20, y1 + (y2 - y1) * .62, x2 - 20, y2 + (y2 - y1) * .3], fill=120)
    sh = Image.new('RGBA', (S, S), c['shade'] + (0,)); sh.putalpha(Image.composite(shade, Image.new('L', (S, S), 0), mask).filter(ImageFilter.GaussianBlur(14)))
    img.alpha_composite(sh)
    d = ImageDraw.Draw(img)
    bw, bh = (x2 - x1) * .30, (y2 - y1) * .22
    d.ellipse([cx - bw, y2 - bh * 2.3, cx + bw, y2 - 20], fill=c['belly'])
    shine = Image.new('RGBA', (S, S), (0, 0, 0, 0))
    ImageDraw.Draw(shine).ellipse([x1 + 70, y1 + 50, x1 + 190, y1 + 130], fill=(255, 255, 255, 170))
    img.alpha_composite(shine.filter(ImageFilter.GaussianBlur(5)))
    d = ImageDraw.Draw(img)
    (d.rounded_rectangle(box, radius=150, outline=INK, width=W) if c['shape'] == 'cube' else d.ellipse(box, outline=INK, width=W))
    accessory(d, c, box, t, party=(expr == 'party'))

    ey, my = cy - 60, cy + 64
    blink = 1.0 if 0.82 < t < 0.92 else 0.0
    cheeks = True
    if expr == 'hi':
        eyes(d, 'open', cx, ey, blink); mouth(d, 'grin', cx, my, .6)
    elif expr == 'lol':
        eyes(d, 'happy', cx, ey); mouth(d, 'grin', cx, my, .6 + .4 * abs(math.sin(ph)))
        for sx in (-1, 1):
            tear(d, cx + sx * 175, ey + 40 + (t * 120) % 120, .9)
    elif expr == 'love':
        eyes(d, 'heart', cx, ey, blink=abs(math.sin(ph))); mouth(d, 'smile', cx, my)
        for k, (hx, sz, col) in enumerate(((x2 + 10, 50, RED), (x1 - 10, 38, PINK), (cx + 120, 30, (255, 150, 200)))):
            yy = y1 + 40 - ((t + k * .33) % 1) * 260
            heart(d, hx, yy, sz, col)
    elif expr == 'cry':
        eyes(d, 'sad', cx, ey); mouth(d, 'sad', cx, my); cheeks = False
        for sx in (-1, 1):
            for k in range(2):
                tear(d, cx + sx * 115, ey + 70 + ((t + k * .5) % 1) * 230, 1.0)
    elif expr == 'angry':
        eyes(d, 'angry', cx, ey); mouth(d, 'angry', cx, my); cheeks = False
        for sx in (-1, 1):
            for k in range(3):
                p = (t + k / 3) % 1
                r = 26 + 30 * p
                px, py = cx + sx * (x2 - x1) * .48 + sx * p * 90, y1 + 30 - p * 170
                d.ellipse([px - r, py - r, px + r, py + r], fill=(246, 246, 250), outline=INK, width=6)
        for k, ox in enumerate((-26, 26)):
            d.arc([cx + ox - 30, y1 + 40, cx + ox + 30, y1 + 100], 0 if ox < 0 else 180, 180 if ox < 0 else 360, fill=RED, width=12)
    elif expr == 'thumbs-up':
        eyes(d, 'wink-l', cx, ey); mouth(d, 'grin', cx, my, .6)
        pop = 1 + abs(math.sin(ph)) * .12
        fx, fy = x2 - 10, cy + 150
        d.rounded_rectangle([fx - 76 * pop, fy - 58 * pop, fx + 70 * pop, fy + 76 * pop], radius=50, fill=c['body'], outline=INK, width=W)
        d.rounded_rectangle([fx - 62 * pop, fy - 172 * pop, fx + 12 * pop, fy - 40 * pop], radius=28, fill=c['body'], outline=INK, width=W)
        for k in range(3):
            d.arc([fx - 20, fy - 40 + k * 38, fx + 68, fy + 6 + k * 38], 270, 90, fill=INK, width=8)
        star(d, fx + 110, fy - 190, 26 + 8 * math.sin(ph * 2), YELLOW, ph)
    elif expr == 'sleepy':
        eyes(d, 'closed', cx, ey); mouth(d, 'small', cx, my)
        b = .6 + .4 * abs(math.sin(ph))
        d.ellipse([cx + 34, my + 36, cx + 34 + 60 * b, my + 36 + 66 * b], fill=(186, 230, 253, 220), outline=INK, width=6)
        fnt = ImageFont.truetype(FONT, 90)
        for k in range(3):
            p = (t + k / 3) % 1
            d.text((x2 + p * 120, y1 + 40 - p * 240), 'z', font=ImageFont.truetype(FONT, int(60 + p * 60)), fill=PURPLE, stroke_width=6, stroke_fill=WHITE, anchor='mm')
    elif expr == 'shocked':
        eyes(d, 'big', cx, ey); mouth(d, 'o', cx, my, abs(math.sin(ph * 2))); cheeks = False
        for sx in (-1, 1):
            off = math.sin(ph * 4) * 10
            d.line([(cx + sx * 330, y1 + 40 + off), (cx + sx * 390, y1 - 20 + off)], fill=INK, width=14)
            d.line([(cx + sx * 360, y1 + 130 + off), (cx + sx * 430, y1 + 110 + off)], fill=INK, width=14)
    elif expr == 'party':
        eyes(d, 'happy', cx, ey); mouth(d, 'grin', cx, my, .9)
        hy = y1 + 20
        d.polygon([(cx + 20, hy - 230), (cx - 110, hy + 30), (cx + 150, hy + 30)], fill=PURPLE, outline=INK, width=W)
        d.line([(cx - 70, hy - 40), (cx + 110, hy - 40)], fill=YELLOW, width=18)
        d.line([(cx - 30, hy - 130), (cx + 70, hy - 130)], fill=MINT, width=16)
        d.ellipse([cx - 14, hy - 270, cx + 54, hy - 202], fill=YELLOW, outline=INK, width=8)
        random.seed(5)
        for k in range(16):
            x0, y0, col = random.choice([random.randint(70, int(x1) - 30), random.randint(int(x2) + 30, S - 70)]), random.randint(0, 600), random.choice([RED, YELLOW, BLUE, PINK, MINT, ORANGE])
            y = 60 + (y0 + t * 600) % 600            # falls down the sides, inside the frame
            d.rounded_rectangle([x0 - 22, y - 9, x0 + 22, y + 9], radius=6, fill=col) if k % 2 else d.ellipse([x0 - 13, y - 13, x0 + 13, y + 13], fill=col)
    elif expr == 'thinking':
        eyes(d, 'open', cx, ey, look=(20, -26)); mouth(d, 'flat', cx, my)
        hx, hy = cx + 150, my + 110
        d.ellipse([hx - 60, hy - 56, hx + 60, hy + 60], fill=c['body'], outline=INK, width=W)
        for k, r in enumerate((24, 36, 56)):
            on = (t * 3) % 3 >= k
            bx, by = x2 + 10 + k * 56, y1 + 30 - k * 80
            if on: d.ellipse([bx - r, by - r, bx + r, by + r], fill=WHITE, outline=INK, width=7)
        if (t * 3) % 3 >= 2:
            d.text((x2 + 122, y1 - 130), '?', font=ImageFont.truetype(FONT, 70), fill=INK, anchor='mm')
    elif expr == 'wink':
        eyes(d, 'wink-l' if (t % 1) < .5 else 'open', cx, ey); mouth(d, 'smile', cx, my)
        star(d, x2 + 20, y1 + 40, 40 + 12 * abs(math.sin(ph)), YELLOW, ph)
        star(d, x1 - 10, y1 + 110, 24 + 8 * abs(math.cos(ph)), (255, 236, 140), -ph)
    elif expr == 'thanks':
        eyes(d, 'happy', cx, ey); mouth(d, 'smile', cx, my)
        p = 1 + abs(math.sin(ph)) * .14
        heart(d, cx, cy + 220, 120 * p, RED)
        for sx in (-1, 1):
            d.ellipse([cx + sx * 110 - 52, cy + 190, cx + sx * 110 + 52, cy + 290], fill=c['body'], outline=INK, width=W)
        star(d, x1 - 10, y1 + 80, 26 + 10 * abs(math.sin(ph)), YELLOW, ph)
        star(d, x2 + 20, y1 + 30, 30 + 10 * abs(math.cos(ph)), YELLOW, -ph)
    if cheeks:
        for sx in (-1, 1):
            d.ellipse([cx + sx * 196 - 40, ey + 66, cx + sx * 196 + 40, ey + 104], fill=c['cheek'])
    return img

def die_cut(img):
    a = img.split()[-1].point(lambda v: 255 if v > 40 else 0)
    edge = a.filter(ImageFilter.GaussianBlur(15)).point(lambda v: 255 if v > 5 else 0).filter(ImageFilter.GaussianBlur(1.5))
    shadow = edge.filter(ImageFilter.GaussianBlur(14)).point(lambda v: int(v * .28))
    out = Image.new('RGBA', (S, S), (0, 0, 0, 0))
    out.paste((0, 0, 0, 255), (0, 12), shadow)
    out.paste((255, 255, 255, 255), (0, 0), edge)
    out.alpha_composite(img)
    return out

listing = {}
for name, c in CHARS.items():
    os.makedirs(os.path.join(OUT, name), exist_ok=True)
    listing[name] = {}
    for code, label in EXPR:
        frames = [die_cut(frame(c, code, i / FRAMES)).resize((512, 512), Image.LANCZOS) for i in range(FRAMES)]
        path = os.path.join(OUT, name, code + '.webp')
        frames[0].save(path, save_all=True, append_images=frames[1:], duration=MS, loop=0, quality=82, method=4, lossless=False)
        old = os.path.join(OUT, name, code + '.png')
        if os.path.exists(old): os.remove(old)
        listing[name][code] = label
    print(name)
json.dump(listing, open(os.path.join(OUT, 'characters.json'), 'w'), indent=1)
