/*
 * Winner filters: the search box and cycle select on the winners index, and the
 * route filter on the home grid. Port of the static design's site.js filter code,
 * working on server-rendered cards so the page is complete without JavaScript.
 */
(() => {
  // The winners index calls them #search and #count; the FAQ page calls the same
  // controls #question and #matched. The design's own script accepts either.
  const search = document.getElementById('search') || document.getElementById('question');
  const cycle = document.getElementById('cycle');
  const count = document.getElementById('count') || document.getElementById('matched');

  if (search) {
    const update = () => {
      let total = 0;
      for (const batch of document.querySelectorAll('.batch')) {
        let matches = 0;
        for (const row of batch.querySelectorAll('article, details')) {
          const text = [...row.children].map((el) => el.textContent).join(' ').toLowerCase();
          row.hidden = !!((cycle?.value && cycle.value !== batch.dataset.year) || !text.includes(search.value.toLowerCase().trim()));
          if (!row.hidden) matches++;
        }
        batch.hidden = !matches;
        total += matches;
      }
      if (count) count.textContent = total ? `${total} ${total === 1 ? 'result' : 'results'}` : 'No matches. Try a different search.';
    };
    search.addEventListener('input', update);
    if (cycle) cycle.addEventListener('change', update);
    update();
  }

  const filter = document.getElementById('filter');
  const gallery = document.getElementById('gallery');
  if (filter && gallery) {
    const apply = () => {
      for (const card of gallery.querySelectorAll('article.winner')) {
        card.hidden = filter.value !== 'all' && card.dataset.route !== filter.value;
      }
    };
    filter.addEventListener('change', apply);
    apply();
  }
})();
