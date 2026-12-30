(() => {
  const root = document.documentElement;
  let savedTheme = null;
  try { savedTheme = localStorage.getItem('freelanceos-theme'); } catch (_) {}
  const systemDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
  const initialTheme = savedTheme === 'light' || savedTheme === 'dark' ? savedTheme : (systemDark ? 'dark' : 'light');
  root.dataset.theme = initialTheme;
  root.style.colorScheme = initialTheme;
})();

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-copy-password]').forEach(button => {
    button.addEventListener('click', async () => {
      const password = button.dataset.copyPassword || '';
      try {
        await navigator.clipboard.writeText(password);
        button.textContent = 'Copied';
      } catch (_) {
        button.textContent = 'Copy unavailable — select the password above';
      }
    });
  });

  document.querySelectorAll('[data-confirm]').forEach(el => {
    el.addEventListener('click', event => {
      if (!confirm(el.dataset.confirm || 'Are you sure?')) event.preventDefault();
    });
  });

  // One theme control across every screen, including authentication pages.
  const toggle = document.createElement('button');
  toggle.type = 'button';
  toggle.className = 'theme-toggle';
  toggle.setAttribute('aria-label', 'Switch colour theme');
  toggle.setAttribute('aria-pressed', document.documentElement.dataset.theme === 'dark' ? 'true' : 'false');
  const icon = document.createElement('span');
  icon.className = 'theme-icon';
  const label = document.createElement('span');
  label.className = 'theme-label';
  toggle.append(icon, label);
  const syncThemeButton = () => {
    const dark = document.documentElement.dataset.theme === 'dark';
    icon.textContent = dark ? '☀' : '☾';
    label.textContent = dark ? 'Light mode' : 'Dark mode';
    toggle.setAttribute('aria-pressed', dark ? 'true' : 'false');
    toggle.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
  };
  toggle.addEventListener('click', () => {
    const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = next;
    document.documentElement.style.colorScheme = next;
    try { localStorage.setItem('freelanceos-theme', next); } catch (_) {}
    syncThemeButton();
  });
  const topbar = document.querySelector('.topbar');
  if (topbar) topbar.append(toggle);
  else {
    toggle.classList.add('auth-theme-toggle');
    document.body.append(toggle);
  }
  syncThemeButton();

  let lastFocused = null;
  const focusableSelector = 'a[href],button:not([disabled]),input:not([disabled]):not([type="hidden"]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])';
  const openModal = id => {
    const modal = document.getElementById(id);
    if (!modal) return;
    lastFocused = document.activeElement;
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('modal-open');
    const first = modal.querySelector(focusableSelector);
    if (first) first.focus();
  };
  const closeModal = modal => {
    if (!modal) return;
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    if (!document.querySelector('.modal-backdrop.is-open')) {
      document.body.classList.remove('modal-open');
      if (lastFocused && typeof lastFocused.focus === 'function') lastFocused.focus();
    }
  };
  document.querySelectorAll('[data-modal-open]').forEach(button => {
    button.addEventListener('click', () => openModal(button.dataset.modalOpen));
  });
  document.querySelectorAll('[data-modal-close]').forEach(button => {
    button.addEventListener('click', () => closeModal(button.closest('.modal-backdrop')));
  });
  document.querySelectorAll('.modal-backdrop').forEach(modal => {
    modal.addEventListener('click', event => {
      if (event.target === modal) closeModal(modal);
    });
  });
  document.addEventListener('keydown', event => {
    const modal = document.querySelector('.modal-backdrop.is-open');
    if (!modal) return;
    if (event.key === 'Escape') { closeModal(modal); return; }
    if (event.key === 'Tab') {
      const items = [...modal.querySelectorAll(focusableSelector)].filter(el => el.offsetParent !== null);
      if (!items.length) return;
      const first = items[0], last = items[items.length - 1];
      if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    }
  });
});


// Unified sidebar controls: desktop collapse and mobile slide-out navigation.
document.addEventListener('DOMContentLoaded', () => {
  const sidebar = document.getElementById('app-sidebar');
  if (!sidebar) return;
  const body = document.body;
  const collapse = sidebar.querySelector('[data-sidebar-collapse]');
  const topbar = document.querySelector('.topbar');
  const mobileToggle = document.createElement('button');
  mobileToggle.type = 'button';
  mobileToggle.className = 'mobile-sidebar-toggle';
  mobileToggle.setAttribute('aria-label', 'Open navigation menu');
  mobileToggle.setAttribute('aria-controls', 'app-sidebar');
  mobileToggle.setAttribute('aria-expanded', 'false');
  mobileToggle.innerHTML = '<span aria-hidden="true">☰</span>';
  if (topbar) topbar.insertBefore(mobileToggle, topbar.firstChild);

  const backdrop = document.createElement('div');
  backdrop.className = 'sidebar-backdrop';
  backdrop.setAttribute('aria-hidden', 'true');
  body.appendChild(backdrop);

  let collapsed = false;
  try { collapsed = localStorage.getItem('freelanceos-sidebar-collapsed') === '1'; } catch (_) {}
  const setCollapsed = value => {
    collapsed = value;
    body.classList.toggle('sidebar-collapsed', collapsed);
    if (collapse) {
      collapse.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
      collapse.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
      collapse.title = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
    }
    try { localStorage.setItem('freelanceos-sidebar-collapsed', collapsed ? '1' : '0'); } catch (_) {}
  };
  const setMobileOpen = value => {
    sidebar.classList.toggle('is-open', value);
    body.classList.toggle('sidebar-open', value);
    mobileToggle.setAttribute('aria-expanded', value ? 'true' : 'false');
    mobileToggle.setAttribute('aria-label', value ? 'Close navigation menu' : 'Open navigation menu');
    mobileToggle.innerHTML = '<span aria-hidden="true">' + (value ? '×' : '☰') + '</span>';
  };
  setCollapsed(collapsed);
  if (collapse) collapse.addEventListener('click', () => setCollapsed(!collapsed));
  mobileToggle.addEventListener('click', () => setMobileOpen(!sidebar.classList.contains('is-open')));
  backdrop.addEventListener('click', () => setMobileOpen(false));
  sidebar.querySelectorAll('a[href]').forEach(link => link.addEventListener('click', () => {
    if (window.matchMedia('(max-width: 900px)').matches) setMobileOpen(false);
  }));
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && sidebar.classList.contains('is-open')) setMobileOpen(false);
  });
  window.addEventListener('resize', () => {
    if (!window.matchMedia('(max-width: 900px)').matches) setMobileOpen(false);
  });
});
