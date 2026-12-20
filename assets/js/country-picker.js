/**
 * Searchable country picker for the entry form.
 *
 * The named field stays `input[name="country"]` so entry.js can still draft,
 * restore and validate through `.value`. Typing happens on a separate combobox
 * that has no `name`, so a half-typed string is never stored or submitted.
 */
(() => {
  const form = document.querySelector('#entry');
  const field = form && form.elements.namedItem('country');
  if (!form || !field || field.nodeName !== 'INPUT') return;

  const COUNTRIES = Object.freeze([
    'Afghanistan',
    'Albania',
    'Algeria',
    'Andorra',
    'Angola',
    'Antigua and Barbuda',
    'Argentina',
    'Armenia',
    'Australia',
    'Austria',
    'Azerbaijan',
    'Bahamas',
    'Bahrain',
    'Bangladesh',
    'Barbados',
    'Belarus',
    'Belgium',
    'Belize',
    'Benin',
    'Bhutan',
    'Bolivia',
    'Bosnia and Herzegovina',
    'Botswana',
    'Brazil',
    'Brunei',
    'Bulgaria',
    'Burkina Faso',
    'Burundi',
    'Cabo Verde',
    'Cambodia',
    'Cameroon',
    'Canada',
    'Central African Republic',
    'Chad',
    'Chile',
    'China',
    'Colombia',
    'Comoros',
    'Congo',
    'Costa Rica',
    "Côte d'Ivoire",
    'Croatia',
    'Cuba',
    'Cyprus',
    'Czech Republic',
    'Democratic Republic of the Congo',
    'Denmark',
    'Djibouti',
    'Dominica',
    'Dominican Republic',
    'Ecuador',
    'Egypt',
    'El Salvador',
    'Equatorial Guinea',
    'Eritrea',
    'Estonia',
    'Eswatini',
    'Ethiopia',
    'Fiji',
    'Finland',
    'France',
    'Gabon',
    'Gambia',
    'Georgia',
    'Germany',
    'Ghana',
    'Greece',
    'Grenada',
    'Guatemala',
    'Guinea',
    'Guinea-Bissau',
    'Guyana',
    'Haiti',
    'Honduras',
    'Hong Kong',
    'Hungary',
    'Iceland',
    'India',
    'Indonesia',
    'Iran',
    'Iraq',
    'Ireland',
    'Israel',
    'Italy',
    'Jamaica',
    'Japan',
    'Jordan',
    'Kazakhstan',
    'Kenya',
    'Kiribati',
    'Kosovo',
    'Kuwait',
    'Kyrgyzstan',
    'Laos',
    'Latvia',
    'Lebanon',
    'Lesotho',
    'Liberia',
    'Libya',
    'Liechtenstein',
    'Lithuania',
    'Luxembourg',
    'Macao',
    'Madagascar',
    'Malawi',
    'Malaysia',
    'Maldives',
    'Mali',
    'Malta',
    'Marshall Islands',
    'Mauritania',
    'Mauritius',
    'Mexico',
    'Micronesia',
    'Moldova',
    'Monaco',
    'Mongolia',
    'Montenegro',
    'Morocco',
    'Mozambique',
    'Myanmar',
    'Namibia',
    'Nauru',
    'Nepal',
    'Netherlands',
    'New Zealand',
    'Nicaragua',
    'Niger',
    'Nigeria',
    'North Korea',
    'North Macedonia',
    'Norway',
    'Oman',
    'Pakistan',
    'Palau',
    'Palestine',
    'Panama',
    'Papua New Guinea',
    'Paraguay',
    'Peru',
    'Philippines',
    'Poland',
    'Portugal',
    'Qatar',
    'Romania',
    'Russia',
    'Rwanda',
    'Saint Kitts and Nevis',
    'Saint Lucia',
    'Saint Vincent and the Grenadines',
    'Samoa',
    'San Marino',
    'Sao Tome and Principe',
    'Saudi Arabia',
    'Senegal',
    'Serbia',
    'Seychelles',
    'Sierra Leone',
    'Singapore',
    'Slovakia',
    'Slovenia',
    'Solomon Islands',
    'Somalia',
    'South Africa',
    'South Korea',
    'South Sudan',
    'Spain',
    'Sri Lanka',
    'Sudan',
    'Suriname',
    'Sweden',
    'Switzerland',
    'Syria',
    'Taiwan',
    'Tajikistan',
    'Tanzania',
    'Thailand',
    'Timor-Leste',
    'Togo',
    'Tonga',
    'Trinidad and Tobago',
    'Tunisia',
    'Turkey',
    'Turkmenistan',
    'Tuvalu',
    'Uganda',
    'Ukraine',
    'United Arab Emirates',
    'United Kingdom',
    'United States',
    'Uruguay',
    'Uzbekistan',
    'Vanuatu',
    'Vatican City',
    'Venezuela',
    'Vietnam',
    'Yemen',
    'Zambia',
    'Zimbabwe'
  ]);

  const fold = (s) => String(s || '').normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
  const matches = (name, query) => !query || fold(name).includes(query);
  const nativeValue = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

  const search = document.getElementById('country-search');
  const list = document.getElementById('country-list');
  const status = document.getElementById('country-status');
  const picker = search && search.closest('.country-picker');
  if (!search || !list || !status || !picker) return;

  let open = false;
  let filtering = false;
  let active = -1;
  let visible = COUNTRIES.slice();

  const setField = (value, emit) => {
    nativeValue.set.call(field, value);
    if (emit) field.dispatchEvent(new Event('input', { bubbles: true }));
  };

  Object.defineProperty(field, 'value', {
    configurable: true,
    enumerable: true,
    get() {
      return nativeValue.get.call(this);
    },
    set(v) {
      nativeValue.set.call(this, v);
      syncSearch(String(v || ''));
    }
  });

  function syncSearch(value) {
    if (document.activeElement === search && open) return;
    search.value = value;
  }

  function announce() {
    if (!open) {
      status.textContent = '';
      return;
    }
    if (!visible.length) {
      status.textContent = 'No matching countries';
      return;
    }
    status.textContent = visible.length === 1 ? '1 country' : visible.length + ' countries';
  }

  function render() {
    const query = filtering ? fold(search.value.trim()) : '';
    visible = COUNTRIES.filter((name) => matches(name, query));
    if (query) {
      visible.sort((a, b) => {
        const aPrefix = fold(a).startsWith(query);
        const bPrefix = fold(b).startsWith(query);
        if (aPrefix !== bPrefix) return aPrefix ? -1 : 1;
        return 0;
      });
    }
    list.replaceChildren();
    if (!visible.length) {
      const empty = document.createElement('li');
      empty.className = 'country-empty';
      empty.setAttribute('role', 'presentation');
      empty.textContent = 'No matching countries';
      list.append(empty);
      active = -1;
      search.removeAttribute('aria-activedescendant');
      announce();
      return;
    }
    visible.forEach((name, i) => {
      const option = document.createElement('li');
      option.id = 'country-opt-' + i;
      option.setAttribute('role', 'option');
      option.textContent = name;
      list.append(option);
    });
    if (active < 0 || active >= visible.length) {
      const index = visible.indexOf(field.value);
      active = index >= 0 ? index : 0;
    }
    paintActive();
    announce();
  }

  function paintActive() {
    [...list.children].forEach((option, i) => {
      if (option.getAttribute('role') !== 'option') return;
      option.setAttribute('aria-selected', String(i === active));
      option.classList.toggle('is-active', i === active);
    });
    const current = active >= 0 ? document.getElementById('country-opt-' + active) : null;
    if (current) {
      search.setAttribute('aria-activedescendant', current.id);
      current.scrollIntoView({ block: 'nearest' });
    } else {
      search.removeAttribute('aria-activedescendant');
    }
  }

  function show() {
    open = true;
    picker.classList.add('is-open');
    list.hidden = false;
    search.setAttribute('aria-expanded', 'true');
    render();
  }

  function hide() {
    if (!open && list.hidden) return;
    open = false;
    filtering = false;
    picker.classList.remove('is-open');
    list.hidden = true;
    search.setAttribute('aria-expanded', 'false');
    search.removeAttribute('aria-activedescendant');
    active = -1;
    status.textContent = '';
    search.value = field.value;
  }

  function pick(name) {
    if (!COUNTRIES.includes(name)) return;
    setField(name, true);
    search.value = name;
    hide();
  }

  function revert() {
    const typed = search.value.trim();
    if (!typed) {
      if (field.value) setField('', true);
      search.value = '';
      hide();
      return;
    }
    if (COUNTRIES.includes(typed)) {
      pick(typed);
      return;
    }
    search.value = field.value;
    hide();
  }

  search.addEventListener('focus', () => {
    filtering = false;
    active = -1;
    show();
    search.select();
  });

  search.addEventListener('input', () => {
    filtering = true;
    active = 0;
    show();
  });

  search.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      if (!open) {
        show();
        return;
      }
      if (!visible.length) return;
      active = active < 0 ? 0 : Math.min(visible.length - 1, active + 1);
      paintActive();
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      if (!open) {
        show();
        return;
      }
      if (!visible.length) return;
      active = active < 0 ? visible.length - 1 : Math.max(0, active - 1);
      paintActive();
    } else if (e.key === 'Home') {
      if (!open || !visible.length) return;
      e.preventDefault();
      active = 0;
      paintActive();
    } else if (e.key === 'End') {
      if (!open || !visible.length) return;
      e.preventDefault();
      active = visible.length - 1;
      paintActive();
    } else if (e.key === 'Enter') {
      if (!open) return;
      e.preventDefault();
      if (active >= 0 && visible[active]) pick(visible[active]);
    } else if (e.key === 'Escape') {
      e.preventDefault();
      search.value = field.value;
      hide();
    } else if (e.key === 'Tab') {
      revert();
    }
  });

  search.addEventListener('blur', () => {
    window.setTimeout(() => {
      if (picker.contains(document.activeElement)) return;
      revert();
    }, 0);
  });

  list.addEventListener('mousedown', (e) => {
    const option = e.target.closest('[role="option"]');
    if (!option) {
      e.preventDefault();
      return;
    }
    e.preventDefault();
    pick(option.textContent);
  });

  field.addEventListener('focus', () => {
    search.focus();
  });

  field.addEventListener('invalid', () => {
    search.focus();
  });

  document.addEventListener('mousedown', (e) => {
    if (!open) return;
    if (picker.contains(e.target) || e.target === field) return;
    revert();
  });

  syncSearch(nativeValue.get.call(field));
})();
