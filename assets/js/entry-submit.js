/**
 * Submit the entry.
 *
 * The design's review step has one action: a payment button that the preview
 * disables. While payments are off, this script shows a submit control in its
 * place, sends the entry to the site, and reports the result in the form's own
 * status and alert regions. When payments are on, the payment button owns the
 * step and this control stays hidden.
 */
(() => {
  const config = window.ggaiaEntry;
  const form = document.querySelector('#entry');
  const button = document.querySelector('#ggaia-submit');

  if (!config || !form || !button || config.paymentAvailable) return;

  const ready = document.querySelector('#ready');
  const error = document.querySelector('#error');
  let sending = false;

  button.hidden = false;

  const value = (name) => {
    const field = form.elements.namedItem(name);
    return field ? String(field.value || '').trim() : '';
  };

  const draft = () => {
    try {
      return JSON.parse(localStorage.getItem('ggaia.local.2027.v2') || '{}') || {};
    } catch (e) {
      return {};
    }
  };

  const projectPayload = (p) => ({
    ref: p.ref || '',
    route: p.route || '',
    category: p.category || '',
    project: p.project || '',
    summary: p.summary || '',
    a1: p.a1 || p.answer0 || '',
    a2: p.a2 || p.answer1 || '',
    a3: p.a3 || p.answer2 || '',
    a4: p.a4 || p.answer3 || '',
    a5: p.a5 || p.answer4 || '',
    report: !!p.report,
    video: p.video || ''
  });

  button.addEventListener('click', async () => {
    if (sending) return;
    sending = true;

    const data = draft();
    const projects = Array.isArray(data.projects) ? data.projects : [];
    const files = Array.isArray(window.ggaiaEntryFiles) ? window.ggaiaEntryFiles : [];

    if (!projects.length || files.length !== projects.length || files.some((f) => !f)) {
      sending = false;
      if (error) error.textContent = 'Attach one evidence PDF for each project before submitting.';
      return;
    }

    const common = data.common || {};
    const consentTruth = document.getElementById('truth');
    const consentTerms = document.getElementById('terms');

    if (!consentTruth || !consentTerms || !consentTruth.checked || !consentTerms.checked) {
      sending = false;
      if (error) error.textContent = 'Tick both boxes to confirm the information and accept the terms before submitting.';
      return;
    }

    if (error) error.textContent = '';

    if (typeof window.ggaiaConfirmSubmit === 'function') {
      const ok = await window.ggaiaConfirmSubmit();
      if (!ok) {
        sending = false;
        return;
      }
    }

    const payload = {
      draft_id: data.id || '',
      organization: common.organization || value('organization'),
      country: common.country || value('country'),
      city: common.city || value('city'),
      website: common.website || value('website'),
      type: common.type || value('type'),
      industry: common.industry || value('industry'),
      size: common.size || value('size'),
      first: common.first || value('first'),
      last: common.last || value('last'),
      title: common.title || value('title'),
      department: common.department || value('department'),
      email: common.email || value('email'),
      phone: common.phone || value('phone'),
      alternate: common.alternate || value('alternate'),
      channel: common.channel || value('channel'),
      projects_detail: projects.map(projectPayload),
      pdf_refs: projects.map((p) => String(p.ref || '').toUpperCase()),
      consent_truth: !!consentTruth.checked,
      consent_terms: !!consentTerms.checked,
      consent_newsletter: !!(document.getElementById('newsletter') && document.getElementById('newsletter').checked),
      consent_newsletter_selected_by: document.getElementById('newsletter') && document.getElementById('newsletter').dataset.selectedBy === 'applicant' ? 'applicant' : 'default'
    };

    const body = new FormData();
    body.append('payload', JSON.stringify(payload));
    files.forEach((file, i) => body.append('pdf_' + i, file, file.name || ('project-' + (i + 1) + '.pdf')));
    // The honeypot travels with every real submission, empty. A bot that fills every
    // field it finds is the one that trips it.
    body.append('ggaia_hp', value('ggaia_hp') || '');

    button.disabled = true;
    const label = button.textContent;
    button.textContent = 'Sending…';
    if (ready) ready.textContent = '';

    try {
      const response = await fetch(config.entriesUrl, {
        method: 'POST',
        headers: {'X-WP-Nonce': config.nonce},
        body
      });
      const result = await response.json().catch(() => ({}));

      if (!response.ok) throw new Error(result.message || 'The entry did not go through. Try again.');

      button.textContent = 'Entry received';
      if (ready) {
        ready.textContent = 'Entry received. Your reference is ' + (result.reference || '') +
          '. We have emailed this reference to you, and a copy to the award team.';
      }
      window.dispatchEvent(new CustomEvent('ggaia:entry-submitted', {detail: result}));
    } catch (e) {
      sending = false;
      button.disabled = false;
      button.textContent = label;
      if (error) error.textContent = String(e.message || e);
    }
  });
})();
