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
    if (event.key === 'Escape') {
      closeModal(modal);
      return;
    }
    if (event.key === 'Tab') {
      const items = [...modal.querySelectorAll(focusableSelector)].filter(el => el.offsetParent !== null);
      if (!items.length) return;
      const first = items[0];
      const last = items[items.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    }
  });
});