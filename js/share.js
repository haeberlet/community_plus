/*
 * Community Plus: "Share" on the album and the photo page (KONZEPT.md 8,
 * 12.10). With a permalink a click copies the link. Without one, a small
 * window below the button suggests one from the album name, converts what
 * is typed, says when a name is taken, creates it and copies the link.
 * Without a clipboard (no HTTPS) the window shows the link selected.
 */
(function () {
  'use strict';

  var cfg, btn, pop, toastEl, timer, checkNo = 0;

  function t(key) { return cfg.text[key]; }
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
  function absolute(url) { return new URL(url, location.href).href; }

  // the same as community_plus_permalink_chars() in PHP
  var MAP = { 'ä': 'ae', 'ö': 'oe', 'ü': 'ue', 'ß': 'ss', 'æ': 'ae', 'œ': 'oe', 'ø': 'o', 'ł': 'l' };
  function chars(s) {
    return s.toLowerCase().replace(/[äöüßæœøł]/g, function (c) { return MAP[c]; })
      .normalize('NFD').replace(/[̀-ͯ]/g, '')
      .replace(/[^a-z0-9_-]+/g, '-').replace(/-{2,}/g, '-').replace(/^[-_]+/, '');
  }

  // the side panel "Edit album" converts in the same way (js/album.js)
  window.communityPlusPermalinkChars = chars;

  function post(method, params) {
    var body = new URLSearchParams(params);
    return fetch(cfg.ws + '&method=' + method, { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.stat !== 'ok') { var e = new Error(j.message || ''); e.code = j.err; throw e; }
        return j.result;
      });
  }

  // --- message ----------------------------------------------------------------------

  function toast(text) {
    if (toastEl) { toastEl.remove(); }
    var el = document.createElement('div');
    el.className = 'community-plus-toast' + (isDark() ? ' community-plus-dark' : '');
    el.setAttribute('role', 'status');
    el.innerHTML = '<div class="community-plus-toast-text">' + esc(text) + '</div>'
      + '<button type="button" aria-label="' + esc(t('close')) + '">✕</button>';
    el.querySelector('button').addEventListener('click', function () { el.remove(); });
    document.body.appendChild(el);
    toastEl = el;
    setTimeout(function () { if (toastEl === el) { el.remove(); toastEl = null; } }, 4000);
  }

  // --- clipboard -------------------------------------------------------------------

  // text: a string or a promise of one; the call stays inside the click, so
  // that browsers which demand it (Safari) allow writing after a request
  function copy(text) {
    var c = navigator.clipboard;
    if (!window.isSecureContext || !c) { return Promise.reject(new Error('no clipboard')); }
    var p = Promise.resolve(text);
    if (window.ClipboardItem && c.write) {
      try {
        return c.write([new ClipboardItem({ 'text/plain': p.then(function (s) { return new Blob([s], { type: 'text/plain' }); }) })])
          .then(function () { return p; })
          .catch(function () { return p.then(function (s) { return c.writeText(s).then(function () { return s; }); }); });
      } catch (e) { /* older browsers: plain text below */ }
    }
    return p.then(function (s) { return c.writeText(s).then(function () { return s; }); });
  }

  // --- small window --------------------------------------------------------------

  function place() {
    var r = (window.communityPlusAnchor || function (b) { return b; })(btn).getBoundingClientRect(), w = Math.min(340, window.innerWidth - 32);
    pop.style.width = w + 'px';
    pop.style.left = Math.max(16, Math.min(r.right - w, window.innerWidth - w - 16)) + 'px';
    pop.style.top = (r.bottom + 6) + 'px';
  }
  function makePop(html) {
    closePop(false);
    pop = document.createElement('div');
    pop.className = 'community-plus-pop community-plus-share' + (isDark() ? ' community-plus-dark' : '');
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-labelledby', 'communityPlusShareTitle');
    pop.innerHTML = html;
    // a click inside never closes it, also when its target is replaced
    pop.addEventListener('click', function (e) { e.stopPropagation(); });
    // keys stay in the window: the theme must not page to the next photo
    pop.addEventListener('keydown', function (e) {
      e.stopPropagation();
      if (e.key === 'Escape') { closePop(true); }
    });
    document.body.appendChild(pop);
    place();
    return pop;
  }
  function closePop(focusBack) {
    if (pop) {
      pop.remove();
      pop = null;
      clearTimeout(timer);
      if (focusBack) { btn.focus(); }
    }
  }

  // no clipboard: the link selected, to copy by hand
  function showLink(url) {
    makePop('<h4 id="communityPlusShareTitle">' + esc(t('copyBy')) + '</h4>'
      + '<input type="text" readonly value="' + esc(url) + '" aria-labelledby="communityPlusShareTitle">');
    var input = pop.querySelector('input');
    input.focus();
    input.select();
  }

  function shareLink() {
    var url = absolute(cfg.link);
    copy(url).then(function () { toast(t('copied')); }).catch(function () { showLink(url); });
  }

  function openCreate() {
    makePop('<h4 id="communityPlusShareTitle">' + esc(t('title')) + '</h4>'
      + '<div class="community-plus-share-field"><span class="community-plus-share-base">' + esc(cfg.base) + '</span>'
      + '<input type="text" maxlength="200" autocomplete="off" spellcheck="false" aria-labelledby="communityPlusShareTitle"></div>'
      + '<p class="community-plus-share-hint" aria-live="polite" hidden></p>'
      + '<div class="community-plus-pop-row"><button type="button" class="community-plus-btn">' + esc(t('create')) + '</button></div>');
    var input = pop.querySelector('input'), create = pop.querySelector('.community-plus-btn');
    create.disabled = true;
    input.addEventListener('input', function () {
      var pos = input.selectionStart, before = chars(input.value.slice(0, pos)), all = chars(input.value);
      if (all !== input.value) {
        input.value = all;
        input.setSelectionRange(before.length, before.length);
      }
      clearTimeout(timer);
      create.disabled = true;
      timer = setTimeout(check, 250);
    });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); if (!create.disabled) { createLink(); } }
    });
    create.addEventListener('click', createLink);
    pop.querySelector('.community-plus-share-hint').addEventListener('click', function (e) {
      var s = e.target.closest('[data-suggest]');
      if (s) { input.value = s.getAttribute('data-suggest'); hint(''); create.disabled = false; input.focus(); }
    });
    post('communityPlus.album.permalink.check', { cat_id: cfg.catId }).then(function (r) {
      if (!pop) { return; }
      input.value = r.suggestion;
      create.disabled = false;
      input.focus();
      input.select();
    }).catch(function () { hint(esc(t('error'))); });
  }

  function hint(html) {
    var p = pop.querySelector('.community-plus-share-hint');
    p.innerHTML = html;
    p.hidden = !html;
  }

  function check() {
    if (!pop) { return; }
    var input = pop.querySelector('input'), create = pop.querySelector('.community-plus-btn');
    var value = input.value.replace(/[-_]+$/, ''), no = ++checkNo;
    if (!value) { hint(esc(t('empty'))); return; }
    if (/^\d+(-.*)?$/.test(value)) { hint(esc(t('digits'))); return; }
    post('communityPlus.album.permalink.check', { cat_id: cfg.catId, permalink: value }).then(function (r) {
      if (!pop || no !== checkNo) { return; }
      if (!r.valid) { hint(esc(t('digits'))); return; }
      if (r.taken) {
        hint(esc(t('taken')) + ' <button type="button" class="community-plus-share-suggest" data-suggest="' + esc(r.suggestion) + '">' + esc(r.suggestion) + '</button>');
        return;
      }
      hint('');
      create.disabled = false;
    }).catch(function () { hint(esc(t('error'))); });
  }

  function createLink() {
    var input = pop.querySelector('input'), create = pop.querySelector('.community-plus-btn');
    create.disabled = true;
    var params = { cat_id: cfg.catId, permalink: input.value, pwg_token: cfg.token };
    if (cfg.imageId) { params.image_id = cfg.imageId; }
    var made = post('communityPlus.album.permalink.set', params).then(function (r) {
      // from now on the button copies with one click
      cfg.link = cfg.imageId ? r.photo_url : r.url;
      return absolute(cfg.link);
    });
    copy(made).then(function () {
      closePop(true);
      toast(t('created'));
    }).catch(function () {
      made.then(function (url) {
        showLink(url);
      }).catch(function (e) {
        if (!pop) { return; }
        create.disabled = false;
        if (e.code === 409) { check(); } else { hint(esc(t('error'))); }
      });
    });
  }

  function start() {
    cfg = window.communityPlusShare;
    btn = document.getElementById('communityPlusShareButton');
    if (!cfg || !btn) { return; }
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      if (pop) { closePop(true); return; }
      if (cfg.link) { shareLink(); } else { openCreate(); }
    });
    document.addEventListener('click', function (e) {
      if (pop && !pop.contains(e.target) && !btn.contains(e.target)) { closePop(false); }
    });
    document.addEventListener('keydown', function (e) {
      if (pop && e.key === 'Escape') { closePop(true); }
    });
    window.addEventListener('resize', function () { if (pop) { place(); } });
    window.addEventListener('scroll', function () { if (pop) { place(); } }, { passive: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
