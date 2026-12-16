/**
 * The design's hero planet, drawing only. No DOM: the same code runs inside the
 * worker (orbit-worker.js) and, on browsers without OffscreenCanvas, on the main
 * thread from orbit.js.
 *
 * The maths and colours are the design's own, unchanged. What changed is when the
 * work happens: the star field is rasterised once per size instead of 245 fillRects
 * a frame, the five gradients are built once per size instead of every frame, and
 * the whole loop runs off the main thread where a worker is available.
 */
(function () {
  function create(ctx) {
    const pi = Math.PI, tau = pi * 2;
    const {cos, sin, sqrt} = Math;
    let width = 0, height = 0, radius = 0, ratio = 1;
    let seed = 1212;
    let stars = [];
    let starLayer = null;
    let gradients = null;

    function random() {
      seed = (1664525 * seed + 1013904223) >>> 0;
      return seed / 4294967296;
    }

    function makeLayer(w, h) {
      if (typeof OffscreenCanvas !== 'undefined') return new OffscreenCanvas(w, h);
      const c = document.createElement('canvas');
      c.width = w; c.height = h;
      return c;
    }

    function palette(gradient, stops) {
      for (const [at, color] of stops) gradient.addColorStop(at, color);
      return gradient;
    }

    function disc(x, y, r, paint) {
      ctx.fillStyle = paint;
      ctx.beginPath();
      ctx.arc(x, y, r, 0, tau);
      ctx.fill();
    }

    const longitudes = Array.from({length: 153}, (_, i) => {
      const p = i * tau / 152;
      return [cos(p), sin(p), cos(3 * p), sin(3 * p), cos(5 * p), sin(5 * p)];
    });

    function buildStars() {
      seed = 1212;
      stars = Array.from({length: 245}, () => [random(), random(), random(), random()]);
      const layer = makeLayer(Math.max(1, Math.round(width * ratio)), Math.max(1, Math.round(height * ratio)));
      const c = layer.getContext('2d');
      c.setTransform(ratio, 0, 0, ratio, 0, 0);
      c.fillStyle = '#f6e4ff';
      for (const [x, y, r, s] of stars) {
        c.globalAlpha = .07 + .50 * s * s;
        c.fillRect(x * width, y * height, .45 + r * 1.25, .45 + r * 1.25);
      }
      c.globalAlpha = 1;
      starLayer = layer;
    }

    function buildGradients() {
      gradients = {
        glow: palette(ctx.createRadialGradient(0, 0, .82, 0, 0, 1.54),
          [[0, '#ee45b24d'], [.35, '#b760ef2b'], [1, '#603bea00']]),
        rings: palette(ctx.createLinearGradient(-1.65, 0, 1.65, 0),
          [[0, '#ff95db'], [.3, '#ffc3e9'], [.66, '#d3c3ff'], [1, '#98bfff']]),
        light: palette(ctx.createRadialGradient(-.37, -.73, 0, -.12, -.27, 1.26),
          [[0, '#cb418c'], [.32, '#802874'], [.67, '#342064'], [.9, '#201a4f'], [1, '#483a86']]),
        wire: palette(ctx.createLinearGradient(-.76, -.7, .66, .82),
          [[0, '#ffdcee'], [.22, '#ff86d1'], [.43, '#f598f3'], [.69, '#b59dfc'], [1, '#93ddff']]),
        edge: palette(ctx.createRadialGradient(0, 0, .65, 0, 0, 1),
          [[0, '#a9a0ff00'], [.81, '#eeaeff08'], [1, '#ffd2fe80']])
      };
    }

    function rings(front, t) {
      ctx.save();
      ctx.rotate(-.35);
      const from = front ? 0 : pi;
      ctx.strokeStyle = gradients.rings;
      for (let i = 0; i < 11; i++) {
        const main = i === 3;
        const x = 1.47 + i * .032;
        const y = .315 + i * .013;
        const tilt = (i - 3) * .011;
        ctx.beginPath();
        ctx.ellipse(0, 0, x, y, tilt, from, from + pi);
        ctx.globalAlpha = main ? .92 : i === 8 ? .46 : .155;
        ctx.lineWidth = (main ? 1.4 : .75) / radius;
        ctx.stroke();
      }
      ctx.globalAlpha = 1;
      for (const [phase, velocity, scale] of [[2.62, -.17, 1], [.42, -.17, .66], [5.6, -.17, .74]]) {
        const theta = ((phase + velocity * t) % tau + tau) % tau;
        if ((theta <= pi) !== front) continue;
        const x = 1.566 * cos(theta), y = .354 * sin(theta), r = .044 * scale;
        const glow = palette(ctx.createRadialGradient(x, y, 0, x, y, r * 4.3),
          [[0, '#fff4fc'], [.18, '#ff8ec6ab'], [1, '#fd61c100']]);
        disc(x, y, r * 4.3, glow);
        disc(x, y, r, theta > pi / 2 ? '#fff0f9' : '#e6ebff');
      }
      ctx.restore();
    }

    function globe(t) {
      ctx.save();
      ctx.rotate(.43);
      disc(0, 0, .998, gradients.light);
      ctx.strokeStyle = gradients.wire;
      ctx.fillStyle = gradients.wire;
      const ct = cos(.155 * t), st = sin(.155 * t);
      for (let row = 0; row <= 104; row++) {
        const lat = pi * (row / 104 - .5);
        const r = cos(lat), y = sin(lat);
        const a = lat * 4.3 + t * .34, b = lat * 7 - t * .22;
        const ca = cos(a), sa = sin(a), cb = cos(b), sb = sin(b);
        ctx.beginPath();
        let drawing = false;
        for (const [x, z, c3, s3, c5, s5] of longitudes) {
          const displacement = (.185 * (c3 * sa + s3 * ca) + .074 * (s5 * cb + c5 * sb)) * r * r;
          const dy = y + r * displacement;
          const ring = sqrt(Math.max(0, 1 - dy * dy));
          const dx = ring * (x * ct - z * st), depth = ring * (z * ct + x * st);
          const projected = dy * .962 - depth * .273;
          if (depth * .962 + dy * .273 < -.02) { drawing = false; continue; }
          if (drawing) ctx.lineTo(dx, projected);
          else ctx.moveTo(dx, projected);
          drawing = true;
        }
        ctx.lineWidth = (row % 8 === 0 ? 1.25 : .87) / radius;
        ctx.globalAlpha = .48 + .28 * cos(11 * lat - .36 * t) + .14 * cos(23 * lat + .57 * t);
        ctx.stroke();
      }
      for (let i = 0; i < 4000; i++) {
        const y = 2 * (i + .5) / 4000 - 1;
        const phi = i * 2.39996323 + t * .14;
        const r = sqrt(1 - y * y);
        const z = sin(phi) * r;
        if (z < 0) continue;
        const side = (.65 + .9 * z) / radius;
        ctx.globalAlpha = .33 + .47 * z;
        ctx.fillRect(cos(phi) * r, y, side, side);
      }
      ctx.globalAlpha = 1;
      disc(0, 0, 1, gradients.edge);
      ctx.lineWidth = 1.05 / radius;
      ctx.stroke();
      ctx.restore();
    }

    function paint(clock) {
      if (!width || !height || !starLayer) return;
      ctx.clearRect(0, 0, width, height);
      ctx.drawImage(starLayer, 0, 0, width, height);
      ctx.globalAlpha = 1;
      ctx.save();
      ctx.translate(width * .528, height * .437);
      ctx.scale(radius, radius);
      disc(0, 0, 1.54, gradients.glow);
      const t = clock / 1000;
      rings(false, t);
      globe(t);
      rings(true, t);
      ctx.restore();
    }

    function resize(w, h, dpr) {
      width = w; height = h;
      radius = Math.min(w * .274, h * .375);
      ratio = Math.min(2, dpr || 1);
      ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
      buildStars();
      buildGradients();
      paint(0);
    }

    return {resize: resize, paint: paint};
  }

  self.ggaiaOrbitCore = create;
})();
