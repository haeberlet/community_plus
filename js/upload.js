/*
 * Community Plus: upload into the current album (KONZEPT.md 12.5).
 * A click on the button opens the file selection at once; files can also be
 * dropped on the page. The files go up one after the other, sorted by name
 * (2 before 10), in chunks; placeholders with progress appear above the
 * photos; while they are scrolled out of view, a small bar at the bottom of
 * the screen shows the progress. At the end the page reloads where it was and
 * a message names skipped files; new photos in view light up briefly.
 */
(function () {
  'use strict';

  var cfg, btn, input, area, floater, overlay, busy = false, cancelled = false, KEY = 'communityPlusUploadDone';

  function t(key) {
    var s = cfg.text[key] || key, args = Array.prototype.slice.call(arguments, 1);
    return s.replace(/%[sd]/g, function () { return args.length ? String(args.shift()) : ''; });
  }
  function esc(s) {
    return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; });
  }
  function isDark() {
    var el = document.body;
    while (el) {
      var m = getComputedStyle(el).backgroundColor.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/);
      if (m && (m[4] === undefined || parseFloat(m[4]) > 0.5)) {
        return (0.299 * m[1] + 0.587 * m[2] + 0.114 * m[3]) < 128;
      }
      el = el.parentElement;
    }
    return false;
  }
  function ext(name) {
    var i = name.lastIndexOf('.');
    return i < 0 ? '' : name.slice(i + 1).toLowerCase();
  }
  function randomId() {
    var a = new Uint8Array(12), s = '';
    (window.crypto || window.msCrypto).getRandomValues(a);
    for (var i = 0; i < a.length; i++) { s += ('0' + a[i].toString(16)).slice(-2); }
    return s;
  }

  // --- the area with the placeholders -----------------------------------------

  function makeArea() {
    area = document.createElement('div');
    area.className = 'community-plus-upload' + (isDark() ? ' community-plus-dark' : '');
    area.innerHTML = '<div class="community-plus-upload-head"><span class="community-plus-upload-count"></span>'
      + '<button type="button" class="community-plus-upload-cancel">' + esc(t('cancel')) + '</button>'
      + '<span class="community-plus-upload-bar"><span></span></span></div><div class="community-plus-upload-grid"></div>';
    var anchor = document.getElementById('thumbnails');
    if (anchor && anchor.parentNode) {
      anchor.parentNode.insertBefore(area, anchor);
    } else {
      var content = document.getElementById('content') || document.querySelector('main') || document.body;
      content.insertBefore(area, content.firstChild);
    }

    // the same line at the bottom of the screen while the one above the photos is out of view
    floater = document.createElement('div');
    floater.className = 'community-plus-toast community-plus-upload-float' + (isDark() ? ' community-plus-dark' : '');
    floater.setAttribute('role', 'status');
    floater.hidden = true;
    floater.innerHTML = area.querySelector('.community-plus-upload-head').innerHTML;
    document.body.appendChild(floater);
    var queued = false;
    function place() {
      queued = false;
      if (!floater) { return; }
      var r = area.querySelector('.community-plus-upload-head').getBoundingClientRect(), top = 0;
      Array.prototype.forEach.call(document.querySelectorAll('.sticky-top, .fixed-top'), function (bar) {
        var b = bar.getBoundingClientRect();
        if (b.top <= 0 && b.bottom > top) { top = b.bottom; }
      });
      floater.hidden = r.bottom > top && r.top < window.innerHeight;
    }
    function queue() { if (!queued) { queued = true; requestAnimationFrame(place); } }
    window.addEventListener('scroll', queue, { passive: true });
    window.addEventListener('resize', queue);
    place();

    Array.prototype.forEach.call(document.querySelectorAll('.community-plus-upload-cancel'), function (b) {
      b.addEventListener('click', function () {
        cancelled = true;
        Array.prototype.forEach.call(document.querySelectorAll('.community-plus-upload-cancel'), function (x) { x.disabled = true; });
      });
    });
  }

  function tile(file) {
    var el = document.createElement('div');
    el.className = 'community-plus-upload-tile';
    el.innerHTML = '<span class="community-plus-upload-img"></span><span class="community-plus-upload-state"></span>'
      + '<span class="community-plus-upload-progress"><span></span></span><span class="community-plus-upload-name">' + esc(file.name) + '</span>';
    if (/^image\/(jpeg|png|gif|webp)$/.test(file.type)) {
      el.querySelector('.community-plus-upload-img').style.backgroundImage = 'url("' + URL.createObjectURL(file) + '")';
    }
    area.querySelector('.community-plus-upload-grid').appendChild(el);
    return el;
  }

  function setProgress(el, fraction) {
    el.querySelector('.community-plus-upload-progress span').style.width = Math.round(fraction * 100) + '%';
  }
  function setState(el, kind, title) {
    el.classList.add('community-plus-upload-' + kind);
    if (title) { el.title = title; }
  }

  // --- sending ----------------------------------------------------------------

  function sendChunk(file, id, index, count, onProgress) {
    return new Promise(function (resolve, reject) {
      var start = index * cfg.chunkSize, form = new FormData();
      form.append('cat_id', cfg.catId);
      form.append('name', file.name);
      form.append('upload_id', id);
      form.append('chunk', index);
      form.append('chunks', count);
      form.append('pwg_token', cfg.token);
      form.append('file', file.slice(start, start + cfg.chunkSize), file.name);
      var xhr = new XMLHttpRequest();
      xhr.open('POST', cfg.ws + '&method=communityPlus.images.upload');
      xhr.withCredentials = true;
      xhr.upload.onprogress = function (e) { if (e.lengthComputable) { onProgress((start + e.loaded) / file.size); } };
      xhr.onload = function () {
        try {
          var j = JSON.parse(xhr.responseText);
          if (j.stat !== 'ok') { return reject(new Error(j.message)); }
          resolve(j.result);
        } catch (err) { reject(err); }
      };
      xhr.onerror = function () { reject(new Error('network')); };
      xhr.send(form);
    });
  }

  function upload(file, el) {
    var count = Math.max(1, Math.ceil(file.size / cfg.chunkSize)), id = randomId(), index = 0;
    function next() {
      return sendChunk(file, id, index, count, function (f) { setProgress(el, Math.min(1, f)); }).then(function (r) {
        if (r.status === 'chunk') { index++; return next(); }
        return r;
      });
    }
    return next();
  }

  function start(files) {
    if (busy) { return; }
    files = Array.prototype.slice.call(files);
    if (!files.length) { return; }
    // a new upload closes the message of the last action
    Array.prototype.forEach.call(document.querySelectorAll('.community-plus-toast'), function (x) { x.remove(); });
    files.sort(function (a, b) { return a.name.localeCompare(b.name, undefined, { numeric: true, sensitivity: 'base' }); });

    busy = true;
    cancelled = false;
    makeArea();
    var summary = { uploaded: 0, added: 0, ids: [], skipped: [] };
    var tiles = files.map(tile), done = 0, total = files.length;
    function head() {
      [area, floater].forEach(function (box) {
        box.querySelector('.community-plus-upload-count').textContent = t('progress', Math.min(done + 1, total), total);
        box.querySelector('.community-plus-upload-bar span').style.width = Math.round(done / total * 100) + '%';
      });
    }
    head();

    var chain = Promise.resolve();
    files.forEach(function (file, i) {
      chain = chain.then(function () {
        var el = tiles[i];
        if (cancelled) {
          setState(el, 'skipped', cfg.text.reasons.cancelled);
          summary.skipped.push({ name: file.name, reason: 'cancelled' });
          return;
        }
        if (cfg.exts.indexOf(ext(file.name)) < 0) {
          setState(el, 'skipped', cfg.text.reasons.format);
          summary.skipped.push({ name: file.name, reason: 'format' });
          return;
        }
        el.classList.add('community-plus-upload-active');
        return upload(file, el).then(function (r) {
          el.classList.remove('community-plus-upload-active');
          setProgress(el, 1);
          if (r.status === 'uploaded' || r.status === 'added') {
            setState(el, 'ok');
            summary[r.status === 'uploaded' ? 'uploaded' : 'added']++;
            summary.ids.push(r.image_id);
          } else {
            setState(el, 'skipped', cfg.text.reasons[r.reason] || cfg.text.reasons.failed);
            summary.skipped.push({ name: file.name, reason: r.reason || 'failed', by: r.by || '' });
          }
        }).catch(function () {
          el.classList.remove('community-plus-upload-active');
          setState(el, 'skipped', cfg.text.reasons.failed);
          summary.skipped.push({ name: file.name, reason: 'failed' });
        }).then(function () { done++; head(); });
      });
    });

    chain.then(function () {
      busy = false;
      try { sessionStorage.setItem(KEY, JSON.stringify({ cat: cfg.catId, summary: summary })); } catch (e) {}
      window.location.reload();
    });
  }

  // --- message after the reload -------------------------------------------------

  function report() {
    var raw = null;
    try { raw = sessionStorage.getItem(KEY); sessionStorage.removeItem(KEY); } catch (e) {}
    if (!raw) { return; }
    var data = JSON.parse(raw);
    if (data.cat !== cfg.catId) { return; }
    var s = data.summary, lines = [];
    if (s.uploaded) { lines.push(s.uploaded === 1 ? t('uploadedOne') : t('uploadedMany', s.uploaded)); }
    if (s.added) { lines.push(s.added === 1 ? t('addedOne') : t('addedMany', s.added)); }

    var found = [];
    s.ids.forEach(function (id) {
      var re = new RegExp('picture\\.php\\?/' + id + '(/|$)');
      Array.prototype.forEach.call(document.querySelectorAll('a[href*="picture.php?/' + id + '"]'), function (a) {
        // only visible thumbnails: themes also keep hidden links, e.g. for the slideshow
        // (Bootstrap Darkroom keeps those of the slideshow in a box without height)
        if (re.test(a.getAttribute('href')) && a.offsetParent !== null) {
          var box = a.closest('.card, li, .col-outer') || a;
          if (found.indexOf(box) < 0 && box.getBoundingClientRect().height > 0) { found.push(box); }
        }
      });
    });

    var toast = document.createElement('div');
    toast.className = 'community-plus-toast' + (isDark() ? ' community-plus-dark' : '');
    toast.setAttribute('role', 'status');
    var html = '<div class="community-plus-toast-text">' + lines.map(esc).join(' ');
    if (s.skipped.length) {
      html += (lines.length ? '<br>' : '') + esc(s.skipped.length === 1 ? t('skippedOne') : t('skippedMany', s.skipped.length)) + '<ul>'
        + s.skipped.map(function (k) {
          var why = k.reason === 'exists' ? cfg.text.reasons.exists.replace('%s', k.by) : (cfg.text.reasons[k.reason] || cfg.text.reasons.failed);
          return '<li>' + esc(k.name) + ' · ' + esc(why) + '</li>';
        }).join('') + '</ul>';
    }
    html += '</div>';
    html += '<button type="button" data-cp="close" aria-label="' + esc(t('close')) + '">✕</button>';
    toast.innerHTML = html;
    document.body.appendChild(toast);
    toast.addEventListener('click', function (e) {
      var b = e.target.closest('[data-cp]');
      if (b && b.getAttribute('data-cp') === 'close') { toast.remove(); }
    });
    // after the browser has put the page back where it was; the page is not moved
    function light() { found.forEach(function (box) { box.classList.add('community-plus-new-photo'); }); }
    if (document.readyState === 'complete') { setTimeout(light, 0); } else { window.addEventListener('load', function () { setTimeout(light, 0); }); }
  }

  // --- start ------------------------------------------------------------------

  function dropOverlay(show) {
    if (!overlay) {
      overlay = document.createElement('div');
      overlay.className = 'community-plus-drop' + (isDark() ? ' community-plus-dark' : '');
      overlay.innerHTML = '<div>' + esc(cfg.text.drop) + '</div>';
      document.body.appendChild(overlay);
    }
    overlay.hidden = !show;
  }

  function init() {
    cfg = window.communityPlusUpload;
    btn = document.getElementById('communityPlusUploadButton');
    if (!cfg || !btn) { return; }

    input = document.createElement('input');
    input.type = 'file';
    input.multiple = true;
    input.accept = cfg.exts.map(function (e) { return '.' + e; }).join(',');
    input.hidden = true;
    document.body.appendChild(input);
    input.addEventListener('change', function () { start(input.files); input.value = ''; });
    btn.addEventListener('click', function (e) { e.preventDefault(); if (!busy) { input.click(); } });

    // only files from outside the browser page: Chrome also reports "Files"
    // when a photo of the page itself is dragged (NOTES.md P12)
    var depth = 0, inside = false;
    document.addEventListener('dragstart', function () { inside = true; });
    document.addEventListener('dragend', function () { inside = false; });
    function hasFiles(e) { return !inside && e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') >= 0; }
    document.addEventListener('dragenter', function (e) { if (hasFiles(e) && !busy) { depth++; dropOverlay(true); } });
    document.addEventListener('dragleave', function (e) { if (hasFiles(e)) { depth = Math.max(0, depth - 1); if (!depth) { dropOverlay(false); } } });
    document.addEventListener('dragover', function (e) { if (hasFiles(e)) { e.preventDefault(); } });
    document.addEventListener('drop', function (e) {
      if (inside) { inside = false; return; }
      if (!hasFiles(e)) { return; }
      e.preventDefault();
      depth = 0;
      dropOverlay(false);
      start(e.dataTransfer.files);
    });

    window.addEventListener('beforeunload', function (e) {
      if (busy) { e.preventDefault(); e.returnValue = cfg.text.leave; }
    });

    report();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
