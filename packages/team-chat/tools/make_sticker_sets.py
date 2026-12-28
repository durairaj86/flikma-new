"""
FlikmaChat sticker sets: modern text stickers. Each set has its own colour standard (SET_COLOUR): the words in bold capitals on a
tag in the set colour, the Arabic on a tag in the set's deep colour, a small icon in a white circle, a slight tilt, a white cut-out edge. The per-sticker colours in SETS are no longer used.
Icons: Bootstrap Icons (MIT licence, (c) The Bootstrap Authors) from the font; ship, anchor and the sports balls / bat / shuttle
are drawn here. Arabic is shaped with raqm.
    python3 tools/make_sticker_sets.py [path to bootstrap-icons/font]   -> resources/stickers/<set>/<code>.webp (512 x 512)
"""
import json, math, os, sys
import numpy as np
from scipy import ndimage
from PIL import Image, ImageDraw, ImageFilter, ImageFont, features

BI = sys.argv[1] if len(sys.argv) > 1 else '/home/user/projects/restaurant-pos/node_modules/bootstrap-icons/font/'
OUT = os.path.join(os.path.dirname(__file__), '..', 'resources', 'stickers')
FONT_LATIN = '/usr/share/fonts/truetype/noto/NotoSans-Bold.ttf'
FONT_ARABIC = '/usr/share/fonts/truetype/noto/NotoSansArabic-Bold.ttf'
S, PAD = 2048, 120                     # drawn 4x, saved at 512
WHITE = (255, 255, 255)
GLYPHS = json.load(open(os.path.join(BI, 'bootstrap-icons.json')))
ICON_FONT = ImageFont.truetype(os.path.join(BI, 'fonts', 'bootstrap-icons.woff'), 900)

