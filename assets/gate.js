(function () {
  var C = window.CCG || {}, CK = 'ccg_consent', held = false, queued = [];

  function gc(n) { var m = document.cookie.match(new RegExp('(?:^|; )' + n + '=([^;]*)')); return m ? m[1] : null; }
  function sc(n, v) { document.cookie = n + '=' + v + '; max-age=' + 180 * 86400 + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : ''); }
  function get() {
    var p = (gc(CK) || '').split(':');
    return p[1] === C.version && (p[0] === 'yes' || p[0] === 'no') ? p[0] : null;
  }
  function cid() {
    var c = gc('ccg_cid');
    if (!/^[a-f0-9]{16,32}$/.test(c || '')) {
      var a = crypto.getRandomValues(new Uint8Array(12));
      c = Array.prototype.map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
    }
    sc('ccg_cid', c);
    return c;
  }
  function log(v) {
    try { fetch(C.log, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: cid(), c: v, v: C.version }), keepalive: true, credentials: 'omit' }).catch(function () {}); } catch (e) {}
  }
  function el(tag, props, parent) {
    var e = document.createElement(tag), k;
    for (k in props) e[k] = props[k];
    if (parent) parent.appendChild(e);
    return e;
  }

  function loadGA() {
    if (!C.ga || window.ccgGA) return;
    window.ccgGA = 1;
    window.dataLayer = window.dataLayer || [];
    window.gtag = window.gtag || function () { dataLayer.push(arguments); };
    var denied = { analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied' };
    gtag('consent', 'default', denied);
    gtag('consent', 'update', { analytics_storage: 'granted' });
    gtag('js', new Date());
    gtag('config', C.ga);
    el('script', { async: true, src: 'https://www.googletagmanager.com/gtag/js?id=' + C.ga }, document.head);
  }

  // Re-create blocked scripts one at a time so they run in their original order.
  function runScripts(list) {
    var old = list.shift();
    if (!old) return frames();
    var s = document.createElement('script');
    Array.prototype.forEach.call(old.attributes, function (a) {
      if (a.name !== 'type' && a.name.indexOf('data-ccg') !== 0) s.setAttribute(a.name, a.value);
    });
    if (old.dataset.ccgType) s.type = old.dataset.ccgType;
    var src = old.getAttribute('data-ccg-src');
    if (src) { s.async = false; s.onload = s.onerror = function () { runScripts(list); }; s.src = src; } else { s.text = old.text; }
    old.parentNode.replaceChild(s, old);
    if (!src) runScripts(list);
  }
  function frames() {
    document.querySelectorAll('iframe[data-ccg-src],iframe[data-prc-src]').forEach(function (f) {
      if (f.ccgBox) f.ccgBox.remove();
      f.style.display = f.ccgDisplay || '';
      var u = f.getAttribute('data-ccg-src') || f.getAttribute('data-prc-src');
      f.removeAttribute('data-ccg-src');
      f.removeAttribute('data-prc-src');
      f.src = u;
    });
    document.querySelectorAll('.prc-vid[data-prc-embed]').forEach(function (d) {
      var u = d.getAttribute('data-prc-embed');
      d.removeAttribute('data-prc-embed');
      d.textContent = '';
      el('iframe', { src: u, title: d.getAttribute('data-prc-title') || 'Video', allowFullscreen: true, allow: 'autoplay; encrypted-media; picture-in-picture; fullscreen' }, d);
    });
  }
  function release() {
    queued.splice(0).forEach(function (q) { q.box.remove(); q.fn(); });
    loadGA();
    // Older Donorbox markup on putneyrotary.org.uk relies on widget.js being present.
    if (document.querySelector('iframe[data-prc-src*="donorbox"]')) {
      el('script', { src: 'https://donorbox.org/widget.js' }, document.body).setAttribute('paypalExpress', 'false');
    }
    if (document.querySelector('script[data-ccg][data-ccg-src*="clarity.ms"],script[data-ccg="tracking"]')) {
      window.clarity = window.clarity || function () { (window.clarity.q = window.clarity.q || []).push(arguments); };
      window.clarity('consentv2', { ad_Storage: 'denied', analytics_Storage: 'granted' });
    }
    runScripts(Array.prototype.slice.call(document.querySelectorAll('script[type="text/plain"][data-ccg]')));
  }

  function box(name, url) {
    var d = el('div', { className: 'ccg-ph' });
    el('p', { textContent: name + ' content is hidden because it uses cookies.' }, d);
    el('button', { type: 'button', textContent: 'Accept cookies and show ' + name }, el('p', {}, d)).onclick = function () { choose('yes'); };
    if (url) el('a', { href: url, target: '_blank', rel: 'noopener', textContent: 'Or open ' + name + ' directly' }, el('p', {}, d));
    return d;
  }
  // Same signature as the earlier Putney code: gate(element, service name, loader, fallback link).
  function gate(node, name, fn, url) {
    if (get() === 'yes') return fn();
    var b = box(name, url);
    node.appendChild(b);
    queued.push({ box: b, fn: fn });
  }
  function placeholders() {
    if (held) return;
    held = true;
    document.querySelectorAll('iframe[data-ccg-src],iframe[data-prc-src]').forEach(function (f) {
      var name = f.getAttribute('data-ccg') || 'Donorbox';
      if (name === 'Google Analytics') return;
      f.ccgBox = box(name, f.getAttribute('data-ccg-src') || f.getAttribute('data-prc-src'));
      f.ccgDisplay = f.style.display;
      f.style.display = 'none';
      f.parentNode.insertBefore(f.ccgBox, f);
    });
    document.querySelectorAll('.prc-vid[data-prc-embed]').forEach(function (d) {
      var u = d.getAttribute('data-prc-embed');
      d.appendChild(box(/vimeo/i.test(u) ? 'Vimeo' : 'YouTube', d.getAttribute('data-prc-watch') || u));
    });
  }

  function clearGA() {
    var d = location.hostname.replace(/^www\./, '');
    document.cookie.split('; ').forEach(function (c) {
      var n = c.split('=')[0];
      if (/^(_ga|_gid|_fbp|_clck|_clsk)/.test(n)) ['', '.' + d, '.www.' + d].forEach(function (dm) { document.cookie = n + '=; max-age=0; path=/' + (dm ? '; domain=' + dm : ''); });
    });
  }
  function close() { var e = document.getElementById('ccg'); if (e) e.remove(); floating(); }
  function choose(v) {
    var prev = get();
    sc(CK, v + ':' + C.version);
    log(v);
    close();
    if (v === 'yes') { if (prev !== 'yes') release(); return; }
    if (C.ga) window['ga-disable-' + C.ga] = true;
    clearGA();
    if (prev === 'yes') setTimeout(function () { location.reload(); }, 400);
  }
  function show() {
    if (document.getElementById('ccg')) return;
    var o = document.getElementById('ccg-open');
    if (o) o.remove();
    var d = el('div', { id: 'ccg' }, document.body);
    d.setAttribute('role', 'region');
    d.setAttribute('aria-label', 'Cookie notice');
    var inner = el('div', { className: 'ccg-in' }, d), p = el('p', { textContent: C.text + ' ' }, inner);
    el('a', { href: C.privacy, textContent: 'Privacy policy' }, p);
    var b = el('div', { className: 'ccg-b' }, inner);
    el('button', { type: 'button', textContent: 'Reject' }, b).onclick = function () { choose('no'); };
    el('button', { type: 'button', textContent: 'Accept' }, b).onclick = function () { choose('yes'); };
  }
  // Corner control. The X shrinks it to a small icon rather than removing it, so visitors
  // can still change their choice. The preference is remembered.
  function floating() {
    if (!C.button || document.getElementById('ccg-open')) return;
    var min = gc('ccg_min') === '1';
    var d = el('div', { id: 'ccg-open', className: min ? 'ccg-min' : '' }, document.body);
    var open = el('button', { type: 'button', className: 'ccg-open-main', textContent: min ? '\uD83C\uDF6A' : 'Cookie settings', title: 'Cookie settings', onclick: show }, d);
    open.setAttribute('aria-label', 'Cookie settings');
    if (min) return;
    var x = el('button', { type: 'button', className: 'ccg-open-x', textContent: '\u00D7', title: 'Minimise' }, d);
    x.setAttribute('aria-label', 'Minimise cookie settings button');
    x.onclick = function () { sc('ccg_min', '1'); d.remove(); floating(); };
  }

  window.ccgSettings = window.prcCookieSettings = show;
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href$="#cookie-settings"]');
    if (a) { e.preventDefault(); show(); }
  });
  window.prcGate = gate;
  (window.ccgQ || []).splice(0).forEach(function (a) { gate.apply(null, a); });
  if (get() === 'yes') { release(); floating(); }
  else { placeholders(); if (get() === 'no') floating(); else show(); }
})();
