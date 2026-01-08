export default function initNav(context = document) {
  // Fallback if context is not a DOM node
  if (!context.getElementById) {
    context = document;
  }
  const desktopBp = 992;
  const drawer = context.getElementById('mobileNav');
  const openButton = context.querySelector('.js-nav-open');
  const closeButton = context.querySelector('.js-nav-close');
  const overlay = context.getElementById('navOverlay');
  let lastFocus = null;
  let focusTrapCleanup = null;

  const focusableSelectors =
    'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"]), ds-link, ds-link-with-arrow';
  const getFocusable = () => drawer.querySelectorAll(focusableSelectors);

  // Manage focusable elements in drawer for screen readers
  function setDrawerFocusable(isFocusable) {
    getFocusable().forEach((el) => {
      if (isFocusable) {
        el.removeAttribute('tabindex');
      } else {
        el.setAttribute('tabindex', '-1');
      }
    });
  }

  // Focus trap helpers
  function trapFocus(container) {
    const getNodes = () =>
      Array.from(getFocusable()).filter(
        (el) =>
          !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length) &&
          !el.hasAttribute('disabled') &&
          el.getAttribute('tabindex') !== '-1',
      );

    const keydown = (e) => {
      if (e.key !== 'Tab') return;

      const nodes = getNodes();
      if (!nodes.length) return;

      const first = nodes[0];
      const last = nodes[nodes.length - 1];
      const active = document.activeElement;
      const currentIndex = nodes.indexOf(active);

      // If focus is outside the drawer, bring it in
      if (!container.contains(active)) {
        e.preventDefault();
        first.focus();
        return;
      }

      if (e.shiftKey) {
        if (currentIndex === 0) {
          e.preventDefault();
          last.focus();
        }
      } else if (currentIndex === nodes.length - 1) {
        e.preventDefault();
        first.focus();
      }
    };

    container.addEventListener('keydown', keydown);
    focusTrapCleanup = () => container.removeEventListener('keydown', keydown);

    // Always focus the first focusable element when opened
    setTimeout(() => getNodes()[0]?.focus(), 0);
  }

  function releaseFocus() {
    if (focusTrapCleanup) {
      focusTrapCleanup();
      focusTrapCleanup = null;
    }
  }

  const openDrawer = () => {
    lastFocus = context.activeElement;
    drawer.classList.add('is-open');
    drawer.removeAttribute('hidden');
    overlay.hidden = false;
    context.body.style.overflow = 'hidden';
    openButton?.setAttribute('aria-expanded', 'true');
    setDrawerFocusable(true);
    trapFocus(drawer);
  };

  const closeDrawer = () => {
    drawer.classList.remove('is-open');
    drawer.setAttribute('hidden', '');
    overlay.hidden = true;
    context.body.style.overflow = '';
    openButton?.setAttribute('aria-expanded', 'false');
    setDrawerFocusable(false);
    releaseFocus();
    if (lastFocus) lastFocus.focus();
  };

  openButton?.addEventListener('click', openDrawer);
  closeButton?.addEventListener('click', closeDrawer);
  overlay?.addEventListener('click', closeDrawer);

  context.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && drawer.classList.contains('is-open')) {
      e.preventDefault();
      closeDrawer();
    }
  });

  // Reset drawer if resizing to desktop
  const mq = window.matchMedia(`(min-width: ${desktopBp}px)`);

  mq.addEventListener('change', (e) => {
    if (e.matches) closeDrawer();
  });
}
