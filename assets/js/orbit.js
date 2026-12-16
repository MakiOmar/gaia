/**
 * Hero planet controller. The design's drawing runs in a worker where the browser
 * can transfer the canvas to one, so its frames never block the main thread; on
 * browsers without OffscreenCanvas the same core runs here on requestAnimationFrame.
 */
(() => {
  const canvas = document.getElementById('orb');
  if (!canvas || !canvas.getContext) return;

  const control = document.getElementById('motion');
  const motion = matchMedia('(prefers-reduced-motion: reduce)');
  const script = document.currentScript || document.querySelector('script[src*="orbit.js"]');
  const base = script && script.src ? script.src.replace(/orbit\.js.*$/, '') : '';
  let active = !motion.matches;
  let visible = false;
  let worker = null;
  let core = null;
  let frameId = 0;
  let previous = 0;
  let clock = 0;

  const dpr = () => Math.min(2, window.devicePixelRatio || 1);

  function sendSize() {
    const width = canvas.clientWidth;
    const height = canvas.clientHeight;
    if (worker) {
      worker.postMessage({type: 'size', width, height, dpr: dpr()});
    } else if (core) {
      core.resize(width, height, dpr());
    }
  }

  function cycle(now) {
    if (!previous || now - previous >= 41) {
      if (previous) clock += Math.min(90, now - previous);
      previous = now;
      if (core) core.paint(clock);
    }
    frameId = requestAnimationFrame(cycle);
  }

  function shouldRun() {
    return active && visible && !document.hidden;
  }

  function update() {
    const on = shouldRun();

    if (worker) {
      worker.postMessage({type: 'run', on});
    } else if (core) {
      if (on && !frameId) {
        previous = 0;
        frameId = requestAnimationFrame(cycle);
      } else if (!on && frameId) {
        cancelAnimationFrame(frameId);
        frameId = 0;
        previous = 0;
      }
    }

    if (control) {
      control.classList.toggle('still', !active);
      control.title = active ? 'Pause animation' : 'Play animation';
      control.setAttribute('aria-label', control.title);
      control.hidden = false;
    }
  }

  function local() {
    if (!base) return;
    const tag = document.createElement('script');
    tag.src = base + 'orbit-core.js';
    tag.onload = () => {
      const context = canvas.getContext('2d', {alpha: true});
      if (!context || !self.ggaiaOrbitCore) return;
      core = self.ggaiaOrbitCore(context);
      core.resize(canvas.clientWidth, canvas.clientHeight, dpr());
      update();
    };
    document.head.appendChild(tag);
  }

  if (typeof canvas.transferControlToOffscreen === 'function' && typeof Worker !== 'undefined' && base) {
    try {
      const offscreen = canvas.transferControlToOffscreen();
      worker = new Worker(base + 'orbit-worker.js');
      worker.postMessage({type: 'init', canvas: offscreen, width: canvas.clientWidth, height: canvas.clientHeight, dpr: dpr()}, [offscreen]);
    } catch (error) {
      worker = null;
    }
  }

  if (!worker) local();

  if (control) control.addEventListener('click', () => { active = !active; update(); });
  motion.addEventListener('change', (event) => { active = !event.matches; update(); });
  document.addEventListener('visibilitychange', update);
  new ResizeObserver(sendSize).observe(canvas.parentElement);
  new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; update(); }).observe(canvas);
  update();
})();
