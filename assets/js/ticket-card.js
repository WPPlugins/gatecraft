// Tap a QR code to show it large on a white screen, which is easier to scan from a phone.
(function () {
  'use strict';
  var lock = null;
  var T = function (s) { return window.gcT ? window.gcT(s) : s; };
  function close(el) {
    if (el.parentNode) el.parentNode.removeChild(el);
    document.removeEventListener('keydown', el._esc);
    if (lock && lock.release) { lock.release().catch(function () {}); lock = null; }
  }
  document.addEventListener('click', function (ev) {
    var box = ev.target.closest ? ev.target.closest('[data-qr-zoom]') : null;
    if (!box) return;
    var svg = box.querySelector('svg');
    if (!svg) return;
    var o = document.createElement('div');
    o.className = 'qr-zoom'; o.setAttribute('role', 'dialog'); o.setAttribute('aria-label', T('Ticket QR code'));
    o.appendChild(svg.cloneNode(true));
    var code = document.createElement('b'); code.textContent = box.getAttribute('data-qr-zoom'); o.appendChild(code);
    var hint = document.createElement('span'); hint.textContent = T('Tap anywhere to close'); o.appendChild(hint);
    o._esc = function (e) { if (e.key === 'Escape') close(o); };
    document.addEventListener('keydown', o._esc);
    o.addEventListener('click', function () { close(o); });
    document.body.appendChild(o);
    if (navigator.wakeLock && navigator.wakeLock.request) navigator.wakeLock.request('screen').then(function (l) { lock = l; }).catch(function () {});
  });
})();
