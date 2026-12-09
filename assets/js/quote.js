/* Quotation line editor + rate lookup (Caliship) */
document.addEventListener('DOMContentLoaded', function () {
  'use strict';
  const $ = (s, c) => (c || document).querySelector(s);
  const $$ = (s, c) => Array.from((c || document).querySelectorAll(s));
  const body = $('#lineBody'); if (!body) return;
  const tpl = $('#lineTpl');
  const APP = window.APP || { url: '/' };
  const fmt = (n) => (Number(n) || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const minMargin = parseFloat(body.getAttribute('data-min-margin') || '10');

  function recalc() {
    let buy = 0, sell = 0;
    $$('tr.q-line', body).forEach((tr) => {
      const q = parseFloat($('[name="l_qty[]"]', tr).value) || 0;
      const b = (parseFloat($('[name="l_buy[]"]', tr).value) || 0) * q;
      const s = (parseFloat($('[name="l_sell[]"]', tr).value) || 0) * q;
      $('.t-buy', tr).textContent = fmt(b); $('.t-sell', tr).textContent = fmt(s);
      const m = s - b; const mc = $('.t-margin', tr); mc.textContent = fmt(m); mc.className = 't-margin num ' + (m < 0 ? 'text-error' : '');
      buy += b; sell += s;
    });
    const m = sell - buy, p = sell > 0 ? m / sell * 100 : 0;
    $('#totBuy').textContent = fmt(buy); $('#totSell').textContent = fmt(sell); $('#totMargin').textContent = fmt(m);
    const pe = $('#totPct'); pe.textContent = p.toFixed(1) + '%';
    const box = $('#marginBox'); box.className = 'callout ' + (sell <= 0 ? '' : (m < 0 ? 'bad' : (p < minMargin ? 'warn' : 'good')));
    $('#marginMsg').textContent = sell <= 0 ? 'Add charges to see the margin.' : (m < 0 ? 'This quotation sells below cost.' : (p < minMargin ? 'Margin is below the ' + minMargin + '% target — manager approval will be needed before it can be sent.' : 'Margin is healthy.'));
  }

  function addLine(data) {
    const tr = tpl.content.firstElementChild.cloneNode(true);
    if (data) {
      $('[name="l_section[]"]', tr).value = data.section || 'freight';
      $('[name="l_code[]"]', tr).value = data.charge_code_id || '';
      $('[name="l_desc[]"]', tr).value = data.description || '';
      $('[name="l_basis[]"]', tr).value = data.basis || 'shipment';
      $('[name="l_qty[]"]', tr).value = data.qty != null ? data.qty : 1;
      $('[name="l_buy[]"]', tr).value = data.buy_unit != null ? data.buy_unit : '';
      $('[name="l_sell[]"]', tr).value = data.sell_unit != null ? data.sell_unit : '';
      if (data.fromRate) tr.setAttribute('data-from-rate', '1');
    }
    body.appendChild(tr); recalc(); return tr;
  }
  window.QuoteEditor = { addLine, recalc };

  body.addEventListener('input', (e) => { if (e.target.matches('input')) recalc(); });
  body.addEventListener('click', (e) => { const rm = e.target.closest('.rm-line'); if (rm) { rm.closest('tr').remove(); recalc(); } });
  body.addEventListener('change', (e) => {
    if (e.target.matches('[name="l_code[]"]')) {
      const opt = e.target.options[e.target.selectedIndex]; const tr = e.target.closest('tr'); const d = $('[name="l_desc[]"]', tr);
      if (opt && opt.value && !d.value) d.value = opt.getAttribute('data-name') || '';
      if (opt && opt.value) { $('[name="l_basis[]"]', tr).value = opt.getAttribute('data-basis') || 'shipment'; const cat = opt.getAttribute('data-cat'); const map = { freight: 'freight', origin: 'origin', destination: 'destination', customs: 'customs', transport: 'transport' }; $('[name="l_section[]"]', tr).value = map[cat] || 'other'; }
    }
  });
  $('#addLine').addEventListener('click', () => { const tr = addLine({ section: 'other', qty: 1 }); $('[name="l_code[]"]', tr).focus(); });

  // ---- cargo & chargeable weight ----------------------------------------------
  const f = (n) => $('[name="' + n + '"]');
  function cargoParams() {
    return new URLSearchParams({ mode: f('mode').value, type: f('shipment_type').value, kg: f('gross_kg').value || 0, cbm: f('volume_cbm').value || 0, containers: f('containers').value || 1, packages: f('packages').value || 1, customer_id: f('customer_id').value || '' });
  }
  function updateWeight() {
    const p = cargoParams(); p.set('action', 'weight');
    fetch(APP.url + 'api/rates.php?' + p).then((r) => r.json()).then((d) => { $('#chargeable').textContent = fmt(d.chargeable) + ' kg'; $('#volumetric').textContent = fmt(d.volumetric) + ' kg'; window.__chargeable = d.chargeable; }).catch(() => {});
  }
  ['gross_kg', 'volume_cbm', 'mode', 'shipment_type'].forEach((n) => f(n).addEventListener('input', updateWeight));

  // keep shipment type consistent with mode
  const typeMap = { sea: ['FCL', 'LCL'], air: ['AIR'], road: ['ROAD'] };
  function syncType() {
    const m = f('mode').value, sel = f('shipment_type'); const allowed = typeMap[m];
    Array.from(sel.options).forEach((o) => { o.hidden = o.disabled = allowed.indexOf(o.value) < 0; });
    if (allowed.indexOf(sel.value) < 0) sel.value = allowed[0];
    $('#contRow').style.display = sel.value === 'FCL' ? '' : 'none';
  }
  f('mode').addEventListener('change', () => { syncType(); updateWeight(); });
  f('shipment_type').addEventListener('change', () => { syncType(); updateWeight(); });
  syncType(); updateWeight();

  // ---- rate lookup --------------------------------------------------------------
  const resBox = $('#rateResults');
  function search() {
    if (!f('origin_port_id').value || !f('dest_port_id').value) { resBox.innerHTML = '<div class="callout">Choose the origin and destination first.</div>'; return; }
    const p = cargoParams(); p.set('action', 'search'); p.set('origin', f('origin_port_id').value); p.set('dest', f('dest_port_id').value); p.set('chargeable', window.__chargeable || 0);
    const eq = $('#equipSel'); if (f('shipment_type').value === 'FCL' && eq.value) p.set('equipment', eq.value); else if (f('shipment_type').value === 'LCL') p.set('equipment', 'LCL');
    resBox.innerHTML = '<div class="text-muted">Searching rates…</div>';
    fetch(APP.url + 'api/rates.php?' + p).then((r) => r.json()).then((d) => {
      if (!d.rates || !d.rates.length) { resBox.innerHTML = '<div class="callout warn">No valid rates found for this lane. You can still add the charges manually below.</div>'; return; }
      const cheapest = Math.min.apply(null, d.rates.map((x) => x.buy));
      resBox.innerHTML = '<table class="data-table"><thead><tr><th>Carrier</th><th>Equip.</th><th>Transit</th><th class="num">Buy</th><th class="num">Sell</th><th class="num">Margin</th><th></th></tr></thead><tbody>' + d.rates.map((x) =>
        '<tr><td class="strong">' + esc(x.carrier) + (x.buy === cheapest && d.rates.length > 1 ? ' <span class="badge badge-success">Lowest buy</span>' : '') + (x.agreement ? ' <span class="badge badge-info">Agreed rate</span>' : '') + '<div class="cell-sub">' + esc(x.service || '') + ' valid to ' + esc(x.valid_to) + '</div></td><td>' + esc(x.equipment) + '</td><td>' + (x.transit ? x.transit + ' d' : '—') + '</td>' +
        '<td class="num">' + x.currency + ' ' + fmt(x.buy) + '</td><td class="num strong">' + x.currency + ' ' + fmt(x.sell) + '</td><td class="num">' + x.margin_pct + '%</td><td class="actions"><button type="button" class="btn btn-primary btn-sm use-rate" data-id="' + x.id + '">Use this rate</button></td></tr>').join('') + '</tbody></table>';
    }).catch(() => { resBox.innerHTML = '<div class="callout bad">Could not load rates.</div>'; });
  }
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  function useRate(id) {
    const p = cargoParams(); p.set('action', 'lines'); p.set('rate_id', id); p.set('chargeable', window.__chargeable || 0);
    fetch(APP.url + 'api/rates.php?' + p).then((r) => r.json()).then((d) => {
      if (d.error) { alert(d.error); return; }
      $$('tr[data-from-rate]', body).forEach((tr) => tr.remove());
      d.lines.forEach((l) => addLine(Object.assign({ fromRate: true }, l)));
      f('rate_id').value = d.rate.id; f('carrier_id').value = d.rate.carrier_id; f('currency').value = d.rate.currency;
      if (d.rate.transit) f('transit_days').value = d.rate.transit;
      $('#rateChosen').innerHTML = '<span class="badge badge-success">Rate applied</span> ' + esc(d.rate.carrier) + ' · ' + esc(d.rate.equipment) + ' — charges below were filled in. Adjust anything you need.';
      resBox.innerHTML = ''; recalc();
    });
  }
  resBox.addEventListener('click', (e) => { const b = e.target.closest('.use-rate'); if (b) useRate(b.getAttribute('data-id')); });
  $('#findRates').addEventListener('click', search);
  const pre = parseInt(body.getAttribute('data-prefill-rate') || '0', 10); if (pre) useRate(pre);
  recalc();
});
