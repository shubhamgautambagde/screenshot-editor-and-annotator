/* editor-core.js — pure geometry / history / pixel functions for the screenshot editor.
   UMD-style: works in the browser (window.EditorCore) and in Node (require) for tests.
   No DOM access in here. Annotations are plain vector objects:
   {type:'arrow'|'line'|'rect'|'ellipse'|'pen'|'highlight'|'text'|'blur'|'pixelate'|'step',
    x,y,x2,y2, points:[{x,y}], text, color, width, fontSize, bg, n} */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.EditorCore = factory();
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';
  function clamp(v, lo, hi) { return Math.max(lo, Math.min(hi, v)); }
  function normalizeRect(x1, y1, x2, y2) {
    return { x: Math.min(x1, x2), y: Math.min(y1, y2), w: Math.abs(x2 - x1), h: Math.abs(y2 - y1) };
  }
  /* Clamp a crop selection to image bounds; returns null if too small (<4px either side). */
  function cropRect(sel, imgW, imgH) {
    var r = normalizeRect(sel.x, sel.y, sel.x2, sel.y2);
    var x = clamp(Math.round(r.x), 0, imgW), y = clamp(Math.round(r.y), 0, imgH);
    var x2 = clamp(Math.round(r.x + r.w), 0, imgW), y2 = clamp(Math.round(r.y + r.h), 0, imgH);
    if (x2 - x < 4 || y2 - y < 4) return null;
    return { x: x, y: y, w: x2 - x, h: y2 - y };
  }
  /* Arrowhead wing points for an arrow from (x1,y1) to (x2,y2). */
  function arrowHead(x1, y1, x2, y2, size) {
    var ang = Math.atan2(y2 - y1, x2 - x1);
    var spread = Math.PI / 7;
    return [
      { x: x2 - size * Math.cos(ang - spread), y: y2 - size * Math.sin(ang - spread) },
      { x: x2 - size * Math.cos(ang + spread), y: y2 - size * Math.sin(ang + spread) }
    ];
  }
  function dist(x1, y1, x2, y2) { return Math.hypot(x2 - x1, y2 - y1); }
  function distToSegment(px, py, x1, y1, x2, y2) {
    var dx = x2 - x1, dy = y2 - y1, len2 = dx * dx + dy * dy;
    var t = len2 === 0 ? 0 : clamp(((px - x1) * dx + (py - y1) * dy) / len2, 0, 1);
    return dist(px, py, x1 + t * dx, y1 + t * dy);
  }
  function annotationBounds(a) {
    if (a.type === 'pen' || a.type === 'highlight') {
      var xs = a.points.map(function (p) { return p.x; }), ys = a.points.map(function (p) { return p.y; });
      return { x: Math.min.apply(null, xs), y: Math.min.apply(null, ys),
               w: Math.max.apply(null, xs) - Math.min.apply(null, xs),
               h: Math.max.apply(null, ys) - Math.min.apply(null, ys) };
    }
    if (a.type === 'text') return { x: a.x, y: a.y - (a.fontSize || 20), w: Math.max(40, (a.text || '').length * (a.fontSize || 20) * 0.6), h: (a.fontSize || 20) * 1.4 };
    if (a.type === 'step') { var r = a.radius || 16; return { x: a.x - r, y: a.y - r, w: r * 2, h: r * 2 }; }
    return normalizeRect(a.x, a.y, a.x2, a.y2);
  }
  /* Index of topmost annotation hit at (x,y), or -1. tol = px tolerance. */
  function hitTest(annotations, x, y, tol) {
    tol = tol == null ? 8 : tol;
    for (var i = annotations.length - 1; i >= 0; i--) {
      var a = annotations[i];
      if (a.type === 'arrow' || a.type === 'line') {
        if (distToSegment(x, y, a.x, a.y, a.x2, a.y2) <= tol + (a.width || 3) / 2) return i;
      } else if (a.type === 'pen' || a.type === 'highlight') {
        for (var j = 1; j < a.points.length; j++)
          if (distToSegment(x, y, a.points[j - 1].x, a.points[j - 1].y, a.points[j].x, a.points[j].y) <= tol + (a.width || 3) / 2) return i;
      } else {
        var b = annotationBounds(a);
        if (x >= b.x - tol && x <= b.x + b.w + tol && y >= b.y - tol && y <= b.y + b.h + tol) return i;
      }
    }
    return -1;
  }
  function moveAnnotation(a, dx, dy) {
    var c = JSON.parse(JSON.stringify(a));
    if (c.points) c.points.forEach(function (p) { p.x += dx; p.y += dy; });
    if (c.x != null) c.x += dx; if (c.y != null) c.y += dy;
    if (c.x2 != null) c.x2 += dx; if (c.y2 != null) c.y2 += dy;
    return c;
  }
  /* Shift annotations after a crop by (-cx,-cy); drop ones fully outside the new size. */
  function shiftForCrop(annotations, cx, cy, newW, newH) {
    return annotations.map(function (a) { return moveAnnotation(a, -cx, -cy); })
      .filter(function (a) { var b = annotationBounds(a); return b.x + b.w >= 0 && b.y + b.h >= 0 && b.x <= newW && b.y <= newH; });
  }
  function nextStepNumber(annotations) {
    var max = 0;
    annotations.forEach(function (a) { if (a.type === 'step' && a.n > max) max = a.n; });
    return max + 1;
  }
  /* Undo/redo history of immutable state snapshots (deep-cloned on push). */
  function History(limit) { this.limit = limit || 60; this.stack = []; this.index = -1; }
  History.prototype.push = function (state) {
    this.stack = this.stack.slice(0, this.index + 1);
    this.stack.push(JSON.parse(JSON.stringify(state)));
    if (this.stack.length > this.limit) this.stack.shift();
    this.index = this.stack.length - 1;
  };
  History.prototype.undo = function () {
    if (this.index <= 0) return null; this.index--;
    return JSON.parse(JSON.stringify(this.stack[this.index]));
  };
  History.prototype.redo = function () {
    if (this.index >= this.stack.length - 1) return null; this.index++;
    return JSON.parse(JSON.stringify(this.stack[this.index]));
  };
  History.prototype.canUndo = function () { return this.index > 0; };
  History.prototype.canRedo = function () { return this.index < this.stack.length - 1; };

  /* Pixelate a region of an RGBA pixel array in place (data = Uint8ClampedArray-like).
     Each block becomes the average color of its pixels — original detail is destroyed. */
  function pixelateRegion(data, width, height, rect, blockSize) {
    blockSize = Math.max(2, Math.round(blockSize || 12));
    var x0 = clamp(Math.floor(rect.x), 0, width), y0 = clamp(Math.floor(rect.y), 0, height);
    var x1 = clamp(Math.ceil(rect.x + rect.w), 0, width), y1 = clamp(Math.ceil(rect.y + rect.h), 0, height);
    for (var by = y0; by < y1; by += blockSize) {
      for (var bx = x0; bx < x1; bx += blockSize) {
        var ex = Math.min(bx + blockSize, x1), ey = Math.min(by + blockSize, y1);
        var r = 0, g = 0, b = 0, a = 0, n = 0;
        for (var y = by; y < ey; y++) for (var x = bx; x < ex; x++) {
          var i = (y * width + x) * 4; r += data[i]; g += data[i + 1]; b += data[i + 2]; a += data[i + 3]; n++;
        }
        if (!n) continue;
        r = Math.round(r / n); g = Math.round(g / n); b = Math.round(b / n); a = Math.round(a / n);
        for (var yy = by; yy < ey; yy++) for (var xx = bx; xx < ex; xx++) {
          var k = (yy * width + xx) * 4; data[k] = r; data[k + 1] = g; data[k + 2] = b; data[k + 3] = a;
        }
      }
    }
    return data;
  }
  /* Box blur a region in place (separable, radius px, `passes` iterations).
     Reads from a snapshot each pass so the blur is uniform; detail is destroyed. */
  function blurRegion(data, width, height, rect, radius, passes) {
    radius = Math.max(1, Math.round(radius || 6)); passes = passes || 2;
    var x0 = clamp(Math.floor(rect.x), 0, width), y0 = clamp(Math.floor(rect.y), 0, height);
    var x1 = clamp(Math.ceil(rect.x + rect.w), 0, width), y1 = clamp(Math.ceil(rect.y + rect.h), 0, height);
    for (var pass = 0; pass < passes; pass++) {
      var src = new Uint8ClampedArray(data);
      for (var y = y0; y < y1; y++) for (var x = x0; x < x1; x++) {
        var r = 0, g = 0, b = 0, a = 0, n = 0;
        for (var dy = -radius; dy <= radius; dy++) for (var dx = -radius; dx <= radius; dx++) {
          var sx = clamp(x + dx, 0, width - 1), sy = clamp(y + dy, 0, height - 1);
          var i = (sy * width + sx) * 4; r += src[i]; g += src[i + 1]; b += src[i + 2]; a += src[i + 3]; n++;
        }
        var k = (y * width + x) * 4;
        data[k] = Math.round(r / n); data[k + 1] = Math.round(g / n);
        data[k + 2] = Math.round(b / n); data[k + 3] = Math.round(a / n);
      }
    }
    return data;
  }
  function fitScale(imgW, imgH, boxW, boxH) {
    if (!imgW || !imgH) return 1;
    return Math.min(boxW / imgW, boxH / imgH, 1);
  }
  return { clamp: clamp, normalizeRect: normalizeRect, cropRect: cropRect, arrowHead: arrowHead,
    dist: dist, distToSegment: distToSegment, annotationBounds: annotationBounds, hitTest: hitTest,
    moveAnnotation: moveAnnotation, shiftForCrop: shiftForCrop, nextStepNumber: nextStepNumber,
    History: History, pixelateRegion: pixelateRegion, blurRegion: blurRegion, fitScale: fitScale };
});
