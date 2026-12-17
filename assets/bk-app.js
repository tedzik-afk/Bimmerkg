/* BIMMERKINGZ — wspólny skrypt strony: menu, baner RODO/cookies, Doradca BMW AI. */
(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const PHONE = '883 133 330';
  // Pełny VIN albo 7 ostatnich znaków w typowym formacie BMW (litera zakładu + 6 cyfr, np. D967945).
  const VIN_RE = /\b([A-HJ-NPR-Z0-9]{17}|[A-HJ-NPR-Z][0-9]{6})\b/i;

  /* ---------- API helper (CSRF z sesji) ---------- */
  let csrfToken = null;
  let mePromise = null;
  const BK = window.BK = {
    me(force) {
      if (!mePromise || force) {
        mePromise = fetch('/api/auth.php?action=me', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
          .then(r => r.json()).then(d => { csrfToken = d.csrf || null; return d; })
          .catch(() => ({ ok: false, user: null }));
      }
      return mePromise;
    },
    async post(url, body) {
      if (!csrfToken) await BK.me();
      const res = await fetch(url, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrfToken || '' },
        body: JSON.stringify(body || {})
      });
      let data = {};
      try { data = await res.json(); } catch (e) { data = { ok: false, error: 'Błąd połączenia z serwerem.' }; }
      if (data.csrf) csrfToken = data.csrf;
      if (res.status === 419 && !body?._retried) { await BK.me(true); return BK.post(url, Object.assign({}, body, { _retried: true })); }
      return Object.assign({ status: res.status }, data);
    },
    setCsrf(t) { if (t) csrfToken = t; }
  };

  /* ---------- Menu ---------- */
  const burger = $('[data-menu]');
  const nav = $('[data-nav]');
  if (burger && nav) {
    const setOpen = open => {
      nav.classList.toggle('open', open);
      burger.setAttribute('aria-expanded', String(open));
      document.body.style.overflow = open ? 'hidden' : '';
    };
    burger.addEventListener('click', () => setOpen(!nav.classList.contains('open')));
    nav.addEventListener('click', e => { if (e.target.closest('a')) setOpen(false); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') setOpen(false); });
    window.addEventListener('resize', () => { if (window.innerWidth > 980) setOpen(false); });
  }

  /* ---------- Cookies / RODO ---------- */
  const cookieBox = $('[data-cookie]');
  const CONSENT_KEY = 'bk_consent';
  const readConsent = () => { try { return JSON.parse(localStorage.getItem(CONSENT_KEY) || 'null'); } catch (e) { return null; } };
  const applyConsent = c => {
    window.bkConsent = c;
    document.dispatchEvent(new CustomEvent('bk:consent', { detail: c }));
  };
  const saveConsent = (analytics, marketing) => {
    const c = { necessary: true, analytics: !!analytics, marketing: !!marketing, date: new Date().toISOString(), v: 1 };
    try { localStorage.setItem(CONSENT_KEY, JSON.stringify(c)); } catch (e) { /* tryb prywatny */ }
    document.cookie = 'bk_consent=' + encodeURIComponent((c.analytics ? 'a' : '') + (c.marketing ? 'm' : '') || 'n') + ';path=/;max-age=' + 60 * 60 * 24 * 180 + ';SameSite=Lax' + (location.protocol === 'https:' ? ';Secure' : '');
    applyConsent(c);
    hideCookie();
  };
  const syncCookieOffset = () => {
    if (!cookieBox || cookieBox.hidden) { document.body.classList.remove('has-cookie'); return; }
    document.body.classList.add('has-cookie');
    document.documentElement.style.setProperty('--cookie-h', (cookieBox.firstElementChild.offsetHeight + 12) + 'px');
  };
  const showCookie = (custom) => {
    if (!cookieBox) return;
    cookieBox.hidden = false;
    const prefs = $('[data-cookie-prefs]', cookieBox);
    const c = readConsent();
    $$('[data-cookie-cat]', cookieBox).forEach(i => { i.checked = !!(c && c[i.dataset.cookieCat]); });
    if (prefs) prefs.hidden = !custom;
    const btn = $('[data-cookie-customize]', cookieBox);
    if (btn) btn.textContent = custom ? (document.documentElement.lang === 'en' ? 'Save choice' : 'Zapisz wybór') : (document.documentElement.lang === 'en' ? 'Customise' : 'Dostosuj');
    syncCookieOffset();
  };
  function hideCookie() { if (cookieBox) { cookieBox.hidden = true; syncCookieOffset(); } }
  if (cookieBox) {
    const existing = readConsent();
    if (existing) applyConsent(existing); else showCookie(false);
    cookieBox.addEventListener('click', e => {
      if (e.target.closest('[data-cookie-accept]')) saveConsent(true, true);
      else if (e.target.closest('[data-cookie-reject]')) saveConsent(false, false);
      else if (e.target.closest('[data-cookie-customize]')) {
        const prefs = $('[data-cookie-prefs]', cookieBox);
        if (prefs && !prefs.hidden) {
          saveConsent($('[data-cookie-cat=analytics]', cookieBox)?.checked, $('[data-cookie-cat=marketing]', cookieBox)?.checked);
        } else showCookie(true);
      }
    });
    document.addEventListener('click', e => { if (e.target.closest('[data-cookie-open]')) { e.preventDefault(); showCookie(true); } });
    window.addEventListener('resize', syncCookieOffset);
  }

  /* ---------- Doradca BMW AI ---------- */
  const advisor = $('[data-advisor]');
  if (!advisor) return;
  const panel = $('#nk-advisor-panel', advisor);
  const toggle = $('[data-advisor-toggle]', advisor);
  const log = $('[data-advisor-log]', advisor);
  const tilesBox = $('[data-advisor-tiles]', advisor);
  const form = $('[data-advisor-form]', advisor);
  const input = $('input', form);
  const STORE = 'bk_advisor_v1';

  const ENGINES = ['N47', 'B47', 'N57', 'B57', 'M57', 'M47', 'B58', 'B48', 'N55', 'N20 / N26', 'N63 V8', 'N43 / N46', 'N52 / N53', 'M54', 'M Power S55/S58/S63/S65/S85', 'Inny / Hybryda'];
  const SYMPTOMS = ['Szuranie na zimnym', 'Komunikat Napęd', 'Szarpanie xDrive / ZF', 'Ubytek płynu / oleju', 'Inny objaw'];
  const START = [
    { id: 'quote', label: 'Wycena części i serwisu po VIN (Montaż lub Same części)' },
    { id: 'engine', label: 'Sprawdź mój silnik (16 jednostek)' },
    { id: 'symptom', label: 'Mam objaw / błąd w aucie' },
    { id: 'aos', label: 'Przegląd okresowy z wpisem w książkę BMW (AOS)' }
  ];
  const GREETING = 'Dzień dobry! Jestem Doradcą BMW AI serwisu BIMMERKINGZ w Żorach. Wybierz temat poniżej albo napisz własne pytanie — możesz też wkleić VIN (7 ostatnich znaków lub pełny 17-znakowy).';

  let state = { messages: [], context: {}, tiles: null, started: false };
  try { const s = JSON.parse(sessionStorage.getItem(STORE) || 'null'); if (s && Array.isArray(s.messages)) state = Object.assign(state, s); } catch (e) { /* brak */ }
  const persist = () => { try { sessionStorage.setItem(STORE, JSON.stringify({ messages: state.messages.slice(-30), context: state.context, tiles: state.tiles, started: state.started })); } catch (e) { /* brak */ } };

  const scrollDown = () => { log.scrollTop = log.scrollHeight; };
  const addBubble = (role, text, extra) => {
    const el = document.createElement('div');
    if (role === 'wa') {
      el.className = 'nk-msg nk-msg-wa';
      const a = document.createElement('a');
      a.className = 'nk-btn nk-btn-primary';
      a.href = extra; a.target = '_blank'; a.rel = 'noopener noreferrer';
      a.textContent = 'WYŚLIJ ZGŁOSZENIE NA WHATSAPP (' + PHONE + ')';
      el.appendChild(a);
    } else {
      el.className = 'nk-msg ' + (role === 'user' ? 'nk-msg-user' : 'nk-msg-bot');
      el.textContent = text;
    }
    log.appendChild(el);
    scrollDown();
    return el;
  };
  const renderLog = () => {
    log.textContent = '';
    state.messages.forEach(m => addBubble(m.role === 'user' ? 'user' : (m.role === 'wa' ? 'wa' : 'bot'), m.content, m.url));
  };
  const pushMsg = (role, content, url) => { state.messages.push({ role, content, url }); addBubble(role === 'assistant' ? 'bot' : role, content, url); persist(); };

  const setTiles = (tiles) => {
    state.tiles = tiles;
    tilesBox.textContent = '';
    (tiles || []).forEach(t => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'nk-tile' + (t.wide ? ' is-wide' : '') + (t.chip ? ' is-chip' : '') + (t.kind === 'engine' ? ' is-code' : '');
      b.textContent = t.label;
      b.addEventListener('click', () => onTile(t));
      tilesBox.appendChild(b);
    });
    persist();
  };
  const startTiles = () => START.map(t => ({ kind: 'start', id: t.id, label: t.label, wide: true }));

  const busy = (on) => {
    form.querySelector('button').disabled = on;
    $$('button', tilesBox).forEach(b => { b.disabled = on; });
    let t = $('.nk-typing', log);
    if (on && !t) { t = document.createElement('div'); t.className = 'nk-typing'; t.textContent = 'Doradca pisze…'; log.appendChild(t); scrollDown(); }
    if (!on && t) t.remove();
  };

  async function ask(text) {
    const vin = (text.match(VIN_RE) || [])[1];
    if (vin) state.context.vin = vin.toUpperCase();
    pushMsg('user', text);
    setTiles(null);
    busy(true);
    const history = state.messages.filter(m => m.role === 'user' || m.role === 'assistant').map(m => ({ role: m.role, content: m.content }));
    let res;
    try { res = await BK.post('/api/chat.php', { messages: history, context: state.context }); } catch (e) { res = { ok: false }; }
    busy(false);
    if (!res || !res.ok) {
      pushMsg('assistant', (res && res.error) ? res.error : 'Nie udało się połączyć z doradcą. Zadzwoń: ' + PHONE + ' lub napisz na WhatsApp.');
      pushMsg('wa', '', 'https://wa.me/48883133330?text=' + encodeURIComponent('Dzień dobry, mam pytanie o BMW: ' + text));
      setTiles([{ kind: 'reset', label: '↺ Wróć do tematów', chip: true }]);
      return;
    }
    pushMsg('assistant', res.reply);
    if (res.whatsapp && res.whatsapp.show && res.whatsapp.url) pushMsg('wa', '', res.whatsapp.url);
    const tiles = (res.quick_replies || []).map(q => ({ kind: 'reply', label: q, chip: true }));
    if (state.context.vin) tiles.push({ kind: 'link', label: '🔎 Otwórz dekoder VIN', href: '/dekoder-vin?vin=' + encodeURIComponent(state.context.vin), chip: true });
    tiles.push({ kind: 'reset', label: '↺ Inne tematy', chip: true });
    setTiles(tiles);
  }

  function onTile(t) {
    if (t.kind === 'reset') { setTiles(startTiles()); return; }
    if (t.kind === 'link') { window.location.href = t.href; return; }
    if (t.kind === 'reply') { ask(t.label); return; }
    if (t.kind === 'start') {
      if (t.id === 'quote') {
        state.context.topic = 'Wycena części i serwisu po VIN';
        pushMsg('user', t.label);
        pushMsg('assistant', 'Jak chcesz zrealizować zamówienie? Możemy zamontować części w BIMMERKINGZ w Żorach albo przygotować sam zestaw części dobranych po VIN (wysyłka lub odbiór).');
        setTiles([
          { kind: 'mode', label: 'Części + montaż w BIMMERKINGZ Żory', value: 'Części + montaż w Żorach', wide: true },
          { kind: 'mode', label: 'Sam zestaw części dobranych po VIN (wysyłka / odbiór)', value: 'Sam zestaw części (wysyłka/odbiór)', wide: true }
        ]);
        return;
      }
      if (t.id === 'engine') {
        state.context.topic = 'Sprawdzenie silnika';
        pushMsg('user', t.label);
        pushMsg('assistant', 'Wybierz silnik swojego BMW — podpowiem typowe usterki i zalecany serwis.');
        setTiles(ENGINES.map(e => ({ kind: 'engine', label: e })));
        return;
      }
      if (t.id === 'symptom') {
        state.context.topic = 'Objaw / błąd w aucie';
        pushMsg('user', t.label);
        pushMsg('assistant', 'Co się dzieje z autem? Wybierz najbliższy objaw albo opisz go własnymi słowami.');
        setTiles(SYMPTOMS.map(s => ({ kind: 'symptom', label: s })));
        return;
      }
      if (t.id === 'aos') {
        state.context.topic = 'Przegląd okresowy z wpisem AOS';
        ask('Chcę umówić przegląd okresowy / wymianę oleju z wpisem do elektronicznej książki serwisowej BMW (AOS).');
        return;
      }
    }
    if (t.kind === 'mode') {
      state.context.mode = t.value;
      pushMsg('user', t.label);
      pushMsg('assistant', 'Świetnie. Wklej teraz VIN — wystarczy 7 ostatnich znaków lub pełny 17-znakowy numer (dowód rejestracyjny, pole E) i napisz, czego dotyczy wycena — np. rozrząd, serwis olejowy, skrzynia ZF. Jeśli nie masz VIN pod ręką, wybierz silnik.');
      setTiles([
        { kind: 'start', id: 'engine', label: 'Nie mam VIN — wybiorę silnik', chip: true },
        { kind: 'reply', label: 'Rozrząd', chip: true },
        { kind: 'reply', label: 'Serwis olejowy + AOS', chip: true },
        { kind: 'reply', label: 'Serwis skrzyni ZF', chip: true }
      ]);
      input.focus();
      return;
    }
    if (t.kind === 'engine') {
      state.context.engine = t.label;
      ask('Mój silnik to ' + t.label + '. Jakie są typowe usterki i co warto sprawdzić lub wymienić?');
      return;
    }
    if (t.kind === 'symptom') {
      if (t.label === 'Inny objaw') {
        pushMsg('user', t.label);
        pushMsg('assistant', 'Opisz proszę objaw: kiedy występuje (na zimnym/ciepłym, przy jakiej prędkości), czy pojawia się komunikat, oraz model i przebieg auta.');
        setTiles([{ kind: 'reset', label: '↺ Wróć do tematów', chip: true }]);
        input.focus();
        return;
      }
      ask('Objaw w moim BMW: ' + t.label + '. Co może być przyczyną i co robić?');
    }
  }

  const open = () => {
    advisor.classList.add('is-open');
    panel.hidden = false;
    toggle.setAttribute('aria-expanded', 'true');
    if (!state.started) {
      state.started = true;
      pushMsg('assistant', GREETING);
      setTiles(startTiles());
    } else {
      renderLog();
      setTiles(state.tiles && state.tiles.length ? state.tiles : startTiles());
    }
    setTimeout(() => input.focus(), 50);
  };
  const close = () => {
    advisor.classList.remove('is-open');
    panel.hidden = true;
    toggle.setAttribute('aria-expanded', 'false');
    toggle.focus();
  };
  toggle.addEventListener('click', open);
  $('[data-advisor-close]', advisor).addEventListener('click', close);
  document.addEventListener('click', e => { if (e.target.closest('[data-advisor-open]')) { e.preventDefault(); open(); } });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && !panel.hidden) close(); });
  form.addEventListener('submit', e => {
    e.preventDefault();
    const text = input.value.trim();
    if (!text) return;
    input.value = '';
    ask(text.slice(0, 1200));
  });
})();
