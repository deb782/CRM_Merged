(function () {
  let attachedFor = null;

  function leadIdFromHash() {
    const m = location.hash.match(/^#\/leads\/(\d+)/);
    return m ? Number(m[1]) : null;
  }

  async function attachJourneyStatus() {
    const leadId = leadIdFromHash();
    if (!leadId) return;

    const header = document.querySelector('[data-testid="lead-header"]');
    const oldPill = document.querySelector('[data-testid="lead-status-pill"]');

    if (!header || !oldPill) return;
    if (attachedFor === leadId && document.querySelector('[data-testid="journey-status-select"]')) return;

    try {
      const [leadRes, catalog] = await Promise.all([
        CRM.api.get('/leads/' + leadId),
        CRM.api.get('/journey/statuses?group=all')
      ]);

      const lead = leadRes.lead;
      if (!lead || lead.locked) return;

      const statuses = [];
      (catalog.stages || []).forEach(stage => {
        (stage.statuses || []).forEach(status => statuses.push(status));
      });

      const current = statuses.find(s => s.code === lead.status_code);
      if (!current) return;

      const select = document.createElement('select');
      select.className = 'select';
      select.dataset.testid = 'journey-status-select';
      select.title = 'Journey Status';
      select.style.width = 'auto';
      select.style.minWidth = '190px';

      select.appendChild(new Option(current.display_name, current.code, true, true));

      (current.allowed_next || []).forEach(code => {
        const status = statuses.find(s => s.code === code);
        if (status) select.appendChild(new Option(status.display_name, status.code));
      });

      select.disabled = !(current.allowed_next || []).length;

      select.addEventListener('change', async () => {
        const code = select.value;
        if (!code || code === lead.status_code) return;

        select.disabled = true;

        try {
          const result = await CRM.api.post(
            '/journey/leads/' + leadId + '/transition',
            { code: code }
          );

          CRM.toast(result.message || 'Journey status updated', 'success');

          setTimeout(() => {
            attachedFor = null;
            CRM.render();
          }, 150);
        } catch (err) {
          CRM.toast(err.message || 'Could not change status', 'error');
          select.value = lead.status_code;
          select.disabled = false;
        }
      });

      oldPill.replaceWith(select);
      attachedFor = leadId;

    } catch (err) {
      console.error('Journey status extension:', err);
    }
  }

  const observer = new MutationObserver(() => {
    attachJourneyStatus();
  });

  observer.observe(document.body, {
    childList: true,
    subtree: true
  });

  window.addEventListener('hashchange', () => {
    attachedFor = null;
    setTimeout(attachJourneyStatus, 100);
  });

  setTimeout(attachJourneyStatus, 100);
})();
