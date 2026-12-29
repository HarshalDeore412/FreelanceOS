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
