/**
 * Runs the hero planet off the main thread so its frames never block interaction.
 * The drawing itself lives in orbit-core.js, unchanged from the design.
 */
importScripts('orbit-core.js');

let core = null;
let running = false;
let frameId = 0;
let previous = 0;
let clock = 0;

const raf = typeof self.requestAnimationFrame === 'function'
  ? (cb) => self.requestAnimationFrame(cb)
  : (cb) => setTimeout(() => cb(performance.now()), 41);
const cancel = typeof self.cancelAnimationFrame === 'function'
  ? (id) => self.cancelAnimationFrame(id)
  : (id) => clearTimeout(id);

function cycle(now) {
  if (!previous || now - previous >= 41) {
    if (previous) clock += Math.min(90, now - previous);
    previous = now;
    core.paint(clock);
  }
  frameId = raf(cycle);
}

function update() {
  if (running && core && !frameId) {
    previous = 0;
    frameId = raf(cycle);
  } else if (!running && frameId) {
    cancel(frameId);
    frameId = 0;
    previous = 0;
  }
}

self.onmessage = (event) => {
  const data = event.data;

  if (data.type === 'init') {
    const ctx = data.canvas.getContext('2d', {alpha: true});
    if (!ctx) return;
    core = self.ggaiaOrbitCore(ctx);
    core.resize(data.width, data.height, data.dpr);
  } else if (data.type === 'size' && core) {
    core.resize(data.width, data.height, data.dpr);
  } else if (data.type === 'run') {
    running = !!data.on;
  }

  update();
};
