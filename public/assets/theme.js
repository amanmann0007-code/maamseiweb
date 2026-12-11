/* Apply the saved appearance before painting the page. No inline script required. */
(() => {
  let saved = null;
  try { saved = localStorage.getItem('maan-theme'); } catch (_) {}
  const apply = theme => {
    document.documentElement.dataset.theme = theme;
    document.querySelectorAll('.theme-toggle').forEach(button => {
      const dark = theme === 'dark';
      button.setAttribute('aria-pressed', String(dark));
      button.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
      button.title = dark ? 'Switch to light mode' : 'Switch to dark mode';
    });
  };
  apply(saved === 'dark' ? 'dark' : 'light');
  document.addEventListener('DOMContentLoaded', () => {
    apply(document.documentElement.dataset.theme);
    document.querySelectorAll('.theme-toggle').forEach(button => button.addEventListener('click', () => {
      saved = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
      try { localStorage.setItem('maan-theme', saved); } catch (_) {}
      apply(saved);
    }));
  });
  window.addEventListener('storage', event => {
    if (event.key === 'maan-theme') {
      saved = event.newValue;
      apply(saved === 'dark' ? 'dark' : 'light');
    }
  });
})();