# Every sticker has its own colour that suits its meaning (like Apple's app icons): top and bottom of a soft gradient.
H = lambda h: tuple(int(h[i:i + 2], 16) for i in (1, 3, 5))
SETS = {
    'logistics': [
        ('on-the-way', 'On the way', 'في الطريق', '@truck', '#FF9F0A', '#F25C05'),
        ('shipped', 'Shipped', 'تم الشحن', '@ship', '#1E90FF', '#0040C1'),
        ('air-cargo', 'Air cargo', 'شحن جوي', 'airplane-fill', '#5AC8FA', '#0A7CFF'),
        ('customs-cleared', 'Customs cleared', 'تم التخليص', 'shield-fill-check', '#5E5CE6', '#3634A3'),
        ('delivered', 'Delivered', 'تم التسليم', 'box2-heart-fill', '#34C759', '#1E8E3E'),
        ('loading', 'Loading', 'جارٍ التحميل', 'box-seam-fill', '#C08A4E', '#8A5A2B'),
        ('delayed', 'Delayed', 'متأخر', 'clock-fill', '#FF5A4F', '#D1170C'),
        ('documents-ready', 'Documents ready', 'المستندات جاهزة', 'file-earmark-check-fill', '#2F80ED', '#1559C7'),
        ('in-warehouse', 'In warehouse', 'في المستودع', 'building-fill', '#8E9AAF', '#5B6478'),
        ('at-port', 'At port', 'في الميناء', '@anchor', '#14A8B8', '#0B6E80'),
        ('tracking', 'Tracking', 'تتبع الشحنة', 'geo-alt-fill', '#FF4F6E', '#D11A3F'),
        ('worldwide', 'Worldwide', 'حول العالم', 'globe-americas', '#2EC4B6', '#13857A')],
    'office': [
        ('approved', 'Approved', 'تمت الموافقة', 'check-circle-fill', '#34C759', '#1E8E3E'),
        ('noted', 'Noted', 'تم العلم', 'journal-bookmark-fill', '#F7B500', '#D98200'),
        ('meeting', 'Meeting', 'اجتماع', 'people-fill', '#AF52DE', '#7B2FBF'),
        ('call-me', 'Call me', 'اتصل بي', 'telephone-fill', '#3DDC6A', '#1FA14A'),
        ('please-wait', 'Please wait', 'يرجى الانتظار', 'hourglass-split', '#FFB340', '#E07A00'),
        ('deadline', 'Deadline', 'الموعد النهائي', 'alarm-fill', '#FF6B4A', '#D9361A'),
        ('invoice-sent', 'Invoice sent', 'تم إرسال الفاتورة', 'receipt-cutoff', '#5B8DEF', '#3461C7'),
        ('payment-received', 'Payment received', 'تم استلام الدفعة', 'cash-coin', '#20C997', '#0F8A66'),
        ('please-review', 'Please review', 'يرجى المراجعة', 'eye-fill', '#6E6CF0', '#4442B8'),
        ('good-job', 'Good job', 'عمل رائع', 'hand-thumbs-up-fill', '#FFA726', '#F57C00'),
        ('scheduled', 'Scheduled', 'تمت الجدولة', 'calendar-check-fill', '#FF5A5F', '#D63C42'),
        ('email-sent', 'Email sent', 'تم إرسال البريد', 'envelope-check-fill', '#1E9BFF', '#0066D6')],
    'greetings': [
        ('good-morning', 'Good morning', 'صباح الخير', 'brightness-high-fill', '#FFC93C', '#FF8A00'),
        ('good-night', 'Good night', 'تصبح على خير', 'moon-stars-fill', '#3F3D9E', '#15134A'),
        ('thank-you', 'Thank you', 'شكراً', 'heart-fill', '#FF6B8B', '#E0245E'),
        ('congratulations', 'Congratulations', 'مبروك', 'stars', '#B45CF0', '#7A2FC4'),
        ('welcome', 'Welcome', 'أهلاً وسهلاً', 'door-open-fill', '#2FB6C9', '#16859A'),
        ('happy-birthday', 'Happy birthday', 'عيد ميلاد سعيد', 'cake2-fill', '#FF85B3', '#E04F8C'),
        ('coffee-break', 'Coffee break', 'استراحة قهوة', 'cup-hot-fill', '#B07D50', '#6F4526'),
        ('weekend', 'Happy weekend', 'عطلة سعيدة', 'emoji-sunglasses-fill', '#22C3F0', '#0B7FD1'),
        ('well-done', 'Well done', 'أحسنت', 'award-fill', '#F5B700', '#D18A00'),
        ('get-well', 'Get well soon', 'سلامتك', 'bandaid-fill', '#FF9AA7', '#EE5D73'),
        ('new-year', 'Happy new year', 'سنة سعيدة', 'balloon-fill', '#5E5CE6', '#2C2A8F'),
        ('eid-mubarak', 'Eid Mubarak', 'عيد مبارك', 'moon-fill', '#1FA463', '#0B6B3D')],
    'sports': [
        ('cricket', 'Cricket', 'كريكيت', '@cricket', '#3CB371', '#1B7A43'),
        ('volleyball', 'Volleyball', 'كرة طائرة', '@volleyball', '#FFB340', '#EE7A00'),
        ('football', 'Football', 'كرة القدم', '@football', '#2E7D32', '#174A1B'),
        ('badminton', 'Badminton', 'تنس الريشة', '@badminton', '#4FC3F7', '#1E88E5'),
        ('cycling', 'Cycling', 'ركوب الدراجات', 'bicycle', '#FF7043', '#D84315'),
        ('match-day', 'Match day', 'يوم المباراة', 'calendar-event-fill', '#2F80ED', '#1A56B8'),
        ('we-won', 'We won!', 'فزنا!', 'trophy-fill', '#FFC300', '#DE9500'),
        ('man-of-the-match', 'Player of the match', 'أفضل لاعب', 'award-fill', '#AB47BC', '#7B1FA2'),
        ('game-on', 'Game on', 'لنلعب', 'lightning-charge-fill', '#FF3D71', '#C8113F'),
        ('practice', 'Practice', 'تدريب', 'stopwatch-fill', '#26A69A', '#00796B'),
        ('team', 'Team', 'الفريق', 'people-fill', '#5C6BC0', '#3949AB'),
        ('gaming', 'Gaming', 'ألعاب', 'controller', '#7E57C2', '#4527A0')],
    'flikma': [                           # the classic set
        ('thank-you', 'Thank you', 'شكراً', 'heart-fill', '', ''), ('done', 'Done', 'تم', 'check-circle-fill', '', ''),
        ('approved', 'Approved', 'تمت الموافقة', 'patch-check-fill', '', ''), ('on-the-way', 'On the way', 'في الطريق', '@truck', '', ''),
        ('delivered', 'Delivered', 'تم التسليم', 'box2-heart-fill', '', ''), ('received', 'Received', 'تم الاستلام', 'inbox-fill', '', ''),
        ('checking', 'Checking', 'جارٍ التحقق', 'search', '', ''), ('urgent', 'Urgent', 'عاجل', 'exclamation-triangle-fill', '', ''),
        ('call-me', 'Call me', 'اتصل بي', 'telephone-fill', '', ''), ('welcome', 'Welcome', 'أهلاً وسهلاً', 'door-open-fill', '', ''),
        ('good-morning', 'Good morning', 'صباح الخير', 'brightness-high-fill', '', ''), ('congrats', 'Congrats', 'مبروك', 'stars', '', '')],
}
# one colour standard per set (main colour, deep colour for the Arabic line)
SET_COLOUR = {'logistics': ('#e66e3c', '#643228'), 'office': ('#3278f0', '#1e3c8c'), 'greetings': ('#e63c6e', '#8c1e46'),
              'sports': ('#64c86e', '#285a3c'), 'flikma': ('#8c78f0', '#46329b')}
