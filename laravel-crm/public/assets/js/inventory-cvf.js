// ---- CVF Inventory & Pricing: plot inventory + live cost-sheet/schedule preview ----
(function () {
  const { el, api, toast } = CRM;
  const money = (n) => '₹' + Number(n || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 });

  CRM.pages.cvfcalc = async function (view) {
    view.innerHTML = '';
    const tabs = el('div', { style: 'display:flex;gap:8px;margin-bottom:16px' });
    const body = el('div', { 'data-testid': 'cvf-body' });
    const mk = (key, label) => el('button', {
      class: 'btn btn--sm', 'data-testid': 'cvf-tab-' + key,
      onclick: () => { current = key; paint(); },
    }, label);
    let current = 'inventory';
    const tInv = mk('inventory', 'Inventory'); const tCalc = mk('calc', 'Cost Sheet Calculator');
    tabs.append(tInv, tCalc);
    view.append(tabs, body);
    const paint = () => {
      tInv.className = 'btn btn--sm' + (current === 'inventory' ? ' btn--primary' : '');
      tCalc.className = 'btn btn--sm' + (current === 'calc' ? ' btn--primary' : '');
      current === 'inventory' ? renderInventory(body) : renderCalc(body);
    };
    paint();
  };

  async function renderInventory(host) {
    host.innerHTML = ''; host.appendChild(el('div', { class: 'spinner' }));
    let res;
    try { res = await api.get('/cvf/plots'); } catch (e) { host.innerHTML = ''; host.appendChild(el('div', { class: 'empty' }, 'Failed to load inventory')); return; }
    host.innerHTML = '';

    const head = el('div', { style: 'display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px' },
      el('div', {}, el('b', {}, res.total + ' plots'), el('span', { style: 'color:var(--text-3);font-size:12px;margin-left:8px' }, 'Indicative net @ ₹' + res.default_rate + '/sft')),
      importControl());
    host.appendChild(head);

    const rows = [el('tr', {},
      ...['Farm #', 'Extent (sft)', 'Category', 'PLC', 'Club', 'Indicative Net Payable', 'Status'].map(h => el('th', { style: 'text-align:left;padding:8px;border-bottom:1px solid var(--border);font-size:12px;color:var(--text-3)' }, h)))];
    (res.plots || []).forEach(p => rows.push(el('tr', { 'data-testid': 'cvf-plot-' + p.farm_no },
      el('td', { style: 'padding:8px;font-weight:700' }, String(p.farm_no)),
      el('td', { style: 'padding:8px' }, p.extent_sft.toLocaleString('en-IN')),
      el('td', { style: 'padding:8px' }, p.category),
      el('td', { style: 'padding:8px' }, p.plc_label),
      el('td', { style: 'padding:8px' }, money(p.club_membership)),
      el('td', { style: 'padding:8px;font-weight:600' }, money(p.indicative_net_payable)),
      el('td', { style: 'padding:8px' }, el('span', { class: 'chip' }, p.status)))));
    host.appendChild(el('div', { style: 'overflow:auto;border:1px solid var(--border);border-radius:12px' },
      el('table', { style: 'width:100%;border-collapse:collapse;font-size:13px' }, ...rows)));
  }

  function importControl() {
    const file = el('input', { type: 'file', accept: '.xlsx,.xls,.csv', style: 'display:none', 'data-testid': 'cvf-import-file' });
    const btn = el('button', { class: 'btn btn--sm btn--primary', 'data-testid': 'cvf-import-btn', onclick: () => file.click() },
      el('i', { class: 'fa-solid fa-file-import' }), 'Import inventory');
    file.onchange = async () => {
      if (!file.files[0]) return;
      btn.disabled = true;
      const fd = new FormData(); fd.append('file', file.files[0]);
      try {
        const r = await fetch(CRM.API + '/plots/import', { method: 'POST', headers: { Authorization: 'Bearer ' + CRM.token() }, body: fd });
        const d = await r.json();
        if (!r.ok) throw new Error(d.message || 'Import failed');
        toast(`Imported: ${d.created} new, ${d.updated} updated`, 'success');
        renderInventory(document.querySelector('[data-testid="cvf-body"]'));
      } catch (e) { toast(e.message, 'error'); }
      btn.disabled = false; file.value = '';
    };
    return el('span', {}, btn, file);
  }

  async function renderCalc(host) {
    host.innerHTML = ''; host.appendChild(el('div', { class: 'spinner' }));
    let plots, plans;
    try {
      [plots, plans] = await Promise.all([api.get('/cvf/plots'), api.get('/payment-plans')]);
    } catch (e) { host.innerHTML = ''; host.appendChild(el('div', { class: 'empty' }, 'Failed to load')); return; }
    host.innerHTML = '';
    const planList = (plans.data || plans.plans || plans || []).filter(p => p.active !== false);
    const plotCat = {}; (plots.plots || []).forEach(p => { plotCat[p.id] = p.category; });

    const plotSel = el('select', { class: 'input', 'data-testid': 'cvf-calc-plot' },
      el('option', { value: '' }, 'Select a plot…'),
      ...(plots.plots || []).map(p => el('option', { value: p.id }, `Farm ${p.farm_no} · ${p.extent_sft} sft · ${p.category}`)));
    const rate = el('input', { class: 'input', type: 'number', value: plots.default_rate, 'data-testid': 'cvf-calc-rate' });
    const planSel = el('select', { class: 'input', 'data-testid': 'cvf-calc-plan' },
      el('option', { value: '' }, 'No schedule'),
      ...planList.map(p => el('option', { value: p.id }, p.name)));
    const disc = el('input', { class: 'input', type: 'number', value: 0, 'data-testid': 'cvf-calc-discount' });

    const field = (label, node) => el('div', { style: 'flex:1;min-width:150px' }, el('label', { style: 'font-size:11px;color:var(--text-3);display:block;margin-bottom:4px' }, label), node);
    const out = el('div', { 'data-testid': 'cvf-calc-out', style: 'margin-top:18px' });

    const run = async () => {
      if (!plotSel.value) { out.innerHTML = ''; return; }
      out.innerHTML = ''; out.appendChild(el('div', { class: 'spinner' }));
      try {
        const d = await api.post('/cost-sheet/preview', {
          plot_id: Number(plotSel.value), rate_per_sft: Number(rate.value) || undefined,
          payment_plan_id: planSel.value ? Number(planSel.value) : undefined,
          discount_pct: Number(disc.value) || 0, booking_date: new Date().toISOString().slice(0, 10),
        });
        renderResult(out, d);
      } catch (e) { out.innerHTML = ''; out.appendChild(el('div', { class: 'empty' }, e.message || 'Preview failed')); }
    };
    // Auto-select the payment plan matching the selected plot's category (7000/8000/10000).
    const autoPlan = () => {
      const cat = plotCat[plotSel.value];
      if (!cat) return;
      const match = planList.find(p => String(p.code || '').includes(cat) || String(p.name || '').includes(cat));
      if (match) planSel.value = match.id;
    };
    plotSel.addEventListener('change', () => { autoPlan(); run(); });
    [rate, planSel, disc].forEach(n => n.addEventListener('change', run));

    host.appendChild(el('div', { class: 'card', style: 'padding:16px' },
      el('div', { style: 'display:flex;gap:12px;flex-wrap:wrap' },
        field('Plot', plotSel), field('Rate / sft (₹)', rate), field('Payment plan', planSel), field('Discount %', disc)),
      out));
  }

  function renderResult(host, d) {
    host.innerHTML = '';
    const c = d.cost_sheet;
    const line = (l, a, gst) => el('tr', {},
      el('td', { style: 'padding:6px 8px' }, l),
      el('td', { style: 'padding:6px 8px;text-align:right' }, money(a)),
      el('td', { style: 'padding:6px 8px;text-align:right;color:var(--text-3)' }, gst ? money(gst) : '—'));

    const partA = el('table', { style: 'width:100%;border-collapse:collapse;font-size:13px;margin-bottom:14px' },
      el('tr', {}, el('th', { colspan: 3, style: 'text-align:left;padding:6px 8px;background:var(--surface-2)' }, 'Part A — Land Value')),
      line('Basic Sale Price (BSP)', c.part_a.bsp),
      line(`PLC (${c.inputs.plc_label})`, c.part_a.plc_amount),
      el('tr', { style: 'font-weight:700' }, el('td', { style: 'padding:6px 8px' }, 'Land Subtotal'), el('td', { style: 'padding:6px 8px;text-align:right' }, money(c.part_a.land_subtotal)), el('td', {})));

    const partBRows = c.part_b.map(i => line(i.label, i.amount, i.gst));
    const partB = el('table', { style: 'width:100%;border-collapse:collapse;font-size:13px;margin-bottom:14px' },
      el('tr', {}, el('th', { style: 'text-align:left;padding:6px 8px;background:var(--surface-2)' }, 'Part B — Charges'), el('th', { style: 'text-align:right;padding:6px 8px;background:var(--surface-2)' }, 'Amount'), el('th', { style: 'text-align:right;padding:6px 8px;background:var(--surface-2)' }, 'GST')),
      ...partBRows,
      el('tr', { style: 'font-weight:700' }, el('td', { style: 'padding:6px 8px' }, 'Charges Subtotal / GST'), el('td', { style: 'padding:6px 8px;text-align:right' }, money(c.other_charges_subtotal)), el('td', { style: 'padding:6px 8px;text-align:right' }, money(c.total_gst))));

    const totals = el('div', { style: 'display:flex;justify-content:flex-end;gap:24px;font-size:14px;padding:10px 8px;border-top:2px solid var(--border)' },
      el('div', {}, 'Net Payable: ', el('b', { 'data-testid': 'cvf-net' }, money(c.net_payable))),
      d.discount_pct ? el('div', {}, `Discount (${d.discount_pct}%): −` + money(d.discount_amount)) : null,
      el('div', { style: 'font-size:16px' }, 'Payable: ', el('b', { style: 'color:var(--primary)', 'data-testid': 'cvf-payable' }, money(d.payable))));

    host.append(partA, partB, totals);

    if (d.installments && d.installments.length) {
      const sRows = d.installments.map(i => el('tr', {},
        el('td', { style: 'padding:6px 8px' }, i.label),
        el('td', { style: 'padding:6px 8px;text-align:right' }, i.percentage + '%'),
        el('td', { style: 'padding:6px 8px;text-align:right;font-weight:600' }, money(i.amount)),
        el('td', { style: 'padding:6px 8px;color:var(--text-3)' }, i.due_date || '—')));
      host.appendChild(el('div', { style: 'margin-top:16px' },
        el('div', { class: 'section-title' }, 'Payment Schedule — ' + d.payment_plan.name),
        el('table', { 'data-testid': 'cvf-schedule', style: 'width:100%;border-collapse:collapse;font-size:13px' },
          el('tr', {}, ...['Milestone', '%', 'Amount', 'Due'].map(h => el('th', { style: 'text-align:left;padding:6px 8px;color:var(--text-3);font-size:12px' }, h))),
          ...sRows)));
    }
  }
})();
