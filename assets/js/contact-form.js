/**
 * Contact page: send the form through the REST route instead of a mailto hand-off.
 */
(() => {
  const form = document.getElementById('mail');
  const config = window.ggaiaContact;
  if (!form || !config || !config.endpoint) return;

  const status = document.getElementById('mail-status');
  const button = form.querySelector('button[type="submit"]');
  let sending = false;

  const show = (text, bad) => {
    if (!status) return;
    status.hidden = !text;
    status.textContent = text || '';
    status.style.color = bad ? '#ac174b' : '';
  };

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (sending) return;

    if (!form.reportValidity()) return;

    sending = true;
    show('');
    const label = button ? button.textContent : '';
    if (button) {
      button.disabled = true;
      button.textContent = 'Sending…';
    }

    const body = new FormData(form);
    if (!body.has('ggaia_hp')) {
      body.append('ggaia_hp', '');
    }

    try {
      const response = await fetch(config.endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'X-WP-Nonce': config.nonce,
        },
        body,
      });

      const data = await response.json().catch(() => ({}));
      const message = typeof data.message === 'string' ? data.message : '';

      if (!response.ok) {
        show(message || 'Your message could not be sent. Try again in a moment.', true);
        return;
      }

      form.reset();
      show('Message sent. The award team will reply to your email address.');
    } catch {
      show('Your message could not be sent. Try again in a moment.', true);
    } finally {
      sending = false;
      if (button) {
        button.disabled = false;
        button.textContent = label;
      }
    }
  });
})();