(function () {
  'use strict';
  document.querySelectorAll('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
  // Opened from "Download tickets (PDF)": open the print window once the page and its images are ready.
  if (/[?&]print=1\b/.test(location.search)) {
    window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 500); });
  }
})();
