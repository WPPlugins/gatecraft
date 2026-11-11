/* Door scanner: camera + jsQR (or the browser's BarcodeDetector when available), plus manual entry. */
(function () {
  'use strict';
  var root = document.getElementById('scanner');
  if (!root) return;
  var endpoint = root.getAttribute('data-endpoint');
  var csrfEl = document.querySelector('[data-csrf]');
  var csrf = csrfEl ? csrfEl.getAttribute('data-csrf') : ((document.querySelector('meta[name="csrf-token"]') || {}).content || '');
  var nonce = csrfEl ? (csrfEl.getAttribute('data-nonce') || '') : '';
  var video = root.querySelector('video');
  var canvas = document.createElement('canvas');
  var ctx = canvas.getContext('2d', { willReadFrequently: true });
  var result = document.getElementById('scan-result');
  var countEl = document.getElementById('scan-count');
  var meter = document.getElementById('scan-meter');
  var total = parseInt(root.getAttribute('data-total'), 10) || 0;
  var startBtn = document.getElementById('start-camera');
  var busy = false, lastCode = '', lastAt = 0, detector = null, stream = null, audio = null;

  if ('BarcodeDetector' in window) {
    try { detector = new window.BarcodeDetector({ formats: ['qr_code'] }); } catch (e) { detector = null; }
  }

  function beep(ok) {
    try {
      audio = audio || new (window.AudioContext || window.webkitAudioContext)();
      var o = audio.createOscillator(), g = audio.createGain();
      o.frequency.value = ok ? 880 : 220; o.type = ok ? 'sine' : 'square';
      g.gain.value = 0.08; o.connect(g); g.connect(audio.destination);
      o.start(); o.stop(audio.currentTime + (ok ? 0.12 : 0.35));
    } catch (e) {}
    if (navigator.vibrate) navigator.vibrate(ok ? 60 : [80, 60, 80]);
  }

  function show(res, title, detail) {
    result.className = 'scan-result ' + res;
    result.innerHTML = '';
    var b = document.createElement('b'); b.textContent = title;
    var s = document.createElement('span'); s.textContent = detail || '';
    result.appendChild(b); result.appendChild(s);
  }

  function submit(code) {
    code = (code || '').toUpperCase().replace(/[^0-9A-Z]/g, '');
    if (!code || busy) return;
    if (code === lastCode && Date.now() - lastAt < 4000) return; // ignore repeat reads of the same code
    lastCode = code; lastAt = Date.now(); busy = true;
    var fd = new FormData(); fd.append('code', code); fd.append('_gcnonce', nonce);
    fetch(endpoint, { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf, 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        show(j.result, j.title, j.detail);
        beep(j.result === 'ok');
        if (typeof j.checked_in === 'number') {
          countEl.textContent = j.checked_in;
          if (meter && total) meter.style.width = Math.min(100, Math.round(j.checked_in * 100 / total)) + '%';
        }
      })
      .catch(function () { show('invalid', 'Network problem', 'Check the connection and scan again.'); beep(false); })
      .then(function () { setTimeout(function () { busy = false; }, 900); });
  }

  function tick() {
    if (!stream) return;
    if (video.readyState === video.HAVE_ENOUGH_DATA && !busy) {
      if (detector) {
        detector.detect(video).then(function (codes) { if (codes.length) submit(codes[0].rawValue); }).catch(function () {});
      } else if (window.jsQR) {
        var w = 480, h = Math.round(video.videoHeight * (w / video.videoWidth)) || 480;
        canvas.width = w; canvas.height = h;
        ctx.drawImage(video, 0, 0, w, h);
        var img = ctx.getImageData(0, 0, w, h);
        var code = window.jsQR(img.data, w, h, { inversionAttempts: 'dontInvert' });
        if (code && code.data) submit(code.data);
      }
    }
    requestAnimationFrame(tick);
  }

  startBtn.addEventListener('click', function () {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      show('invalid', 'Camera not available', 'Use manual entry, or open this page over HTTPS.');
      return;
    }
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false })
      .then(function (s) {
        stream = s; video.srcObject = s; video.setAttribute('playsinline', ''); video.play();
        startBtn.hidden = true; requestAnimationFrame(tick);
      })
      .catch(function () { show('invalid', 'Camera blocked', 'Allow camera access in the browser settings, or type the code.'); });
  });

  document.getElementById('manual-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var input = document.getElementById('manual-code');
    lastCode = ''; submit(input.value); input.value = ''; input.focus();
  });
})();
