/* BIMMERKINGZ — Dekoder VIN BMW: konto (e-mail + telefon + hasło), dekodowanie, wyposażenie SA, PDF, wycena OE/OEM. */
(() => {
  'use strict';
  const app = document.querySelector('[data-vin-app]');
  if (!app || !window.BK) return;
  const $ = (s, r = app) => r.querySelector(s);
  const $$ = (s, r = app) => Array.from(r.querySelectorAll(s));
  const WA = 'https://wa.me/48883133330?text=';
  const VIN_OK = /^(?:[A-HJ-NPR-Z0-9]{7}|[A-HJ-NPR-Z0-9]{17})$/; // 7 ostatnich znaków albo pełny VIN
  const VIN_HELP = 'Wpisz 7 ostatnich znaków VIN (np. D967945) lub pełny 17-znakowy VIN — bez liter I, O, Q. Numer znajdziesz w dowodzie rejestracyjnym w polu E.';

  /** Bezpieczne tworzenie elementów (tylko textContent — dane z katalogu nie są interpretowane jako HTML). */
  const h = (tag, attrs, ...children) => {
    const el = document.createElement(tag);
    Object.entries(attrs || {}).forEach(([k, v]) => {
      if (v === null || v === undefined || v === false) return;
      if (k === 'class') el.className = v;
      else if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
      else el.setAttribute(k, v === true ? '' : String(v));
    });
    children.flat().forEach(c => { if (c !== null && c !== undefined && c !== false) el.append(c instanceof Node ? c : document.createTextNode(String(c))); });
    return el;
  };
  const pln = n => new Intl.NumberFormat('pl-PL').format(Math.round(n)) + ' zł';

  const authBox = $('[data-vin-auth]');
  const mainBox = $('[data-vin-main]');
  const authMsg = $('[data-auth-msg]');
  const vinMsg = $('[data-vin-msg]');
  const resultBox = $('[data-vin-result]');
  const vinInput = $('#vin-input');
  let current = null;
  let mode = 'fit';

  const setMsg = (el, text, kind) => { el.textContent = text || ''; el.className = 'nk-form-msg' + (kind ? ' is-' + kind : ''); };

  /* ---------- Konto ---------- */
  function renderUser(user) {
    if (!user) {
      authBox.hidden = false; mainBox.hidden = true; return;
    }
    authBox.hidden = true; mainBox.hidden = false;
    $('[data-vin-user]').textContent = user.email;
    const left = Math.max(0, (user.vin_limit || 3) - (user.vin_new_today || 0));
    $('[data-vin-limit]').textContent = 'Nowe VIN dziś: ' + left + ' / ' + (user.vin_limit || 3);
    const hist = $('[data-vin-history]');
    hist.textContent = '';
    if (user.vins && user.vins.length) {
      hist.hidden = false;
      hist.append(h('span', null, 'Twoje VIN-y (bez limitu):'));
      user.vins.slice(0, 8).forEach(v => hist.append(h('button', { type: 'button', title: [v.model, v.engine].filter(Boolean).join(' · '), onclick: () => { vinInput.value = v.vin; decode(v.vin); } }, v.vin)));
    } else hist.hidden = true;
  }

  $$('[data-auth-tab]').forEach(tab => tab.addEventListener('click', () => {
    $$('[data-auth-tab]').forEach(t => t.setAttribute('aria-selected', String(t === tab)));
    $$('[data-auth-form]').forEach(f => { f.hidden = f.dataset.authForm !== tab.dataset.authTab; });
    setMsg(authMsg, '');
  }));

  $$('[data-auth-form]').forEach(form => form.addEventListener('submit', async e => {
    e.preventDefault();
    const action = form.dataset.authForm;
    const data = Object.fromEntries(new FormData(form).entries());
    if (!form.checkValidity()) {
      setMsg(authMsg, action === 'register' ? 'Uzupełnij e-mail, telefon, hasło (min. 8 znaków) i zaznacz zgodę.' : 'Podaj e-mail i hasło.', 'error');
      return;
    }
    const btn = form.querySelector('button[type=submit]');
    btn.disabled = true; setMsg(authMsg, 'Proszę czekać…');
    const res = await BK.post('/api/auth.php?action=' + action, data);
    btn.disabled = false;
    if (!res.ok) { setMsg(authMsg, res.error || 'Wystąpił błąd.', 'error'); return; }
    setMsg(authMsg, '');
    form.reset();
    renderUser(res.user);
    vinInput.focus();
    // VIN przekazany z formularza na stronie głównej (?vin=) — dekodujemy od razu po zalogowaniu.
    if (VIN_OK.test(vinInput.value)) decode(vinInput.value);
  }));

  $('[data-auth-logout]').addEventListener('click', async () => {
    const res = await BK.post('/api/auth.php?action=logout', {});
    resultBox.textContent = '';
    renderUser(res.user || null);
  });

  /* ---------- Dekodowanie ---------- */
  vinInput.addEventListener('input', () => {
    const pos = vinInput.selectionStart;
    vinInput.value = vinInput.value.toUpperCase().replace(/[^A-HJ-NPR-Z0-9]/g, '').slice(0, 17);
    try { vinInput.setSelectionRange(pos, pos); } catch (e) { /* brak */ }
  });
  $('[data-vin-form]').addEventListener('submit', e => { e.preventDefault(); decode(vinInput.value); });

  async function decode(raw) {
    const vin = String(raw || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
    if (!VIN_OK.test(vin)) { setMsg(vinMsg, VIN_HELP, 'error'); return; }
    setMsg(vinMsg, '');
    resultBox.textContent = '';
    resultBox.append(h('div', { class: 'nk-loading' }, 'Dekodujemy VIN i pobieramy dane katalogowe…'));
    const btn = $('[data-vin-form] button');
    btn.disabled = true;
    const res = await BK.post('/api/vin-decode.php', { vin });
    btn.disabled = false;
    resultBox.textContent = '';
    if (res.user) renderUser(res.user);
    if (!res.ok) {
      if (res.auth === false) { renderUser(null); }
      setMsg(vinMsg, res.error || 'Nie udało się zdekodować VIN.', 'error');
      return;
    }
    history.replaceState(null, '', '/dekoder-vin');
    if (res.choices) { renderChoices(res); return; }
    current = res;
    renderResult(res);
  }

  /* ---------- Widok wyniku ---------- */
  /** Kilka pojazdów z tą samą końcówką VIN — wybór pełnego numeru. */
  function renderChoices(r) {
    resultBox.append(h('section', { class: 'nk-panel nk-vin-choices', 'aria-label': 'Wybierz pojazd' },
      h('div', { class: 'nk-panel-head' }, h('h3', null, 'Wybierz swój pojazd')),
      h('div', { class: 'nk-panel-body' }, h('p', { class: 'nk-muted' }, r.notice || ''),
        h('ul', null, r.choices.map(c => h('li', null, h('button', { type: 'button', class: 'nk-btn nk-btn-ghost', onclick: () => { vinInput.value = c.vin; decode(c.vin); } },
          h('code', null, c.vin), ' ', c.label.replace(c.vin, '').trim())))))));
  }

  /** Dane pojazdu dokładnie w układzie katalogu. */
  function specRows(r) {
    const v = r.vehicle;
    return [
      ['VIN', v.vin || r.vin], ['Region', v.region], ['Seria', v.series], ['Typ', v.type], ['Model', v.model], ['Nadwozie', v.body],
      ['Przekładnia', v.gearbox], ['Silnik', v.engine_code], ['Data produkcji', v.production_date],
      ['Moc', v.power], ['Napęd', v.drive], ['Lakier', v.paint], ['Tapicerka', v.upholstery],
      ...(v.extra || []).map(e => [e.label, e.value])
    ].filter(([k, val]) => val || ['VIN', 'Region', 'Seria', 'Typ', 'Model', 'Nadwozie', 'Przekładnia', 'Silnik', 'Data produkcji'].includes(k));
  }
  /** Wspólne uwagi do ilości płynów (katalog powtarza je przy każdej pozycji) — pokazujemy raz. */
  const fluidNotes = v => Array.from(new Set((v.fluids || []).map(f => f.note).filter(Boolean)));
  const vehicleTitle = v => [v.series, v.model].filter(Boolean).join(' ') || 'Pojazd z katalogu BMW';

  /** Grupuje kody w kolejności grup tematycznych przekazanej z API. */
  function groupSa(r, items) {
    const order = (r.vehicle.sa_groups || []);
    const map = new Map();
    items.forEach(s => { const g = s.group || 'Inne'; if (!map.has(g)) map.set(g, []); map.get(g).push(s); });
    return Array.from(map.entries()).sort((a, b) => {
      const ia = order.indexOf(a[0]), ib = order.indexOf(b[0]);
      return (ia < 0 ? 99 : ia) - (ib < 0 ? 99 : ib);
    });
  }
  const sections = r => [['Opcje SA/FA', r.vehicle.sa || []], ['Wyposażenie seryjne', r.vehicle.standard || []]];

  function renderResult(r) {
    const v = r.vehicle;
    const frag = document.createDocumentFragment();
    if (r.notice) frag.append(h('p', { class: 'nk-vin-notice' }, r.notice));
    frag.append(h('div', { class: 'nk-vin-head' },
      h('div', null, h('span', { class: 'nk-eyebrow' }, r.source === 'demo' ? 'Tryb demo' : 'Dane fabryczne z katalogu BMW'), h('h2', null, vehicleTitle(v))),
      h('code', null, v.vin || r.vin)));
    const dl = h('dl', { class: 'nk-spec' });
    specRows(r).forEach(([k, val]) => dl.append(h('div', null, h('dt', null, k), h('dd', (k === 'Silnik' || k === 'VIN') && val ? { class: 'nk-code' } : null, val || '—'))));
    frag.append(dl);

    // Wyposażenie: opcje SA/FA + seryjne, z wyszukiwarką
    const list = h('ul', { class: 'nk-sa-list' });
    const total = (v.sa || []).length + (v.standard || []).length;
    const fill = q => {
      list.textContent = '';
      const needle = (q || '').trim().toLowerCase();
      let shown = 0;
      sections(r).forEach(([title, all]) => {
        const items = all.filter(s => !needle || (s.code + ' ' + s.name).toLowerCase().includes(needle));
        if (!items.length && needle) return;
        list.append(h('li', { class: 'nk-sa-section' }, h('span', null, title), h('small', null, String(all.length))));
        if (!items.length) list.append(h('li', null, h('span', null, '—'), h('span', null, 'Katalog nie podaje pozycji w tej sekcji.')));
        groupSa(r, items).forEach(([group, rows]) => {
          list.append(h('li', { class: 'nk-sa-group' }, h('span', null, group), h('small', null, String(rows.length))));
          rows.forEach(s => list.append(h('li', null, h('code', null, s.code), h('span', null, s.name))));
        });
        shown += items.length;
      });
      if (!shown && needle) list.append(h('li', null, h('span', null, '—'), h('span', null, 'Brak pozycji pasujących do wyszukiwania.')));
    };
    fill('');
    const saPanel = h('section', { class: 'nk-panel', 'aria-label': 'Wyposażenie fabryczne' },
      h('div', { class: 'nk-panel-head' }, h('h3', null, 'Wyposażenie fabryczne (' + total + ')'),
        h('button', { type: 'button', class: 'nk-btn nk-btn-primary', onclick: e => downloadPdf(r, e.currentTarget) }, 'POBIERZ SPECYFIKACJĘ PDF')),
      h('div', { class: 'nk-panel-body' },
        h('input', { type: 'search', class: 'nk-sa-search', placeholder: 'Szukaj po kodzie lub nazwie, np. 2TB, xDrive, ogrzewanie', 'aria-label': 'Szukaj w wyposażeniu', oninput: e => fill(e.target.value) }),
        list));
    const adv = h('ul', { class: 'nk-advice' });
    (r.advice || []).forEach(a => adv.append(h('li', { class: a.level === 'danger' ? 'is-danger' : (a.level === 'warning' ? 'is-warning' : '') },
      h('strong', null, a.title), h('p', null, a.text), a.link ? h('a', { href: a.link }, 'Więcej →') : null)));
    const advPanel = h('section', { class: 'nk-panel nk-advice-frame', 'aria-label': 'Bolączki i zalecenia' },
      h('div', { class: 'nk-panel-head' }, h('h3', null, 'Bolączki i zalecenia dla tego silnika / wyposażenia')),
      h('div', { class: 'nk-panel-body' }, adv));
    frag.append(h('div', { class: 'nk-vin-grid' }, saPanel, advPanel));
    if ((v.fluids || []).length) {
      frag.append(h('section', { class: 'nk-panel nk-fluids', 'aria-label': 'Ilość płynów' },
        h('div', { class: 'nk-panel-head' }, h('h3', null, 'Ilość płynów (' + v.fluids.length + ')')),
        h('div', { class: 'nk-panel-body' }, h('table', { class: 'nk-fluids-table' },
          h('thead', null, h('tr', null, h('th', { scope: 'col' }, 'Płyn / układ'), h('th', { scope: 'col' }, 'Ilość'))),
          h('tbody', null, v.fluids.map(f => h('tr', null, h('td', null, f.name), h('td', null, f.value))))),
          fluidNotes(v).map(n => h('p', { class: 'nk-muted nk-fluids-note' }, 'Uwagi katalogu: ' + n)))));
    }
    if ((v.campaigns || []).length) {
      frag.append(h('section', { class: 'nk-panel nk-fluids', 'aria-label': 'Akcje techniczne' },
        h('div', { class: 'nk-panel-head' }, h('h3', null, 'Akcje techniczne (' + v.campaigns.length + ')')),
        h('div', { class: 'nk-panel-body' }, h('ul', { class: 'nk-sa-list nk-campaigns' }, v.campaigns.map(c => h('li', null, h('code', null, c.code), h('span', null, c.name)))))));
    }

    // Wycena
    const quotesBox = h('div', { class: 'nk-quotes' });
    const modeBox = h('div', { class: 'nk-mode', role: 'group', 'aria-label': 'Tryb wyceny' });
    const setMode = m => { mode = m; $$('button', modeBox).forEach(b => b.setAttribute('aria-pressed', String(b.dataset.mode === m))); renderQuotes(r, quotesBox); };
    modeBox.append(
      h('button', { type: 'button', 'data-mode': 'fit', 'aria-pressed': 'true', onclick: () => setMode('fit') }, 'Części + Montaż w BIMMERKINGZ Żory'),
      h('button', { type: 'button', 'data-mode': 'parts', 'aria-pressed': 'false', onclick: () => setMode('parts') }, 'Sam zestaw części dobranych po VIN — wysyłka / odbiór'));
    frag.append(h('section', { 'aria-label': 'Wycena' }, h('span', { class: 'nk-eyebrow', style: 'margin-top:40px' }, 'Orientacyjna wycena'), h('h2', null, 'Wybierz tryb wyceny'), modeBox, quotesBox,
      h('p', { class: 'nk-disclaimer' }, 'Ceny brutto, orientacyjne widełki. Oryginał OE BMW — źródło: Bawaria Motors; zamiennik pierwszego montażu OEM (m.in. ZF, Iwis, INA, Mahle, Mann, Lemförder) — źródło: Auto Partner. „Cena na żywo” oznacza aktualną dostępność w katalogu; pozostałe wartości są szacunkiem serwisu. Ostateczny kosztorys potwierdzamy po weryfikacji VIN i — przy naprawach — po diagnostyce.')));
    resultBox.append(frag);
    mode = 'fit';
    renderQuotes(r, quotesBox);
    resultBox.querySelector('.nk-vin-head').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  function renderQuotes(r, box) {
    box.textContent = '';
    (r.quotes || []).forEach(q => {
      const labor = mode === 'fit' ? q.labor : 0;
      const col = (variant, title) => h('div', { class: 'nk-quote-col' },
        h('small', null, title),
        h('span', { class: 'nk-quote-price' }, pln(variant.min + labor) + ' – ' + pln(variant.max + labor)),
        h('span', { class: 'nk-tag' + (variant.live ? ' is-live' : '') }, variant.live ? 'Cena na żywo' : 'Szacunek serwisu'),
        variant.brands && variant.brands.length ? h('p', { class: 'nk-muted', style: 'margin:8px 0 0;font-size:.8rem' }, 'Producenci: ' + variant.brands.join(', ')) : null);
      const summary = [
        'Wycena z Dekodera VIN (bimmerkingz.pl)', 'VIN: ' + r.vin,
        'Auto: ' + [vehicleTitle(r.vehicle), r.vehicle.body, r.vehicle.engine_code].filter(Boolean).join(' · '),
        'Usługa: ' + q.name, 'Tryb: ' + (mode === 'fit' ? 'Części + montaż w BIMMERKINGZ Żory' : 'Sam zestaw części (wysyłka/odbiór)'),
        'Widełki OE: ' + pln(q.oe.min + labor) + '–' + pln(q.oe.max + labor) + ', OEM: ' + pln(q.oem.min + labor) + '–' + pln(q.oem.max + labor)
      ].join('\n');
      box.append(h('article', { class: 'nk-quote' },
        h('div', { class: 'nk-quote-head' }, h('h4', null, q.name), h('p', null, q.scope)),
        h('div', { class: 'nk-quote-cols' }, col(q.oe, 'Oryginał OE BMW (Bawaria Motors)'), col(q.oem, 'Zamiennik pierwszego montażu OEM (Auto Partner)')),
        h('div', { class: 'nk-quote-foot' },
          h('span', null, mode === 'fit' ? 'W cenie robocizna: ' + pln(q.labor) + (q.key === 'oil' || q.key === 'timing' ? ' · wpis AOS' : '') : 'Bez robocizny · wysyłka lub odbiór w Żorach'),
          h('a', { class: 'nk-btn nk-btn-primary', href: WA + encodeURIComponent(summary), target: '_blank', rel: 'noopener noreferrer' }, mode === 'fit' ? 'Umów montaż na WhatsApp' : 'Zamów zestaw na WhatsApp'))));
    });
  }

  /* ---------- PDF (jsPDF w przeglądarce, czcionka z polskimi znakami) ---------- */
  const loadScript = src => new Promise((res, rej) => { const s = document.createElement('script'); s.src = src; s.onload = res; s.onerror = rej; document.head.append(s); });
  const toBase64 = buf => { let s = ''; const b = new Uint8Array(buf); for (let i = 0; i < b.length; i += 0x8000) s += String.fromCharCode.apply(null, b.subarray(i, i + 0x8000)); return btoa(s); };
  let pdfReady = null;
  function ensurePdf() {
    if (!pdfReady) {
      pdfReady = (async () => {
        if (!window.jspdf) await loadScript('/assets/vendor/jspdf.umd.min.js');
        const [reg, bold] = await Promise.all(['/assets/vendor/pdf-sans-Regular.ttf', '/assets/vendor/pdf-sans-Bold.ttf'].map(u => fetch(u).then(r => r.arrayBuffer())));
        return { reg: toBase64(reg), bold: toBase64(bold) };
      })().catch(e => { pdfReady = null; throw e; });
    }
    return pdfReady;
  }

  async function downloadPdf(r, btn) {
    const label = btn.textContent;
    btn.disabled = true; btn.textContent = 'Generuję PDF…';
    try {
      const fonts = await ensurePdf();
      const { jsPDF } = window.jspdf;
      const doc = new jsPDF({ unit: 'mm', format: 'a4' });
      doc.addFileToVFS('Sans-Regular.ttf', fonts.reg); doc.addFont('Sans-Regular.ttf', 'Sans', 'normal');
      doc.addFileToVFS('Sans-Bold.ttf', fonts.bold); doc.addFont('Sans-Bold.ttf', 'Sans', 'bold');
      const W = 210, M = 16;
      let y = 0;
      const header = () => {
        doc.setFillColor(28, 28, 30); doc.rect(0, 0, W, 24, 'F');
        doc.setFillColor(28, 105, 212); doc.rect(0, 24, W, 1.2, 'F');
        doc.setTextColor(255, 255, 255); doc.setFont('Sans', 'bold'); doc.setFontSize(16); doc.text('BIMMERKINGZ', M, 14);
        doc.setFont('Sans', 'normal'); doc.setFontSize(8.5); doc.setTextColor(200, 200, 205);
        doc.text('Specjalistyczny Serwis BMW • Żory', M, 19.5);
        doc.text('ul. Folwarecka 44, 44-240 Żory • tel. 883 133 330 • bimmerkingz.pl', W - M, 19.5, { align: 'right' });
        y = 36;
      };
      const ensure = need => { if (y + need > 282) { footer(); doc.addPage(); header(); } };
      const footer = () => {
        doc.setFont('Sans', 'normal'); doc.setFontSize(7.5); doc.setTextColor(120, 120, 125);
        doc.text('Specyfikacja wygenerowana ' + new Date().toLocaleDateString('pl-PL') + ' z katalogu części BMW na podstawie numeru VIN. BMW jest znakiem towarowym BMW AG.', M, 288, { maxWidth: W - 2 * M - 22 });
        doc.text('Strona ' + doc.getNumberOfPages(), W - M, 290, { align: 'right' });
      };
      header();
      doc.setTextColor(28, 28, 30); doc.setFont('Sans', 'bold'); doc.setFontSize(18);
      doc.text('Specyfikacja pojazdu', M, y); y += 7;
      doc.setFont('Sans', 'normal'); doc.setFontSize(10); doc.setTextColor(91, 91, 96);
      doc.text('VIN: ' + (r.vehicle.vin || r.vin) + '   •   ' + vehicleTitle(r.vehicle) + (r.source === 'demo' ? '   •   DANE DEMO' : '   •   dane fabryczne z katalogu BMW'), M, y); y += 9;
      // Tabela danych
      const rows = specRows(r).filter(([, v]) => v);
      doc.setFontSize(9.5);
      rows.forEach(([k, v], i) => {
        ensure(8);
        if (i % 2 === 0) { doc.setFillColor(244, 244, 244); doc.rect(M, y - 4.6, W - 2 * M, 7, 'F'); }
        doc.setTextColor(91, 91, 96); doc.setFont('Sans', 'normal'); doc.text(k, M + 2, y);
        doc.setTextColor(28, 28, 30); doc.setFont('Sans', 'bold');
        doc.text(doc.splitTextToSize(String(v), 110)[0], M + 62, y);
        y += 7;
      });
      // Wyposażenie: opcje SA/FA, potem seryjne
      const sectionTitle = (title, n) => {
        y += 6; ensure(20);
        doc.setFont('Sans', 'bold'); doc.setFontSize(12); doc.setTextColor(28, 28, 30);
        doc.text(title + ' (' + n + ')', M, y); y += 3;
        doc.setDrawColor(28, 105, 212); doc.setLineWidth(.5); doc.line(M, y, M + 24, y); y += 6;
      };
      sections(r).forEach(([title, all]) => {
        sectionTitle(title, all.length);
        if (!all.length) { doc.setFont('Sans', 'normal'); doc.setFontSize(9); doc.text('Katalog nie podaje pozycji w tej sekcji.', M, y); y += 6; return; }
        groupSa(r, all).forEach(([group, rows]) => {
          ensure(16);
          doc.setFillColor(238, 243, 251); doc.rect(M, y - 4.4, W - 2 * M, 6.6, 'F');
          doc.setFont('Sans', 'bold'); doc.setFontSize(9); doc.setTextColor(18, 72, 153);
          doc.text(group.toUpperCase() + '  (' + rows.length + ')', M + 2, y); y += 6.4;
          rows.forEach(s => {
            doc.setFont('Sans', 'normal'); doc.setFontSize(9);
            const lines = doc.splitTextToSize(s.name || '', W - 2 * M - 26);
            ensure(lines.length * 4.6 + 1.5);
            doc.setFont('Sans', 'bold'); doc.setTextColor(28, 105, 212); doc.text(s.code, M + 2, y);
            doc.setFont('Sans', 'normal'); doc.setTextColor(28, 28, 30); doc.text(lines, M + 26, y);
            y += lines.length * 4.6 + 1.5;
          });
          y += 2;
        });
      });
      // Ilość płynów
      const fluids = r.vehicle.fluids || [];
      if (fluids.length) {
        sectionTitle('Ilość płynów', fluids.length);
        fluids.forEach((f, i) => {
          doc.setFont('Sans', 'normal'); doc.setFontSize(9);
          const nl = doc.splitTextToSize(f.name || '', 92), vl = doc.splitTextToSize(f.value || '', W - 2 * M - 100);
          const hgt = Math.max(nl.length, vl.length) * 4.4 + 2.6;
          ensure(hgt);
          if (i % 2 === 0) { doc.setFillColor(244, 244, 244); doc.rect(M, y - 4.4, W - 2 * M, hgt, 'F'); }
          doc.setTextColor(28, 28, 30); doc.text(nl, M + 2, y);
          doc.setFont('Sans', 'bold'); doc.text(vl, M + 98, y);
          y += hgt;
        });
        fluidNotes(r.vehicle).forEach(n => {
          doc.setFont('Sans', 'normal'); doc.setFontSize(8.5); doc.setTextColor(91, 91, 96);
          const nl = doc.splitTextToSize('Uwagi katalogu: ' + n, W - 2 * M);
          ensure(nl.length * 4 + 3); y += 2; doc.text(nl, M, y); y += nl.length * 4 + 1;
        });
      }
      const camps = r.vehicle.campaigns || [];
      if (camps.length) {
        sectionTitle('Akcje techniczne', camps.length);
        camps.forEach(c => {
          doc.setFont('Sans', 'normal'); doc.setFontSize(9);
          const lines = doc.splitTextToSize(c.name || '', W - 2 * M - 30);
          ensure(lines.length * 4.6 + 1.5);
          doc.setFont('Sans', 'bold'); doc.setTextColor(28, 105, 212); doc.text(c.code, M + 2, y);
          doc.setFont('Sans', 'normal'); doc.setTextColor(28, 28, 30); doc.text(lines, M + 30, y);
          y += lines.length * 4.6 + 1.5;
        });
      }
      // Zalecenia
      if ((r.advice || []).length) {
        y += 6; ensure(14);
        doc.setFont('Sans', 'bold'); doc.setFontSize(12); doc.setTextColor(28, 28, 30);
        doc.text('Bolączki i zalecenia serwisowe', M, y); y += 3; doc.line(M, y, M + 24, y); y += 6;
        r.advice.forEach(a => {
          doc.setFont('Sans', 'normal'); doc.setFontSize(9);
          const lines = doc.splitTextToSize(a.text, W - 2 * M - 4);
          ensure(lines.length * 4.4 + 9);
          doc.setFont('Sans', 'bold'); doc.setFontSize(9.5); doc.text(a.title, M, y); y += 5;
          doc.setFont('Sans', 'normal'); doc.setFontSize(9); doc.setTextColor(70, 70, 75); doc.text(lines, M, y);
          doc.setTextColor(28, 28, 30); y += lines.length * 4.4 + 3;
        });
      }
      ensure(18); y += 4;
      doc.setFillColor(28, 28, 30); doc.rect(M, y, W - 2 * M, 14, 'F');
      doc.setTextColor(255, 255, 255); doc.setFont('Sans', 'bold'); doc.setFontSize(10);
      doc.text('Wycena części OE/OEM, montaż i wpis do książki serwisowej BMW (AOS): 883 133 330', M + 5, y + 8.6);
      footer();
      doc.save('BIMMERKINGZ-specyfikacja-' + (r.vehicle.vin || r.vin) + '.pdf');
    } catch (e) {
      setMsg(vinMsg, 'Nie udało się wygenerować PDF. Spróbuj ponownie lub użyj drukowania strony (Ctrl+P).', 'error');
    } finally {
      btn.disabled = false; btn.textContent = label;
    }
  }

  /* ---------- Start ---------- */
  const preset = new URLSearchParams(location.search).get('vin');
  if (preset) vinInput.value = preset.toUpperCase().replace(/[^A-HJ-NPR-Z0-9]/g, '').slice(0, 17);
  BK.me().then(d => {
    renderUser(d.user || null);
    if (d.user && preset && VIN_OK.test(vinInput.value)) decode(vinInput.value);
  });
})();
