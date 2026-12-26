// On Read the Docs, open its search-as-you-type window from the search box of the theme.
// Anywhere else the box keeps the search of Sphinx.
document.addEventListener('DOMContentLoaded', () => {
  const box = document.querySelector('input.sidebar-search');
  if (!box) return;
  box.addEventListener('click', () => {
    if (!window.location.hostname.endsWith('readthedocs.io')) return;
    box.blur();
    document.dispatchEvent(new CustomEvent('readthedocs-search-show'));
  });
});
