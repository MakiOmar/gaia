/*
 * Opens a <details> the URL points at and marks the matching legend link, the
 * behaviour the static design's main.js carries for the judging anchors.
 */
(() => {
  const legend = document.querySelector('.key-weights');

  function select() {
    const id = location.hash.substring(1);
    const target = document.getElementById(id);
    if (target && target.matches('details')) target.open = true;
    legend?.querySelectorAll('a').forEach((a) => {
      if (a.hash === location.hash) a.setAttribute('aria-current', 'location');
      else a.removeAttribute('aria-current');
    });
  }

  window.addEventListener('hashchange', select);
  select();
})();
