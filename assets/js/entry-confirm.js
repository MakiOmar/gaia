/**
 * Confirmation before the review step's Pay / Submit control runs.
 *
 * The review page already lists the answers. This is the last reversible pause:
 * it restates the applicant, the projects and the fee, and offers a way back to
 * edit. Pay and Submit both wait on window.ggaiaConfirmSubmit().
 */
(() => {
  const panel = document.querySelector('#ggaia-confirm');
  const summary = document.querySelector('#ggaia-confirm-summary');
  const feeEl = document.querySelector('#ggaia-confirm-fee');
  const back = document.querySelector('#ggaia-confirm-back');
  const go = document.querySelector('#ggaia-confirm-go');

  if (!panel || !summary || !feeEl || !back || !go) return;

  const paid = !!(window.ggaiaEntry && window.ggaiaEntry.paymentAvailable);
  go.textContent = paid ? 'Confirm and pay →' : 'Confirm and submit →';

  const esc = (v) => String(v ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;');

  const catName = (slug) => {
    const found = (window.entryCategories || []).find((row) => row && row[0] === slug);
    return found ? found[1] : slug;
  };

  const rows = () => {
    let data = {};
    try {
      data = JSON.parse(localStorage.getItem('ggaia.local.2027.v2') || '{}') || {};
    } catch (e) {
      data = {};
    }
    const common = data.common || {};
    const projects = Array.isArray(data.projects) ? data.projects : [];
    const out = [
      ['Organization', common.organization || ''],
      ['Contact', [common.first, common.last].filter(Boolean).join(' ')],
      ['Email', common.email || '']
    ];
    projects.forEach((p, i) => {
      const name = (p && p.project) || 'Untitled project';
      const category = p && p.category ? catName(p.category) : '';
      out.push(['Project ' + (i + 1), category ? name + ' · ' + category : name]);
    });
    return out.filter((row) => row[1]);
  };

  const feeText = () => {
    const bits = document.querySelectorAll('#feesCalc div');
    const last = bits[bits.length - 1];
    if (!last) return '';
    // The fee row is a flex pair (label, amount) with no text node between them, so
    // textContent would print "Estimated total$549". Join the two parts instead.
    const label = ((last.querySelector('span') || {}).textContent || '').replace(/\s+/g, ' ').trim();
    const amount = ((last.querySelector('strong') || {}).textContent || '').replace(/\s+/g, ' ').trim();
    return [label, amount].filter(Boolean).join(' ');
  };

  window.ggaiaConfirmSubmit = () => new Promise((resolve) => {
    summary.innerHTML = rows().map(([label, value]) => '<dt>' + esc(label) + '</dt><dd>' + esc(value) + '</dd>').join('');
    feeEl.textContent = feeText();
    panel.hidden = false;
    panel.scrollIntoView({block: 'start'});
    go.focus();

    const finish = (ok) => {
      back.removeEventListener('click', onBack);
      go.removeEventListener('click', onGo);
      panel.hidden = true;
      resolve(ok);
    };
    const onBack = () => finish(false);
    const onGo = () => finish(true);
    back.addEventListener('click', onBack);
    go.addEventListener('click', onGo);
  });
})();
