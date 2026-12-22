/* Node tests for public/assets/editor-core.js — run directly or via tests/run.php */
'use strict';
const C = require('../public/assets/editor-core.js');
let pass = 0, fail = 0;
function ok(cond, name) { if (cond) { pass++; console.log('ok - ' + name); } else { fail++; console.log('FAIL - ' + name); } }
function near(a, b, eps) { return Math.abs(a - b) <= (eps || 0.001); }

// crop math
let r = C.cropRect({ x: 10, y: 20, x2: 110, y2: 70 }, 200, 200);
ok(r.x === 10 && r.y === 20 && r.w === 100 && r.h === 50, 'crop basic rect');
r = C.cropRect({ x: 110, y: 70, x2: 10, y2: 20 }, 200, 200);
ok(r.x === 10 && r.y === 20 && r.w === 100 && r.h === 50, 'crop reversed drag normalized');
r = C.cropRect({ x: -50, y: -50, x2: 500, y2: 500 }, 200, 150);
ok(r.x === 0 && r.y === 0 && r.w === 200 && r.h === 150, 'crop clamped to image bounds');
ok(C.cropRect({ x: 10, y: 10, x2: 12, y2: 40 }, 200, 200) === null, 'crop too small rejected');
r = C.normalizeRect(5, 9, 1, 2);
ok(r.x === 1 && r.y === 2 && r.w === 4 && r.h === 7, 'normalizeRect');

// arrow geometry: horizontal arrow head wings behind tip, symmetric
let head = C.arrowHead(0, 0, 100, 0, 20);
ok(head[0].x < 100 && head[1].x < 100, 'arrowhead wings behind tip');
ok(near(head[0].y, -head[1].y, 0.01) && head[0].y !== 0, 'arrowhead symmetric about shaft');
ok(near(C.dist(100, 0, head[0].x, head[0].y), 20, 0.01), 'arrowhead wing length = size');
head = C.arrowHead(0, 0, 0, 100, 10); // vertical down
ok(head[0].y < 100 && head[1].y < 100 && near(head[0].x, -head[1].x, 0.01), 'vertical arrowhead geometry');
ok(near(C.distToSegment(50, 5, 0, 0, 100, 0), 5), 'distance to segment perpendicular');
ok(near(C.distToSegment(150, 0, 0, 0, 100, 0), 50), 'distance to segment clamps to endpoint');

// history undo/redo
const h = new C.History(10);
h.push({ annotations: [] });
h.push({ annotations: [{ type: 'rect', x: 0, y: 0, x2: 5, y2: 5 }] });
h.push({ annotations: [{ type: 'rect' }, { type: 'arrow' }] });
ok(h.canUndo() && !h.canRedo(), 'history state after pushes');
ok(h.undo().annotations.length === 1, 'undo steps back');
ok(h.undo().annotations.length === 0, 'undo to initial');
ok(h.undo() === null, 'undo at start returns null');
ok(h.redo().annotations.length === 1, 'redo steps forward');
h.push({ annotations: [{ type: 'text', text: 'x' }] }); // new branch truncates redo tail
ok(!h.canRedo(), 'push after undo truncates redo stack');
ok(h.undo().annotations.length === 1 && h.redo().annotations[0].type === 'text', 'branch history consistent');
// snapshots are deep copies
const h2 = new C.History(5); const state = { annotations: [{ type: 'pen', points: [{ x: 1, y: 1 }] }] };
h2.push(state); state.annotations[0].points[0].x = 999;
ok(h2.stack[0].annotations[0].points[0].x === 1, 'history snapshot is a deep copy');

// step numbering
ok(C.nextStepNumber([]) === 1, 'first step is 1');
ok(C.nextStepNumber([{ type: 'step', n: 1 }, { type: 'arrow' }, { type: 'step', n: 2 }]) === 3, 'next step increments');
ok(C.nextStepNumber([{ type: 'step', n: 1 }, { type: 'step', n: 3 }]) === 4, 'next step after deletion uses max+1 (no reuse)');

