// Keep native validation, but never send customer details from the quote-only preview.
document.addEventListener('submit', event => {
  event.preventDefault();
  event.stopImmediatePropagation();
}, true);
