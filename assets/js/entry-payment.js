/**
 * Payment step for the entry form, test mode only.
 *
 * While payments are off the server renders the Submit entry button and this file
 * does nothing at all. When they are on, the review step shows "Pay entry fee →":
 * one click stores the entry, asks the site for a PaymentIntent for that entry's
 * stored amount, and opens Stripe's Payment Element in a dialog in front of the
 * page. The card never touches this site: Stripe.js sends it to Stripe, and the
 * webhook is what marks the entry paid.
 */
(() => {
  const config = window.ggaiaEntry;
  const form = document.querySelector('#entry');
  const button = document.querySelector('#ggaia-pay');
  const panel = document.querySelector('#ggaia-pay-panel');
  const dialog = document.querySelector('#ggaia-pay-dialog');
  const sheet = document.querySelector('#ggaia-pay-sheet');
  const copy = document.querySelector('#ggaia-pay-copy');
  const payError = document.querySelector('#ggaia-pay-error');
  const actions = document.querySelector('#ggaia-pay-actions');
  const closeBtn = document.querySelector('#ggaia-pay-close');

  if (!config || !form || !button || !panel || !dialog || !actions || !config.paymentAvailable) return;

  const ready = document.querySelector('#ready');
  const error = document.querySelector('#error');
  let sending = false;
  let entry = null;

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

  const payload = () => {
    const data = draft();
    const projects = Array.isArray(data.projects) ? data.projects : [];
    const common = data.common || {};

    return {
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
      consent_truth: !!(document.getElementById('truth') && document.getElementById('truth').checked),
      consent_terms: !!(document.getElementById('terms') && document.getElementById('terms').checked),
      consent_newsletter: !!(document.getElementById('newsletter') && document.getElementById('newsletter').checked),
      consent_newsletter_selected_by: document.getElementById('newsletter') && document.getElementById('newsletter').dataset.selectedBy === 'applicant' ? 'applicant' : 'default'
    };
  };

  const loadStripeJs = () => new Promise((resolve, reject) => {
    if (window.Stripe) return resolve(window.Stripe);

    const script = document.createElement('script');
    script.src = 'https://js.stripe.com/v3/';
    script.onload = () => resolve(window.Stripe);
    script.onerror = () => reject(new Error('Stripe could not load. Check your connection and try again.'));
    document.head.appendChild(script);
  });

  const say = (message) => {
    if (ready) ready.textContent = message;
  };

  const fail = (message) => {
    if (error) error.textContent = message;
  };

  const failPay = (message) => {
    if (payError) payError.textContent = message;
    else fail(message);
  };

  const payCopy = () => 'Entry ' + ((entry && entry.reference) || '') +
    ' is saved. Enter your card details to pay the fee. The card is sent to Stripe, not this site.';

  const openPayDialog = () => {
    if (copy) copy.textContent = payCopy();
    if (payError) payError.textContent = '';
    dialog.hidden = false;
    document.documentElement.classList.add('ggaia-pay-open');
    if (sheet) sheet.focus({preventScroll: true});
  };

  const closePayDialog = () => {
    dialog.hidden = true;
    document.documentElement.classList.remove('ggaia-pay-open');
  };

  const dismissPayDialog = () => {
    if (dialog.hidden) return;
    closePayDialog();
    if (entry && button.textContent !== 'Paid') {
      sending = false;
      button.disabled = false;
      button.textContent = 'Continue payment →';
    }
  };

  if (closeBtn) closeBtn.addEventListener('click', dismissPayDialog);
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') dismissPayDialog();
  });

  const refreshState = async () => {
    if (!config.stateUrl || !entry) return;

    try {
      await fetch(config.stateUrl, {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce},
        body: JSON.stringify({entry: entry.id, token: entry.token})
      });
    } catch (e) {
      // The row still updates when Check Stripe runs, or when the webhook arrives.
    }
  };

  button.addEventListener('click', async () => {
    if (sending) return;
    sending = true;

    if (entry && panel.childNodes.length && button.textContent !== 'Paid') {
      sending = false;
      openPayDialog();
      return;
    }

    const data = draft();
    const projects = Array.isArray(data.projects) ? data.projects : [];
    const files = Array.isArray(window.ggaiaEntryFiles) ? window.ggaiaEntryFiles : [];

    if (!projects.length || files.length !== projects.length || files.some((f) => !f)) {
      sending = false;
      fail('Attach one evidence PDF for each project before paying.');
      return;
    }

    const consentTruth = document.getElementById('truth');
    const consentTerms = document.getElementById('terms');

    if (!consentTruth || !consentTerms || !consentTruth.checked || !consentTerms.checked) {
      sending = false;
      fail('Tick both boxes to confirm the information and accept the terms before submitting.');
      return;
    }

    fail('');

    if (typeof window.ggaiaConfirmSubmit === 'function') {
      const ok = await window.ggaiaConfirmSubmit();
      if (!ok) {
        sending = false;
        return;
      }
    }

    button.disabled = true;
    const label = button.textContent;
    button.textContent = 'Preparing payment…';

    try {
      if (!entry) {
        const body = new FormData();
        body.append('payload', JSON.stringify(payload()));
        files.forEach((file, i) => body.append('pdf_' + i, file, file.name || ('project-' + (i + 1) + '.pdf')));
        // Same honeypot as the submit path: the control has to travel on both.
        body.append('ggaia_hp', (document.getElementById('ggaia_hp') || {}).value || '');

        const stored = await fetch(config.entriesUrl, {
          method: 'POST',
          headers: {'X-WP-Nonce': config.nonce},
          body
        });
        const saved = await stored.json().catch(() => ({}));

        if (!stored.ok) throw new Error(saved.message || 'The entry did not go through. Try again.');

        entry = saved;
        window.dispatchEvent(new CustomEvent('ggaia:entry-submitted', {detail: saved}));
      }

      const intent = await fetch(config.restUrl, {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce},
        body: JSON.stringify({entry: entry.id, token: entry.token})
      });
      const payment = await intent.json().catch(() => ({}));

      if (!intent.ok) throw new Error(payment.message || 'Payment could not start. Try again.');

      if (payment.status === 'paid') {
        closePayDialog();
        say('This entry is already paid. Reference ' + (payment.reference || entry.reference) + '.');
        button.textContent = 'Paid';
        return;
      }

      const Stripe = await loadStripeJs();
      const stripe = Stripe(payment.publishable);
      const elements = stripe.elements({clientSecret: payment.client_secret});
      const element = elements.create('payment');
      panel.innerHTML = '';
      const mount = document.createElement('div');
      panel.appendChild(mount);
      element.mount(mount);

      const pay = document.createElement('button');
      pay.type = 'button';
      pay.className = 'primary';
      pay.textContent = 'Pay $' + Number(payment.amount).toLocaleString('en-US') + ' →';
      actions.querySelectorAll('button.primary').forEach((old) => old.remove());
      actions.insertBefore(pay, closeBtn || null);

      openPayDialog();

      let paying = false;
      pay.addEventListener('click', async () => {
        if (paying) return;
        paying = true;
        pay.disabled = true;
        pay.textContent = 'Processing…';
        failPay('');

        const result = await stripe.confirmPayment({
          elements,
          confirmParams: {return_url: window.location.href},
          redirect: 'if_required'
        });

        if (result.error) {
          // Stripe already prints card and validation errors under the field.
          const shown = result.error.type === 'card_error' || result.error.type === 'validation_error';
          failPay(shown ? '' : (result.error.message || 'The payment did not go through.'));
          await refreshState();
          paying = false;
          pay.disabled = false;
          pay.textContent = 'Pay $' + Number(payment.amount).toLocaleString('en-US') + ' →';
          return;
        }

        closePayDialog();
        say('Payment received. Your reference is ' + (entry.reference || '') + '. Keep this reference for your records.');
        button.textContent = 'Paid';
      });

      button.textContent = 'Entry saved';
    } catch (e) {
      sending = false;
      closePayDialog();
      button.disabled = false;
      button.textContent = label;
      fail(String(e.message || e));
    }
  });
})();
