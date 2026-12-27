/* Screenshot mark-up editor (ported from the Framezo extension's editor, without library / download / Pro parts).
   FKScreenshotEditor.open(blob, strings, opts) shows a full-screen editor over everything and resolves with the marked-up
   JPEG blob on Done, or null on Cancel. Done without any change resolves null too ("keep the original"), unless
   opts.unchangedAsBlob is set: then it resolves with the original blob (the team chat sends it).
   Used by the "Raise a ticket" drawer (public/js/support-ticket.js) and the team chat's screen capture.
   Tools: select/move, crop, arrow, line, rectangle, ellipse, pen, highlighter, text, numbered step, blur. */
(function () {
    'use strict';

    var COLORS = ['#ff3b30', '#ff9500', '#ffcc00', '#34c759', '#0a84ff', '#af52de', '#1c1c1e', '#ffffff'];
    var FONT = 'system-ui, -apple-system, "Segoe UI", sans-serif';
    var KEY_TOOLS = {v: 'select', c: 'crop', a: 'arrow', l: 'line', r: 'rect', o: 'ellipse', p: 'pen', h: 'highlighter', t: 'text', n: 'step', b: 'blur'};
    var ICONS = {
        select: '<svg viewBox="0 0 24 24"><path d="M5 3l14 8-6 1.5L10 19z"/></svg>',
        crop: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 2v16h16M2 6h16v16"/></svg>',
        arrow: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 19L19 5M10 5h9v9"/></svg>',
        line: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M5 19L19 5"/></svg>',
        rect: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="4" y="6" width="16" height="12" rx="1.5"/></svg>',
        ellipse: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><ellipse cx="12" cy="12" rx="8.5" ry="6.5"/></svg>',
        pen: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20l4-1L19 8l-3-3L5 16z"/></svg>',
        highlighter: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M9 15l-3 3h5l1-1M9 15l8-10 3 3-10 8z"/><path d="M4 21h16" stroke-width="3" opacity=".5"/></svg>',
        text: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M5 6V4h14v2M12 4v16M9 20h6"/></svg>',
        step: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><text x="12" y="16.5" text-anchor="middle" font-size="12" font-weight="700" fill="#fff" font-family="system-ui">1</text></svg>',
        blur: '<svg viewBox="0 0 24 24"><rect x="4" y="4" width="5" height="5"/><rect x="14" y="4" width="5" height="5" opacity=".5"/><rect x="9" y="9" width="5" height="5" opacity=".75"/><rect x="4" y="14" width="5" height="5" opacity=".4"/><rect x="14" y="14" width="5" height="5"/></svg>',
        undo: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 14L4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/></svg>',
        redo: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 14l5-5-5-5"/><path d="M20 9H10a6 6 0 0 0 0 12h3"/></svg>',
        trash: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12h10l1-12M9 7V4h6v3"/></svg>'
    };
    // label key per tool (the strings object passed to open() translates them)
    var TOOL_LABELS = {select: 'Select / move', crop: 'Crop', arrow: 'Arrow', line: 'Line', rect: 'Rectangle', ellipse: 'Ellipse', pen: 'Pen',
        highlighter: 'Highlighter', text: 'Text', step: 'Numbered step', blur: 'Blur (hide private data)'};

    var root, canvas, ctx, stage, wrap, textEditor, S = {};
    var base = null, shapes = [], undoStack = [], redoStack = [], tool = 'rect', color = COLORS[0], widthLevel = 4, unit = 1;
    var zoom = 1, fitMode = true, selected = null, draft = null, drag = null, cropRect = null, editingText = null, stepCounter = 1;
    var textIsNew = false, textOriginal = null, resolver = null, inputBlob = null, opts = {};

    function $(id) { return root.querySelector('[data-ed="' + id + '"]'); }
    function L(key) { return S[key] || key; }
    function clone(v) { return JSON.parse(JSON.stringify(v)); }

    // ---------------------------------------------------------------- geometry
    function norm(s) { return {x: Math.min(s.x1, s.x2), y: Math.min(s.y1, s.y2), w: Math.abs(s.x2 - s.x1), h: Math.abs(s.y2 - s.y1)}; }
    function distToSeg(p, a, b) {
        var dx = b.x - a.x, dy = b.y - a.y, len = dx * dx + dy * dy;
        var t = len ? ((p.x - a.x) * dx + (p.y - a.y) * dy) / len : 0;
        t = Math.max(0, Math.min(1, t));
        return Math.hypot(p.x - (a.x + t * dx), p.y - (a.y + t * dy));
    }
    function textMetrics(s) {
        ctx.save();
        ctx.font = '700 ' + s.size + 'px ' + FONT;
        var lines = s.text.split('\n');
        var w = Math.max.apply(null, lines.map(function (l) { return ctx.measureText(l).width; }).concat([s.size * 0.5]));
        ctx.restore();
        return {w: w, h: lines.length * s.size * 1.2, lines: lines};
    }
    function stepRadius(s) { return 10 * unit + s.width * 2; }
    function bounds(s) {
        switch (s.type) {
            case 'rect': case 'ellipse': case 'blur': case 'line': case 'arrow': return norm(s);
            case 'pen': case 'highlighter': {
                var xs = s.points.map(function (p) { return p.x; }), ys = s.points.map(function (p) { return p.y; });
                var x = Math.min.apply(null, xs), y = Math.min.apply(null, ys);
                return {x: x, y: y, w: Math.max.apply(null, xs) - x, h: Math.max.apply(null, ys) - y};
            }
            case 'text': { var m = textMetrics(s); return {x: s.x, y: s.y, w: m.w, h: m.h}; }
            case 'step': { var r = stepRadius(s); return {x: s.x - r, y: s.y - r, w: r * 2, h: r * 2}; }
        }
        return {x: 0, y: 0, w: 0, h: 0};
    }
    function hitTest(s, p) {
        var tol = 6 * unit + (s.width || 0);
        if (s.type === 'line' || s.type === 'arrow') return distToSeg(p, {x: s.x1, y: s.y1}, {x: s.x2, y: s.y2}) <= tol;
        if (s.type === 'pen' || s.type === 'highlighter') {
            for (var i = 1; i < s.points.length; i++) if (distToSeg(p, s.points[i - 1], s.points[i]) <= tol * (s.type === 'highlighter' ? 2 : 1)) return true;
            return s.points.length === 1 && Math.hypot(p.x - s.points[0].x, p.y - s.points[0].y) <= tol;
        }
        var b = bounds(s);
        return p.x >= b.x - tol && p.x <= b.x + b.w + tol && p.y >= b.y - tol && p.y <= b.y + b.h + tol;
    }
    function moveShape(s, dx, dy) {
        if ('x1' in s) { s.x1 += dx; s.x2 += dx; s.y1 += dy; s.y2 += dy; }
        if (s.points) s.points = s.points.map(function (p) { return {x: p.x + dx, y: p.y + dy}; });
        if ('x' in s) { s.x += dx; s.y += dy; }
    }

    // ---------------------------------------------------------------- drawing
    function isLight(hex) {
        var n = parseInt(hex.slice(1), 16), r = (n >> 16) & 255, g = (n >> 8) & 255, b = n & 255;
        return 0.299 * r + 0.587 * g + 0.114 * b > 170;
    }
    function drawArrow(c, s) {
        var w = s.width, ang = Math.atan2(s.y2 - s.y1, s.x2 - s.x1), head = Math.max(10 * unit, w * 4.2);
        c.strokeStyle = c.fillStyle = s.color;
        c.lineWidth = w;
        c.lineCap = 'round';
        c.beginPath();
        c.moveTo(s.x1, s.y1);
        c.lineTo(s.x2 - Math.cos(ang) * head * 0.7, s.y2 - Math.sin(ang) * head * 0.7);
        c.stroke();
        c.beginPath();
        c.moveTo(s.x2, s.y2);
        c.lineTo(s.x2 - head * Math.cos(ang - Math.PI / 7), s.y2 - head * Math.sin(ang - Math.PI / 7));
        c.lineTo(s.x2 - head * Math.cos(ang + Math.PI / 7), s.y2 - head * Math.sin(ang + Math.PI / 7));
        c.closePath();
        c.fill();
    }
    function drawBlur(c, s) {
        var r = norm(s);
        var x = Math.max(0, Math.floor(r.x)), y = Math.max(0, Math.floor(r.y));
        var w = Math.min(base.width - x, Math.ceil(r.w)), h = Math.min(base.height - y, Math.ceil(r.h));
        if (w < 1 || h < 1) return;
        var block = Math.max(6, Math.round(5 * unit + s.width * 1.5));
        var tw = Math.max(1, Math.ceil(w / block)), th = Math.max(1, Math.ceil(h / block));
        var tmp = document.createElement('canvas');
        tmp.width = tw;
        tmp.height = th;
        tmp.getContext('2d').drawImage(base, x, y, w, h, 0, 0, tw, th);
        c.save();
        c.imageSmoothingEnabled = false;
        c.drawImage(tmp, 0, 0, tw, th, x, y, w, h);
        c.restore();
    }
    function drawShape(c, s) {
        c.save();
        c.lineJoin = 'round';
        var r;
        switch (s.type) {
            case 'rect':
                r = norm(s);
                c.strokeStyle = s.color;
                c.lineWidth = s.width;
                c.beginPath();
                if (c.roundRect) c.roundRect(r.x, r.y, r.w, r.h, Math.min(4 * unit, r.w / 2, r.h / 2)); else c.rect(r.x, r.y, r.w, r.h);
                c.stroke();
                break;
            case 'ellipse':
                r = norm(s);
                c.strokeStyle = s.color;
                c.lineWidth = s.width;
                c.beginPath();
                c.ellipse(r.x + r.w / 2, r.y + r.h / 2, r.w / 2, r.h / 2, 0, 0, Math.PI * 2);
                c.stroke();
                break;
            case 'line':
                c.strokeStyle = s.color;
                c.lineWidth = s.width;
                c.lineCap = 'round';
                c.beginPath();
                c.moveTo(s.x1, s.y1);
                c.lineTo(s.x2, s.y2);
                c.stroke();
                break;
            case 'arrow': drawArrow(c, s); break;
            case 'pen': case 'highlighter': {
                var hl = s.type === 'highlighter';
                c.strokeStyle = s.color;
                c.lineWidth = hl ? s.width * 4 : s.width;
                c.lineCap = hl ? 'square' : 'round';
                if (hl) { c.globalAlpha = 0.38; c.globalCompositeOperation = 'multiply'; }
                c.beginPath();
                s.points.forEach(function (p, i) { if (i) c.lineTo(p.x, p.y); else c.moveTo(p.x, p.y); });
                if (s.points.length === 1) c.lineTo(s.points[0].x + 0.1, s.points[0].y);
                c.stroke();
                break;
            }
            case 'text': {
                if (s === editingText) break;
                var m = textMetrics(s);
                c.font = '700 ' + s.size + 'px ' + FONT;
                c.textBaseline = 'top';
                c.fillStyle = s.color;
                c.shadowColor = isLight(s.color) ? 'rgba(0,0,0,.55)' : 'rgba(255,255,255,.6)';
                c.shadowBlur = Math.max(2, s.size / 10);
                m.lines.forEach(function (l, i) { c.fillText(l, s.x, s.y + i * s.size * 1.2); });
                break;
            }
            case 'step': {
                var rr = stepRadius(s);
                c.fillStyle = s.color;
                c.shadowColor = 'rgba(0,0,0,.3)';
                c.shadowBlur = 4 * unit;
                c.beginPath();
                c.arc(s.x, s.y, rr, 0, Math.PI * 2);
                c.fill();
                c.shadowBlur = 0;
                c.fillStyle = isLight(s.color) ? '#111' : '#fff';
                c.font = '700 ' + Math.round(rr * 1.1) + 'px ' + FONT;
                c.textAlign = 'center';
                c.textBaseline = 'middle';
                c.fillText(String(s.n), s.x, s.y + rr * 0.05);
                break;
            }
            case 'blur': drawBlur(c, s); break;
        }
        c.restore();
    }
    function render() {
        if (!base) return;
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(base, 0, 0);
        shapes.forEach(function (s) { if (s.type === 'blur') drawShape(ctx, s); }); // blur samples the base image: first
        shapes.forEach(function (s) { if (s.type !== 'blur') drawShape(ctx, s); });
        if (draft && draft.type !== 'crop') drawShape(ctx, draft);
        if (selected && shapes.indexOf(selected) !== -1) {
            var b = bounds(selected), pad = 6 * unit;
            ctx.save();
            ctx.strokeStyle = '#6d5dfc';
            ctx.lineWidth = 1.5 * unit;
            ctx.setLineDash([5 * unit, 4 * unit]);
            ctx.strokeRect(b.x - pad, b.y - pad, b.w + pad * 2, b.h + pad * 2);
            ctx.restore();
        }
        if (cropRect || (draft && draft.type === 'crop')) {
            var r = norm(cropRect || draft);
            ctx.save();
            ctx.fillStyle = 'rgba(0,0,0,.5)';
            ctx.beginPath();
            ctx.rect(0, 0, canvas.width, canvas.height);
            ctx.rect(r.x, r.y, r.w, r.h);
            ctx.fill('evenodd');
            ctx.strokeStyle = '#fff';
            ctx.lineWidth = 1.5 * unit;
            ctx.setLineDash([6 * unit, 4 * unit]);
            ctx.strokeRect(r.x, r.y, r.w, r.h);
            ctx.restore();
        }
        $('delete').disabled = !selected;
    }
    function flatten() {
        var c = document.createElement('canvas');
        c.width = base.width;
        c.height = base.height;
        var x = c.getContext('2d');
        x.drawImage(base, 0, 0);
        shapes.forEach(function (s) { if (s.type === 'blur') drawShape(x, s); });
        shapes.forEach(function (s) { if (s.type !== 'blur') drawShape(x, s); });
        return c;
    }

    // ---------------------------------------------------------------- history
    function snapshot() { return {base: base, shapes: clone(shapes), stepCounter: stepCounter}; }
    function pushHistory() {
        undoStack.push(snapshot());
        if (undoStack.length > 60) undoStack.shift();
        redoStack = [];
        updateHistoryButtons();
    }
    function restore(snap) {
        var sizeChanged = snap.base !== base;
        base = snap.base;
        shapes = snap.shapes;
        stepCounter = snap.stepCounter;
        selected = null;
        if (sizeChanged) resizeCanvas();
        render();
        updateHistoryButtons();
    }
    function undo() { if (undoStack.length) { redoStack.push(snapshot()); restore(undoStack.pop()); } }
    function redo() { if (redoStack.length) { undoStack.push(snapshot()); restore(redoStack.pop()); } }
    function updateHistoryButtons() { $('undo').disabled = !undoStack.length; $('redo').disabled = !redoStack.length; }

    // ---------------------------------------------------------------- view / zoom
    function resizeCanvas() {
        canvas.width = base.width;
        canvas.height = base.height;
        applyZoom();
    }
    function fitZoom() {
        var dpr = window.devicePixelRatio || 1;
        return Math.min(1, ((stage.clientWidth - 48) * dpr) / base.width, ((stage.clientHeight - 48) * dpr) / base.height);
    }
    function applyZoom() {
        if (!base) return;
        if (fitMode) zoom = fitZoom();
        var dpr = window.devicePixelRatio || 1;
        canvas.style.width = (base.width * zoom) / dpr + 'px';
        canvas.style.height = (base.height * zoom) / dpr + 'px';
        $('zoomLabel').textContent = Math.round(zoom * 100) + '%';
        positionCropBar();
        if (editingText) positionTextEditor();
    }
    function setZoom(z) { fitMode = false; zoom = Math.min(8, Math.max(0.1, z)); applyZoom(); }
    function cssScale() { return canvas.getBoundingClientRect().width / canvas.width; }
    function toImage(e) {
        var r = canvas.getBoundingClientRect();
        return {x: ((e.clientX - r.left) / r.width) * canvas.width, y: ((e.clientY - r.top) / r.height) * canvas.height};
    }

    // ---------------------------------------------------------------- tools
    function strokeWidth() { return Math.max(1, Math.round(widthLevel * unit)); }
    function fontSize() { return Math.round((14 + widthLevel * 4) * unit); }
    function setTool(t) {
        if (cropRect && t !== 'crop') cancelCrop();
        if (editingText) commitText();
        tool = t;
        stage.dataset.tool = t;
        root.querySelectorAll('[data-tool]').forEach(function (b) {
            b.classList.toggle('active', b.dataset.tool === t);
            b.setAttribute('aria-pressed', b.dataset.tool === t ? 'true' : 'false');
        });
        if (t !== 'select') selected = null;
        render();
    }
    function setColor(c) {
        color = c;
        $('picker').value = c;
        root.querySelectorAll('[data-color]').forEach(function (b) { b.classList.toggle('active', b.dataset.color === c); });
        // with a drawing tool, a new colour is for the next shape, not the one just drawn
        if (tool === 'select' && selected && selected.type !== 'blur') { pushHistory(); selected.color = c; render(); }
        if (editingText) { editingText.color = c; textEditor.style.color = c; }
    }
    function setWidth(level) {
        widthLevel = level;
        if (tool === 'select' && selected) {
            pushHistory();
            if (selected.type === 'text') selected.size = fontSize(); else selected.width = strokeWidth();
            render();
        }
        if (editingText) { editingText.size = fontSize(); positionTextEditor(); }
    }
    function constrain(s, e) {
        if (!e.shiftKey) return;
        var dx = s.x2 - s.x1, dy = s.y2 - s.y1;
        if (s.type === 'line' || s.type === 'arrow') {
            var ang = Math.round(Math.atan2(dy, dx) / (Math.PI / 4)) * (Math.PI / 4), len = Math.hypot(dx, dy);
            s.x2 = s.x1 + Math.cos(ang) * len;
            s.y2 = s.y1 + Math.sin(ang) * len;
        } else {
            var m = Math.max(Math.abs(dx), Math.abs(dy));
            s.x2 = s.x1 + Math.sign(dx || 1) * m;
            s.y2 = s.y1 + Math.sign(dy || 1) * m;
        }
    }
    function topShapeAt(p) {
        for (var i = shapes.length - 1; i >= 0; i--) if (hitTest(shapes[i], p)) return shapes[i];
        return null;
    }
    function deleteSelected() {
        if (!selected) return;
        pushHistory();
        shapes = shapes.filter(function (s) { return s !== selected; });
        selected = null;
        render();
    }

    function onPointerDown(e) {
        if (!base || e.button !== 0) return;
        if (editingText) { commitText(); return; }
        var p = toImage(e);
        canvas.setPointerCapture(e.pointerId);
        if (tool === 'select') {
            selected = topShapeAt(p);
            if (selected) { drag = {start: p, orig: clone(selected), pushed: false}; canvas.classList.add('moving'); }
            render();
            return;
        }
        if (tool === 'text') {
            var hit = topShapeAt(p);
            if (hit && hit.type === 'text') return editText(hit);
            return editText({type: 'text', x: p.x, y: p.y - fontSize() * 0.6, text: '', color: color, size: fontSize()}, true);
        }
        if (tool === 'step') {
            pushHistory();
            selected = {type: 'step', x: p.x, y: p.y, n: stepCounter++, color: color, width: widthLevel * unit};
            shapes.push(selected);
            render();
            return;
        }
        if (tool === 'crop') { cropRect = null; $('cropBar').hidden = true; }
        draft = (tool === 'pen' || tool === 'highlighter')
            ? {type: tool, points: [p], color: color, width: strokeWidth()}
            : {type: tool, x1: p.x, y1: p.y, x2: p.x, y2: p.y, color: color, width: strokeWidth()};
        render();
    }
    function onPointerMove(e) {
        if (!base) return;
        var p = toImage(e);
        if (drag && selected) {
            var dx = p.x - drag.start.x, dy = p.y - drag.start.y;
            if (!drag.pushed && Math.hypot(dx, dy) > 1) { pushHistory(); drag.pushed = true; }
            var moved = clone(drag.orig);
            moveShape(moved, dx, dy);
            Object.assign(selected, moved);
            render();
            return;
        }
        if (!draft) {
            if (tool === 'select') canvas.classList.toggle('moving', !!topShapeAt(p));
            return;
        }
        updateDraft(p, e);
        render();
    }
    function updateDraft(p, e) {
        if (draft.points) draft.points.push(p);
        else { draft.x2 = p.x; draft.y2 = p.y; constrain(draft, e); }
    }
    function endPointer(e) {
        if (drag) { drag = null; canvas.classList.remove('moving'); return; }
        if (!draft) return;
        if (e.type === 'pointerup') updateDraft(toImage(e), e);
        var d = draft;
        draft = null;
        if (d.type === 'crop') {
            var r = norm(d);
            if (r.w > 4 && r.h > 4) {
                cropRect = {x1: Math.max(0, r.x), y1: Math.max(0, r.y), x2: Math.min(base.width, r.x + r.w), y2: Math.min(base.height, r.y + r.h)};
                positionCropBar();
            }
            render();
            return;
        }
        var tiny = d.points ? false : Math.hypot(d.x2 - d.x1, d.y2 - d.y1) < 3;
        if (!tiny) { pushHistory(); shapes.push(d); }
        selected = tiny ? null : d; // the shape just drawn is selected, so Delete removes it
        render();
    }

    // ---------------------------------------------------------------- text
    function editText(shape, isNew) {
        editingText = shape;
        textIsNew = !!isNew;
        textOriginal = isNew ? null : clone(shape);
        textEditor.value = shape.text;
        textEditor.hidden = false;
        textEditor.style.color = shape.color;
        positionTextEditor();
        render();
        setTimeout(function () { textEditor.focus(); textEditor.select(); }, 0);
    }
    function positionTextEditor() {
        var s = cssScale(), t = editingText, lines = textEditor.value.split('\n');
        textEditor.style.left = t.x * s + 'px';
        textEditor.style.top = t.y * s + 'px';
        textEditor.style.fontSize = t.size * s + 'px';
        textEditor.style.width = Math.max(60, Math.max.apply(null, lines.map(function (l) { return l.length; })) * t.size * s * 0.62 + 20) + 'px';
        textEditor.style.height = lines.length * t.size * s * 1.2 + 6 + 'px';
    }
    function commitText() {
        var t = editingText;
        if (!t) return;
        var value = textEditor.value.replace(/\s+$/, '');
        editingText = null;
        textEditor.hidden = true;
        if (textIsNew) {
            if (value) { pushHistory(); t.text = value; shapes.push(t); selected = t; }
        } else if (!value) {
            pushHistory();
            shapes = shapes.filter(function (s) { return s !== t; });
            selected = null;
        } else if (value !== textOriginal.text || t.color !== textOriginal.color || t.size !== textOriginal.size) {
            var snap = snapshot();
            snap.shapes = snap.shapes.map(function (s, i) { return shapes[i] === t ? textOriginal : s; });
            undoStack.push(snap);
            redoStack = [];
            t.text = value;
            updateHistoryButtons();
        }
        render();
    }

    // ---------------------------------------------------------------- crop
    function positionCropBar() {
        var bar = $('cropBar');
        if (!cropRect) { bar.hidden = true; return; }
        var r = norm(cropRect), s = cssScale();
        bar.hidden = false;
        $('cropSize').textContent = Math.round(r.w) + ' × ' + Math.round(r.h);
        var bw = bar.offsetWidth || 220;
        var left = Math.max(0, Math.min((r.x + r.w) * s - bw, canvas.width * s - bw));
        var top = (r.y + r.h) * s + 8 + 44 > canvas.height * s ? Math.max(0, (r.y + r.h) * s - 52) : (r.y + r.h) * s + 8;
        bar.style.left = left + 'px';
        bar.style.top = top + 'px';
    }
    function applyCrop() {
        if (!cropRect) return;
        var r = norm(cropRect);
        pushHistory();
        var flat = flatten(), c = document.createElement('canvas');
        c.width = Math.round(r.w);
        c.height = Math.round(r.h);
        c.getContext('2d').drawImage(flat, Math.round(r.x), Math.round(r.y), c.width, c.height, 0, 0, c.width, c.height);
        base = c;
        shapes = [];
        selected = null;
        cropRect = null;
        $('cropBar').hidden = true;
        fitMode = true;
        resizeCanvas();
        render();
        setTool('select');
    }
    function cancelCrop() { cropRect = null; $('cropBar').hidden = true; render(); }

    // ---------------------------------------------------------------- build / open / close
    function build() {
        root = document.createElement('div');
        root.className = 'fk-shot-editor';
        root.setAttribute('role', 'dialog');
        root.setAttribute('aria-modal', 'true');
        root.setAttribute('aria-label', L('Mark up screenshot'));
        var tools = Object.keys(TOOL_LABELS).map(function (t) {
            var key = Object.keys(KEY_TOOLS).filter(function (k) { return KEY_TOOLS[k] === t; })[0].toUpperCase();
            return '<button type="button" data-tool="' + t + '" title="' + L(TOOL_LABELS[t]) + ' (' + key + ')" aria-label="' + L(TOOL_LABELS[t]) + '">' + ICONS[t] + '</button>' +
                (t === 'crop' ? '<span class="sep"></span>' : '');
        }).join('');
        var colors = COLORS.map(function (c) { return '<button type="button" class="sw" data-color="' + c + '" style="background:' + c + '" aria-label="' + c + '"></button>'; }).join('');
        root.innerHTML =
            '<div class="fk-se-top"><div class="fk-se-bar">' +
            '  <div class="fk-se-title">' + L('Mark up screenshot') + '</div>' +
            '  <div class="fk-se-tools">' + tools + '</div><span class="sep"></span>' +
            '  <div class="fk-se-colors">' + colors + '<label class="custom" title="' + L('Custom colour') + '"><input type="color" data-ed="picker" value="#ff3b30"></label></div><span class="sep"></span>' +
            '  <label class="fk-se-width" title="' + L('Size') + '"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round"><path d="M4 7h16" stroke-width="1.5"/><path d="M4 12h16" stroke-width="3"/><path d="M4 17h16" stroke-width="5"/></svg><input type="range" data-ed="width" min="1" max="12" value="4" aria-label="' + L('Size') + '"></label>' +
            '  <span class="sep"></span>' +
            '  <button type="button" data-ed="undo" title="' + L('Undo') + ' (Ctrl+Z)" aria-label="' + L('Undo') + '">' + ICONS.undo + '</button>' +
            '  <button type="button" data-ed="redo" title="' + L('Redo') + ' (Ctrl+Y)" aria-label="' + L('Redo') + '">' + ICONS.redo + '</button>' +
            '  <button type="button" data-ed="delete" title="' + L('Delete selected') + ' (Del)" aria-label="' + L('Delete selected') + '">' + ICONS.trash + '</button>' +
            '  <div class="fk-se-zoom"><button type="button" data-ed="zoomOut" aria-label="-">−</button><button type="button" data-ed="zoomLabel" title="' + L('Fit / 100%') + '">100%</button><button type="button" data-ed="zoomIn" aria-label="+">+</button></div>' +
            '  </div><div class="fk-se-actions">' +
            '  <button type="button" class="btn btn-light btn-sm" data-ed="cancel">' + L('Cancel') + '</button>' +
            '  <button type="button" class="btn btn-primary btn-sm" data-ed="done"><i class="bi bi-check2"></i> ' + L('Done') + '</button>' +
            '</div></div>' +
            '<div class="fk-se-stage" data-ed="stage"><div class="fk-se-wrap" data-ed="wrap"><canvas data-ed="canvas"></canvas>' +
            '  <textarea class="fk-se-text" data-ed="text" hidden spellcheck="false"></textarea>' +
            '  <div class="fk-se-cropbar" data-ed="cropBar" hidden><span data-ed="cropSize"></span>' +
            '    <button type="button" class="btn btn-primary btn-sm" data-ed="cropApply">' + L('Apply') + '</button><button type="button" class="btn btn-light btn-sm" data-ed="cropCancel">' + L('Cancel') + '</button></div>' +
            '</div></div>' +
            '<div class="fk-se-hint">' + L('Draw on the screenshot to show the problem. Hold Shift for straight lines. Blur hides private data.') + '</div>';
        document.body.appendChild(root);

        canvas = $('canvas');
        ctx = canvas.getContext('2d');
        stage = $('stage');
        wrap = $('wrap');
        textEditor = $('text');

        canvas.addEventListener('pointerdown', onPointerDown);
        canvas.addEventListener('pointermove', onPointerMove);
        canvas.addEventListener('pointerup', endPointer);
        canvas.addEventListener('pointercancel', endPointer);
        canvas.addEventListener('dblclick', function (e) { var hit = topShapeAt(toImage(e)); if (hit && hit.type === 'text') editText(hit); });
        textEditor.addEventListener('input', positionTextEditor);
        textEditor.addEventListener('keydown', function (e) {
            e.stopPropagation();
            if (e.key === 'Escape') { e.preventDefault(); textEditor.value = textIsNew ? '' : textOriginal.text; commitText(); }
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) commitText();
        });
        textEditor.addEventListener('blur', function () { setTimeout(function () { if (editingText && document.activeElement !== textEditor) commitText(); }, 0); });

        root.addEventListener('click', function (e) {
            var b = e.target.closest('button');
            if (!b) return;
            if (b.dataset.tool) setTool(b.dataset.tool);
            else if (b.dataset.color) setColor(b.dataset.color);
            else switch (b.dataset.ed) {
                case 'undo': undo(); break;
                case 'redo': redo(); break;
                case 'delete': deleteSelected(); break;
                case 'zoomIn': setZoom(zoom * 1.25); break;
                case 'zoomOut': setZoom(zoom / 1.25); break;
                case 'zoomLabel': if (fitMode || Math.abs(zoom - 1) > 0.01) setZoom(1); else { fitMode = true; applyZoom(); } break;
                case 'cropApply': applyCrop(); break;
                case 'cropCancel': cancelCrop(); break;
                case 'cancel': close(null); break;
                case 'done': done(); break;
            }
        });
        $('picker').addEventListener('input', function (e) { setColor(e.target.value); });
        $('width').addEventListener('change', function (e) { setWidth(Number(e.target.value)); });
        $('width').addEventListener('input', function (e) { widthLevel = Number(e.target.value); });
        stage.addEventListener('wheel', function (e) {
            if (!base || !(e.ctrlKey || e.metaKey)) return;
            e.preventDefault();
            setZoom(zoom * (e.deltaY < 0 ? 1.1 : 1 / 1.1));
        }, {passive: false});
        window.addEventListener('resize', function () { if (isOpen()) applyZoom(); });
        // while open, the editor owns the keyboard: the app's shortcuts (keyboard.js, the drawer) must not act underneath
        document.addEventListener('keydown', function (e) {
            if (!isOpen() || e.target === textEditor) return;
            var inField = e.target.matches && e.target.matches('input, select');
            var mod = e.ctrlKey || e.metaKey, k = (e.key || '').toLowerCase();
            e.stopImmediatePropagation();
            if (mod && k === 'z') { e.preventDefault(); if (e.shiftKey) redo(); else undo(); return; }
            if (mod && k === 'y') { e.preventDefault(); redo(); return; }
            if (mod && k === 'enter') { e.preventDefault(); done(); return; }
            if (mod && (k === '=' || k === '+')) { e.preventDefault(); setZoom(zoom * 1.25); return; }
            if (mod && k === '-') { e.preventDefault(); setZoom(zoom / 1.25); return; }
            if (k === 'escape') {
                e.preventDefault();
                if (cropRect) cancelCrop(); else if (selected) { selected = null; render(); } else close(null);
                return;
            }
            if (mod || e.altKey || inField) return;
            if (k === 'delete' || k === 'backspace') { e.preventDefault(); deleteSelected(); return; }
            if (k === 'enter' && cropRect) { e.preventDefault(); applyCrop(); return; }
            if (KEY_TOOLS[k] && base) { e.preventDefault(); setTool(KEY_TOOLS[k]); }
        }, true);
    }

    function isOpen() { return !!root && root.classList.contains('is-open'); }

    function load(blob) {
        return (window.createImageBitmap ? createImageBitmap(blob) : new Promise(function (res, rej) {
            var img = new Image();
            img.onload = function () { res(img); };
            img.onerror = rej;
            img.src = URL.createObjectURL(blob);
        })).then(function (bmp) {
            var c = document.createElement('canvas');
            c.width = bmp.width;
            c.height = bmp.height;
            c.getContext('2d').drawImage(bmp, 0, 0);
            if (bmp.close) bmp.close();
            base = c;
            shapes = [];
            undoStack = [];
            redoStack = [];
            selected = null;
            cropRect = null;
            stepCounter = 1;
            unit = Math.max(1, Math.round(c.width / 1500));
            fitMode = true;
            resizeCanvas();
            render();
            updateHistoryButtons();
        });
    }

    function done() {
        if (editingText) commitText();
        if (!base) return close(null);
        if (!undoStack.length) return close(opts.unchangedAsBlob ? inputBlob : null); // nothing changed: keep the original
        var btn = $('done');
        btn.disabled = true; // a large screenshot takes a moment to encode
        flatten().toBlob(function (blob) { btn.disabled = false; close(blob); }, 'image/jpeg', 0.85);
    }

    function close(result) {
        if (editingText) { textEditor.value = ''; editingText = null; textEditor.hidden = true; }
        root.classList.remove('is-open');
        var r = resolver;
        resolver = null;
        if (r) r(result);
    }

    function open(blob, strings, options) {
        S = strings || {};
        opts = options || {};
        inputBlob = blob;
        if (!root) build();
        if (resolver) close(null);
        root.classList.add('is-open');
        setColor(color);
        setTool('rect');
        return load(blob).then(function () {
            setTimeout(function () { var b = root.querySelector('[data-tool="rect"]'); if (b) b.focus(); }, 0);
            return new Promise(function (resolve) { resolver = resolve; });
        });
    }

    window.FKScreenshotEditor = {open: open, isOpen: isOpen};
})();
