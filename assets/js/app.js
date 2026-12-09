/* Progressive enhancement only. Every form works without JavaScript. */

/* Languages: the server translates each page. Text that the scripts add later (editor buttons, scanner messages,
   live totals) is translated here with the phrases the page adds as window.gcI18n (wp_add_inline_script). */
(function () {
  'use strict';
  // Standalone pages under a strict Content-Security-Policy get their brand colours as data, set here.
  var bv = document.querySelector('[data-brand-vars]');
  if (bv) { try { var vars = JSON.parse(bv.getAttribute('data-brand-vars')); for (var k in vars) if (/^--[a-z-]+$/.test(k) && /^#[0-9a-fA-F]{3,8}$/.test(String(vars[k]))) bv.style.setProperty(k, vars[k]); } catch (e) { } }
  var d = (window.gcI18n && typeof window.gcI18n === 'object') ? window.gcI18n : null;
  var P = (d && d.phrases) || {};
  var R = ((d && d.patterns) || []).map(function (p) { try { return [new RegExp(p[0]), p[1]]; } catch (e) { return null; } }).filter(Boolean);
  var tr = function (s) {
    var k = String(s).replace(/\s+/g, ' ').trim();
    if (!k || !/[A-Za-z]{2}/.test(k)) return null;
    if (Object.prototype.hasOwnProperty.call(P, k)) return P[k];
    for (var i = 0; i < R.length; i++) {
      var m = k.match(R[i][0]);
      if (m) return R[i][1].replace(/\{(\d+)\}/g, function (_, n) { var v = m[+n] || ''; return tr(v) || v; });
    }
    return null;
  };
  window.gcT = function (s) { return tr(s) || s; };
  if (!d) return;
  var ATTRS = ['title', 'placeholder', 'aria-label', 'alt'];
  var skip = function (n) { return n.closest && n.closest('script,style,textarea,pre,code,[translate="no"],.notranslate,[contenteditable="true"],.gc-ed-area'); };
  var text = function (n) {
    var v = n.nodeValue, t = tr(v);
    if (t === null || t === v) return;
    n.nodeValue = (v.match(/^\s*/) || [''])[0] + t + (v.match(/\s*$/) || [''])[0];
  };
  var elem = function (e) {
    if (skip(e)) return;
    ATTRS.forEach(function (a) { if (e.hasAttribute(a)) { var t = tr(e.getAttribute(a)); if (t !== null && t !== e.getAttribute(a)) e.setAttribute(a, t); } });
    if (e.tagName === 'INPUT' && /^(button|submit|reset)$/i.test(e.type) && e.value) { var t = tr(e.value); if (t) e.value = t; }
  };
  var walk = function (root) {
    if (root.nodeType === 3) { if (root.parentElement && !skip(root.parentElement)) text(root); return; }
    if (root.nodeType !== 1 || skip(root)) return;
    elem(root);
    root.querySelectorAll('*').forEach(elem);
    var w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, { acceptNode: function (n) { return n.parentElement && skip(n.parentElement) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT; } });
    var n; while ((n = w.nextNode())) text(n);
  };
  var start = function () {
    new MutationObserver(function (list) {
      list.forEach(function (m) {
        if (m.type === 'childList') m.addedNodes.forEach(walk);
        else if (m.type === 'characterData') { if (m.target.parentElement && !skip(m.target.parentElement)) text(m.target); }
        else if (m.type === 'attributes') elem(m.target);
      });
    }).observe(document.documentElement, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTRS });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();

/* Inside a site theme (body.gatecraft-page): some theme headers float over the page (absolute or fixed, made to sit on a big hero image). Our pages
   start with text, so push them down by the height of such a header instead of letting it cover them. */
(function () {
  'use strict';
  var main = document.querySelector('body.gatecraft-page .gatecraft-main');
  if (!main) return;
  var fit = function () {
    main.style.paddingTop = '';
    var bottom = 0, w = window.innerWidth;
    document.querySelectorAll('body > *, header, header *, [class*="header"]').forEach(function (el) {
      if (el.closest('.gatecraft') || el === main) return;
      var cs = getComputedStyle(el);
      if (cs.position !== 'absolute' && cs.position !== 'fixed') return;
      if (cs.display === 'none' || cs.visibility === 'hidden') return;
      var r = el.getBoundingClientRect();
      if (r.top + window.scrollY > 40 || r.height < 20 || r.height > 260 || r.width < w * 0.6) return;
      bottom = Math.max(bottom, r.bottom + window.scrollY);
    });
    var top = main.getBoundingClientRect().top + window.scrollY;
    if (bottom > top + 2) main.style.paddingTop = Math.ceil(bottom - top) + 'px';
  };
  fit();
  window.addEventListener('load', fit);
  var t = null;
  window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(fit, 150); });
})();

(function () {
  'use strict';
  var csrfEl = document.querySelector('[data-csrf]');
  var csrf = csrfEl ? csrfEl.getAttribute('data-csrf') : ((document.querySelector('meta[name="csrf-token"]') || {}).content || '');
  var nonce = csrfEl ? (csrfEl.getAttribute('data-nonce') || '') : '';

  // Refill the form that failed to save with what the user typed (the server kept it for one page view).
  var oldEl = document.querySelector('[data-old]:not([data-old=""])'), refilled = null;
  if (oldEl) {
    try {
      var old = JSON.parse(oldEl.getAttribute('data-old')), data = old.data || {}, target = new URL(old.action, location.href).href;
      var keys = ['id', 'event_id', 'category_id', 'tier_id', 'question_id', 'section_id', 'tpl', 'tab'];
      var forms = Array.prototype.filter.call(document.querySelectorAll('form'), function (f) {
        if ((f.getAttribute('method') || '').toLowerCase() !== 'post' || f.action !== target) return false;
        return keys.every(function (k) {
          var h = f.querySelector('input[type=hidden][name="' + k + '"]');
          return !h || !(k in data) || h.value === String(data[k]);
        });
      });
      if (forms.length === 1) {
        var f = refilled = forms[0], seen = {};
        Array.prototype.forEach.call(f.elements, function (el) {
          var n = el.name;
          if (!n || !(n in data) || /^(hidden|file|password|submit|button)$/.test(el.type)) return;
          var v = data[n];
          if (Array.isArray(v)) { var i = seen[n] = (seen[n] || 0); seen[n]++; v = v[i]; if (v === undefined) return; }
          if (el.type === 'checkbox' || el.type === 'radio') el.checked = Array.isArray(data[n]) ? data[n].indexOf(el.value) >= 0 : String(v) === el.value;
          else el.value = v;
        });
        // Checkboxes that were unticked are simply absent from the post.
        Array.prototype.forEach.call(f.querySelectorAll('input[type=checkbox]'), function (c) { if (!(c.name in data)) c.checked = false; });
        var d = f.closest('details'); if (d) d.open = true;
        f.dispatchEvent(new Event('gatecraft:refilled'));
      }
    } catch (e) {}
  }

  // Event form: choosing the start fills in the end (3 hours later) and doors (45 minutes earlier).
  // A value you typed yourself is never replaced; one that is still the suggested value follows the start.
  (function () {
    var st = document.getElementById('f_starts_at'), en = document.getElementById('f_ends_at'), dr = document.getElementById('f_doors_at');
    if (!st || !en || !dr) return;
    var pad = function (n) { return (n < 10 ? '0' : '') + n; };
    var parse = function (v) {
      var m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(v || '');
      return m ? new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5]) : null;
    };
    var fmt = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); };
    var shift = function (v, minutes) { var d = parse(v); return d ? fmt(new Date(d.getTime() + minutes * 60000)) : ''; };
    var suggest = { end: shift(st.value, 180), doors: shift(st.value, -45) };
    var follow = function (el, key, minutes) {
      if (el.value === '' || el.value === suggest[key]) { suggest[key] = shift(st.value, minutes); el.value = suggest[key]; }
    };
    if (!st.value) { suggest.end = suggest.doors = '\u0000'; }
    var update = function () {
      if (!parse(st.value)) return;
      if (suggest.end === '\u0000') suggest.end = suggest.doors = '';
      follow(en, 'end', 180); follow(dr, 'doors', -45);
    };
    st.addEventListener('change', update);
    st.addEventListener('input', update);
  })();

  // Copy buttons (payment amount and reference).
  document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.setAttribute('data-copy-on', '1');
    b.addEventListener('click', function () {
      // The button is our own markup (a label, sometimes with an icon): put it back as it was after "Copied".
      var text = b.getAttribute('data-copy'), label = b.innerHTML, done = function () {
        b.textContent = b.getAttribute('data-copied') || 'Copied'; b.classList.add('is-done');
        setTimeout(function () { b.innerHTML = label; b.classList.remove('is-done'); }, 1800);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(done, function () {});
      else { var t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); done(); } catch (e) {} document.body.removeChild(t); }
    });
  });

  // Event page design: a colour only applies once its box is ticked.
  document.querySelectorAll('[data-dz-toggle]').forEach(function (cb) {
    var row = cb.closest('.dz-row'), input = row && row.querySelector('input[type=color]');
    var sync = function () { if (input) input.disabled = !cb.checked; if (row) row.classList.toggle('on', cb.checked); };
    cb.addEventListener('change', sync);
    if (input) input.addEventListener('input', function () { if (!cb.checked) { cb.checked = true; sync(); } });
    sync();
  });

  // Colour fields: the picker, the hex box and the preset dots stay in step. An empty box means "use the default".
  document.querySelectorAll('[data-color-field]').forEach(function (f) {
    var pick = f.querySelector('input[type=color]'), hex = f.querySelector('input[type=text]'), dots = f.parentNode.querySelectorAll('.color-dot');
    var norm = function (v) { v = (v || '').trim().toLowerCase(); if (/^[0-9a-f]{6}$/.test(v)) v = '#' + v; return /^#[0-9a-f]{6}$/.test(v) ? v : ''; };
    var sync = function () {
      var v = norm(hex.value);
      f.classList.toggle('is-auto', !v);
      if (v) pick.value = v;
      dots.forEach(function (d) { d.classList.toggle('on', d.getAttribute('data-hex') === v); });
      hex.setCustomValidity(hex.value.trim() && !v ? 'Use a hex code like #c2410c' : '');
    };
    pick.addEventListener('input', function () { hex.value = pick.value; sync(); });
    if (typeof colourPicker === 'function') {
      var btn = document.createElement('button');
      btn.type = 'button'; btn.className = 'cpick-btn'; btn.setAttribute('aria-label', 'Pick a colour');
      pick.parentNode.insertBefore(btn, pick); pick.hidden = true;
      colourPicker(hex, btn, f);
      var showBtn = function () { var v = norm(hex.value); btn.style.setProperty('--pick', v || '#c2410c'); btn.classList.toggle('is-auto', !v); };
      hex.addEventListener('input', showBtn); showBtn();
      f.parentNode.querySelectorAll('.color-dot').forEach(function (d) { d.addEventListener('click', showBtn); });
      f.querySelector('[data-clear]').addEventListener('click', showBtn);
    }
    hex.addEventListener('input', sync);
    hex.addEventListener('blur', function () { var v = norm(hex.value); if (v) hex.value = v; sync(); });
    f.querySelector('[data-clear]').addEventListener('click', function () { hex.value = ''; sync(); hex.focus(); });
    dots.forEach(function (d) { d.addEventListener('click', function () { hex.value = d.getAttribute('data-hex'); sync(); }); });
    sync();
  });

  // A checkbox that reveals a block, and makes its fields required while shown.
  document.querySelectorAll('[data-toggle-target]').forEach(function (cb) {
    var box = document.getElementById(cb.getAttribute('data-toggle-target'));
    if (!box) return;
    var sync = function () { box.hidden = !cb.checked; box.querySelectorAll('input').forEach(function (i) { i.required = cb.checked; }); };
    cb.addEventListener('change', sync); sync();
  });

  // A select that shows only the fields for its value: data-reveal="x" shows elements with class "x-<value>" among those with class "x".
  document.querySelectorAll('select[data-reveal]').forEach(function (sel) {
    var p = sel.getAttribute('data-reveal');
    var sync = function () { document.querySelectorAll('.' + p).forEach(function (el) { el.hidden = !el.classList.contains(p + '-' + sel.value); }); };
    sel.addEventListener('change', sync); sync();
  });

  // Confirm before risky actions, in a dialog that belongs to the page instead of the browser's own popup.
  // Optional attributes on the form: data-confirm-title, data-confirm-ok (button words), data-confirm-tone (danger or ok),
  // data-confirm-facts ("Label::Value||Label::Value" rows shown in a box).
  var ICON = {
    ok: '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
    danger: '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 8v5M12 16.5v.5"/><path d="M10.3 3.9L2.6 17.2A2 2 0 0 0 4.3 20h15.4a2 2 0 0 0 1.7-2.8L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>'
  };
  function ask(o, done) {
    var prev = document.activeElement;
    var wrap = document.createElement('div');
    wrap.className = 'gc-modal';
    var danger = o.tone === 'danger';
    var el = function (tag, cls, txt) { var n = document.createElement(tag); if (cls) n.className = cls; if (txt != null) n.textContent = txt; return n; };
    var box = el('div', 'gc-modal-box ' + (danger ? 'is-danger' : 'is-ok'));
    box.setAttribute('role', 'alertdialog'); box.setAttribute('aria-modal', 'true');
    var icon = el('div', 'gc-modal-icon'); icon.innerHTML = ICON[danger ? 'danger' : 'ok'];
    var title = el('h2', 'gc-modal-title', o.title); title.id = 'gc-modal-t';
    var msg = el('p', 'gc-modal-msg', o.message); msg.id = 'gc-modal-m';
    box.setAttribute('aria-labelledby', 'gc-modal-t'); box.setAttribute('aria-describedby', 'gc-modal-m');
    box.appendChild(icon); box.appendChild(title);
    if (o.facts.length) {
      var facts = el('dl', 'gc-modal-facts');
      o.facts.forEach(function (r) { facts.appendChild(el('dt', '', r[0])); facts.appendChild(el('dd', '', r[1])); });
      box.appendChild(facts);
    }
    box.appendChild(msg);
    var row = el('div', 'gc-modal-actions');
    var no = el('button', 'gc-btn gc-cancel', 'Cancel'); no.type = 'button';
    var yes = el('button', 'gc-btn gc-ok ' + (danger ? 'gc-ok-danger' : 'gc-ok-save'), o.ok); yes.type = 'button';
    row.appendChild(no); row.appendChild(yes); box.appendChild(row); wrap.appendChild(box);
    document.body.appendChild(wrap); document.body.classList.add('gc-modal-open');
    var close = function (r) {
      document.removeEventListener('keydown', key, true);
      document.body.classList.remove('gc-modal-open'); wrap.remove();
      if (prev && prev.focus) try { prev.focus(); } catch (x) {}
      if (r) done();
    };
    var key = function (ev) {
      if (ev.key === 'Escape') { ev.preventDefault(); close(false); }
      else if (ev.key === 'Tab') {
        var a = [no, yes], i = a.indexOf(document.activeElement);
        ev.preventDefault(); a[(i + (ev.shiftKey ? a.length - 1 : 1)) % a.length].focus();
      }
    };
    document.addEventListener('keydown', key, true);
    no.addEventListener('click', function () { close(false); });
    yes.addEventListener('click', function () { close(true); });
    wrap.addEventListener('mousedown', function (ev) { if (ev.target === wrap) close(false); });
    requestAnimationFrame(function () { wrap.classList.add('is-in'); (danger ? no : yes).focus(); });
  }
  document.addEventListener('submit', function (e) {
    var f = e.target.closest('form[data-confirm]');
    if (!f) return;
    if (f.getAttribute('data-gc-ok') === '1') { f.removeAttribute('data-gc-ok'); return; }
    e.preventDefault();
    var sub = e.submitter || f.querySelector('button[type=submit]');
    var label = sub ? sub.textContent.replace(/\s+/g, ' ').trim() : 'Confirm';
    var facts = (f.getAttribute('data-confirm-facts') || '').split('||').filter(Boolean).map(function (r) { return r.split('::'); }).filter(function (r) { return r.length === 2; });
    ask({
      title: f.getAttribute('data-confirm-title') || label,
      message: f.getAttribute('data-confirm'),
      ok: f.getAttribute('data-confirm-ok') || label,
      tone: f.getAttribute('data-confirm-tone') || (sub && sub.classList.contains('btn-danger') ? 'danger' : 'ok'),
      facts: facts
    }, function () {
      f.setAttribute('data-gc-ok', '1');
      if (f.requestSubmit) f.requestSubmit(sub && sub.form === f ? sub : undefined); else f.submit();
    });
  });

  // Background images and colours are applied here because the CSP forbids inline style attributes.
  document.querySelectorAll('[data-cover]').forEach(function (el) { el.style.backgroundColor = el.getAttribute('data-cover'); });
  document.querySelectorAll('[data-bg]').forEach(function (el) {
    var u = el.getAttribute('data-bg');
    // Only our own re-encoded uploads: a 32-hex file name, on this site or the WordPress uploads URL, no quotes or brackets.
    if (/^(https?:\/\/[^\s"'()\\]+)?\/[^\s"'()\\]*[a-f0-9]{32}\.(jpg|png|webp)$/.test(u)) el.style.backgroundImage = 'url("' + u + '")';
  });
  document.querySelectorAll('[data-width]').forEach(function (el) { el.style.width = Math.max(0, Math.min(100, parseFloat(el.getAttribute('data-width')) || 0)) + '%'; });
  document.querySelectorAll('[data-color]').forEach(function (el) { if (!el.classList.contains('swatch')) el.style.background = el.getAttribute('data-color'); });

  document.querySelectorAll('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
  var rf = document.querySelector('[data-refresh]');
  if (rf) setTimeout(function () { window.location.reload(); }, (parseInt(rf.getAttribute('data-refresh'), 10) || 5) * 1000);

  // Auto-submit filter selects.
  document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
    el.addEventListener('change', function () { el.form && el.form.submit(); });
  });

  // Mobile admin menu.
  document.querySelectorAll('[data-toggle-sidebar]').forEach(function (b) {
    b.addEventListener('click', function () {
      var s = document.querySelector('.sidebar');
      var open = s.classList.toggle('open');
      b.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  });

  // Copy buttons.
  document.querySelectorAll('[data-copy]:not([data-copy-on])').forEach(function (b) {
    b.addEventListener('click', function () {
      if (navigator.clipboard) navigator.clipboard.writeText(b.getAttribute('data-copy')).then(function () {
        var t = b.textContent; b.textContent = 'Copied'; setTimeout(function () { b.textContent = t; }, 1500);
      });
    });
  });

  // ---------- Event page: steppers and live price quote ----------
  // Every booking form on the page, so several events embedded on one page each work on their own.
  var checkoutForms = document.querySelectorAll('form[data-quote-url]');
  checkoutForms.forEach(function (form) {
    var timer = null;
    var submit = form.querySelector('[data-submit]');
    var setText = function (k, v) { form.querySelectorAll('[data-q="' + k + '"]').forEach(function (el) { el.textContent = v; }); };
    var show = function (sel, on) { form.querySelectorAll(sel).forEach(function (el) { el.hidden = !on; }); };

    var refreshScoped = function () {
      var picked = {};
      form.querySelectorAll('input[data-cat]').forEach(function (i) { if (parseInt(i.value, 10) > 0) picked[i.getAttribute('data-cat')] = true; });
      form.querySelectorAll('[data-for-cat]').forEach(function (el) {
        var on = !!picked[el.getAttribute('data-for-cat')];
        el.hidden = !on;
        el.querySelectorAll('input,select,textarea').forEach(function (i) { i.disabled = !on; });
      });
    };

    // Offline methods (PayPay, cash, bank transfer...) reserve now and pay later, so the button says so.
    var payIsOffline = function () {
      var el = form.querySelector('input[name=pay_with]:checked') || form.querySelector('input[type=hidden][name=pay_with]');
      return !!el && el.value.indexOf('offline:') === 0;
    };
    form.querySelectorAll('input[type=radio][name=pay_with]').forEach(function (r) { r.addEventListener('change', quote_later); });
    var quoteSeq = 0;
    var quote = function () {
      var seq = ++quoteSeq; // only the newest answer may update the page
      var fd = new FormData(form);
      fd.delete('_csrf');
      fd.set('_gcnonce', nonce);
      fetch(form.getAttribute('data-quote-url'), { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf, 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (seq !== quoteSeq) return;
          var msg = form.querySelector('[data-q="code_msg"]');
          if (!j.ok) {
            setText('total', ''); setText('subtotal', '');
            if (msg) { msg.textContent = j.error || ''; msg.className = 'small strong'; msg.hidden = !j.error || j.error === 'Choose at least one ticket.'; }
            show('[data-discount-line]', false); show('[data-approval]', false); show('[data-tax-line]', false);
            if (submit) submit.disabled = true;
            setText('count', '0 tickets');
            return;
          }
          setText('count', j.count === 1 ? '1 ticket' : j.count + ' tickets');
          setText('subtotal', j.subtotal); setText('total', j.total);
          setText('discount', j.discount || ''); setText('discount_name', j.discount_name || 'Discount');
          show('[data-discount-line]', !!j.discount);
          setText('tax', j.tax || ''); setText('tax_label', j.tax_label || '');
          show('[data-tax-line]', !!j.tax);
          show('[data-approval]', !!j.requires_approval);
          show('[data-pay-choice]', j.total_minor > 0);
          if (msg) {
            var code = (form.querySelector('[name=code]') || {}).value || '';
            if (code && j.code_error) { msg.textContent = j.code_error; msg.className = 'small strong text-red'; msg.hidden = false; }
            else if (code && j.discount_name) { msg.textContent = 'Discount applied: ' + j.discount_name + '.'; msg.className = 'small strong text-green'; msg.hidden = false; }
            else msg.hidden = true;
          }
          if (submit) {
            submit.disabled = j.count < 1;
            submit.textContent = j.requires_approval ? submit.getAttribute('data-label-approval') : (j.total_minor > 0 ? (payIsOffline() ? submit.getAttribute('data-label-offline') : submit.getAttribute('data-label-pay')) : submit.getAttribute('data-label-free'));
          }
        })
        .catch(function () {});
    };
    var schedule = function () { clearTimeout(timer); timer = setTimeout(quote, 250); refreshScoped(); };
    function quote_later() { schedule(); }

    form.querySelectorAll('.stepper').forEach(function (st) {
      var input = st.querySelector('input');
      var max = parseInt(input.getAttribute('max'), 10) || 0;
      var dec = st.querySelector('[data-dec]'), inc = st.querySelector('[data-inc]');
      var sync = function () {
        var v = Math.max(0, Math.min(max, parseInt(input.value, 10) || 0));
        input.value = v; dec.disabled = v <= 0; inc.disabled = v >= max;
      };
      dec.addEventListener('click', function () { input.value = (parseInt(input.value, 10) || 0) - 1; sync(); schedule(); });
      inc.addEventListener('click', function () { input.value = (parseInt(input.value, 10) || 0) + 1; sync(); schedule(); });
      input.addEventListener('change', function () { sync(); schedule(); });
      sync();
    });
    var apply = form.querySelector('[data-apply-code]');
    if (apply) apply.addEventListener('click', quote);
    var codeInput = form.querySelector('[name=code]');
    if (codeInput) codeInput.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); quote(); } });
    var emailInput = form.querySelector('[name=email]');
    if (emailInput) emailInput.addEventListener('change', schedule);
    refreshScoped();
    quote();
    // A checkout error is flashed at the top of the page; on a phone the form is far below it.
    // Show it again at the top of the form and bring it into view.
    var err = document.querySelector('.flashes .alert-error');
    if (err && submit && (checkoutForms.length === 1 || form === refilled)) {
      var copy = err.cloneNode(true);
      copy.setAttribute('role', 'alert');
      form.insertBefore(copy, form.firstChild);
      if (copy.scrollIntoView) copy.scrollIntoView({ block: 'center' });
    }
  });


  // ---------- Colour picker: a saturation and brightness square, a hue slider and, where the browser has one, an eyedropper ----------
  function hexToHsv(hex) {
    var n = parseInt(hex.slice(1), 16), r = ((n >> 16) & 255) / 255, g = ((n >> 8) & 255) / 255, b = (n & 255) / 255;
    var max = Math.max(r, g, b), min = Math.min(r, g, b), d = max - min, h = 0;
    if (d) h = max === r ? ((g - b) / d) % 6 : max === g ? (b - r) / d + 2 : (r - g) / d + 4;
    return [((h * 60) + 360) % 360, max ? d / max : 0, max];
  }
  function hsvToHex(h, s, v) {
    var f = function (n) { var k = (n + h / 60) % 6; return Math.round((v - v * s * Math.max(0, Math.min(k, 4 - k, 1))) * 255); };
    return '#' + [f(5), f(3), f(1)].map(function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
  }
  function colourPicker(input, trigger, after) {
    var panel = document.createElement('div');
    panel.className = 'cpick'; panel.hidden = true;
    panel.innerHTML = '<div class="cpick-sv" tabindex="0" role="slider" aria-label="Saturation and brightness"><i class="cpick-dot"></i></div>' +
      '<input class="cpick-hue" type="range" min="0" max="359" step="1" aria-label="Hue">' +
      '<div class="cpick-row"><span class="cpick-now"></span><span class="cpick-hex mono"></span>' +
      (window.EyeDropper ? '<button type="button" class="btn btn-sm cpick-drop">Pick from screen</button>' : '') +
      '<button type="button" class="btn btn-sm cpick-done">Done</button></div>';
    after.parentNode.insertBefore(panel, after.nextSibling);
    var sv = panel.querySelector('.cpick-sv'), dot = panel.querySelector('.cpick-dot'), hue = panel.querySelector('.cpick-hue');
    var now = panel.querySelector('.cpick-now'), label = panel.querySelector('.cpick-hex');
    var hsv = [20, 0.8, 0.75];
    var paint = function () {
      var c = hsvToHex(hsv[0], hsv[1], hsv[2]);
      sv.style.backgroundColor = hsvToHex(hsv[0], 1, 1);
      dot.style.left = (hsv[1] * 100) + '%'; dot.style.top = ((1 - hsv[2]) * 100) + '%'; dot.style.backgroundColor = c;
      hue.value = Math.round(hsv[0]); now.style.backgroundColor = c; label.textContent = c;
      sv.setAttribute('aria-valuetext', c);
      return c;
    };
    var commit = function () {
      input.value = paint();
      input.dispatchEvent(new Event('input', { bubbles: true }));
    };
    var fromInput = function () {
      var v = (input.value || '').trim().toLowerCase();
      if (/^[0-9a-f]{6}$/.test(v)) v = '#' + v;
      if (/^#[0-9a-f]{6}$/.test(v)) hsv = hexToHsv(v);
      paint();
    };
    var drag = function (e) {
      var r = sv.getBoundingClientRect();
      hsv[1] = Math.max(0, Math.min(1, (e.clientX - r.left) / r.width));
      hsv[2] = Math.max(0, Math.min(1, 1 - (e.clientY - r.top) / r.height));
      commit();
    };
    sv.addEventListener('pointerdown', function (e) { e.preventDefault(); sv.setPointerCapture(e.pointerId); sv.focus(); drag(e); });
    sv.addEventListener('pointermove', function (e) { if (sv.hasPointerCapture(e.pointerId)) drag(e); });
    sv.addEventListener('keydown', function (e) {
      var st = e.shiftKey ? 0.1 : 0.02, k = e.key;
      if (k === 'ArrowLeft') hsv[1] -= st; else if (k === 'ArrowRight') hsv[1] += st;
      else if (k === 'ArrowUp') hsv[2] += st; else if (k === 'ArrowDown') hsv[2] -= st; else return;
      e.preventDefault(); hsv[1] = Math.max(0, Math.min(1, hsv[1])); hsv[2] = Math.max(0, Math.min(1, hsv[2])); commit();
    });
    hue.addEventListener('input', function () { hsv[0] = +hue.value; commit(); });
    var drop = panel.querySelector('.cpick-drop');
    if (drop) drop.addEventListener('click', function () {
      new window.EyeDropper().open().then(function (r) { input.value = r.sRGBHex.toLowerCase(); input.dispatchEvent(new Event('input', { bubbles: true })); fromInput(); }).catch(function () {});
    });
    var open = function (on) {
      panel.hidden = !on; trigger.setAttribute('aria-expanded', on ? 'true' : 'false');
      if (on) { fromInput(); sv.focus(); }
    };
    trigger.setAttribute('aria-expanded', 'false');
    trigger.addEventListener('click', function (e) { e.preventDefault(); open(panel.hidden); });
    panel.querySelector('.cpick-done').addEventListener('click', function () { open(false); trigger.focus(); });
    panel.addEventListener('keydown', function (e) { if (e.key === 'Escape') { open(false); trigger.focus(); } });
    input.addEventListener('input', function () { if (!panel.hidden && document.activeElement === input) fromInput(); });
    document.addEventListener('pointerdown', function (e) { if (!panel.hidden && !panel.contains(e.target) && e.target !== trigger && !trigger.contains(e.target) && e.target !== input) open(false); });
  }

  // ---------- Admin: quick finder (Ctrl+K / Cmd+K), "/" for search, New menu ----------
  var QF = (window.gcPalette && typeof window.gcPalette === 'object') ? window.gcPalette : null;
  if (QF && document.querySelector('[data-qf-open]')) {
    if (!Array.isArray(QF.items)) QF.items = [];
    var isMac = /Mac|iPhone|iPad/.test(navigator.platform || '');
    document.querySelectorAll('[data-qf-kbd]').forEach(function (k) { k.textContent = isMac ? '⌘K' : 'Ctrl K'; });
    var ov = document.createElement('div'); ov.className = 'gc-qf'; ov.hidden = true; ov.setAttribute('role', 'dialog'); ov.setAttribute('aria-modal', 'true');
    ov.innerHTML = '<div class="gc-qf-box"><input class="gc-qf-in" type="search" autocomplete="off" spellcheck="false" aria-label="Find"><ul class="gc-qf-list" role="listbox"></ul></div>';
    document.body.appendChild(ov);
    var qin = ov.querySelector('input'), list = ov.querySelector('ul'), sel = 0, shown = [], back = null;
    qin.placeholder = QF.placeholder || '';
    var norm = function (s) { return String(s || '').toLowerCase().normalize('NFKD').replace(/[̀-ͯ]/g, ''); };
    var render = function () {
      var q = norm(qin.value.trim()), words = q.split(/\s+/).filter(Boolean);
      shown = (QF.items || []).filter(function (it) { var h = norm(it.t + ' ' + (it.d || '') + ' ' + it.g); return words.every(function (w) { return h.indexOf(w) >= 0; }); }).slice(0, 12);
      if (q && QF.search) shown.push({ t: (QF.searchLabel || 'Search bookings for') + ' “' + qin.value.trim() + '”', g: '', u: QF.search + (QF.search.indexOf('?') >= 0 ? '&' : '?') + 'q=' + encodeURIComponent(qin.value.trim()) });
      sel = Math.min(sel, Math.max(0, shown.length - 1));
      list.innerHTML = '';
      if (!shown.length) { var li0 = document.createElement('li'); li0.className = 'empty'; li0.textContent = QF.empty || ''; list.appendChild(li0); return; }
      shown.forEach(function (it, i) {
        var li = document.createElement('li'); li.setAttribute('role', 'option'); if (i === sel) { li.className = 'on'; li.setAttribute('aria-selected', 'true'); }
        var a = document.createElement('span'); a.textContent = it.t; if (it.raw) a.setAttribute('translate', 'no'); li.appendChild(a);
        var m = document.createElement('small'); m.textContent = [it.d, it.g].filter(Boolean).join(' · '); li.appendChild(m);
        li.addEventListener('mousedown', function (e) { e.preventDefault(); location.href = it.u; });
        li.addEventListener('mousemove', function () { if (sel !== i) { sel = i; render(); } });
        list.appendChild(li);
      });
    };
    var openQF = function () { back = document.activeElement; ov.hidden = false; qin.value = ''; sel = 0; render(); qin.focus(); };
    var closeQF = function () { ov.hidden = true; if (back && back.focus) back.focus(); };
    qin.addEventListener('input', function () { sel = 0; render(); });
    qin.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); sel = Math.min(sel + 1, shown.length - 1); render(); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); sel = Math.max(sel - 1, 0); render(); }
      else if (e.key === 'Enter') { e.preventDefault(); if (shown[sel]) location.href = shown[sel].u; }
      else if (e.key === 'Escape') { e.preventDefault(); closeQF(); }
    });
    ov.addEventListener('mousedown', function (e) { if (e.target === ov) closeQF(); });
    document.querySelectorAll('[data-qf-open]').forEach(function (b) { b.addEventListener('click', openQF); });
    document.addEventListener('keydown', function (e) {
      var tag = (e.target && e.target.tagName) || '', typing = /INPUT|TEXTAREA|SELECT/.test(tag) || (e.target && e.target.isContentEditable);
      if ((e.key === 'k' || e.key === 'K') && (e.metaKey || e.ctrlKey) && !e.altKey) { e.preventDefault(); if (ov.hidden) openQF(); else closeQF(); }
      else if (e.key === '/' && !typing && ov.hidden) { var gs = document.getElementById('gatecraft-gs'); if (gs) { e.preventDefault(); gs.focus(); } }
    });
  }
  // The New menu closes when you click elsewhere or press Escape.
  document.querySelectorAll('details.qnew').forEach(function (d) {
    document.addEventListener('click', function (e) { if (d.open && !d.contains(e.target)) d.open = false; });
    d.addEventListener('keydown', function (e) { if (e.key === 'Escape') { d.open = false; d.querySelector('summary').focus(); } });
  });

  // ---------- Admin: whole table rows open their page; filter forms apply on change ----------
  document.querySelectorAll('tr[data-href]').forEach(function (tr) {
    tr.addEventListener('click', function (e) {
      if (e.target.closest('a,button,input,select,textarea,label,form')) return;
      if (window.getSelection && String(window.getSelection())) return;
      var a = tr.querySelector('a[href]'); var href = a ? a.href : tr.getAttribute('data-href');
      if (e.metaKey || e.ctrlKey) window.open(href, '_blank'); else location.href = href;
    });
  });
  document.querySelectorAll('form[data-autosubmit]').forEach(function (f) {
    f.querySelectorAll('select, input[type=date]').forEach(function (i) { i.addEventListener('change', function () { if (f.requestSubmit) f.requestSubmit(); else f.submit(); }); });
  });

  // ---------- Admin: warn before leaving a form with unsaved changes ----------
  var dirtyForms = [];
  document.querySelectorAll('.gatecraft-admin form').forEach(function (f) {
    if ((f.getAttribute('method') || 'get').toLowerCase() !== 'post' || !f.querySelector('.btn-save, button[type=submit].btn-save')) return;
    var state = { dirty: false };
    var mark = function (e) { if (e && e.isTrusted === false) return; state.dirty = true; };
    f.addEventListener('input', mark); f.addEventListener('change', mark);
    f.addEventListener('submit', function () { state.dirty = false; });
    dirtyForms.push(state);
  });
  if (dirtyForms.length) window.addEventListener('beforeunload', function (e) {
    if (dirtyForms.some(function (s) { return s.dirty; })) { e.preventDefault(); e.returnValue = ''; return ''; }
  });

  // ---------- Audience: tick all, and recount when the event for a notice changes ----------
  var audAll = document.querySelector('[data-aud-all]');
  if (audAll) audAll.addEventListener('change', function () { document.querySelectorAll('[data-aud-bulk] input[name="ids[]"]').forEach(function (c) { c.checked = audAll.checked; }); });
  var notice = document.getElementById('f_event_notice');
  if (notice) notice.addEventListener('change', function () { var u = new URL(location.href); u.searchParams.set('purpose', 'event'); u.searchParams.set('event_notice', notice.value); location.href = u.toString(); });
  var sendAt = document.getElementById('f_send_at');
  if (sendAt) {
    var syncWhen = function () { var later = !!document.querySelector('input[name=when][value=later]:checked'); sendAt.closest('.field').hidden = !later; sendAt.required = later; };
    document.querySelectorAll('input[name=when]').forEach(function (r) { r.addEventListener('change', syncWhen); }); syncWhen();
  }

  // ---------- Settings: brand colour and live preview ----------
  var hex = document.getElementById('f_brand_color');
  var preview = document.querySelector('[data-brand-preview]');
  var applyColor = function (c) {
    if (!/^#[0-9a-fA-F]{6}$/.test(c) || !preview) return;
    var n = parseInt(c.slice(1), 16), ch = [(n >> 16) & 255, (n >> 8) & 255, n & 255].map(function (v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); });
    var on = (0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2]) > 0.4 ? '#0b0d12' : '#ffffff';
    preview.style.setProperty('--brand', c); preview.style.setProperty('--on-brand', on);
    document.querySelectorAll('.swatch').forEach(function (s) { s.setAttribute('aria-pressed', s.getAttribute('data-color') === c.toLowerCase() ? 'true' : 'false'); });
  };
  if (hex) {
    hex.addEventListener('input', function () { applyColor(hex.value.trim()); });
    document.querySelectorAll('.swatch').forEach(function (s) {
      s.style.background = s.getAttribute('data-color');
      s.addEventListener('click', function () { hex.value = s.getAttribute('data-color'); applyColor(hex.value); });
    });
    var custom = document.querySelector('[data-brand-custom]');
    if (custom) {
      colourPicker(hex, custom, custom.closest('.swatches'));
      var paintCustom = function () { var on = !document.querySelector('.swatch[aria-pressed=true]') && /^#[0-9a-fA-F]{6}$/.test(hex.value.trim()); custom.classList.toggle('on', on); custom.style.setProperty('--pick', on ? hex.value.trim() : 'transparent'); };
      hex.addEventListener('input', paintCustom); document.querySelectorAll('.swatch').forEach(function (s) { s.addEventListener('click', paintCustom); }); paintCustom();
    }
    applyColor(hex.value.trim());
  }
  var nameInput = document.getElementById('f_brand_name');
  if (nameInput && preview) nameInput.addEventListener('input', function () { preview.querySelectorAll('[data-pv-name]').forEach(function (el) { el.textContent = nameInput.value || 'Gatecraft'; }); });
  document.querySelectorAll('input[name=button_shape]').forEach(function (r) {
    r.addEventListener('change', function () { if (preview) preview.setAttribute('data-shape', r.value); });
  });

  // ---------- Settings: email template editor ----------
  var tplForm = document.querySelector('[data-tpl-editor]');
  if (tplForm) {
    var sample = JSON.parse(tplForm.getAttribute('data-sample') || '{}');
    var last = tplForm.querySelector('textarea[name=body]');
    var fill = function (t) { return (t || '').replace(/\{([a-z_]+)\}/g, function (m, k) { return Object.prototype.hasOwnProperty.call(sample, k) ? sample[k] : m; }); };
    var render = function () {
      ['subject', 'heading', 'body', 'button'].forEach(function (k) {
        var el = tplForm.querySelector('[name=' + k + ']'), out = document.querySelector('[data-pv="' + k + '"]');
        if (el && out) out.textContent = fill(el.value);
      });
      var btn = document.querySelector('[data-pv="button"]');
      if (btn) btn.hidden = !tplForm.querySelector('[name=button]').value.trim();
    };
    tplForm.querySelectorAll('input,textarea').forEach(function (el) {
      el.addEventListener('input', render);
      el.addEventListener('focus', function () { if (el.type !== 'checkbox') last = el; });
    });
    document.querySelectorAll('[data-var]').forEach(function (b) {
      b.addEventListener('click', function () {
        if (!last) return;
        var v = '{' + b.getAttribute('data-var') + '}', s = last.selectionStart || last.value.length, en = last.selectionEnd || s;
        last.value = last.value.slice(0, s) + v + last.value.slice(en);
        last.focus(); last.selectionStart = last.selectionEnd = s + v.length; render();
      });
    });
    render();
  }

  // Tier form: clear the sale dates so the tier sells immediately.
  document.addEventListener('click', function (e) {
    var c = e.target.closest('[data-clear-dates]');
    if (!c) return;
    c.closest('.sale-dates').querySelectorAll('input[type=datetime-local]').forEach(function (i) { i.value = ''; });
  });

  // Generic repeatable rows: <button data-add-row="template-id" data-target="rows-name">.
  document.querySelectorAll('[data-add-row]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var tpl = document.getElementById(btn.getAttribute('data-add-row'));
      var list = document.querySelector('[data-rows="' + btn.getAttribute('data-target') + '"]');
      if (!tpl || !list) return;
      var key = 'n' + Date.now().toString(36);
      var wrap = document.createElement('div');
      wrap.innerHTML = tpl.innerHTML.split('__k__').join(key);
      while (wrap.firstElementChild) list.appendChild(wrap.firstElementChild);
      var first = list.lastElementChild && list.lastElementChild.querySelector('input[type=text]');
      if (first) first.focus();
    });
  });

  // Venue sections: add a row.
  var seatSync = function () {};
  var addSec = document.querySelector('[data-add-section]');
  if (addSec) addSec.addEventListener('click', function () {
    var list = document.querySelector('[data-sections]'), tpl = document.getElementById('section-row');
    if (!list || !tpl) return;
    var n = Date.now();
    var frag = tpl.content.cloneNode(true);
    frag.querySelectorAll('[id*="__k__"]').forEach(function (el) { el.id = el.id.replace('__k__', 'n' + n); });
    frag.querySelectorAll('label[for*="__k__"]').forEach(function (el) { el.setAttribute('for', el.getAttribute('for').replace('__k__', 'n' + n)); });
    list.appendChild(frag);
    var rows = list.querySelectorAll('[data-row]'), last = rows[rows.length - 1], inp = last && last.querySelector('input[type=text]');
    if (inp) inp.focus();
    seatSync();
  });
  document.addEventListener('click', function (e) {
    var rm = e.target.closest('[data-remove-row]');
    if (rm) { rm.closest('[data-row]').remove(); seatSync(); }
  });

  // Venue seats: a live bar of the sections and a check of their sum against the total.
  var seatEd = document.querySelector('[data-seat-editor]');
  if (seatEd) {
    var totalIn = document.querySelector('[data-seat-total]'), bar = seatEd.querySelector('[data-seat-bar]'), sum = seatEd.querySelector('[data-seat-summary]');
    var T = function (s) { return window.gcT ? window.gcT(s) : s; };
    seatSync = function () {
      var rows = seatEd.querySelectorAll('[data-row]'), caps = [], total = parseInt(totalIn && totalIn.value, 10) || 0, all = 0;
      rows.forEach(function (r, i) {
        var c = parseInt((r.querySelector('[data-sec-cap]') || {}).value, 10) || 0;
        caps.push(c); all += c;
        var dot = r.querySelector('[data-sec-dot]'); if (dot) dot.className = 'dot sc-' + (i % 8);
      });
      var base = Math.max(total, all) || 1;
      rows.forEach(function (r, i) { var sh = r.querySelector('[data-sec-share]'); if (sh) sh.textContent = caps[i] ? Math.round(caps[i] * 100 / base) + '%' : ''; });
      bar.textContent = '';
      caps.forEach(function (c, i) { if (!c) return; var s = document.createElement('span'); s.className = 'sc-' + (i % 8); s.style.flexGrow = String(c); bar.appendChild(s); });
      if (total > all && all > 0) { var f = document.createElement('span'); f.className = 'sc-free'; f.style.flexGrow = String(total - all); bar.appendChild(f); }
      bar.hidden = all === 0;
      sum.className = 'small';
      if (!rows.length || all === 0) sum.textContent = total ? T('One space with {1} seats.').replace('{1}', total) : T('Enter the total seats, or add sections.');
      else if (total && all > total) { sum.className = 'small text-red strong'; sum.textContent = T('Sections add up to {1} seats, more than the {2} total. Raise the total or lower a section.').replace('{1}', all).replace('{2}', total); }
      else if (!total) sum.textContent = T('Total: {1} seats, the sum of the sections.').replace('{1}', all);
      else if (total > all) sum.textContent = T('{1} of {2} seats are in sections. {3} are not in any section.').replace('{1}', all).replace('{2}', total).replace('{3}', total - all);
      else { sum.className = 'small text-green strong'; sum.textContent = T('All {1} seats are in sections.').replace('{1}', total); }
    };
    seatEd.addEventListener('input', seatSync);
    if (totalIn) totalIn.addEventListener('input', seatSync);
    seatSync();
  }
})();

/* Gatecraft sidebar on narrow screens (the Menu button), and the event ⋯ menu closing on an outside click or Escape. */
(function () {
  'use strict';
  function ready(fn) { if (document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn); }
  ready(function () {
    var btn = document.querySelector('.gatecraft [data-gc-menu]');
    var side = document.getElementById('gc-side');
    function set(open) { if (!btn || !side) return; side.classList.toggle('open', open); btn.setAttribute('aria-expanded', open ? 'true' : 'false'); }
    if (btn && side) btn.addEventListener('click', function (e) { e.stopPropagation(); document.querySelectorAll('.gatecraft details.ev-more[open]').forEach(function (d) { d.removeAttribute('open'); }); set(!side.classList.contains('open')); });
    document.addEventListener('click', function (e) {
      if (side && side.classList.contains('open') && !side.contains(e.target)) set(false);
      document.querySelectorAll('.gatecraft details.ev-more[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
    });
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape') return;
      if (side && side.classList.contains('open')) { set(false); btn.focus(); }
      document.querySelectorAll('.gatecraft details.ev-more[open]').forEach(function (d) { d.removeAttribute('open'); var s = d.querySelector('summary'); if (s) s.focus(); });
    });
  });
})();
