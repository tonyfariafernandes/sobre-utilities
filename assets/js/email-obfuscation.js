/**
 * Sobre Utilities: restores obfuscated mailto links.
 *
 * The real address, base64-encoded in data-email, is restored in href only on the
 * first user interaction (hover, press, focus, touch or click). Without JavaScript,
 * the link points to an inert target.
 */
(() => {
  'use strict';

  const SELECTOR = 'a.sobre-obf-mail';

  // atob() returns bytes: decode them as UTF-8 to keep accents
  // (e.g. mailto:…?subject=Demande de devis été).
  const decode = (value) => new TextDecoder().decode(
    Uint8Array.from(atob(value), (char) => char.charCodeAt(0))
  );

  const restore = (link) => {
    if (!link.dataset.email || link.dataset.restored) {
      return;
    }
    link.href = 'mailto:' + decode(link.dataset.email);
    link.dataset.restored = '1';
  };

  const closest = (event) => event.target?.closest?.(SELECTOR) ?? null;

  ['pointerover', 'pointerdown', 'focusin', 'touchstart'].forEach((type) => {
    document.addEventListener(type, (event) => {
      const link = closest(event);
      if (link) {
        restore(link);
      }
    }, { passive: true });
  });

  document.addEventListener('click', (event) => {
    const link = closest(event);
    if (link) {
      restore(link);
    }
  }, true);
})();