// hit testing / move / crop shift
const anns = [
  { type: 'rect', x: 0, y: 0, x2: 100, y2: 100, color: '#000', width: 3 },
  { type: 'arrow', x: 0, y: 200, x2: 100, y2: 200, color: '#f00', width: 4 }
];
ok(C.hitTest(anns, 50, 50) === 0, 'hit test rect interior');
ok(C.hitTest(anns, 50, 203) === 1, 'hit test arrow shaft');
ok(C.hitTest(anns, 500, 500) === -1, 'hit test miss');
const moved = C.moveAnnotation(anns[1], 10, -5);
ok(moved.x === 10 && moved.y === 195 && moved.x2 === 110 && anns[1].x === 0, 'moveAnnotation shifts copy only');
const shifted = C.shiftForCrop(anns, 50, 50, 100, 100);
ok(shifted.length === 1 && shifted[0].x === -50, 'shiftForCrop drops annotations outside crop');

// pixelate: synthetic 4x4, left half black right half white, block 4 => uniform gray average
function makeImage(w, h, fn) {
  const data = new Uint8ClampedArray(w * h * 4);
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const i = (y * w + x) * 4, c = fn(x, y);
    data[i] = c[0]; data[i + 1] = c[1]; data[i + 2] = c[2]; data[i + 3] = 255;
  }
  return data;
}
let img = makeImage(4, 4, x => x < 2 ? [0, 0, 0] : [255, 255, 255]);
C.pixelateRegion(img, 4, 4, { x: 0, y: 0, w: 4, h: 4 }, 4);
let allGray = true;
for (let i = 0; i < img.length; i += 4) if (img[i] !== 128 || img[i + 1] !== 128 || img[i + 2] !== 128) allGray = false;
ok(allGray, 'pixelate averages block to uniform color (detail destroyed)');
// pixelate only the region, leave outside untouched; checkerboard secret text simulation
img = makeImage(8, 8, (x, y) => ((x + y) % 2 ? [255, 255, 255] : [0, 0, 0]));
const before = Array.from(img);
C.pixelateRegion(img, 8, 8, { x: 2, y: 2, w: 4, h: 4 }, 4);
let outsideSame = true, insideUniform = true;
for (let y = 0; y < 8; y++) for (let x = 0; x < 8; x++) {
  const i = (y * 8 + x) * 4;
  if (x >= 2 && x < 6 && y >= 2 && y < 6) { if (img[i] !== 128) insideUniform = false; }
  else if (img[i] !== before[i]) outsideSame = false;
}
ok(outsideSame, 'pixelate leaves outside region untouched');
ok(insideUniform, 'pixelate destroys checkerboard detail inside region');

// blur: sharp edge becomes gradient, extremes pulled toward mean
img = makeImage(16, 4, x => x < 8 ? [0, 0, 0] : [255, 255, 255]);
C.blurRegion(img, 16, 4, { x: 0, y: 0, w: 16, h: 4 }, 4, 2);
const px = x => img[(1 * 16 + x) * 4];
ok(px(7) > 0 && px(7) < 255 && px(8) > 0 && px(8) < 255, 'blur softens sharp edge (no pure black/white at boundary)');
ok(px(7) < px(8), 'blur gradient direction preserved');
// blur a small secret region fully: single white pixel in black field disappears
img = makeImage(9, 9, (x, y) => (x === 4 && y === 4) ? [255, 255, 255] : [0, 0, 0]);
C.blurRegion(img, 9, 9, { x: 2, y: 2, w: 5, h: 5 }, 3, 2);
ok(img[(4 * 9 + 4) * 4] < 60, 'blur destroys single-pixel detail');

// fit scale
ok(near(C.fitScale(2000, 1000, 1000, 1000), 0.5), 'fitScale shrinks to box');
ok(C.fitScale(100, 100, 1000, 1000) === 1, 'fitScale never upscales beyond 1');

console.log('----');
console.log(pass + ' passed, ' + fail + ' failed');
process.exit(fail ? 1 : 0);
