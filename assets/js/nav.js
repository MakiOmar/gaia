/*
 * Navigation: the mobile toggle and the submenu disclosures.
 * Port of the static design's site.js menu code. No dependencies, no jQuery,
 * deferred, and the markup works before it runs.
 */
(() => {
  const toggle = document.getElementById('toggle');
  const menu = document.getElementById('menu');
  if (!toggle || !menu) return;

  const isElement = (node) => node instanceof Element;
  const expands = () => Array.from(document.querySelectorAll('.expand'));

  function closeMenus(except) {
    for (const button of expands()) {
      if (button === except) continue;
      const panel = button.nextElementSibling;
      if (!panel) continue;
      panel.hidden = true;
      button.setAttribute('aria-expanded', 'false');
    }
  }

  for (const button of expands()) {
    button.addEventListener('click', () => {
      closeMenus(button);
      const panel = button.nextElementSibling;
      if (!panel) return;
      panel.hidden = !panel.hidden;
      button.setAttribute('aria-expanded', String(!panel.hidden));
    });
  }

  toggle.addEventListener('click', () => {
    const open = menu.classList.toggle('visible');
    toggle.setAttribute('aria-expanded', String(open));
  });

  function dismiss() {
    closeMenus();
    menu.classList.remove('visible');
    toggle.setAttribute('aria-expanded', 'false');
  }

  document.addEventListener('click', (event) => {
    if (!isElement(event.target) || !event.target.closest('header') || event.target.closest('a')) {
      dismiss();
    }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    const open = document.querySelector('.expand[aria-expanded="true"]');
    if (open) {
      open.focus();
      closeMenus();
    } else if (menu.classList.contains('visible')) {
      dismiss();
      toggle.focus();
    }
  });

  document.addEventListener('focusin', (event) => {
    if (!isElement(event.target)) return;
    if (!event.target.closest('header')) {
      dismiss();
      return;
    }
    const group = event.target.closest('.group');
    closeMenus(group ? group.querySelector('.expand') : null);
  });
})();
