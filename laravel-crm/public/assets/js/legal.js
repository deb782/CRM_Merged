// ---- Legal Documents queue (Section 14b): dispatch document pack to customers ----
(function () {
  const { el, api, toast } = CRM;

  CRM.pages.legal = async function (view) {
    view.innerHTML = '';
    view.appendChild(el('div', { class: 'spinner' }));
    let list = [];
    try {
      const res = await api.get('/legal/bookings');
      list = res.data || res.bookings || [];
    } catch (e) {
      view.innerHTML = '';
      view.appendChild(el('div', { class: 'empty', 'data-testid': 'legal-error' }, 'Failed to load the legal queue.'));
      return;
    }
    view.innerHTML = '';
    view.appendChild(el('div', { class: 'section-title' }, 'Legal Document Queue'));
    view.appendChild(el('div', { style: 'color:var(--text-3);font-size:13px;margin-bottom:14px' },
      'Confirmed bookings ready for the legal document pack (Agreement for Sale, Allotment, Payment Schedule, RERA disclosures).'));
    if (!list.length) {
      view.appendChild(el('div', { class: 'empty', 'data-testid': 'legal-empty' },
        el('i', { class: 'fa-solid fa-scale-balanced' }),
        el('div', {}, 'No confirmed bookings in the legal queue yet.')));
      return;
    }
    const grid = el('div', { 'data-testid': 'legal-list' });
    list.forEach(b => grid.appendChild(bookingCard(b)));
    view.appendChild(grid);
  };

  function bookingCard(b) {
    const detail = el('div', { style: 'margin-top:10px' });
    const render = async () => {
      detail.innerHTML = '';
      detail.appendChild(el('div', { class: 'spinner' }));
      try {
        const d = await api.get('/bookings/' + b.id + '/legal');
        detail.innerHTML = '';
        const ags = d.agreements || [];
        if (!ags.length) {
          detail.appendChild(el('div', { style: 'color:var(--text-3);font-size:13px' }, 'No documents dispatched yet.'));
        } else {
          ags.forEach(a => detail.appendChild(el('div', {
            class: 'chip', style: 'display:inline-block;margin:4px 6px 0 0',
            'data-testid': 'legal-doc-' + a.id,
          }, (a.type || 'doc').toUpperCase() + ' · ' + (a.serial_no || '') + ' · ' + a.status)));
        }
      } catch (e) {
        detail.innerHTML = '';
        detail.appendChild(el('div', { style: 'color:var(--hot);font-size:13px' }, 'Could not load documents.'));
      }
    };

    const btn = el('button', {
      class: 'btn btn--sm btn--primary', 'data-testid': 'legal-dispatch-' + b.id,
      onclick: async () => {
        btn.disabled = true;
        try {
          await api.post('/bookings/' + b.id + '/legal/dispatch');
          toast('Legal documents dispatched to customer', 'success');
          await render();
        } catch (e) {
          toast(e.message || 'Dispatch failed', 'error');
        }
        btn.disabled = false;
      },
    }, el('i', { class: 'fa-solid fa-file-signature' }), 'Dispatch Legal Documents');

    const wrap = el('div', { class: 'card', 'data-testid': 'legal-booking-' + b.id, style: 'padding:14px;margin-bottom:12px' },
      el('div', { style: 'display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap' },
        el('div', {},
          el('b', {}, b.lead ? b.lead.name : ('Booking ' + b.id)),
          el('div', { style: 'font-size:12px;color:var(--text-3)' }, (b.booking_ref || '') + ' · ' + (b.status || ''))),
        btn),
      detail);
    render();
    return wrap;
  }
})();
