/* editor.js — canvas screenshot editor UI. Annotations are vector objects over a base
   image, re-rendered in order on every change (undo/redo/delete/move all work).
   Blur/pixelate redactions are applied to the actual pixels during render, so the
   exported flattened image genuinely obscures the region. Pure math: editor-core.js. */
(function () {
  'use strict';
  var C = window.EditorCore;
  var canvas = document.getElementById('editor-canvas');
  if (!canvas || !C) return;
  var ctx = canvas.getContext('2d');
  var statusEl = document.getElementById('editor-status');
  var base = document.createElement('canvas');       // base image layer
  var annotations = [];
  var history = new C.History(60);
  var tool = 'arrow', color = '#e03131', strokeWidth = 4, fontSize = 24, textBg = true;
  var zoom = 1, drawing = null, selected = -1, dragOffset = null, cropSel = null;
  var projectId = canvas.dataset.projectId ? parseInt(canvas.dataset.projectId, 10) : null;

  function status(msg) { if (statusEl) statusEl.textContent = msg; }
  function snapshot() { return { annotations: annotations, w: base.width, h: base.height, baseUrl: base.toDataURL('image/png') }; }
  function pushHistory() { history.push(snapshot()); refreshButtons(); }
  function restore(state) {
    annotations = state.annotations; selected = -1;
    var img = new Image();
    img.onload = function () {
      base.width = state.w; base.height = state.h;
      base.getContext('2d').drawImage(img, 0, 0);
      render(); refreshButtons();
    };
    img.src = state.baseUrl;
  }
  function setBaseFromImage(img) {
    base.width = img.naturalWidth || img.width; base.height = img.naturalHeight || img.height;
    base.getContext('2d').drawImage(img, 0, 0);
    annotations = []; selected = -1; history = new C.History(60);
    pushHistory(); fitZoom(); render();
    status('Image loaded: ' + base.width + '×' + base.height + '. Pick a tool and draw.');
  }
  function blankCanvas(w, h) {
    base.width = w; base.height = h;
    var b = base.getContext('2d'); b.fillStyle = '#ffffff'; b.fillRect(0, 0, w, h);
    annotations = []; selected = -1; history = new C.History(60);
    pushHistory(); fitZoom(); render(); status('Blank canvas ' + w + '×' + h + '.');
  }

  /* ---------- rendering ---------- */
  function drawAnnotation(c, a) {
    c.save();
    c.strokeStyle = a.color; c.fillStyle = a.color;
    c.lineWidth = a.width || 3; c.lineCap = 'round'; c.lineJoin = 'round';
    var r;
    switch (a.type) {
      case 'line': c.beginPath(); c.moveTo(a.x, a.y); c.lineTo(a.x2, a.y2); c.stroke(); break;
      case 'arrow': {
        c.beginPath(); c.moveTo(a.x, a.y); c.lineTo(a.x2, a.y2); c.stroke();
        var head = C.arrowHead(a.x, a.y, a.x2, a.y2, Math.max(12, (a.width || 3) * 4));
        c.beginPath(); c.moveTo(a.x2, a.y2); c.lineTo(head[0].x, head[0].y); c.lineTo(head[1].x, head[1].y);
        c.closePath(); c.fill(); break;
      }
      case 'rect': r = C.normalizeRect(a.x, a.y, a.x2, a.y2); c.strokeRect(r.x, r.y, r.w, r.h); break;
      case 'ellipse': r = C.normalizeRect(a.x, a.y, a.x2, a.y2);
        c.beginPath(); c.ellipse(r.x + r.w / 2, r.y + r.h / 2, Math.max(1, r.w / 2), Math.max(1, r.h / 2), 0, 0, Math.PI * 2); c.stroke(); break;
      case 'pen': case 'highlight': {
        if (a.type === 'highlight') { c.globalAlpha = 0.35; c.lineWidth = (a.width || 3) * 4; }
        c.beginPath();
        a.points.forEach(function (p, i) { if (i === 0) c.moveTo(p.x, p.y); else c.lineTo(p.x, p.y); });
        c.stroke(); break;
      }
      case 'text': {
        c.font = 'bold ' + (a.fontSize || 24) + 'px system-ui, sans-serif';
        var tw = c.measureText(a.text).width, pad = 6;
        if (a.bg) {
          c.fillStyle = a.color;
          var bx = a.x - pad, by = a.y - (a.fontSize || 24) - pad, bw = tw + pad * 2, bh = (a.fontSize || 24) + pad * 2;
          c.beginPath();
          if (c.roundRect) c.roundRect(bx, by, bw, bh, 8); else c.rect(bx, by, bw, bh);
          c.fill(); c.fillStyle = '#ffffff';
        }
        c.textBaseline = 'alphabetic'; c.fillText(a.text, a.x, a.y); break;
      }
      case 'step': {
        var rad = a.radius || 16;
        c.beginPath(); c.arc(a.x, a.y, rad, 0, Math.PI * 2); c.fill();
        c.fillStyle = '#ffffff'; c.font = 'bold ' + Math.round(rad * 1.1) + 'px system-ui, sans-serif';
        c.textAlign = 'center'; c.textBaseline = 'middle'; c.fillText(String(a.n), a.x, a.y + 1); break;
      }
      case 'blur': case 'pixelate': {
        r = C.normalizeRect(a.x, a.y, a.x2, a.y2);
        if (r.w >= 2 && r.h >= 2) {
          var imgData = c.getImageData(0, 0, canvas.width, canvas.height);
          if (a.type === 'pixelate') C.pixelateRegion(imgData.data, canvas.width, canvas.height, r, 14);
          else C.blurRegion(imgData.data, canvas.width, canvas.height, r, 8, 2);
          c.putImageData(imgData, 0, 0);
        }
        break;
      }
    }
    c.restore();
  }
  function render() {
    canvas.width = base.width; canvas.height = base.height;
    canvas.style.width = Math.round(base.width * zoom) + 'px';
    canvas.style.height = Math.round(base.height * zoom) + 'px';
    ctx.drawImage(base, 0, 0);
    annotations.forEach(function (a) { drawAnnotation(ctx, a); });
    if (drawing && drawing.type !== 'crop') drawAnnotation(ctx, drawing);
    if (cropSel) {
      var r = C.normalizeRect(cropSel.x, cropSel.y, cropSel.x2, cropSel.y2);
      ctx.save(); ctx.strokeStyle = '#0f5fd7'; ctx.setLineDash([6, 4]); ctx.lineWidth = 2 / zoom;
      ctx.strokeRect(r.x, r.y, r.w, r.h); ctx.restore();
    }
    if (selected >= 0 && annotations[selected]) {
      var b = C.annotationBounds(annotations[selected]);
      ctx.save(); ctx.strokeStyle = '#0f5fd7'; ctx.setLineDash([4, 3]); ctx.lineWidth = 1.5 / zoom;
      ctx.strokeRect(b.x - 4, b.y - 4, b.w + 8, b.h + 8); ctx.restore();
    }
    var zl = document.getElementById('zoom-label');
    if (zl) zl.textContent = Math.round(zoom * 100) + '%';
  }
  function fitZoom() {
    var wrap = document.getElementById('canvas-wrap');
    var boxW = wrap ? Math.max(280, wrap.clientWidth - 16) : 900;
    zoom = C.fitScale(base.width, base.height, boxW, 1400);
    if (zoom <= 0) zoom = 1;
  }

  /* ---------- pointer handling ---------- */
  function pos(ev) {
    var rect = canvas.getBoundingClientRect();
    return { x: (ev.clientX - rect.left) / zoom, y: (ev.clientY - rect.top) / zoom };
  }
  canvas.addEventListener('pointerdown', function (ev) {
    canvas.setPointerCapture(ev.pointerId);
    var p = pos(ev);
    if (tool === 'select') {
      selected = C.hitTest(annotations, p.x, p.y, 8 / zoom);
      if (selected >= 0) dragOffset = { x: p.x, y: p.y, moved: false };
      render(); return;
    }
    if (tool === 'text') {
      var text = window.prompt('Annotation text:');
      if (text) {
        annotations.push({ type: 'text', x: p.x, y: p.y, text: text, color: color, fontSize: fontSize, bg: textBg, width: strokeWidth });
        pushHistory(); render(); status('Text added.');
      }
      return;
    }
    if (tool === 'step') {
      annotations.push({ type: 'step', x: p.x, y: p.y, n: C.nextStepNumber(annotations), color: color, radius: Math.max(12, fontSize * 0.75), width: strokeWidth });
      pushHistory(); render(); status('Step ' + annotations[annotations.length - 1].n + ' added.');
      return;
    }
    if (tool === 'crop') { cropSel = { x: p.x, y: p.y, x2: p.x, y2: p.y }; return; }
    if (tool === 'pen' || tool === 'highlight') {
      drawing = { type: tool, points: [p], color: color, width: strokeWidth };
    } else {
      drawing = { type: tool, x: p.x, y: p.y, x2: p.x, y2: p.y, color: color, width: strokeWidth };
    }
  });
  canvas.addEventListener('pointermove', function (ev) {
    var p = pos(ev);
    if (tool === 'select' && dragOffset && selected >= 0) {
      var dx = p.x - dragOffset.x, dy = p.y - dragOffset.y;
      if (dx || dy) {
        annotations[selected] = C.moveAnnotation(annotations[selected], dx, dy);
        dragOffset = { x: p.x, y: p.y, moved: true }; render();
      }
      return;
    }
    if (cropSel) { cropSel.x2 = p.x; cropSel.y2 = p.y; render(); return; }
    if (!drawing) return;
    if (drawing.points) drawing.points.push(p); else { drawing.x2 = p.x; drawing.y2 = p.y; }
    render();
  });
  canvas.addEventListener('pointerup', function () {
    if (tool === 'select') {
      if (dragOffset && dragOffset.moved) pushHistory();
      dragOffset = null; return;
    }
    if (cropSel) {
      var r = C.cropRect(cropSel, base.width, base.height);
      cropSel = null;
      if (!r) { status('Crop selection too small — drag a bigger region.'); render(); return; }
      var nb = document.createElement('canvas'); nb.width = r.w; nb.height = r.h;
      nb.getContext('2d').drawImage(base, r.x, r.y, r.w, r.h, 0, 0, r.w, r.h);
      base = nb;
      annotations = C.shiftForCrop(annotations, r.x, r.y, r.w, r.h);
      selected = -1; pushHistory(); fitZoom(); render();
      status('Cropped to ' + r.w + '×' + r.h + '. Undo restores the original.');
      return;
    }
    if (!drawing) return;
    var a = drawing; drawing = null;
    var meaningful = a.points ? a.points.length > 1
      : Math.abs(a.x2 - a.x) > 2 || Math.abs(a.y2 - a.y) > 2;
    if (meaningful) { annotations.push(a); pushHistory(); }
    render();
  });

  /* ---------- toolbar ---------- */
  function refreshButtons() {
    var u = document.getElementById('btn-undo'), r = document.getElementById('btn-redo');
    if (u) u.disabled = !history.canUndo();
    if (r) r.disabled = !history.canRedo();
  }
  document.querySelectorAll('[data-tool]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      tool = btn.dataset.tool;
      document.querySelectorAll('[data-tool]').forEach(function (b) { b.classList.toggle('active', b === btn); });
      status('Tool: ' + tool);
    });
  });
  document.querySelectorAll('[data-color]').forEach(function (btn) {
    btn.addEventListener('click', function () { color = btn.dataset.color; var cc = document.getElementById('custom-color'); if (cc) cc.value = color; });
  });
  var cc = document.getElementById('custom-color');
  if (cc) cc.addEventListener('input', function () { color = cc.value; });
  var sw = document.getElementById('stroke-width');
  if (sw) sw.addEventListener('input', function () { strokeWidth = parseInt(sw.value, 10); });
  var fs = document.getElementById('font-size');
  if (fs) fs.addEventListener('input', function () { fontSize = parseInt(fs.value, 10); });
  var bg = document.getElementById('text-bg');
  if (bg) bg.addEventListener('change', function () { textBg = bg.checked; });

  function undo() { var s = history.undo(); if (s) { restore(s); status('Undone.'); } }
  function redo() { var s = history.redo(); if (s) { restore(s); status('Redone.'); } }
  var bu = document.getElementById('btn-undo'); if (bu) bu.addEventListener('click', undo);
  var br = document.getElementById('btn-redo'); if (br) br.addEventListener('click', redo);
  var bd = document.getElementById('btn-delete');
  if (bd) bd.addEventListener('click', function () {
    if (selected >= 0) { annotations.splice(selected, 1); selected = -1; pushHistory(); render(); status('Annotation deleted.'); }
    else status('Select an annotation first (Select tool, then click it).');
  });
  var bc = document.getElementById('btn-clear');
  if (bc) bc.addEventListener('click', function () {
    if (annotations.length && window.confirm('Remove all annotations? (Undo can bring them back.)')) {
      annotations = []; selected = -1; pushHistory(); render(); status('All annotations cleared.');
    }
  });
  var zi = document.getElementById('btn-zoom-in'); if (zi) zi.addEventListener('click', function () { zoom = Math.min(4, zoom * 1.25); render(); });
  var zo = document.getElementById('btn-zoom-out'); if (zo) zo.addEventListener('click', function () { zoom = Math.max(0.05, zoom / 1.25); render(); });
  var zf = document.getElementById('btn-zoom-fit'); if (zf) zf.addEventListener('click', function () { fitZoom(); render(); });

  /* ---------- intake: file / drag-drop / paste / blank ---------- */
  function loadFile(file) {
    if (!file || !/^image\//.test(file.type)) { status('That is not an image file.'); return; }
    var img = new Image();
    img.onload = function () { setBaseFromImage(img); URL.revokeObjectURL(img.src); };
    img.onerror = function () { status('Could not load that image.'); };
    img.src = URL.createObjectURL(file);
  }
  var fi = document.getElementById('file-input');
  if (fi) fi.addEventListener('change', function () { if (fi.files[0]) loadFile(fi.files[0]); });
  var wrap = document.getElementById('canvas-wrap');
  if (wrap) {
    wrap.addEventListener('dragover', function (e) { e.preventDefault(); wrap.classList.add('dragging'); });
    wrap.addEventListener('dragleave', function () { wrap.classList.remove('dragging'); });
    wrap.addEventListener('drop', function (e) {
      e.preventDefault(); wrap.classList.remove('dragging');
      if (e.dataTransfer.files[0]) loadFile(e.dataTransfer.files[0]);
    });
  }
  document.addEventListener('paste', function (e) {
    var items = (e.clipboardData || {}).items || [];
    for (var i = 0; i < items.length; i++)
      if (items[i].type.indexOf('image/') === 0) { loadFile(items[i].getAsFile()); status('Pasted image from clipboard.'); return; }
  });
  var bb = document.getElementById('btn-blank');
  if (bb) bb.addEventListener('click', function () {
    var sel = document.getElementById('blank-preset');
    var parts = (sel ? sel.value : '1280x720').split('x');
    blankCanvas(parseInt(parts[0], 10), parseInt(parts[1], 10));
  });

  /* ---------- export ---------- */
  function flattenedCanvas() {
    var out = document.createElement('canvas'); out.width = base.width; out.height = base.height;
    var c = out.getContext('2d');
    c.drawImage(base, 0, 0);
    // Redaction drawAnnotation reads pixels from `canvas` global size; temporarily
    // render annotations onto the main canvas state by reusing render() first.
    render();
    c.drawImage(canvas, 0, 0);
    return out;
  }
  function download(format) {
    var out = flattenedCanvas();
    if (format === 'jpeg') {
      var jpg = document.createElement('canvas'); jpg.width = out.width; jpg.height = out.height;
      var c = jpg.getContext('2d'); c.fillStyle = '#ffffff'; c.fillRect(0, 0, jpg.width, jpg.height);
      c.drawImage(out, 0, 0); out = jpg;
    }
    out.toBlob(function (blob) {
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = 'screenshot-annotated.' + (format === 'jpeg' ? 'jpg' : 'png');
      a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
      status('Exported ' + format.toUpperCase() + ' (flattened; redactions are baked into pixels).');
    }, format === 'jpeg' ? 'image/jpeg' : 'image/png', 0.92);
  }
  var ep = document.getElementById('btn-export-png'); if (ep) ep.addEventListener('click', function () { download('png'); });
  var ej = document.getElementById('btn-export-jpeg'); if (ej) ej.addEventListener('click', function () { download('jpeg'); });
  var cp = document.getElementById('btn-copy');
  if (cp) cp.addEventListener('click', function () {
    if (!navigator.clipboard || !window.ClipboardItem) {
      status('Copy-to-clipboard image is not supported in this browser — use Export PNG instead.'); return;
    }
    flattenedCanvas().toBlob(function (blob) {
      navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })])
        .then(function () { status('Image copied to clipboard.'); })
        .catch(function () { status('Clipboard copy was blocked by the browser — use Export PNG instead.'); });
    }, 'image/png');
  });

  /* ---------- save project (account) ---------- */
  var saveBtn = document.getElementById('btn-save');
  if (saveBtn) saveBtn.addEventListener('click', function () {
    var titleEl = document.getElementById('project-title');
    var title = titleEl && titleEl.value.trim() ? titleEl.value.trim() : 'Untitled screenshot';
    status('Saving…');
    flattenedCanvas().toBlob(function (blob) {
      var fd = new FormData();
      fd.append('csrf', saveBtn.dataset.csrf);
      fd.append('title', title);
      fd.append('annotations', JSON.stringify(annotations));
      if (projectId) fd.append('project_id', String(projectId));
      var exp = document.getElementById('project-expiry');
      if (exp && exp.value) fd.append('expiry_days', exp.value);
      fd.append('image', blob, 'project.png');
      base.toBlob(function (baseBlob) {
        if (baseBlob) fd.append('base_image', baseBlob, 'base.png');
        sendSave(fd);
      }, 'image/png');
      function sendSave(fd) {
      fetch('?r=api-save-project', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (r) {
          if (r.ok) { projectId = r.id; status('Saved project #' + r.id + ' (“' + r.title + '”). Find it under My projects.'); }
          else status('Save failed: ' + (r.error || 'unknown error'));
        })
        .catch(function () { status('Save failed: network error.'); });
      }
    }, 'image/png');
  });

  /* ---------- keyboard ---------- */
  document.addEventListener('keydown', function (e) {
    var tag = (e.target && e.target.tagName) || '';
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
    var key = e.key.toLowerCase();
    if ((e.ctrlKey || e.metaKey) && key === 'z' && !e.shiftKey) { e.preventDefault(); undo(); return; }
    if ((e.ctrlKey || e.metaKey) && (key === 'y' || (key === 'z' && e.shiftKey))) { e.preventDefault(); redo(); return; }
    if ((e.ctrlKey || e.metaKey) && key === 's') { e.preventDefault(); download('png'); return; }
    if (key === 'delete' || key === 'backspace') { if (bd) bd.click(); return; }
    if (key === '+' || key === '=') { zoom = Math.min(4, zoom * 1.25); render(); return; }
    if (key === '-') { zoom = Math.max(0.05, zoom / 1.25); render(); return; }
    var map = { v: 'select', c: 'crop', a: 'arrow', l: 'line', r: 'rect', e: 'ellipse',
                p: 'pen', h: 'highlight', t: 'text', b: 'blur', x: 'pixelate', n: 'step' };
    if (map[key] && !e.ctrlKey && !e.metaKey) {
      var btn = document.querySelector('[data-tool="' + map[key] + '"]');
      if (btn) btn.click();
    }
  });

  /* ---------- init: saved project or blank ---------- */
  var savedAnn = document.getElementById('saved-annotations');
  if (canvas.dataset.imageUrl) {
    var img = new Image();
    img.onload = function () {
      setBaseFromImage(img);
      if (savedAnn) {
        try { annotations = JSON.parse(savedAnn.textContent || '[]'); } catch (e) { annotations = []; }
        history = new C.History(60); pushHistory(); render();
        status('Project reopened with ' + annotations.length + ' annotation(s) restored.');
      }
    };
    img.onerror = function () { status('Could not load the saved project image.'); blankCanvas(1280, 720); };
    img.src = canvas.dataset.imageUrl;
  } else {
    blankCanvas(1280, 720);
    status('Drop or paste (Ctrl+V) a screenshot, open a file, or draw on the blank canvas. Nothing is uploaded in guest mode.');
  }
  refreshButtons();
})();