INK = (0, 0, 0)

ICON_BOX = (S // 2 - 560, 150, S // 2 + 560, 1260)     # where the icon sits

def glyph(d, name):
    ch = chr(GLYPHS[name])
    x1, y1, x2, y2 = d.textbbox((0, 0), ch, font=ICON_FONT)
    bx1, by1, bx2, by2 = ICON_BOX
    d.text(((bx1 + bx2) / 2 - (x1 + x2) / 2, (by1 + by2) / 2 - (y1 + y2) / 2), ch, font=ICON_FONT, fill=WHITE)

def drawn(d, img, name):
    cx, cy = S // 2, (ICON_BOX[1] + ICON_BOX[3]) // 2
    w = 50
    if name == 'truck':           # solid delivery truck: cargo box, cab with a window, two wheels
        clear = (0, 0, 0, 0)
        d.rounded_rectangle([cx - 470, cy - 300, cx + 120, cy + 170], radius=60, fill=WHITE)
        d.rounded_rectangle([cx + 150, cy - 160, cx + 470, cy + 170], radius=70, fill=WHITE)
        d.rounded_rectangle([cx + 205, cy - 110, cx + 400, cy + 10], radius=30, fill=clear)   # cab window
        for wx in (cx - 280, cx + 300):
            d.ellipse([wx - 135, cy + 90, wx + 135, cy + 360], fill=clear)                     # gap around the wheel
            d.ellipse([wx - 105, cy + 120, wx + 105, cy + 330], fill=WHITE)
        return
    if name == 'ship':
        d.polygon([(cx - 420, cy + 40), (cx + 420, cy + 40), (cx + 320, cy + 240), (cx - 330, cy + 240)], fill=WHITE)
        for i, col in enumerate((-300, -140, 20)):
            d.rectangle([cx + col, cy - 110, cx + col + 140, cy + 20], fill=WHITE)
        d.rectangle([cx + 200, cy - 250, cx + 330, cy + 20], fill=WHITE)
        for k in range(2):
            y = cy + 330 + k * 90
            d.arc([cx - 440, y - 40, cx - 220, y + 40], 200, 340, fill=WHITE, width=34)
            d.arc([cx - 220, y - 40, cx, y + 40], 200, 340, fill=WHITE, width=34)
            d.arc([cx, y - 40, cx + 220, y + 40], 200, 340, fill=WHITE, width=34)
            d.arc([cx + 220, y - 40, cx + 440, y + 40], 200, 340, fill=WHITE, width=34)
    elif name == 'anchor':
        d.ellipse([cx - 90, cy - 420, cx + 90, cy - 240], outline=WHITE, width=w)
        d.line([(cx, cy - 245), (cx, cy + 380)], fill=WHITE, width=w + 10)
        d.line([(cx - 230, cy - 140), (cx + 230, cy - 140)], fill=WHITE, width=w)
        d.arc([cx - 380, cy - 60, cx + 380, cy + 400], 20, 160, fill=WHITE, width=w + 10)
        for sx in (-1, 1):
            tx, ty = cx + sx * 360, cy + 230
            d.polygon([(tx, ty - 120), (tx + sx * 70, ty + 40), (tx - sx * 110, ty + 10)], fill=WHITE)
    elif name == 'cricket':
        bat = Image.new('RGBA', (S, S), (0, 0, 0, 0)); bd = ImageDraw.Draw(bat)
        bd.rounded_rectangle([cx - 95, cy - 330, cx + 95, cy + 400], radius=70, fill=WHITE)
        bd.rounded_rectangle([cx - 32, cy - 560, cx + 32, cy - 300], radius=28, fill=WHITE)
        bat = bat.rotate(35, center=(cx, cy), resample=Image.BICUBIC)
        img.alpha_composite(bat)
        bx, by = cx + 260, cy + 260
        d.ellipse([bx - 130, by - 130, bx + 130, by + 130], fill=WHITE)
        d.arc([bx - 210, by - 130, bx + 40, by + 130], 300, 60, fill=(220, 220, 220), width=20)
    elif name == 'volleyball':
        r = 400
        d.ellipse([cx - r, cy - r, cx + r, cy + r], outline=WHITE, width=w)
        d.arc([cx - r * 1.7, cy - r * 1.35, cx + r * .2, cy + r * .55], 300, 30, fill=WHITE, width=w)
        d.arc([cx - r * .25, cy - r * 1.7, cx + r * 1.6, cy + r * .15], 90, 175, fill=WHITE, width=w)
        d.arc([cx - r * .9, cy - r * .1, cx + r * 1.0, cy + r * 1.8], 195, 290, fill=WHITE, width=w)
    elif name == 'football':
        r = 400
        d.ellipse([cx - r, cy - r, cx + r, cy + r], outline=WHITE, width=w)
        pts = [(cx + 150 * math.sin(a), cy - 150 * math.cos(a)) for a in [i * 2 * math.pi / 5 for i in range(5)]]
        d.polygon(pts, fill=WHITE)
        for (px, py) in pts:
            ang = math.atan2(py - cy, px - cx)
            d.line([(px, py), (cx + (r - 20) * math.cos(ang), cy + (r - 20) * math.sin(ang))], fill=WHITE, width=w - 8)
    elif name == 'badminton':
        tip = (cx - 170, cy + 290)
        d.pieslice([tip[0] - 150, tip[1] - 150, tip[0] + 150, tip[1] + 150], 45, 225, fill=WHITE)
        ang = math.radians(-45)
        for k in range(-3, 4):
            a = ang + k * 0.12
            d.line([(tip[0] + 60 * math.cos(a), tip[1] + 60 * math.sin(a)), (tip[0] + 640 * math.cos(a), tip[1] + 640 * math.sin(a))], fill=WHITE, width=26)
        d.line([(tip[0] + 360 * math.cos(ang - .36), tip[1] + 360 * math.sin(ang - .36)), (tip[0] + 360 * math.cos(ang + .36), tip[1] + 360 * math.sin(ang + .36))], fill=WHITE, width=26)
        d.line([(tip[0] + 640 * math.cos(ang - .36), tip[1] + 640 * math.sin(ang - .36)), (tip[0] + 640 * math.cos(ang + .36), tip[1] + 640 * math.sin(ang + .36))], fill=WHITE, width=30)

def fit(d, text, path, size, maxw, **kw):
    while size > 60:
        f = ImageFont.truetype(path, size, **({'layout_engine': ImageFont.Layout.RAQM} if 'direction' in kw else {}))
        if d.textlength(text, font=f, **kw) <= maxw:
            return f
        size -= 8
    return f

def shade3d(shape_alpha, top, bottom):
    """Smooth 3D look: the icon's shape becomes a puffy surface (high in the middle, rounding off at the edges), lit from the
    top-left: soft shading, a glossy highlight and darker edges. Works at half size for speed."""
    a = np.asarray(shape_alpha.resize((S // 2, S // 2), Image.LANCZOS), dtype=np.float32) / 255
    inside = a > 0.5
    d = ndimage.distance_transform_edt(inside)
    R = 46.0                                            # how far in the surface keeps rising
    h = np.sqrt(np.clip(1 - (1 - np.minimum(d / R, 1)) ** 2, 0, 1)) * R * 0.9
    h = ndimage.gaussian_filter(h, 4.5)   # smooth enough that no creases show along the middle
    gy, gx = np.gradient(h)
    n = np.dstack([-gx, -gy, np.ones_like(h)]); n /= np.linalg.norm(n, axis=2, keepdims=True)
    light = np.array([-0.45, -0.65, 0.62]); light /= np.linalg.norm(light)
    diffuse = np.clip((n * light).sum(axis=2), 0, 1)
    half = light + np.array([0, 0, 1.0]); half /= np.linalg.norm(half)
    spec = np.clip((n * half).sum(axis=2), 0, 1) ** 38
    rows = np.linspace(0, 1, h.shape[0])[:, None, None]
    base = np.array(top, np.float32) * (1 - rows) + np.array(bottom, np.float32) * rows
    occl = np.clip(d / 9.0, 0.55, 1.0)[..., None]       # a touch darker right at the rim
    col = base * (0.62 + 0.55 * diffuse[..., None]) * occl + 255 * 0.55 * spec[..., None]
    col = np.clip(col, 0, 255).astype(np.uint8)
    rgba = np.dstack([col, (a * 255).astype(np.uint8)])
    return Image.fromarray(rgba, 'RGBA').resize((S, S), Image.LANCZOS)

def mask_np(img):
    return np.asarray(img.split()[-1], dtype=np.uint8) > 127

def flat_cel(out, m, body, outline=30, shift=(-46, -54)):
    """Paints shape m (bool array) flat in body colour with a darker crescent bottom-right, a shine top-left and a dark outline."""
    shade = tuple(int(v * .8) for v in body)
    light = tuple(int(v + (255 - v) * .5) for v in body)
    ring = ndimage.distance_transform_edt(~m) <= outline
    moved = np.roll(np.roll(m, shift[1], axis=0), shift[0], axis=1)
    arr = np.asarray(out).copy()
    arr[ring] = INK + (255,)
    arr[m] = shade + (255,)
    arr[m & moved] = body + (255,)
    ys, xs = np.nonzero(m)
    if len(xs):
        x0, x1, y0, y1 = xs.min(), xs.max(), ys.min(), ys.max()
        cx, cy, rx, ry = x0 + (x1 - x0) * .27, y0 + (y1 - y0) * .2, (x1 - x0) * .1, (y1 - y0) * .05
        yy, xx = np.ogrid[:S, :S]
        u, v = (xx - cx) * .8 + (yy - cy) * .6, -(xx - cx) * .6 + (yy - cy) * .8
        arr[m & (moved) & ((u / max(rx, 1)) ** 2 + (v / max(ry, 1)) ** 2 <= 1)] = light + (255,)
    return Image.fromarray(arr, 'RGBA')

# Some stickers in each set are one of our characters holding a sign (animated, see make_line_stickers.py): code -> pose
SET_CHAR = {'logistics': 'otto', 'office': 'kobi', 'greetings': 'mochi', 'sports': 'bean', 'flikma': 'cubby'}
SIGNED = {
    'logistics': {'on-the-way': 'hi', 'delivered': 'yes', 'delayed': 'shocked', 'tracking': 'thinking'},
    'office': {'approved': 'yes', 'call-me': 'hi', 'please-wait': 'thinking', 'good-job': 'yes'},
    'greetings': {'good-morning': 'hi', 'thank-you': 'thanks', 'welcome': 'hi', 'well-done': 'party'},
    'sports': {'we-won': 'party', 'game-on': 'yes', 'match-day': 'hi', 'team': 'party'},
    'flikma': {'thank-you': 'thanks', 'done': 'yes', 'urgent': 'shocked', 'congrats': 'party'},
}

def signed(key, en, ar, pose):
    """Frames of a character over a sign in the set colour with the words (English, Arabic under it)."""
    sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
    import make_line_stickers as ml
    body, deep = (H(c) for c in SET_COLOUR[key])
    sign = Image.new('RGBA', (512, 512), (0, 0, 0, 0)); d = ImageDraw.Draw(sign)
    fe = ImageFont.truetype(FONT_LATIN, 46)
    while d.textlength(en, font=fe) > 400 and fe.size > 26:
        fe = ImageFont.truetype(FONT_LATIN, fe.size - 2)
    fa = ImageFont.truetype(FONT_ARABIC, 40, layout_engine=ImageFont.Layout.RAQM)
    w = max(d.textlength(en, font=fe), d.textlength(ar, font=fa, direction='rtl', language='ar')) + 70
    d.rounded_rectangle([256 - w / 2, 334, 256 + w / 2, 482], radius=28, fill=body + (255,), outline=(0, 0, 0, 255), width=7)
    d.text((256, 378), en, font=fe, fill=(255, 255, 255, 255), anchor='mm')
    d.text((256, 440), ar, font=fa, fill=(255, 255, 255, 255), anchor='mm', direction='rtl', language='ar')
    sign = sign.rotate(-4, resample=Image.BICUBIC, center=(256, 408))
    frames = []
    for i in range(ml.FRAMES):
        f = Image.new('RGBA', (512, 512), (0, 0, 0, 0))
        f.alpha_composite(ml.frame(SET_CHAR[key], pose, i / ml.FRAMES).resize((360, 360), Image.LANCZOS), (76, 0))
        f.alpha_composite(sign)
        frames.append(f)
    return frames

def icon_mask(icon):
    shape = Image.new('RGBA', (S, S), (0, 0, 0, 0)); sd = ImageDraw.Draw(shape)
    drawn(sd, shape, icon[1:]) if icon.startswith('@') else glyph(sd, icon)
    return shape.split()[-1].crop(shape.split()[-1].getbbox())

def card(key, en, ar, icon):
    """A modern text sticker: the words in bold capitals on a tag in the set colour, the Arabic on a second tag in the set's deep
    colour, a small icon in a white circle on the corner, a slight tilt and a white cut-out edge."""
    body, deep = (H(c) for c in SET_COLOUR[key])
    art = Image.new('RGBA', (S, S), (0, 0, 0, 0)); d = ImageDraw.Draw(art)
    words = en.upper()
    r = 140                                                     # the icon's white circle, inside the tag before the words
    f = fit(d, words, FONT_LATIN, 300, S - 420 - 2 * r - 220)
    tw = d.textlength(words, font=f)
    w = 70 + 2 * r + 50 + tw + 100
    x0, x1 = S / 2 - w / 2, S / 2 + w / 2
    d.rounded_rectangle([x0, 800, x1, 1200], radius=200, fill=body + (255,))
    d.text((x0 + 70 + 2 * r + 50, 1000), words, font=f, fill=(255, 255, 255, 255), anchor='lm')
    fa = fit(d, ar, FONT_ARABIC, 190, S - 800, direction='rtl', language='ar')
    aw = d.textlength(ar, font=fa, direction='rtl', language='ar')
    d.rounded_rectangle([S / 2 - aw / 2 - 80, 1250, S / 2 + aw / 2 + 80, 1520], radius=135, fill=deep + (255,))
    d.text((S / 2, 1382), ar, font=fa, fill=(255, 255, 255, 255), anchor='mm', direction='rtl', language='ar')
    cx, cy = x0 + 70 + r, 1000
    d.ellipse([cx - r, cy - r, cx + r, cy + r], fill=(255, 255, 255, 255))
    m = icon_mask(icon)
    k = (r * 1.2) / max(m.size)
    m = m.resize((max(1, int(m.size[0] * k)), max(1, int(m.size[1] * k))), Image.LANCZOS)
    col = Image.new('RGBA', m.size, body + (255,)); col.putalpha(m)
    art.alpha_composite(col, (int(cx - m.size[0] / 2), int(cy - m.size[1] / 2)))
    art = art.rotate(-6, resample=Image.BICUBIC, center=(S / 2, 1050))
    a = art.split()[-1].point(lambda v: 255 if v > 40 else 0)
    edge = a.filter(ImageFilter.GaussianBlur(34)).point(lambda v: 255 if v > 5 else 0).filter(ImageFilter.GaussianBlur(2))
    shadow = edge.filter(ImageFilter.GaussianBlur(30)).point(lambda v: int(v * .28))
    out = Image.new('RGBA', (S, S), (0, 0, 0, 0))
    out.paste((0, 0, 0, 255), (0, 24), shadow)
    out.paste((255, 255, 255, 255), (0, 0), edge)
    out.alpha_composite(art)
    return out.resize((512, 512), Image.LANCZOS)

assert features.check('raqm'), 'Arabic needs Pillow with raqm'
for key, items in SETS.items():
    os.makedirs(os.path.join(OUT, key), exist_ok=True)
    for code, en, ar, icon, top, bottom in items:
        path = os.path.join(OUT, key, code + '.webp')
        if code in SIGNED.get(key, {}):
            import make_line_stickers as ml
            fr = signed(key, en, ar, SIGNED[key][code])
            fr[0].save(path, save_all=True, append_images=fr[1:], duration=ml.MS, loop=0, quality=90, method=4)
        else:
            card(key, en, ar, icon).save(path, quality=92, method=6)
        old = os.path.join(OUT, key, code + '.png')
        if os.path.exists(old):
            os.remove(old)
    print(key, len(items))
# the PHP side reads this list (config): set => code => English label
json.dump({k: {it[0]: it[1] for it in v} for k, v in SETS.items()}, open(os.path.join(OUT, 'sets.json'), 'w'), indent=1)
