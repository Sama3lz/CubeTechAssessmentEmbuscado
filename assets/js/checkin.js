/*
 * Staff check-in screen.
 *  - typed / USB-scanned codes  -> POST to checkin_api.php
 *  - camera scanning (jsQR)     -> same endpoint; result shown ~2 s, then the next scan starts
 *  - live "18 / 25 checked in" counter (updated after every scan and every 10 s)
 */
(function () {
  'use strict';

  var root = document.getElementById('checkin');
  if (!root) { return; }

  var eventId = root.getAttribute('data-event');
  var endpoint = root.getAttribute('data-endpoint');
  var csrf = root.getAttribute('data-csrf');
  var assetBase = root.getAttribute('data-asset-base') || '';

  var form = document.getElementById('manual-form');
  var input = document.getElementById('code');
  var resultEl = document.getElementById('result');
  var iconEl = document.getElementById('result-icon');
  var titleEl = document.getElementById('result-title');
  var nameEl = document.getElementById('result-name');
  var msgEl = document.getElementById('result-msg');
  var codeEl = document.getElementById('result-code');
  var recentEl = document.getElementById('recent');
  var countIn = document.getElementById('count-in');
  var countTotal = document.getElementById('count-total');
  var countBar = document.getElementById('count-bar');

  var ICONS = { ok: '✔', warn: '⚠', bad: '✖', idle: '⌖' };
  var busy = false;

  function classFor(result) {
    if (result === 'ok') { return 'ok'; }
    if (result === 'already') { return 'warn'; }
    return 'bad';
  }

  function setPanel(cls, title, name, msg, code) {
    resultEl.className = 'result result-' + cls;
    iconEl.textContent = ICONS[cls];
    titleEl.textContent = title || '';
    nameEl.textContent = name || '';
    msgEl.textContent = msg || '';
    codeEl.textContent = code || '';
  }

  function resetPanel() {
    setPanel('idle', 'Ready to check in', '', 'Scan a QR code with the camera or type a ticket code below.', '');
  }

  function updateCounts(data) {
    if (typeof data.checked_in !== 'number') { return; }
    countIn.textContent = data.checked_in;
    countTotal.textContent = data.total;
    countBar.style.width = (data.total > 0 ? Math.round(data.checked_in / data.total * 100) : 0) + '%';
  }

  function addRecent(data) {
    var empty = document.getElementById('recent-empty');
    if (empty) { empty.remove(); }
    var li = document.createElement('li');
    var cls = classFor(data.result);
    li.className = 'recent-' + cls;
    var time = new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' });
    var strong = document.createElement('strong');
    strong.textContent = data.name || data.code || 'Unknown code';
    li.appendChild(document.createTextNode(ICONS[cls] + ' '));
    li.appendChild(strong);
    li.appendChild(document.createTextNode(' — ' + (data.title || 'Error') + ' · ' + time));
    recentEl.insertBefore(li, recentEl.firstChild);
    while (recentEl.children.length > 10) { recentEl.removeChild(recentEl.lastChild); }
  }

  function showResult(data) {
    var cls = classFor(data.result);
    setPanel(cls, data.title || 'Error', data.name, data.message, data.code);
    addRecent(data);
    updateCounts(data);
    if (navigator.vibrate) { navigator.vibrate(data.result === 'ok' ? 60 : [90, 60, 90]); }
  }

  /** Send one code to the server. Always resolves with a result object. */
  function submitCode(code) {
    if (busy) { return Promise.resolve(null); }
    busy = true;
    return fetch(endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ event_id: eventId, code: code })
    }).then(function (r) {
      return r.json().catch(function () {
        return { result: 'error', title: 'Server error', message: 'The server sent an unexpected reply.' };
      }).then(function (d) {
        if (r.status === 401) { d.title = 'Signed out'; }
        if (d.result === 'error' && !d.title) { d.title = 'Error'; }
        return d;
      });
    }).catch(function () {
      return { result: 'error', title: 'No connection', message: 'Could not reach the server. Check the connection and try again.' };
    }).then(function (d) {
      busy = false;
      showResult(d);
      return d;
    });
  }

  /* ---------- Typed / USB-scanner entry ---------- */
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var code = input.value.trim();
    if (!code) { input.focus(); return; }
    submitCode(code).then(function () {
      input.value = '';
      input.focus();
    });
  });

  /* ---------- Live counter ---------- */
  setInterval(function () {
    if (document.hidden) { return; }
    fetch(endpoint + '?counts=1&event_id=' + encodeURIComponent(eventId), {
      credentials: 'same-origin', headers: { 'Accept': 'application/json' }
    }).then(function (r) { return r.json(); }).then(updateCounts).catch(function () {});
  }, 10000);

  /* ---------- Camera scanning ---------- */
  var toggle = document.getElementById('camera-toggle');
  var statusEl = document.getElementById('camera-status');
  var box = document.getElementById('camera-box');
  var video = document.getElementById('cam');
  var canvas = document.getElementById('cam-canvas');
  var ctx = canvas.getContext('2d', { willReadFrequently: true });
  var stream = null;
  var scanning = false;
  var lastCode = '';
  var lastAt = 0;

  var hasCamera = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
  if (!hasCamera) {
    var secure = window.isSecureContext;
    statusEl.textContent = secure
      ? 'This browser cannot open the camera. Type the ticket code instead.'
      : 'The camera only works over HTTPS (or on localhost). Open this site with https:// to scan. Typing a code still works.';
  } else {
    toggle.hidden = false;
  }

  function loadJsQR() {
    if (window.jsQR) { return Promise.resolve(); }
    return window.CubeTech.loadFirst([
      assetBase + 'vendor/jsQR.js',
      'https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js',
      'https://unpkg.com/jsqr@1.4.0/dist/jsQR.js'
    ]);
  }

  function stopCamera() {
    scanning = false;
    if (stream) {
      stream.getTracks().forEach(function (t) { t.stop(); });
      stream = null;
    }
    video.srcObject = null;
    box.hidden = true;
    toggle.textContent = 'Start camera';
  }

  function describeCameraError(err) {
    var name = err && err.name;
    if (name === 'NotAllowedError' || name === 'SecurityError') {
      return 'Camera permission was blocked. Allow the camera for this site in your browser settings, or type the code instead.';
    }
    if (name === 'NotFoundError' || name === 'OverconstrainedError') {
      return 'No camera was found on this device. Type the code instead.';
    }
    if (name === 'NotReadableError') {
      return 'The camera is busy in another app. Close it and try again, or type the code.';
    }
    return 'The camera could not start. Type the code instead.';
  }

  function tick() {
    if (!scanning) { return; }
    if (video.readyState === video.HAVE_ENOUGH_DATA && video.videoWidth) {
      var scale = Math.min(1, 640 / video.videoWidth);
      var w = Math.round(video.videoWidth * scale);
      var h = Math.round(video.videoHeight * scale);
      canvas.width = w;
      canvas.height = h;
      ctx.drawImage(video, 0, 0, w, h);
      var img = ctx.getImageData(0, 0, w, h);
      var hit = window.jsQR(img.data, w, h, { inversionAttempts: 'dontInvert' });
      if (hit && hit.data) {
        var text = hit.data.trim();
        var now = Date.now();
        // The same code still held in front of the camera is ignored until it has been
        // out of view for 1.5 seconds, so one ticket is not scanned over and over.
        if (text && text === lastCode && now - lastAt < 1500) {
          lastAt = now;
        } else if (text) {
          lastCode = text;
          lastAt = now;
          handleScan(text);
          return;
        }
      }
    }
    setTimeout(function () { requestAnimationFrame(tick); }, 80);
  }

  function handleScan(text) {
    scanning = false;
    submitCode(text).then(function () {
      // Show the result for ~2 seconds, then get ready for the next scan.
      setTimeout(function () {
        lastAt = Date.now(); // a ticket still in view right now will not be re-scanned
        if (stream) {
          resetPanel();
          scanning = true;
          tick();
        }
      }, 2000);
    });
  }

  toggle.addEventListener('click', function () {
    if (stream) { stopCamera(); statusEl.textContent = 'Camera stopped.'; return; }
    statusEl.textContent = 'Starting camera…';
    toggle.disabled = true;
    loadJsQR().then(function () {
      return navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
    }).then(function (s) {
      stream = s;
      video.srcObject = s;
      return video.play();
    }).then(function () {
      box.hidden = false;
      toggle.textContent = 'Stop camera';
      statusEl.textContent = 'Point the camera at a ticket QR code.';
      scanning = true;
      tick();
    }).catch(function (err) {
      stopCamera();
      statusEl.textContent = (err && err.message === 'Could not load script')
        ? 'The QR scanner library could not load (no internet?). Type the code instead.'
        : describeCameraError(err);
    }).then(function () {
      toggle.disabled = false;
    });
  });

  window.addEventListener('pagehide', stopCamera);
})();
