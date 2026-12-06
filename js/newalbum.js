/*
 * Community Plus: "New sub-album", and "New album" for admins on the home
 * page (KONZEPT.md 12.12). A small window below the button asks for the name;
 * after "Create" the page goes straight into the new album.
 */
(function () {
  'use strict';

  var cfg, pop, btn;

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

  function place() {
    var r = (window.communityPlusAnchor || function (b) { return b; })(btn).getBoundingClientRect(), w = Math.min(320, window.innerWidth - 32);
    pop.style.width = w + 'px';
    pop.style.left = Math.max(16, Math.min(r.right - w, window.innerWidth - w - 16)) + 'px';
    pop.style.top = (r.bottom + 6) + 'px';
  }

  function open() {
    if (!pop) {
      pop = document.createElement('div');
      pop.className = 'community-plus-pop' + (isDark() ? ' community-plus-dark' : '');
      pop.setAttribute('role', 'dialog');
      pop.setAttribute('aria-labelledby', 'communityPlusNewAlbumTitle');
      pop.innerHTML = '<h4 id="communityPlusNewAlbumTitle">' + esc(cfg.text.title) + '</h4>'
        + '<input type="text" maxlength="255" autocomplete="off" placeholder="' + esc(cfg.text.placeholder) + '" aria-label="' + esc(cfg.text.placeholder) + '">'
        + '<p class="community-plus-pop-error" hidden></p>'
        + '<div class="community-plus-pop-row"><button type="button" class="community-plus-btn">' + esc(cfg.text.create) + '</button></div>';
      document.body.appendChild(pop);
      pop.querySelector('button').addEventListener('click', create);
      pop.querySelector('input').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); create(); }
      });
    }
    pop.hidden = false;
    pop.querySelector('input').value = '';
    pop.querySelector('.community-plus-pop-error').hidden = true;
    place();
    pop.querySelector('input').focus();
  }

  function close(focusBack) {
    if (pop && !pop.hidden) {
      pop.hidden = true;
      if (focusBack) { btn.focus(); }
    }
  }

  function error(text) {
    var p = pop.querySelector('.community-plus-pop-error');
    p.textContent = text;
    p.hidden = false;
  }

  function create() {
    var name = pop.querySelector('input').value.trim();
    if (!name) { return error(cfg.text.empty); }
    var b = pop.querySelector('button');
    b.disabled = true;
    var body = new URLSearchParams({ parent_id: cfg.parentId, name: name, pwg_token: cfg.token });
    fetch(cfg.ws + '&method=communityPlus.albums.create', { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.stat !== 'ok') { throw new Error(j.message || cfg.text.error); }
        window.location.href = j.result.url;
      })
      .catch(function (e) { b.disabled = false; error(e.message || cfg.text.error); });
  }

  function start() {
    cfg = window.communityPlusNewAlbum;
    btn = document.getElementById('communityPlusNewAlbumButton');
    if (!cfg || !btn) { return; }
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      if (pop && !pop.hidden) { close(true); } else { open(); }
    });
    document.addEventListener('click', function (e) {
      if (pop && !pop.hidden && !pop.contains(e.target)) { close(false); }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { close(true); }
    });
    window.addEventListener('resize', function () { if (pop && !pop.hidden) { place(); } });
    window.addEventListener('scroll', function () { if (pop && !pop.hidden) { place(); } }, { passive: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
