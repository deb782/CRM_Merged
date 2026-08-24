// ---- Demo Test Environment: one-click role launcher (TEMPORARY — remove after demo) ----
(function () {
  const { el, state, setToken, token, toast } = CRM;

  const ROLES = [
    {
      key: 'admin', name: 'Admin', person: 'Super Admin', icon: 'fa-user-shield', color: '#6366f1',
      email: 'admin@crm.local', pass: 'Admin@12345',
      desc: 'Company-wide overview, users, setup & configuration',
    },
    {
      key: 'sales', name: 'Sales', icon: 'fa-user-tie', color: '#0ea5e9',
      desc: 'Lead capture, journey stages, site visits & deals',
      sub: [
        { name: 'Rahul Verma', role: 'Business Development Executive (BDE)', icon: 'fa-headset', color: '#0ea5e9', email: 'rahul@crm.local', pass: 'Demo@12345', desc: 'Captures & works new leads, follow-ups, schedules site visits' },
        { name: 'Karan Malhotra', role: 'Business Development Manager (BDM)', icon: 'fa-user-gear', color: '#2563eb', email: 'bdm@crm.local', pass: 'Demo@12345', desc: 'Confirms visits, cost sheet, negotiation & closes the deal' },
      ],
    },
    {
      key: 'accounts', name: 'Accounts', person: 'Anil Gupta', icon: 'fa-indian-rupee-sign', color: '#22c55e',
      email: 'accountshead@crm.local', pass: 'Demo@12345',
      desc: 'Payment approvals, collections & demand notices',
    },
    {
      key: 'crm', name: 'CRM', person: 'Deepa Menon', icon: 'fa-headset', color: '#f59e0b',
      email: 'crmhead@crm.local', pass: 'Demo@12345',
      desc: 'Post-sale relationship, payment plan & instalment schedule',
    },
    {
      key: 'legal', name: 'Legal', person: 'Vivek Nair', icon: 'fa-scale-balanced', color: '#ef4444',
      email: 'legalhead@crm.local', pass: 'Demo@12345',
      desc: 'Agreements, registration & legal document dispatch',
    },
  ];

  function injectStyles() {
    if (document.getElementById('demo-launcher-styles')) return;
    const css = `
    .te-wrap{position:fixed;inset:0;z-index:5000;overflow:auto;background:radial-gradient(1200px 700px at 15% -10%,#1e293b 0%,#0b1120 55%,#070b14 100%);color:#e2e8f0;font-family:'Manrope',system-ui,sans-serif;}
    .te-inner{max-width:1120px;margin:0 auto;padding:56px 28px 80px;}
    .te-load{display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:100vh;gap:22px;}
    .te-ring{width:64px;height:64px;border-radius:50%;border:4px solid rgba(148,163,184,.2);border-top-color:#818cf8;animation:te-spin 0.9s linear infinite;}
    @keyframes te-spin{to{transform:rotate(360deg);}}
    .te-load-txt{font-size:15px;letter-spacing:.02em;color:#94a3b8;animation:te-pulse 1.4s ease-in-out infinite;}
    @keyframes te-pulse{0%,100%{opacity:.5;}50%{opacity:1;}}
    .te-eyebrow{font-size:12px;letter-spacing:.22em;text-transform:uppercase;color:#818cf8;font-weight:700;}
    .te-title{font-family:'Chivo','Manrope',sans-serif;font-size:38px;line-height:1.05;font-weight:800;margin:10px 0 8px;color:#f8fafc;}
    .te-sub{color:#94a3b8;font-size:15px;max-width:640px;}
    .te-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:20px;margin-top:38px;}
    .te-card{position:relative;background:rgba(30,41,59,.55);backdrop-filter:blur(14px);border:1px solid rgba(148,163,184,.14);border-radius:20px;padding:24px;cursor:pointer;transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease;opacity:0;transform:translateY(16px);}
    .te-card.in{opacity:1;transform:translateY(0);}
    .te-card:hover{transform:translateY(-6px);border-color:var(--tc,#818cf8);box-shadow:0 18px 44px rgba(0,0,0,.45);}
    .te-ic{width:54px;height:54px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:22px;color:#fff;margin-bottom:16px;box-shadow:0 8px 20px rgba(0,0,0,.35);}
    .te-name{font-size:20px;font-weight:800;color:#f8fafc;}
    .te-person{font-size:13px;color:#cbd5e1;margin-top:2px;font-weight:600;}
    .te-desc{font-size:13px;color:#94a3b8;margin-top:12px;line-height:1.55;min-height:38px;}
    .te-open{margin-top:18px;display:inline-flex;align-items:center;gap:8px;font-weight:700;font-size:13px;color:var(--tc,#818cf8);}
    .te-badge{position:absolute;top:18px;right:18px;font-size:10px;letter-spacing:.12em;text-transform:uppercase;font-weight:700;color:#94a3b8;background:rgba(148,163,184,.12);padding:4px 9px;border-radius:999px;}
    .te-back{display:inline-flex;align-items:center;gap:8px;background:rgba(148,163,184,.1);border:1px solid rgba(148,163,184,.18);color:#cbd5e1;padding:9px 16px;border-radius:999px;cursor:pointer;font-weight:600;font-size:13px;margin-bottom:8px;transition:background .15s;}
    .te-back:hover{background:rgba(148,163,184,.2);}
    .te-foot{margin-top:34px;font-size:12.5px;color:#64748b;display:flex;align-items:center;gap:8px;}
    #demo-switcher{position:fixed;right:20px;bottom:20px;z-index:9998;background:#4f46e5;color:#fff;border:none;border-radius:999px;padding:12px 20px;font-weight:700;font-size:13px;cursor:pointer;display:flex;align-items:center;gap:9px;box-shadow:0 10px 30px rgba(79,70,229,.45);font-family:'Manrope',sans-serif;transition:transform .15s,background .15s;}
    #demo-switcher:hover{transform:translateY(-2px);background:#4338ca;}
    `;
    const s = document.createElement('style');
    s.id = 'demo-launcher-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function chooseRole(r) {
    sessionStorage.setItem('demo_mode', '1');
    sessionStorage.setItem('demo_prefill', JSON.stringify({ email: r.email, pass: r.pass, name: r.name }));
    setToken(null); state.user = null;
    sessionStorage.removeItem('crm_homed'); sessionStorage.removeItem('crm_onboard_checked'); sessionStorage.removeItem('crm_admin_token');
    location.hash = '#/login';
    CRM.render();
  }

  function card(cfg, isSub) {
    const c = el('div', { class: 'te-card', style: '--tc:' + cfg.color, 'data-testid': 'te-card-' + cfg.key || cfg.email, onclick: cfg.onclick },
      isSub ? null : el('span', { class: 'te-badge' }, cfg.badge || 'Login'),
      el('div', { class: 'te-ic', style: 'background:' + cfg.color }, el('i', { class: 'fa-solid ' + cfg.icon })),
      el('div', { class: 'te-name' }, cfg.title),
      cfg.person ? el('div', { class: 'te-person' }, cfg.person) : null,
      el('div', { class: 'te-desc' }, cfg.desc),
      el('div', { class: 'te-open' }, cfg.cta || 'Open dashboard', el('i', { class: 'fa-solid fa-arrow-right-long' })));
    return c;
  }

  function reveal(grid) {
    Array.from(grid.children).forEach((ch, i) => setTimeout(() => ch.classList.add('in'), 60 + i * 90));
  }

  function renderCards(host) {
    host.innerHTML = '';
    const header = el('div', {},
      el('div', { class: 'te-eyebrow' }, 'Demo Test Environment'),
      el('h1', { class: 'te-title' }, 'Choose a role to walk through'),
      el('p', { class: 'te-sub' }, 'Each card opens a pre-filled login for that role. Sign in, explore what that team sees, then use the floating button to jump back here and switch roles.'));
    host.appendChild(header);

    const grid = el('div', { class: 'te-grid', 'data-testid': 'te-grid' });
    ROLES.forEach(r => {
      if (r.sub) {
        grid.appendChild(card({
          key: r.key, title: r.name, icon: r.icon, color: r.color, desc: r.desc, badge: '2 users', cta: 'Choose BDE / BDM',
          onclick: () => renderSales(host),
        }));
      } else {
        grid.appendChild(card({
          key: r.key, title: r.name, person: r.person, icon: r.icon, color: r.color, desc: r.desc,
          onclick: () => chooseRole(r),
        }));
      }
    });
    host.appendChild(grid);
    host.appendChild(el('div', { class: 'te-foot' },
      el('i', { class: 'fa-solid fa-circle-info' }),
      el('span', {}, 'WhatsApp & Email run in MOCK mode for this demo — messages are recorded in the CRM, not actually delivered.')));
    reveal(grid);
  }

  function renderSales(host) {
    const sales = ROLES.find(r => r.key === 'sales');
    host.innerHTML = '';
    host.appendChild(el('button', { class: 'te-back', 'data-testid': 'te-back', onclick: () => renderCards(host) },
      el('i', { class: 'fa-solid fa-arrow-left' }), 'All roles'));
    host.appendChild(el('div', {},
      el('div', { class: 'te-eyebrow', style: 'margin-top:14px' }, 'Sales Team'),
      el('h1', { class: 'te-title' }, 'Which sales profile?'),
      el('p', { class: 'te-sub' }, 'The BDE captures and nurtures the lead; ownership then hands over to the BDM for confirmation, cost sheet and closing.')));
    const grid = el('div', { class: 'te-grid', 'data-testid': 'te-sales-grid' });
    sales.sub.forEach(s => grid.appendChild(card({
      key: s.email, title: s.name, person: s.role, icon: s.icon, color: s.color, desc: s.desc,
      onclick: () => chooseRole(s),
    })));
    host.appendChild(grid);
    reveal(grid);
  }

  // ---- Full-screen launcher page (chromeless, works logged-out) ----
  CRM.pages.testenv = function () {
    injectStyles();
    document.getElementById('demo-switcher')?.remove();
    const app = document.getElementById('app');
    app.innerHTML = '';
    const wrap = el('div', { class: 'te-wrap', 'data-testid': 'test-env' });
    const loader = el('div', { class: 'te-load' },
      el('div', { class: 'te-ring' }),
      el('div', { class: 'te-load-txt' }, 'Loading test environment…'));
    wrap.appendChild(loader);
    app.appendChild(wrap);
    setTimeout(() => {
      const inner = el('div', { class: 'te-inner' });
      wrap.innerHTML = '';
      wrap.appendChild(inner);
      renderCards(inner);
    }, 1300);
  };

  // ---- Floating button: "Launch" for admin, "Switch Role" while in demo mode ----
  CRM.renderDemoSwitcher = function () {
    document.getElementById('demo-switcher')?.remove();
    if (!token || !token()) return;
    const inDemo = sessionStorage.getItem('demo_mode') === '1';
    const isAdmin = state.user && state.user.role === 'admin';
    if (inDemo) {
      const btn = el('button', { id: 'demo-switcher', 'data-testid': 'demo-switcher', onclick: () => {
        setToken(null); state.user = null; sessionStorage.removeItem('crm_homed');
        location.hash = '#/testenv'; CRM.render();
      } }, el('i', { class: 'fa-solid fa-repeat' }), 'Switch Role');
      document.body.appendChild(btn);
    } else if (isAdmin) {
      const btn = el('button', { id: 'demo-switcher', 'data-testid': 'launch-test-env', onclick: () => CRM.launchTestEnv() },
        el('i', { class: 'fa-solid fa-flask' }), 'Launch Test Environment');
      document.body.appendChild(btn);
    }
  };

  // ---- Entry point used by the admin dashboard button ----
  CRM.launchTestEnv = function () {
    sessionStorage.setItem('demo_mode', '1');
    location.hash = '#/testenv';
    CRM.render();
  };
})();
