/**
 * Reads data-app-base from <html> (set by layout) into window.APP_BASE_PATH for jQuery and app scripts.
 */
(function () {
  var p = document.documentElement.getAttribute('data-app-base');
  if (p !== null && p !== '') {
    window.APP_BASE_PATH = p;
  } else if (typeof window.APP_BASE_PATH === 'undefined') {
    window.APP_BASE_PATH = '/ap_payroll';
  }
})();
