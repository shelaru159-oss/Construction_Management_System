// sidebar.js — unified BuildTrack CMS sidebar (organization removed)
(function () {
  var MENU = [
    { label: 'Dashboard', href: 'home.html' },
    { label: 'Projects', href: 'projects.html' },
    { label: 'Schedule & DPR', href: 'schedule-management.html' },
    { label: 'Field Execution', href: 'field-execution.html' },
    { label: 'BOQ & Budget', href: 'boq-budget.html' },
    { label: 'Procurement', href: 'procurement-ready.html' },
    { label: 'Stores & Stock', href: 'stores-ready.html' },
    { label: 'Labour & Equipment', href: 'labour-equipment-ready.html' },
    { label: 'Contractors', href: 'contractors-ready.html' },
    { label: 'Billing & Payments', href: 'billing-finance.html' },
    { label: 'Quality & Safety', href: 'quality-documents.html' },
    { label: 'Documents', href: 'quality-documents.html#documents' },
    { label: 'Reports', href: 'reports-ready.html' }
  ];

  var ALIAS = {
    'index.html': 'home.html',
    'procurement.html': 'procurement-ready.html',
    'procurement-page.html': 'procurement-ready.html',
    'stores-stock.html': 'stores-ready.html',
    'labour-equipment.html': 'labour-equipment-ready.html',
    'contractors.html': 'contractors-ready.html',
    'billing-payments.html': 'billing-finance.html',
    'quality-safety.html': 'quality-documents.html',
    'reports.html': 'reports-ready.html',
    'schedule-dpr.html': 'schedule-management.html',
    'schedule-dpr-page.html': 'schedule-management.html',
    'boq-budget-page.html': 'boq-budget.html',
    'organization.html': 'home.html'
  };

  window.API_BASE = ['', '80', '8080'].indexOf(location.port) !== -1
    ? '/api/v1'
    : 'http://127.0.0.1:3001/api/v1';

  function render() {
    var side = document.querySelector('.side, .sidebar');
    if (!side) return;

    var file = (location.pathname.split('/').pop() || 'home.html').toLowerCase();
    file = ALIAS[file] || file;
    var hash = location.hash;

    side.innerHTML =
      '<div class="logo"><i></i><span>BuildTrack CMS</span></div>' +
      '<nav class="nav" aria-label="Main navigation">' +
      MENU.map(function (item) {
        var parts = item.href.split('#');
        var active = parts[0] === file;
        if (parts[1]) {
          active = active && hash === '#' + parts[1];
        } else if (file === 'quality-documents.html' && hash === '#documents') {
          active = false;
        }
        return '<button type="button" class="' + (active ? 'on' : '') +
          '" data-href="' + item.href + '">' + item.label + '</button>';
      }).join('') +
      '</nav>';

    side.querySelectorAll('button[data-href]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        window.location.href = btn.getAttribute('data-href');
      });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', render);
  } else {
    render();
  }
  window.addEventListener('hashchange', render);
})();