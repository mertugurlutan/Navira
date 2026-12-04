(() => {
  const appUrl = String(window.ARTIUS_APP_URL || '').trim();
  document.querySelectorAll('[data-app-link]').forEach(link => {
    if (appUrl) {
      const target = new URL(appUrl, window.location.href);
      const source = new URL(link.href, window.location.href);
      target.search = source.search;
      link.href = target.href;
      return;
    }

    // On the combined local deployment login.html is present beside the marketing site.
    // If the separate marketing host has no app/login, show a useful setup page instead of a 404.
    link.addEventListener('click', event => {
      event.preventDefault();
      const query = new URL(link.href, window.location.href).search;
      window.location.href = `/login.html${query}`;
    });
  });
})();
