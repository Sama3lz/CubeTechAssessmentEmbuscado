/*
 * Shared behaviour for every page:
 *  - renders ticket QR codes with qrcode.js
 *  - confirm dialogs, auto-submit selects, print button
 *
 * qrcode.js is loaded from assets/js/vendor/qrcode.min.js if you place a copy there,
 * otherwise from a public CDN. Drop a local copy in for offline / locked-down networks.
 */
(function () {
  'use strict';

  var script = document.currentScript;
  var BASE = script && script.src ? script.src.replace(/assets\/js\/app\.js.*$/, '') : '';

  /** Load the first script URL in the list that works. */
  function loadFirst(urls) {
    return new Promise(function (resolve, reject) {
      var i = 0;
      (function next() {
        if (i >= urls.length) { reject(new Error('Could not load script')); return; }
        var s = document.createElement('script');
        s.src = urls[i++];
        s.onload = function () { resolve(); };
        s.onerror = function () { s.remove(); next(); };
        document.head.appendChild(s);
      })();
    });
  }
  window.CubeTech = { loadFirst: loadFirst, base: BASE };

  /* ---------- QR codes (qrcode.js) ---------- */
  var qrTargets = document.querySelectorAll('[data-qr]');
  if (qrTargets.length) {
    loadFirst([
      BASE + 'assets/js/vendor/qrcode.min.js',
      'https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js',
      'https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js'
    ]).then(function () {
      Array.prototype.forEach.call(qrTargets, function (el) {
        el.innerHTML = '';
        // The QR content is exactly the ticket code, so any phone QR app shows the same code.
        new QRCode(el, {
          text: el.getAttribute('data-qr'),
          width: 320,
          height: 320,
          colorDark: '#000000',
          colorLight: '#ffffff',
          correctLevel: QRCode.CorrectLevel.M
        });
        el.classList.add('is-ready');
      });
    }).catch(function () {
      var fb = document.getElementById('qr-fallback');
      if (fb) { fb.hidden = false; }
      Array.prototype.forEach.call(qrTargets, function (el) { el.classList.add('is-failed'); });
    });
  }

  /* ---------- Small helpers ---------- */
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute && e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { e.preventDefault(); }
  });

  document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('[data-confirm-btn]');
    if (btn && !window.confirm(btn.getAttribute('data-confirm-btn'))) { e.preventDefault(); return; }
    var printBtn = e.target.closest && e.target.closest('[data-print]');
    if (printBtn) { window.print(); }
  });

  document.addEventListener('change', function (e) {
    if (e.target.matches && e.target.matches('[data-autosubmit]') && e.target.form) { e.target.form.submit(); }
  });
})();
