/*
 * Community Plus: "Edit album" (KONZEPT.md 12.12). The pencil in the toolbar
 * opens a side panel on the right: title, description, album photo, order of
 * the photos and permalink, saved by themselves; for owners "Move" and
 * "Delete album". The panel stays open over page loads in this album.
 */
(function () {
  'use strict';

  var cfg, dark = false, panel = null, data = null, changed = false, toastEl = null, dlg = null;
  var pending = {}, timer = 0, savedTimer = 0, permTimer = 0, permNo = 0;
  var OPEN = 'communityPlusAlbumEdit', MSG = 'communityPlusAlbumMsg';

  // --- small helpers ------------------------------------------------------------

  function t(key) {
    var s = cfg.text[key] !== undefined ? cfg.text[key] : key, args = Array.prototype.slice.call(arguments, 1), i = 0;
    return String(s).replace(/%(?:(\d+)\$)?[sd]/g, function (m, pos) {
      var v = pos ? args[pos - 1] : args[i++];
      return v === undefined ? '' : String(v);
    });
  }
  function esc(s) {
    return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; });
  }
  function isDark(start) {
    var e = start;
    while (e) {
      var c = getComputedStyle(e).backgroundColor, m = c.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/);
      if (m && (m[4] === undefined || parseFloat(m[4]) > 0.5)) { return (0.299 * m[1] + 0.587 * m[2] + 0.114 * m[3]) < 128; }
      e = e.parentElement;
    }
    return false;
  }
  function el(tag, cls, html) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls + (dark ? ' community-plus-dark' : ''); }
    if (html !== undefined) { e.innerHTML = html; }
    return e;
  }
  function store(key, value) {
    try { if (value === null) { sessionStorage.removeItem(key); } else { sessionStorage.setItem(key, value); } } catch (e) {}
  }
  function read(key) {
    try { return sessionStorage.getItem(key); } catch (e) { return null; }
  }
  function chars(s) {
    return window.communityPlusPermalinkChars ? window.communityPlusPermalinkChars(s) : s;
  }

  function form(params) {
    var body = new FormData();
    body.append('pwg_token', cfg.token);
    Object.keys(params || {}).forEach(function (k) {
      var v = params[k];
      if (Array.isArray(v)) { v.forEach(function (x) { body.append(k + '[]', x); }); }
      else { body.append(k, v); }
    });
    return body;
  }
  function post(method, params) {
    return fetch(cfg.ws + '&method=' + method, { method: 'POST', credentials: 'same-origin', body: form(params) })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.stat !== 'ok') { var e = new Error(j.message || 'error'); e.code = j.err; throw e; }
        return j.result;
      });
  }

  // --- messages, also on the next page ---------------------------------------------

  function closeToast() {
    if (toastEl) { toastEl.remove(); toastEl = null; }
  }
  function toast(msg) {
    closeToast();
    Array.prototype.forEach.call(document.querySelectorAll('.community-plus-toast'), function (x) { x.remove(); });
    toastEl = el('div', 'community-plus-toast');
    toastEl.setAttribute('role', 'status');
    toastEl.innerHTML = '<div class="community-plus-toast-text">' + esc(msg.text) + '</div>'
      + (msg.undo ? '<button type="button" data-cp="undo">' + esc(t('undo')) + '</button>' : '')
      + '<button type="button" data-cp="close" aria-label="' + esc(t('close')) + '">✕</button>';
    document.body.appendChild(toastEl);
    var mine = toastEl;
    toastEl.addEventListener('click', function (e) {
      var b = e.target.closest('[data-cp]');
      if (!b) { return; }
      if (b.getAttribute('data-cp') === 'undo' && typeof msg.undo === 'function') { msg.undo(); }
      if (b.getAttribute('data-cp') === 'undo' && typeof msg.undo === 'string') {
        post('communityPlus.undo', { undo_id: msg.undo }).then(function () { window.location.reload(); })
          .catch(function () { toast({ text: t('error') }); });
      }
      mine.remove();
      if (toastEl === mine) { toastEl = null; }
    });
  }
  // reload the page and show the message there
  function reloadWith(msg) {
    store(MSG, JSON.stringify({ page: location.href, msg: msg }));
    window.location.reload();
  }
  function restoreMessage() {
    var raw = read(MSG);
    store(MSG, null);
    if (!raw) { return; }
    try {
      var s = JSON.parse(raw);
      if (s.page === location.href) { toast(s.msg); }
    } catch (e) {}
  }

  // --- side panel ---------------------------------------------------------------------

  function openPanel(focus) {
    store(OPEN, String(cfg.catId));
    if (panel) { return; }
    panel = el('aside', 'community-plus-panel community-plus-album-panel');
    panel.setAttribute('aria-labelledby', 'communityPlusPanelTitle');
    panel.innerHTML = '<div class="community-plus-ph"><h2 id="communityPlusPanelTitle">' + esc(t('editAlbum')) + '</h2><span class="community-plus-ph-icons"></span>'
      + '<button type="button" class="community-plus-sb" data-p="close" data-tip="' + esc(t('close')) + '" aria-label="' + esc(t('close')) + '">' + cfg.icons.close + '</button></div>'
      + '<div class="community-plus-pb"><div class="community-plus-none">…</div></div>'
      + '<div class="community-plus-pf"><span></span><span class="community-plus-saved" aria-live="polite"></span></div>';
    document.body.appendChild(panel);
    document.documentElement.classList.add('community-plus-editing');
    setPressed(true);
    listenPanel();
    post('communityPlus.album.get', { cat_id: cfg.catId }).then(function (d) {
      data = d;
      render();
      if (focus) {
        var f = panel.querySelector('.community-plus-pb input');
        if (f) { f.focus(); }
      }
    }).catch(function () { panel.querySelector('.community-plus-pb').innerHTML = '<div class="community-plus-none">' + esc(t('error')) + '</div>'; });
  }

  function closePanel() {
    store(OPEN, null);
    if (!panel) { return; }
    flush();
    panel.remove();
    panel = null;
    document.documentElement.classList.remove('community-plus-editing');
    setPressed(false);
    // the page shows a new title only after a reload
    if (changed) { window.location.reload(); }
  }

  function setPressed(on) {
    var b = document.getElementById('communityPlusEditAlbumButton');
    if (b) { b.setAttribute('aria-pressed', on ? 'true' : 'false'); }
  }

  function permHint() {
    return data.permalink ? t('permOld') : t('permNone');
  }

  function render() {
    var d = data, h = '';
    // a home album has the name of its member (12.12)
    h += '<label class="community-plus-field"><span>' + esc(t('title')) + '</span>'
      + (d.can_rename ? '<input type="text" data-f="name" maxlength="255" value="' + esc(d.name) + '">'
        : '<input type="text" value="' + esc(d.name) + '" readonly aria-describedby="communityPlusHomeName"><span class="community-plus-field-hint" id="communityPlusHomeName">' + esc(t('homeName')) + '</span>')
      + '</label>';
    h += '<label class="community-plus-field"><span>' + esc(t('description')) + '</span><textarea data-f="comment" rows="4">' + esc(d.comment) + '</textarea></label>';
    h += '<div class="community-plus-field"><span>' + esc(t('cover')) + '</span><div class="community-plus-cover">'
      + (d.cover ? '<img src="' + esc(d.cover.src) + '" alt="">' : '<span class="community-plus-cover-none">' + cfg.icons.emptyalbum + '</span>')
      + '<button type="button" class="community-plus-btn-plain" data-p="cover">' + esc(t('change')) + '</button></div></div>';
    var opts = ['manual', 'date_asc', 'date_desc', 'title', 'added'];
    if (d.order === 'default' || d.order === 'other') { opts.unshift(d.order); }
    h += '<div class="community-plus-field"><label for="communityPlusOrder">' + esc(t('order')) + '</label><div class="community-plus-row2">'
      + '<select id="communityPlusOrder" data-p="order">' + opts.map(function (o) {
        return '<option value="' + o + '"' + (o === d.order ? ' selected' : '') + (o === 'default' || o === 'other' ? ' disabled' : '') + '>' + esc(t('order_' + o)) + '</option>';
      }).join('') + '</select>'
      + (cfg.canArrange ? '<button type="button" class="community-plus-btn-plain" data-p="arrange">' + esc(t('arrange')) + '</button>' : '') + '</div></div>';
    h += '<div class="community-plus-field"><label for="communityPlusPermalink">' + esc(t('permalink')) + '</label>'
      + '<span class="community-plus-share-base">' + esc(cfg.base) + '</span>'
      + '<input type="text" id="communityPlusPermalink" data-perm maxlength="200" autocomplete="off" spellcheck="false" value="' + esc(d.permalink) + '">'
      + '<p class="community-plus-share-hint community-plus-perm-hint" aria-live="polite">' + esc(permHint()) + '</p></div>';
    if (d.can_move || d.can_delete) {
      h += '<div class="community-plus-pline"></div><div class="community-plus-acts">'
        + (d.can_move ? '<button type="button" class="community-plus-act" data-p="move">' + cfg.icons.move + esc(t('moveAlbum')) + '</button>' : '')
        + (d.can_delete ? '<button type="button" class="community-plus-act community-plus-act-danger" data-p="delete">' + cfg.icons.delete + esc(t('deleteAlbum')) + '</button>' : '')
        + '</div>';
    }
    panel.querySelector('.community-plus-pb').innerHTML = h;
    panel.querySelector('.community-plus-ph-icons').innerHTML = d.admin_url
      ? '<a class="community-plus-sb" href="' + esc(d.admin_url) + '" data-tip="' + esc(t('adminArea')) + '" aria-label="' + esc(t('adminArea')) + '">' + cfg.icons.gear + '</a>' : '';
  }

  // --- saving -----------------------------------------------------------------------

  function showSaved(ok) {
    var s = panel && panel.querySelector('.community-plus-saved');
    if (!s) { return; }
    s.textContent = ok ? '✓ ' + t('saved') : t('notSaved');
    s.classList.toggle('community-plus-failed', !ok);
    s.classList.add('on');
    clearTimeout(savedTimer);
    if (ok) { savedTimer = setTimeout(function () { s.classList.remove('on'); }, 1800); }
  }

  function save(params) {
    params.cat_id = cfg.catId;
    return post('communityPlus.album.update', params).then(function (r) {
      changed = true;
      if (data) { ['name', 'comment', 'order'].forEach(function (k) { data[k] = r[k]; }); }
      showSaved(true);
      return r;
    }).catch(function () { showSaved(false); });
  }

  function flushParams() {
    var params = pending;
    pending = {};
    clearTimeout(timer);
    return Object.keys(params).length ? params : null;
  }
  function flush() {
    var params = flushParams();
    if (params) { save(params); }
  }
  // the page is left: the browser still sends it
  function flushOnLeave() {
    var params = flushParams();
    if (!params) { return; }
    params.cat_id = cfg.catId;
    if (navigator.sendBeacon) { navigator.sendBeacon(cfg.ws + '&method=communityPlus.album.update', form(params)); }
  }

  // --- permalink: converted while typing, saved when it is free --------------------

  function permState(text, cls) {
    var p = panel && panel.querySelector('.community-plus-perm-hint');
    if (!p) { return; }
    p.innerHTML = text;
    p.classList.toggle('community-plus-perm-err', cls === 'err');
  }
  function permInput(input) {
    var pos = input.selectionStart, before = chars(input.value.slice(0, pos)), all = chars(input.value);
    if (all !== input.value) {
      input.value = all;
      input.setSelectionRange(before.length, before.length);
    }
    clearTimeout(permTimer);
    permTimer = setTimeout(function () { permCheck(input, false); }, 350);
  }
  // check, and save when asked (leaving the field, Enter)
  function permCheck(input, andSave) {
    clearTimeout(permTimer);
    var value = input.value.replace(/[-_]+$/, ''), no = ++permNo;
    if (value === data.permalink) { permState(esc(permHint())); return; }
    if (!value) {
      permState(esc(t('permRemove')));
      if (andSave) { permSave(''); }
      return;
    }
    if (/^\d+(-.*)?$/.test(value)) { permState(esc(t('digits')), 'err'); return; }
    post('communityPlus.album.permalink.check', { cat_id: cfg.catId, permalink: value }).then(function (r) {
      if (no !== permNo || !panel) { return; }
      if (!r.valid) { permState(esc(t('digits')), 'err'); return; }
      if (r.taken) {
        permState(esc(t('taken')) + ' <button type="button" class="community-plus-share-suggest" data-suggest="' + esc(r.suggestion) + '">' + esc(r.suggestion) + '</button>', 'err');
        return;
      }
      permState(esc(t('permOld')));
      if (andSave) { permSave(value); }
    }).catch(function () { permState(esc(t('error')), 'err'); });
  }
  function permSave(value) {
    post('communityPlus.album.permalink.set', { cat_id: cfg.catId, permalink: value }).then(function (r) {
      data.permalink = r.permalink;
      changed = true;
      var input = panel && panel.querySelector('[data-perm]');
      if (input && document.activeElement !== input) { input.value = r.permalink; }
      permState(esc(permHint()));
      showSaved(true);
    }).catch(function () { showSaved(false); });
  }

  // --- album photo ------------------------------------------------------------------

  function closeDlg() {
    if (dlg) { dlg.remove(); dlg = null; document.documentElement.classList.remove('community-plus-noscroll'); }
  }
  function openCover() {
    closeDlg();
    dlg = el('div', 'community-plus-dlg-bg');
    dlg.innerHTML = '<div class="community-plus-dlg community-plus-cover-dlg" role="dialog" aria-modal="true" aria-labelledby="communityPlusCoverTitle">'
      + '<div class="community-plus-dh"><h2 id="communityPlusCoverTitle">' + esc(t('coverFor', data.name)) + '</h2>'
      + '<button type="button" class="community-plus-ib" data-c="close" aria-label="' + esc(t('close')) + '">' + cfg.icons.close + '</button></div>'
      + '<div class="community-plus-db"><div class="community-plus-none">…</div></div></div>';
    document.body.appendChild(dlg);
    document.documentElement.classList.add('community-plus-noscroll');
    dlg.addEventListener('click', function (e) {
      if (e.target === dlg || e.target.closest('[data-c="close"]')) { closeDlg(); return; }
      var b = e.target.closest('[data-cover]');
      if (b) { setCover(parseInt(b.getAttribute('data-cover'), 10)); }
    });
    dlg.addEventListener('keydown', function (e) { if (e.key !== 'Escape') { e.stopPropagation(); } });
    dlg.querySelector('[data-c="close"]').focus();
    post('communityPlus.album.covers', { cat_id: cfg.catId }).then(function (r) {
      if (!dlg) { return; }
      var body = dlg.querySelector('.community-plus-db');
      if (!r.photos.length) { body.innerHTML = '<div class="community-plus-none">' + esc(t('noPhotos')) + '</div>'; return; }
      var from = r.albums.length > 1
        ? '<label class="community-plus-cover-from">' + esc(t('from')) + ' <select data-from><option value="all">' + esc(t('fromAll')) + '</option>'
          + r.albums.map(function (a, i) { return '<option value="' + a.id + '">' + esc(i ? a.name : t('fromThis')) + '</option>'; }).join('') + '</select></label>'
        : '';
      body.innerHTML = from + '<div class="community-plus-cover-grid"></div>';
      function draw() {
        var sel = body.querySelector('[data-from]'), f = sel ? sel.value : 'all';
        body.querySelector('.community-plus-cover-grid').innerHTML = r.photos.filter(function (p) { return f === 'all' || String(p.album) === f; }).map(function (p) {
          var on = data.cover && data.cover.id === p.id;
          return '<button type="button" data-cover="' + p.id + '"' + (on ? ' class="on" aria-current="true"' : '') + ' title="' + esc(p.name) + '" aria-label="' + esc(p.name) + '">'
            + '<img src="' + esc(p.src) + '" alt="" loading="lazy"></button>';
        }).join('');
      }
      draw();
      if (from) { body.querySelector('[data-from]').addEventListener('change', draw); }
    }).catch(function () { if (dlg) { dlg.querySelector('.community-plus-db').innerHTML = '<div class="community-plus-none">' + esc(t('error')) + '</div>'; } });
  }
  function setCover(id) {
    post('communityPlus.album.cover.set', { cat_id: cfg.catId, image_id: id }).then(function (r) {
      closeDlg();
      data.cover = r.cover;
      if (panel) { render(); showSaved(true); }
      var b = panel && panel.querySelector('[data-p="cover"]');
      if (b) { b.focus(); }
    }).catch(function () { toast({ text: t('error') }); });
  }

  // --- order ------------------------------------------------------------------------

  function setOrder(key) {
    post('communityPlus.album.update', { cat_id: cfg.catId, order: key }).then(function () {
      // the theme shows the new order after a reload; the panel stays open
      window.location.reload();
    }).catch(function () { showSaved(false); });
  }

  // --- question -------------------------------------------------------------------

  function confirmBox(title, html, label, danger) {
    return new Promise(function (resolve) {
      closeDlg();
      dlg = el('div', 'community-plus-dlg-bg');
      dlg.innerHTML = '<div class="community-plus-dlg community-plus-ask" role="alertdialog" aria-modal="true" aria-labelledby="communityPlusAskTitle">'
        + '<h2 id="communityPlusAskTitle">' + esc(title) + '</h2>' + html
        + '<div class="community-plus-ask-btns">' + (label ? '<button type="button" class="community-plus-btn-plain" data-a="no">' + esc(t('cancel')) + '</button>'
          + '<button type="button" class="community-plus-btn' + (danger ? ' community-plus-btn-danger' : '') + '" data-a="yes">' + esc(label) + '</button>'
          : '<button type="button" class="community-plus-btn" data-a="no">' + esc(t('close')) + '</button>') + '</div></div>';
      document.body.appendChild(dlg);
      var mine = dlg;
      function answer(yes) { if (dlg === mine) { closeDlg(); } resolve(yes); }
      dlg.addEventListener('click', function (e) {
        var b = e.target.closest('[data-a]');
        if (b) { answer(b.getAttribute('data-a') === 'yes'); }
        else if (e.target === mine) { answer(false); }
      });
      dlg.addEventListener('keydown', function (e) { if (e.key !== 'Escape') { e.stopPropagation(); } });
      dlg.querySelector('[data-a="' + (label ? 'yes' : 'no') + '"]').focus();
    });
  }

  // --- move the album (owners, 12.12) ------------------------------------------------

  var pop = null, popBtn = null;
  function closePop(focusBack) {
    if (!pop) { return; }
    pop.remove();
    pop = null;
    var b = popBtn;
    popBtn = null;
    if (b && document.body.contains(b)) { b.setAttribute('aria-expanded', 'false'); if (focusBack) { b.focus(); } }
  }

  function openMove(btn) {
    var again = pop && popBtn === btn;
    closePop(again);
    if (again) { return; }
    flush();
    pop = el('div', 'community-plus-pop community-plus-picker');
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', t('moveTo', data.name));
    pop.innerHTML = '<div class="community-plus-psearch">' + cfg.icons.search
      + '<input type="text" autocomplete="off" placeholder="' + esc(t('searchAlbum')) + '" aria-label="' + esc(t('searchAlbum')) + '"></div>'
      + '<div class="community-plus-plist"><div class="community-plus-pempty">…</div></div>';
    document.body.appendChild(pop);
    popBtn = btn;
    btn.setAttribute('aria-expanded', 'true');
    var r = btn.getBoundingClientRect(), w = Math.min(340, window.innerWidth - 32);
    pop.style.width = w + 'px';
    pop.style.left = Math.min(Math.max(16, r.left), window.innerWidth - w - 16) + 'px';
    var below = window.innerHeight - r.bottom - 22;
    if (below >= 240) {
      pop.style.top = (r.bottom + 6) + 'px';
      pop.style.maxHeight = Math.min(480, below) + 'px';
    } else {
      // no room below: above the button
      var h = Math.min(480, r.top - 22);
      pop.style.top = (r.top - 6 - h) + 'px';
      pop.style.height = h + 'px';
    }
    var input = pop.querySelector('input'), list = pop.querySelector('.community-plus-plist'), mine = pop;
    input.focus();
    pop.addEventListener('click', function (e) { e.stopPropagation(); });
    pop.addEventListener('keydown', function (e) {
      var picks = Array.prototype.slice.call(list.querySelectorAll('.community-plus-pick'));
      if (e.target === input) {
        if (e.key === 'Enter') { var first = list.querySelector('[data-pick]'); if (first) { e.preventDefault(); first.click(); } }
        if (e.key === 'ArrowDown' && picks[0]) { e.preventDefault(); picks[0].focus(); }
      } else {
        var i = picks.indexOf(e.target);
        if (i >= 0 && e.key === 'ArrowDown' && i < picks.length - 1) { e.preventDefault(); picks[i + 1].focus(); }
        if (i >= 0 && e.key === 'ArrowUp') { e.preventDefault(); (i ? picks[i - 1] : input).focus(); }
      }
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closePop(true); return; }
      e.stopPropagation();
    });
    post('communityPlus.albums.targets', {}).then(function (targets) {
      if (pop !== mine) { return; }
      var below = {}, parentOf = {};
      targets.albums.forEach(function (a) { parentOf[a.id] = a.parent; });
      targets.albums.forEach(function (a) {
        for (var p = a.id; p; p = parentOf[p]) { if (p === cfg.catId) { below[a.id] = true; break; } }
      });
      // admins may move it to the top level
      if (data.admin_url) { targets.albums.unshift({ id: -1, name: t('topLevel'), parent: 0, role: 4, thumb: null, empty: false }); }
      window.communityPlusAlbumPicker({
        input: input, list: list, data: targets, text: cfg.text, icons: cfg.icons,
        // where one may create sub-albums; not below itself, not where it is
        isTarget: function (a) {
          if (a.id === -1) { return data.parent !== 0; }
          return a.role >= 1 && !below[a.id] && a.id !== data.parent;
        },
        onPick: function (a) { closePop(); runMove(a); }
      });
    }).catch(function () { list.innerHTML = '<div class="community-plus-pempty">' + esc(t('error')) + '</div>'; });
  }

  function runMove(target, confirmed) {
    var parentId = target.id === -1 ? 0 : target.id;
    post('communityPlus.album.move', { cat_id: cfg.catId, parent_id: parentId, confirm: confirmed ? 'true' : 'false' }).then(function (r) {
      if (!r.done) {
        var html = '';
        if (r.rights.length) {
          html += '<p>' + esc(t('moveRights')) + '</p><ul class="community-plus-ask-list">' + r.rights.map(function (x) {
            return '<li>' + esc(x.name) + (x.type === 'group' ? ' <span class="community-plus-muted">(' + esc(t('group')) + ')</span>' : '')
              + (x.me ? ' <span class="community-plus-muted">' + esc(t('you')) + '</span>' : '') + ': ' + esc(x.from) + ' → ' + esc(x.to) + '</li>';
          }).join('') + '</ul>';
        }
        if (r.private) { html += '<p>' + esc(t('movePrivate')) + '</p>'; }
        if (r.locked) { html += '<p>' + esc(t('moveLocked')) + '</p>'; }
        return confirmBox(t('moveQuestion', data.name, target.name), html, t('moveButton')).then(function (yes) {
          if (yes) { runMove(target, true); }
        });
      }
      // the address stays; the page shows the new place after a reload
      store(OPEN, null);
      reloadWith({ text: t('moved', r.name, r.parent_name), undo: r.undo_id });
    }).catch(function () { toast({ text: t('error') }); });
  }

  // --- delete the album (owners, 7.6) --------------------------------------------------

  function runDelete() {
    flush();
    post('communityPlus.album.delete', { cat_id: cfg.catId, confirm: 'false' }).then(function (r) {
      if (r.homes) {
        return confirmBox(t('deleteQuestion', r.name), '<p>' + esc(t('deleteHomes')) + '</p>', null);
      }
      var parts = [];
      parts.push(r.sub_albums === 0 ? t('deleteOnly') : r.sub_albums === 1 ? t('deleteSub1') : t('deleteSubN', r.sub_albums));
      if (!r.photos) { parts.push(t('deleteEmpty')); }
      if (r.elsewhere) { parts.push(r.elsewhere === 1 ? t('deleteElsewhere1') : t('deleteElsewhereN', r.elsewhere)); }
      if (r.loose) { parts.push(r.loose === 1 ? t('deleteLoose1') : t('deleteLooseN', r.loose)); }
      parts.push(t('deleteFinal'));
      return confirmBox(t('deleteQuestion', r.name), '<p>' + esc(parts.join(' ')) + '</p>', t('deleteButton'), true).then(function (yes) {
        if (!yes) { return; }
        return post('communityPlus.album.delete', { cat_id: cfg.catId, confirm: 'true' }).then(function (d) {
          store(OPEN, null);
          store(MSG, JSON.stringify({ page: new URL(d.url, location.href).href, msg: { text: t('deleted', d.name) } }));
          window.location.href = d.url;
        });
      });
    }).catch(function () { toast({ text: t('error') }); });
  }

  // --- events -----------------------------------------------------------------------

  function listenPanel() {
    panel.addEventListener('input', function (e) {
      var f = e.target.getAttribute('data-f');
      if (f) {
        pending[f] = e.target.value;
        clearTimeout(timer);
        timer = setTimeout(flush, 800);
      }
      if (e.target.hasAttribute('data-perm')) { permInput(e.target); }
    });
    panel.addEventListener('change', function (e) {
      if (e.target.getAttribute('data-p') === 'order') { setOrder(e.target.value); }
    });
    panel.addEventListener('focusout', function (e) {
      if (e.target.getAttribute('data-f')) {
        // an album keeps its name
        if (e.target.getAttribute('data-f') === 'name' && !e.target.value.trim()) { e.target.value = data.name; delete pending.name; }
        flush();
      }
      if (e.target.hasAttribute('data-perm')) {
        // not when the click goes to the suggestion
        var input = e.target;
        setTimeout(function () { if (panel && document.activeElement !== input) { permCheck(input, true); } }, 150);
      }
    });
    panel.addEventListener('click', function (e) {
      var s = e.target.closest('[data-suggest]');
      if (s) {
        var input = panel.querySelector('[data-perm]');
        input.value = s.getAttribute('data-suggest');
        permCheck(input, true);
        return;
      }
      var b = e.target.closest('[data-p]');
      if (!b || b.tagName === 'SELECT') { return; }
      var p = b.getAttribute('data-p');
      if (p === 'close') { closePanel(); }
      if (p === 'cover') { openCover(); }
      if (p === 'arrange' && window.communityPlusArrange) { flush(); window.communityPlusArrange.start(); }
      if (p === 'move') { e.stopPropagation(); openMove(b); }
      if (p === 'delete') { runDelete(); }
    });
    panel.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && e.target.hasAttribute('data-perm')) { e.preventDefault(); permCheck(e.target, true); }
      // keys in the panel do not reach the theme
      if (e.key !== 'Escape') { e.stopPropagation(); }
    });
  }

  function onKey(e) {
    if (e.key !== 'Escape') { return; }
    if (dlg) { e.preventDefault(); closeDlg(); return; }
    if (pop) { e.preventDefault(); closePop(true); return; }
    if (!panel || document.querySelector('.community-plus-share, .community-plus-picker, .community-plus-dlg-bg')) { return; }
    var a = document.activeElement;
    // Esc leaves the field first, then the panel (as on the photo page)
    if (a && panel.contains(a) && a.matches('input, textarea, select')) { a.blur(); return; }
    closePanel();
  }

  function init() {
    cfg = window.communityPlusAlbum;
    if (!cfg) { return; }
    dark = isDark(document.body);
    restoreMessage();
    var edit = document.getElementById('communityPlusEditAlbumButton');
    if (!edit) { return; }
    edit.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      closeToast();
      if (panel) { closePanel(); } else { openPanel(true); }
    });
    document.addEventListener('keydown', onKey, true);
    window.addEventListener('pagehide', flushOnLeave);
    document.addEventListener('click', function (e) { if (pop && !pop.contains(e.target)) { closePop(); } });
    window.addEventListener('resize', function () { closePop(); });
    if (read(OPEN) === String(cfg.catId)) { openPanel(false); }
  }

  window.communityPlusAlbumPanel = {
    toast: toast,
    reloadWith: reloadWith,
    close: function () { if (panel) { closePanel(); } },
    hide: function () { if (panel) { flush(); panel.remove(); panel = null; document.documentElement.classList.remove('community-plus-editing'); setPressed(false); } },
    reopen: function () { openPanel(false); },
    post: post,
    t: t,
    esc: esc,
    el: el,
    dark: function () { return dark; }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
