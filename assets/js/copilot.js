/* Caliship AI — chat engine shared by the dock (every page) and the full-page assistant */
(function () {
  'use strict';
  const APP = window.APP, AI = window.CALISHIP_AI;
  if (!AI) return;
  const U = window.CalishipUI, esc = U.esc;
  const ico = (n) => '<i data-lucide="' + n + '"></i>';
  const icons = () => U.refreshIcons();
  const $ = (id) => document.getElementById(id);

  // ---- API ---------------------------------------------------------------
  async function api(file, body) {
    try {
      const r = await fetch(APP.url + 'api/ai/' + file, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': APP.csrf }, body: JSON.stringify(body) });
      const d = await r.json();
      if (d.error) U.toast(d.error, 'error');
      return d;
    } catch (e) { U.toast('Could not reach the server.', 'error'); return { error: 'offline' }; }
  }

  // ---- Words in three languages --------------------------------------------
  const T = {
    en: { hi: ['Good morning', 'Good afternoon', 'Good evening'], intro: 'Ask me about shipments, rates, documents, customs, transport, warehouse or money in English, Sinhala or Tamil. I show you exactly what I will do, and you approve it.', ph: 'Ask Caliship AI to find, explain, plan, prepare or create…', approve: 'Approve', reject: 'Reject', undo: 'Undo', open: 'Open', done: 'Done', failed: 'Failed', rejected: 'Rejected', undone: 'Undone', auto: 'Done automatically', wait: 'Waiting for your approval' },
    si: { hi: ['සුබ උදෑසනක්', 'සුබ දහවලක්', 'සුබ සන්ධ්‍යාවක්'], intro: 'නැව්ගත කිරීම්, ගාස්තු, ලේඛන, රේගුව, ප්‍රවාහනය, ගබඩා හෝ මුදල් ගැන සිංහලෙන්, දෙමළෙන් හෝ ඉංග්‍රීසියෙන් අසන්න. මා කරන දේ පෙන්වා ඔබේ අනුමැතිය ගන්නෙමි.', ph: 'Caliship AI වෙතින් අසන්න…', approve: 'අනුමත කරන්න', reject: 'ප්‍රතික්ෂේප', undo: 'අහෝසි කරන්න', open: 'විවෘත කරන්න', done: 'අවසන්', failed: 'අසාර්ථකයි', rejected: 'ප්‍රතික්ෂේප කළා', undone: 'අහෝසි කළා', auto: 'ස්වයංක්‍රීයව කළා', wait: 'ඔබේ අනුමැතිය බලාපොරොත්තුවෙන්' },
    ta: { hi: ['காலை வணக்கம்', 'மதிய வணக்கம்', 'மாலை வணக்கம்'], intro: 'சரக்கு அனுப்புதல், கட்டணங்கள், ஆவணங்கள், சுங்கம், போக்குவரத்து, கிடங்கு அல்லது பணம் பற்றி தமிழ், சிங்களம் அல்லது ஆங்கிலத்தில் கேளுங்கள். நான் செய்யப்போவதைக் காட்டுவேன்; நீங்கள் ஒப்புதல் அளிக்கலாம்.', ph: 'Caliship AI இடம் கேளுங்கள்…', approve: 'ஒப்புதல்', reject: 'நிராகரி', undo: 'மீளமை', open: 'திற', done: 'முடிந்தது', failed: 'தோல்வி', rejected: 'நிராகரிக்கப்பட்டது', undone: 'மீளமைக்கப்பட்டது', auto: 'தானாகச் செய்யப்பட்டது', wait: 'உங்கள் ஒப்புதலுக்காக' },
  };
  const t = () => T[AI.language] || T.en;
  const ASK = {
    owner: [['What needs attention today?', 'අද අවධානය අවශ්‍ය මොනවාටද?', 'இன்று கவனிக்க வேண்டியவை எவை?'], ['Which shipments are losing money?', 'පාඩු ලබන නැව්ගත කිරීම් මොනවාද?', 'எந்த சரக்குகள் நட்டத்தில் உள்ளன?'], ['Which containers are at risk of demurrage?', 'ඩිමරේජ් අවදානමේ ඇති බහාලුම්?', 'டெமரேஜ் அபாயத்தில் உள்ள கண்டெய்னர்கள்?'], ['Which customers have overdue invoices?', 'හිඟ ඉන්වොයිස් ඇති පාරිභෝගිකයන්?', 'நிலுவை விலைப்பட்டியல் உள்ள வாடிக்கையாளர்கள்?']],
    sales: [['ABC Furniture wants to ship one 40HC from Shanghai to Colombo. Prepare a proposal', 'ABC Furniture සඳහා Shanghai සිට Colombo දක්වා 40HC එකක යෝජනාවක් සකසන්න', 'ABC Furniture-க்கு Shanghai–Colombo 40HC முன்மொழிவு தயாரிக்கவும்'], ['Which quotations need follow-up?', 'පසු විපරම් අවශ්‍ය මිල ගණන්?', 'பின்தொடர வேண்டிய விலைப்புள்ளிகள்?'], ['Compare rates from Shanghai to Colombo', 'Shanghai සිට Colombo ගාස්තු සසඳන්න', 'Shanghai–Colombo கட்டணங்களை ஒப்பிடுங்கள்'], ['Which customers are shipping less than before?', 'අඩුවෙන් නැව්ගත කරන පාරිභෝගිකයන්?', 'குறைவாக அனுப்பும் வாடிக்கையாளர்கள்?']],
    ops: [['What needs attention today?', 'අද අවධානය අවශ්‍ය මොනවාටද?', 'இன்று கவனிக்க வேண்டியவை எவை?'], ['Which shipments are delayed, and why?', 'ප්‍රමාද නැව්ගත කිරීම් සහ හේතු?', 'தாமதமான சரக்குகள், காரணம் என்ன?'], ['Which containers are at risk of demurrage?', 'ඩිමරේජ් අවදානමේ ඇති බහාලුම්?', 'டெமரேஜ் அபாயத்தில் உள்ள கண்டெய்னர்கள்?'], ['Which jobs are missing documents?', 'ලේඛන අඩු රැකියා?', 'ஆவணங்கள் இல்லாத வேலைகள்?']],
    docs: [['Which jobs are missing documents?', 'ලේඛන අඩු රැකියා?', 'ஆவணங்கள் இல்லாத வேலைகள்?'], ['Which customs clearances are stuck?', 'හිරවී ඇති රේගු නිෂ්කාශන?', 'தேங்கியுள்ள சுங்க அனுமதிகள்?'], ['Show shipments arriving this week', 'මේ සතියේ ළඟාවන නැව්ගත කිරීම්', 'இந்த வாரம் வரும் சரக்குகள்'], ['What needs attention today?', 'අද අවධානය අවශ්‍ය මොනවාටද?', 'இன்று கவனிக்க வேண்டியவை எவை?']],
    transport: [['Which deliveries need to be scheduled?', 'සැලසුම් කළ යුතු බෙදාහැරීම්?', 'திட்டமிட வேண்டிய விநியோகங்கள்?'], ['Show today’s trips and free vehicles', 'අද ගමන් සහ නිදහස් වාහන', 'இன்றைய பயணங்கள், காலி வாகனங்கள்'], ['What cargo is in the warehouse?', 'ගබඩාවේ ඇති භාණ්ඩ?', 'கிடங்கில் உள்ள சரக்கு?'], ['Which containers are at risk of demurrage?', 'ඩිමරේජ් අවදානමේ ඇති බහාලුම්?', 'டெமரேஜ் அபாயத்தில் உள்ள கண்டெய்னர்கள்?']],
    finance: [['Which customers have overdue invoices?', 'හිඟ ඉන්වොයිස් ඇති පාරිභෝගිකයන්?', 'நிலுவை விலைப்பட்டியல் உள்ள வாடிக்கையாளர்கள்?'], ['What work is delivered but not invoiced?', 'බෙදා දුන් නමුත් ඉන්වොයිස් නොකළ වැඩ?', 'வழங்கப்பட்டும் விலைப்பட்டியல் இடாத வேலைகள்?'], ['Why did our profit change this month?', 'මේ මාසයේ ලාභය වෙනස් වූයේ ඇයි?', 'இம்மாத லாபம் ஏன் மாறியது?'], ['Which supplier bills are above the expected cost?', 'අපේක්ෂිත මිල ඉක්මවූ සැපයුම් බිල්පත්?', 'எதிர்பார்த்ததை மீறிய வழங்குநர் பில்கள்?']],
    customer: [['Where are my shipments?', 'මගේ නැව්ගත කිරීම් කොහෙද?', 'என் சரக்குகள் எங்கே?'], ['Show my unpaid invoices', 'ගෙවා නැති ඉන්වොයිස්', 'செலுத்தாத விலைப்பட்டியல்கள்'], ['I need a quote from Guangzhou to Colombo', 'Guangzhou සිට Colombo මිල ගණනක් අවශ්‍යයි', 'Guangzhou–Colombo விலைப்புள்ளி வேண்டும்'], ['I have a question about a delivery', 'බෙදාහැරීමක් ගැන ප්‍රශ්නයක්', 'ஒரு விநியோகம் பற்றி கேள்வி']],
  };
  const LI = { en: 0, auto: 0, si: 1, ta: 2 };
  const examples = () => (ASK[AI.group] || ASK.ops).map((x) => x[LI[AI.language] || 0]);
  function welcome() {
    const h = new Date().getHours();
    return '<div class="cp-welcome"><div class="big-orb">' + ico('sparkles') + '</div><h2>' + esc(t().hi[h < 12 ? 0 : h < 17 ? 1 : 2]) + ', ' + esc(AI.firstName) + '</h2><p>' + esc(t().intro) + '</p><div class="cp-examples">' + examples().map((e) => '<button type="button" data-ask="' + esc(e) + '">' + esc(e) + '</button>').join('') + '</div></div>';
  }

  // ---- Safe markdown (everything is escaped before any tag is added) ----------
  function inline(s) {
    const keep = [];
    s = esc(s).replace(/`([^`]+)`/g, (m, c) => { keep.push('<code>' + c + '</code>'); return '\u0000' + (keep.length - 1) + '\u0000'; });
    s = s.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, (m, txt, url) => {
      if (/^https?:\/\//i.test(url)) return '<a href="' + url + '" target="_blank" rel="noopener noreferrer">' + txt + '</a>';
      if (/^\/(?!\/)/.test(url)) return '<a href="' + esc(APP.url.replace(/\/$/, '')) + url + '">' + txt + '</a>';
      return txt;
    });
    s = s.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>').replace(/(^|[\s(])[*_]([^*_\n]+)[*_](?=[\s).,!?:;]|$)/g, '$1<em>$2</em>');
    return s.replace(/\u0000(\d+)\u0000/g, (m, i) => keep[+i]);
  }
  function md(src) {
    const L = String(src || '').replace(/\r/g, '').split('\n'); let h = '', i = 0;
    const cells = (l) => l.trim().replace(/^\||\|$/g, '').split('|').map((c) => c.trim());
    while (i < L.length) {
      const l = L[i];
      if (!l.trim()) { i++; continue; }
      if (/^```/.test(l)) { let c = ''; i++; while (i < L.length && !/^```/.test(L[i])) c += L[i++] + '\n'; i++; h += '<pre>' + esc(c) + '</pre>'; continue; }
      if (/^\s*\|/.test(l) && i + 1 < L.length && /^\s*\|?[\s:|-]+\|?\s*$/.test(L[i + 1]) && L[i + 1].includes('-')) {
        const head = cells(l); i += 2; let rows = '';
        while (i < L.length && /^\s*\|/.test(L[i])) { rows += '<tr>' + cells(L[i]).map((c) => '<td' + (/^(Rs\.?\s*)?-?[\d,]+(\.\d+)?%?$/.test(c) ? ' class="n"' : '') + '>' + inline(c) + '</td>').join('') + '</tr>'; i++; }
        h += '<div class="tw"><table><thead><tr>' + head.map((c) => '<th>' + inline(c) + '</th>').join('') + '</tr></thead><tbody>' + rows + '</tbody></table></div>'; continue;
      }
      const hd = l.match(/^#{1,4}\s+(.*)/); if (hd) { h += '<h4>' + inline(hd[1]) + '</h4>'; i++; continue; }
      if (/^\s*([-*•]|\d+[.)])\s+/.test(l)) {
        const ol = /^\s*\d/.test(l); h += ol ? '<ol>' : '<ul>';
        while (i < L.length && /^\s*([-*•]|\d+[.)])\s+/.test(L[i])) { h += '<li>' + inline(L[i].replace(/^\s*([-*•]|\d+[.)])\s+/, '')) + '</li>'; i++; }
        h += ol ? '</ol>' : '</ul>'; continue;
      }
      if (/^\s*(---|\*\*\*)\s*$/.test(l)) { i++; continue; }
      let p = inline(l); i++;
      while (i < L.length && L[i].trim() && !/^\s*(\||[-*•]\s|\d+[.)]\s|#{1,4}\s|```)/.test(L[i])) p += '<br>' + inline(L[i++]);
      h += '<p>' + p + '</p>';
    }
    return h;
  }

  // ---- Action cards ---------------------------------------------------------
  function card(c) {
    const s = c.status, st = s === 'done' ? (c.auto ? t().auto : t().done) : s === 'failed' ? t().failed : s === 'rejected' ? t().rejected : s === 'undone' ? t().undone : t().wait;
    let b = '';
    if (c.rows && c.rows.length) b += '<dl>' + c.rows.map((r) => '<dt>' + esc(r[0]) + '</dt><dd>' + esc(r[1]) + '</dd>').join('') + '</dl>';
    if (c.table && c.table.rows.length) b += '<div class="md"><div class="tw"><table><thead><tr>' + c.table.head.map((x) => '<th>' + esc(x) + '</th>').join('') + '</tr></thead><tbody>' + c.table.rows.map((r) => '<tr>' + r.map((x) => '<td>' + esc(x) + '</td>').join('') + '</tr>').join('') + '</tbody></table></div></div>';
    (c.warnings || []).forEach((w) => { b += '<div class="cp-warn">⚠ ' + esc(w) + '</div>'; });
    let f = '';
    if (s === 'pending') f = '<button class="btn btn-primary btn-sm" type="button" data-act="approve">' + ico('check') + esc(t().approve) + '</button><button class="btn btn-secondary btn-sm" type="button" data-act="reject">' + esc(t().reject) + '</button>';
    else f = (c.message ? '<span class="msg">' + esc(c.message) + '</span>' : '') + (c.link ? '<a class="btn btn-secondary btn-sm" href="' + esc(c.link) + '">' + esc(t().open) + '</a>' : '') + (c.can_undo ? '<button class="btn btn-ghost btn-sm" type="button" data-act="undo">' + esc(t().undo) + '</button>' : '');
    return '<div class="cp-card ' + esc(s) + '" data-card="' + (+c.id) + '"><div class="cp-card-h"><span class="cp-orb" style="width:30px;height:30px">' + ico(c.icon || 'sparkles') + '</span><div class="t">' + esc(c.title) + '<div class="s">' + esc(c.agent) + ' · ' + esc(st) + '</div></div></div>' + (b ? '<div class="cp-card-b">' + b + '</div>' : '') + (f ? '<div class="cp-card-f"' + (b ? '' : ' style="padding-top:12px"') + '>' + f + '</div>' : '') + '</div>';
  }
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-act]'); if (!btn) return;
    const el = btn.closest('[data-card]'); if (!el) return;
    el.querySelectorAll('button').forEach((b) => { b.disabled = true; });
    const r = await api('action.php', { op: btn.dataset.act, id: +el.dataset.card });
    if (r.card) {
      document.querySelectorAll('[data-card="' + el.dataset.card + '"]').forEach((x) => { x.outerHTML = card(r.card); }); icons();
      if (r.result && r.result.status === 'done') U.toast(r.result.message);
      document.dispatchEvent(new CustomEvent('caliship:action', { detail: r.card }));
    } else el.querySelectorAll('button').forEach((b) => { b.disabled = false; });
  });

  // ---- Voice typing (browser speech recognition) -----------------------------
  const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
  let rec = null;
  const Voice = {
    active: () => !!rec,
    stop: () => { if (rec) rec.stop(); },
    start(chat) {
      if (rec) return rec.stop();
      if (!SR) return U.toast('Voice typing needs Chrome or Edge.', 'error');
      const input = chat.o.input, btn = chat.o.form.querySelector('[data-voice]'), base = input.value ? input.value + ' ' : '';
      rec = new SR(); rec.lang = { si: 'si-LK', ta: 'ta-LK' }[AI.language] || 'en-GB'; rec.interimResults = true; rec.continuous = true;
      rec.onresult = (e) => { input.value = base + Array.from(e.results).map((r) => r[0].transcript).join(''); input.dispatchEvent(new Event('input')); };
      rec.onerror = (e) => { if (e.error === 'not-allowed') U.toast('Allow microphone access to use voice typing.', 'error'); };
      rec.onend = () => { rec = null; btn.classList.remove('rec'); input.focus(); };
      btn.classList.add('rec'); rec.start();
    },
  };

  // ---- Chat ------------------------------------------------------------------
  function Chat(o) {
    const me = { conv: null, busy: false }; let file = null, ctrl = null;
    const scroll = () => { o.scroller.scrollTop = o.scroller.scrollHeight; };
    const nearEnd = () => o.scroller.scrollHeight - o.scroller.scrollTop - o.scroller.clientHeight < 140;
    const stepHtml = (s) => '<span class="cp-step">' + ico(s.icon || 'check') + '<b>' + esc(s.agent) + '</b>' + (s.text ? ' ' + esc(s.text) : '') + '</span>';
    function addUser(text) { const d = document.createElement('div'); d.className = 'cp-msg user'; d.innerHTML = '<div class="bubble">' + esc(text) + '</div>'; o.body.appendChild(d); return d; }
    function addAi() { const d = document.createElement('div'); d.className = 'cp-msg ai'; d.innerHTML = '<span class="cp-orb">' + ico('sparkles') + '</span><div class="body"><div class="cp-steps"></div><div class="md"></div><div class="cards"></div></div>'; o.body.appendChild(d); icons(); return { el: d, steps: d.querySelector('.cp-steps'), md: d.querySelector('.md'), cards: d.querySelector('.cards') }; }
    function doneSteps(box, steps) { const seen = {}; box.className = 'cp-steps done'; box.innerHTML = steps.filter((s) => !seen[s.agent] && (seen[s.agent] = 1)).map((s) => stepHtml({ agent: s.agent, icon: 'check' })).join(''); icons(); }
    const endVoice = () => { if (Voice.active()) Voice.stop(); };
    me.o = o; me.addUser = addUser; me.addAi = addAi;
    me.adopt = (id, title) => { const isNew = !me.conv; me.conv = { id, title, pinned: me.conv ? me.conv.pinned : false }; if (o.onConv) o.onConv(me.conv, isNew); };
    me.reset = () => { endVoice(); if (ctrl) ctrl.abort(); me.conv = null; o.body.innerHTML = welcome(); icons(); if (o.onConv) o.onConv(null); o.input.focus({ preventScroll: true }); };
    me.load = (id) => (me.loading = open_(id));
    const open_ = async (id) => {
      endVoice();
      const r = await api('conversations.php', { op: 'get', id }); if (r.error) { me.reset(); return; }
      me.conv = { id: r.id, title: r.title, pinned: r.pinned }; o.body.innerHTML = '';
      r.messages.forEach((m) => { if (m.role === 'user') return addUser(m.content); const a = addAi(); a.md.innerHTML = md(m.content); doneSteps(a.steps, m.steps || []); a.cards.innerHTML = (m.actions || []).map(card).join(''); });
      if (!r.messages.length) o.body.innerHTML = welcome();
      icons(); scroll(); if (o.onConv) o.onConv(me.conv);
    };
    me.ask = async (text) => {
      text = (text || '').trim(); if (!text || me.busy) return;
      endVoice();
      me.busy = true; if (o.onOpen) o.onOpen();
      if (o.body.querySelector('.cp-welcome')) o.body.innerHTML = '';
      addUser(text + (file ? '\n\n📎 ' + file.name : ''));
      const a = addAi(); a.md.innerHTML = '<span class="cp-dots"><i></i><i></i><i></i></span>'; scroll();
      const fd = new FormData(); fd.append('message', text); fd.append('page', location.pathname.replace(AI.base, '') + location.search); if (me.conv) fd.append('conversation_id', me.conv.id); if (file) fd.append('file', file);
      setFile(null); setBusy(true);
      let buf = '', full = '', steps = [], raf = 0; ctrl = new AbortController();
      const paint = () => { raf = 0; const stick = nearEnd(); a.md.innerHTML = md(full); if (stick) scroll(); };
      const on = (type, d) => {
        if (type === 'conv') { const isNew = !me.conv; me.conv = { id: d.id, title: d.title, pinned: me.conv ? me.conv.pinned : false }; if (o.onConv) o.onConv(me.conv, isNew); }
        else if (type === 'text') { full += d; if (!raf) raf = requestAnimationFrame(paint); }
        else if (type === 'step') { steps.push(d); a.steps.insertAdjacentHTML('beforeend', stepHtml(d)); icons(); if (nearEnd()) scroll(); }
        else if (type === 'action') { a.cards.insertAdjacentHTML('beforeend', card(d)); icons(); scroll(); }
        else if (type === 'error') { full += (full ? '\n\n' : '') + '⚠️ ' + d.message; paint(); }
      };
      try {
        const r = await fetch(APP.url + 'api/ai/chat.php', { method: 'POST', headers: { 'X-CSRF': APP.csrf }, body: fd, signal: ctrl.signal });
        if (!r.ok || !/event-stream/.test(r.headers.get('content-type') || '')) { const d = await r.json().catch(() => ({})); throw new Error(d.error || 'The copilot could not answer. Please try again.'); }
        const rd = r.body.getReader(), dec = new TextDecoder();
        for (;;) {
          const { value, done } = await rd.read(); if (done) break;
          buf += dec.decode(value, { stream: true }); let p;
          while ((p = buf.indexOf('\n\n')) >= 0) { const ev = buf.slice(0, p); buf = buf.slice(p + 2); const ty = (ev.match(/^event: (.*)$/m) || [])[1], da = (ev.match(/^data: (.*)$/m) || [])[1]; if (ty && da) on(ty, JSON.parse(da)); }
        }
      } catch (e) { if (e.name !== 'AbortError') { full += (full ? '\n\n' : '') + '⚠️ ' + e.message; } else full += '\n\n_Stopped._'; }
      if (raf) cancelAnimationFrame(raf);
      paint(); doneSteps(a.steps, steps); me.busy = false; ctrl = null; setBusy(false);
    };
    me.refresh = () => { if (o.body.querySelector('.cp-welcome')) { o.body.innerHTML = welcome(); icons(); } o.input.placeholder = t().ph; };
    function setBusy(b) { o.send.innerHTML = ico(b ? 'square' : 'arrow-up'); o.send.setAttribute('aria-label', b ? 'Stop' : 'Send'); icons(); }
    function setFile(f) { file = f; let el = o.form.parentElement.querySelector('.cp-file'); if (el) el.remove(); if (f) { el = document.createElement('div'); el.className = 'cp-file'; el.innerHTML = '📎 ' + esc(f.name) + ' <button type="button" aria-label="Remove file">&times;</button>'; el.querySelector('button').onclick = () => setFile(null); o.form.parentElement.prepend(el); } }
    const fit = () => { o.input.style.height = 'auto'; o.input.style.height = Math.min(130, o.input.scrollHeight) + 'px'; };
    o.form.addEventListener('submit', (e) => { e.preventDefault(); e.stopPropagation(); if (me.busy) { if (ctrl) ctrl.abort(); return; } const v = o.input.value; o.input.value = ''; fit(); me.ask(v); });
    o.input.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); o.form.requestSubmit(); } });
    o.input.addEventListener('input', fit);
    o.body.addEventListener('click', (e) => { const b = e.target.closest('[data-ask]'); if (b) me.ask(b.dataset.ask); });
    const fi = o.form.querySelector('input[type=file]'); o.form.querySelector('[data-file]').addEventListener('click', () => fi.click()); fi.addEventListener('change', () => { if (fi.files[0]) { setFile(fi.files[0]); o.input.focus(); } fi.value = ''; });
    o.form.querySelector('[data-voice]').addEventListener('click', () => Voice.start(me));
    o.input.placeholder = t().ph;
    return me;
  }

  // ---- Menus (autonomy and language) --------------------------------------------
  const LABEL = { ask: 'Asks before acting', safe: 'Does safe tasks itself', trusted: 'Does routine tasks itself' }, ORDER = ['ask', 'safe', 'trusted'];
  function menuHtml(right) {
    return '<button type="button" class="cp-agent-btn" data-menu aria-haspopup="true"><span class="cp-pill">AGENT</span><span class="lbl" data-autolabel></span>' + ico('chevron-down') + '</button><div class="cp-menu-list ' + (right ? 'right' : '') + '" hidden><div class="eyebrow">When I ask it to do something</div>'
      + '<button type="button" data-pref="autonomy" data-v="ask"><strong>Ask me first</strong><small>Shows a preview of every change to approve</small></button><button type="button" data-pref="autonomy" data-v="safe"><strong>Do safe tasks automatically</strong><small>Tasks and message drafts, with Undo</small></button><button type="button" data-pref="autonomy" data-v="trusted"><strong>Also do routine tasks</strong><small>Draft quotes, documents and trips. Sensitive changes always ask.</small></button>'
      + '<div class="eyebrow">Reply language</div><button type="button" class="row" data-pref="language" data-v="auto"><strong>Same as my message</strong></button><button type="button" class="row" data-pref="language" data-v="en"><strong>English</strong></button><button type="button" class="row" data-pref="language" data-v="si"><strong>සිංහල</strong></button><button type="button" class="row" data-pref="language" data-v="ta"><strong>தமிழ்</strong></button></div>';
  }
  function paintPrefs() {
    document.querySelectorAll('[data-autolabel]').forEach((e) => { e.textContent = LABEL[AI.autonomy]; });
    document.querySelectorAll('[data-pref]').forEach((b) => { b.classList.toggle('on', AI[b.dataset.pref] === b.dataset.v); if (b.dataset.pref === 'autonomy') b.disabled = ORDER.indexOf(b.dataset.v) > ORDER.indexOf(AI.max); });
  }
  document.addEventListener('click', async (e) => {
    const m = e.target.closest('[data-menu]');
    document.querySelectorAll('.cp-menu-list').forEach((l) => { if (!m || l !== m.parentElement.querySelector('.cp-menu-list')) l.hidden = true; });
    if (m) { const l = m.parentElement.querySelector('.cp-menu-list'); l.hidden = !l.hidden; return; }
    const p = e.target.closest('[data-pref]');
    if (p) { const r = await api('conversations.php', { op: 'pref', key: p.dataset.pref, value: p.dataset.v }); if (r.ok) { AI.autonomy = r.autonomy; AI.language = r.language; paintPrefs(); chats.forEach((c) => c.refresh()); } }
  });
  const chats = [];

  // ---- Dock -----------------------------------------------------------------------
  const dock = $('cpDock');
  if (dock) {
    const panel = $('cpPanel'), KEY = 'caliship_dock_' + AI.userId; let loaded = false, st = {};
    try { st = JSON.parse(sessionStorage.getItem(KEY)) || {}; } catch (e) { /* ignore */ }
    const save = () => { try { sessionStorage.setItem(KEY, JSON.stringify(st)); } catch (e) { /* ignore */ } };
    const chat = Chat({ body: $('cpBody'), scroller: $('cpBody'), form: $('cpForm'), input: $('cpInput'), send: $('cpSend'), onOpen: () => open(true), onConv: (c) => { st.conv = c ? c.id : null; save(); } });
    chats.push(chat);
    $('cpMenu').innerHTML = menuHtml(false);
    function open(on) {
      if (!on && Voice.active()) Voice.stop();
      dock.classList.toggle('open', on); panel.hidden = !on; st.open = on; save();
      if (on && !loaded && !chat.busy) { loaded = true; if (st.conv) chat.load(st.conv); else { $('cpBody').innerHTML = welcome(); icons(); } }
      loaded = loaded || on;
    }
    $('cpInput').addEventListener('focus', () => { if (panel.hidden) open(true); });
    $('cpClose').addEventListener('click', () => open(false));
    $('cpNew').addEventListener('click', () => chat.reset());
    $('cpExpand').addEventListener('click', () => { location.href = APP.url + 'ai/assistant.php' + (chat.conv ? '?c=' + chat.conv.id : ''); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !panel.hidden ) open(false); if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); open(true); $('cpInput').focus(); } });
    document.addEventListener('mousedown', (e) => { if (!panel.hidden && !chat.busy && !(Voice.active()) && !e.target.closest('.cp-dock, .modal-overlay, .flash-stack, [data-copilot-ask]')) open(false); });
    document.addEventListener('click', (e) => { const b = e.target.closest('[data-copilot-ask]'); if (b) { e.preventDefault(); open(true); chat.ask(b.dataset.copilotAsk); } });
    // Reopen on the next page only when the user followed a link from inside the panel.
    panel.addEventListener('click', (e) => { if (e.target.closest('a[href]')) { st.follow = true; save(); } });
    if (st.follow) { st.follow = false; open(true); }
  }

  // ---- Full page assistant ------------------------------------------------------------
  const shell = $('asShell');
  if (shell) {
    let convs = [];
    $('asMenu').innerHTML = menuHtml(true);
    const chat = Chat({ body: $('asBody'), scroller: $('asThread'), form: $('asForm'), input: $('asInput'), send: $('asSend'), onConv: (c, isNew) => { $('asTitle').textContent = c ? c.title : 'New chat'; $('asMore').disabled = !c; history.replaceState(null, '', c ? '?c=' + c.id : location.pathname); if (isNew || (c && !convs.some((x) => x.id === c.id))) list(); else paint(); } });
    chats.push(chat);
    const group = (c) => { if (c.pinned) return 'Pinned'; const d = Math.floor((new Date(new Date().toDateString()) - new Date(new Date(c.updated_at.replace(' ', 'T')).toDateString())) / 864e5); return d <= 0 ? 'Today' : d === 1 ? 'Yesterday' : d < 7 ? 'Previous 7 days' : d < 30 ? 'Previous 30 days' : 'Older'; };
    function paint() {
      let g = '', h = ''; convs.forEach((c) => { const x = group(c); if (x !== g) { g = x; h += '<div class="as-group">' + x + '</div>'; } h += '<a class="as-item' + (chat.conv && chat.conv.id === c.id ? ' active' : '') + '" href="?c=' + c.id + '" data-id="' + c.id + '" title="' + esc(c.title) + '">' + (c.pinned ? ico('pin') : '') + '<span>' + esc(c.title) + '</span></a>'; });
      $('asList').innerHTML = h || '<div class="as-empty">' + ($('asSearch').value ? 'No chats match.' : 'Your chats will appear here.') + '</div>'; icons();
    }
    async function list() { const r = await api('conversations.php', { op: 'list', q: $('asSearch').value.trim() }); if (r.conversations) { convs = r.conversations; paint(); } }
    const mobile = () => innerWidth <= 1024, side = (on) => shell.classList.toggle(mobile() ? 'side-open' : 'side-collapsed', mobile() ? on : !on);
    $('asSideBtn').onclick = () => side(mobile() ? true : shell.classList.contains('side-collapsed')); $('asScrim').onclick = () => side(false);
    $('asNew').onclick = () => { chat.reset(); paint(); if (mobile()) side(false); };
    $('asList').addEventListener('click', (e) => { const a = e.target.closest('.as-item'); if (a) { e.preventDefault(); if (!chat.busy) chat.load(+a.dataset.id); if (mobile()) side(false); } });
    let tm; $('asSearch').addEventListener('input', () => { clearTimeout(tm); tm = setTimeout(list, 220); });
    $('asRename').onclick = async () => { const n = prompt('Rename chat', chat.conv.title); if (n && n.trim()) { await api('conversations.php', { op: 'rename', id: chat.conv.id, title: n.trim() }); chat.conv.title = n.trim(); $('asTitle').textContent = n.trim(); list(); } };
    $('asPin').onclick = async () => { const c = convs.find((x) => x.id === chat.conv.id); await api('conversations.php', { op: 'pin', id: chat.conv.id, pinned: !(c && c.pinned) }); list(); };
    $('asDelete').onclick = async () => { if (confirm('Delete this chat? Anything already done in the ERP stays done.')) { await api('conversations.php', { op: 'delete', id: chat.conv.id }); chat.reset(); list(); } };
    $('asForget').onclick = async () => { if (confirm('Forget what the copilot remembers about you? Your chat history stays.')) { const r = await api('conversations.php', { op: 'forget' }); if (r.ok) U.toast(r.message); } };
    const q = new URLSearchParams(location.search); list();
    if (+q.get('c')) chat.load(+q.get('c')); else { chat.reset(); if (q.get('ask')) chat.ask(q.get('ask')); }
  }
  paintPrefs(); icons();

  // ---- Background agents: refresh alerts quietly, at most once every 10 minutes per browser -------
  try { const k = 'caliship_tick', last = +localStorage.getItem(k) || 0; if (Date.now() - last > 600000) { localStorage.setItem(k, Date.now()); setTimeout(() => fetch(APP.url + 'api/ai/alerts.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': APP.csrf }, body: '{}' }).catch(() => {}), 2500); } } catch (e) { /* ignore */ }
  window.CalishipAI = { api, card, md, icons, ico };
})();
