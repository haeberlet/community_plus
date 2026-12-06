/*
 * Community Plus: photo page (KONZEPT.md 12.6). The pencil opens a side
 * panel on the right: title and description of the photo in this album,
 * author, date of capture (locked) and tags of the photo itself; saved by
 * itself while typing, when leaving a field and when paging. The panel stays
 * open while paging (the themes load a new page). "Remove from album" and
 * "Delete" show the next photo, with "Undo".
 */
(function () {
  'use strict';

  var cfg, dark = false, panel = null, data = null, changed = false, toastEl = null, ask = null, pop = null;
  var pending = {}, timer = 0, savedTimer = 0, busy = false;
  var OPEN = 'communityPlusEdit', MSG = 'communityPlusPhotoMsg';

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
  function bgOf(start) {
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
  function samePage(url) {
    var a = new URL(url, location.href);
    return a.pathname + a.search === location.pathname + location.search;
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
        if (j.stat !== 'ok') { throw new Error(j.message || 'error'); }
        return j.result;
      });
  }

  // --- messages, also on the next page ---------------------------------------------

  function closeToast() {
    if (toastEl) { toastEl.remove(); toastEl = null; }
  }
  function toast(msg) {
    closeToast();
    toastEl = el('div', 'community-plus-toast');
    toastEl.setAttribute('role', 'status');
    toastEl.innerHTML = '<div class="community-plus-toast-text">' + esc(msg.text) + '</div>'
      + (msg.open ? '<button type="button" data-cp="open">' + esc(t('open')) + '</button>' : '')
      + (msg.undo ? '<button type="button" data-cp="undo">' + esc(t('undo')) + '</button>' : '')
      + '<button type="button" data-cp="close" aria-label="' + esc(t('close')) + '">✕</button>';
    document.body.appendChild(toastEl);
    var mine = toastEl;
    toastEl.addEventListener('click', function (e) {
      var b = e.target.closest('[data-cp]');
      if (!b) { return; }
      if (b.getAttribute('data-cp') === 'open') { window.location.href = msg.open; return; }
      if (b.getAttribute('data-cp') === 'undo') {
        post('communityPlus.undo', { undo_id: msg.undo }).then(function () {
          if (msg.back) { window.location.href = msg.back; } else { window.location.reload(); }
        }).catch(function () { toast({ text: t('error') }); });
      }
      mine.remove();
      if (toastEl === mine) { toastEl = null; }
    });
  }
  // go to a page and show the message there
  function goWith(url, msg) {
    store(MSG, JSON.stringify({ page: new URL(url, location.href).href, msg: msg }));
    if (samePage(url)) { window.location.reload(); } else { window.location.href = url; }
  }
  function restoreMessage() {
    var raw = read(MSG);
    store(MSG, null);
    if (!raw) { return; }
    try {
      var s = JSON.parse(raw);
      if (samePage(s.page)) { toast(s.msg); }
    } catch (e) {}
  }

  // --- question -------------------------------------------------------------------

  function confirmBox(title, text, label) {
    return new Promise(function (resolve) {
      var bg = el('div', 'community-plus-dlg-bg');
      bg.innerHTML = '<div class="community-plus-dlg community-plus-ask" role="alertdialog" aria-modal="true" aria-labelledby="communityPlusAskTitle">'
        + '<h2 id="communityPlusAskTitle">' + esc(title) + '</h2><p>' + esc(text) + '</p>'
        + '<div class="community-plus-ask-btns"><button type="button" class="community-plus-btn-plain" data-a="no">' + esc(t('cancel')) + '</button>'
        + '<button type="button" class="community-plus-btn" data-a="yes">' + esc(label) + '</button></div></div>';
      document.body.appendChild(bg);
      ask = function (yes) { ask = null; bg.remove(); resolve(yes); };
      bg.addEventListener('click', function (e) {
        var b = e.target.closest('[data-a]');
        if (b) { ask(b.getAttribute('data-a') === 'yes'); }
        else if (e.target === bg) { ask(false); }
      });
      bg.querySelector('[data-a="yes"]').focus();
    });
  }

  // --- remove and delete (7.3, 7.4) ---------------------------------------------------

  function runRemove() {
    if (busy) { return; }
    busy = true;
    flush();
    post('communityPlus.images.remove', { image_ids: [cfg.imageId], cat_id: cfg.catId }).then(function (r) {
      var text = t('removed', t('photo1'), r.album.name);
      if (r.loose) { text += ' ' + (r.loose_own ? t('looseOwn1') : t('looseOther1', r.loose_name || '')); }
      goWith(cfg.next, { text: text, undo: r.undo_id, back: cfg.self });
    }).catch(function () { busy = false; toast({ text: t('error') }); });
  }

  function runDelete() {
    if (busy) { return; }
    busy = true;
    flush();
    post('communityPlus.images.delete', { image_ids: [cfg.imageId] }).then(function (r) {
      if (!r.deleted) { busy = false; toast({ text: t('notDeleted1') }); return; }
      var text = r.copies
        ? t('deletedMine1') + ' ' + (r.copies === 1 ? t('copies1') : t('copiesN', r.copies)) + ' ' + t('kept1', cfg.trashDays)
        : t('deletedAll1') + ' ' + t('kept1', cfg.trashDays);
      goWith(cfg.next, { text: text, undo: r.undo_id, back: cfg.self });
    }).catch(function () { busy = false; toast({ text: t('error') }); });
  }

  // --- side panel ---------------------------------------------------------------------

  function openPanel(focus) {
    store(OPEN, String(cfg.catId));
    if (panel) { return; }
    panel = el('aside', 'community-plus-panel');
    panel.setAttribute('aria-labelledby', 'communityPlusPanelTitle');
    panel.innerHTML = '<div class="community-plus-ph"><h2 id="communityPlusPanelTitle">' + esc(t('edit')) + '</h2><span class="community-plus-ph-icons"></span>'
      + '<button type="button" class="community-plus-sb" data-p="close" data-tip="' + esc(t('close')) + '" aria-label="' + esc(t('close')) + '">' + cfg.icons.close + '</button></div>'
      + '<div class="community-plus-pb"><div class="community-plus-none">…</div></div>'
      + '<div class="community-plus-pf"><span class="community-plus-by"></span><span class="community-plus-saved" aria-live="polite"></span></div>';
    document.body.appendChild(panel);
    document.documentElement.classList.add('community-plus-editing');
    setPressed(true);
    listenPanel();
    post('communityPlus.photo.get', { image_id: cfg.imageId, cat_id: cfg.catId }).then(function (d) {
      data = d;
      render();
      if (focus) {
        var f = panel.querySelector('.community-plus-pb input:not([readonly]):not(:disabled), .community-plus-pb textarea:not([readonly])');
        if (f) { f.focus(); }
      }
    }).catch(function () { panel.querySelector('.community-plus-pb').innerHTML = '<div class="community-plus-none">' + esc(t('error')) + '</div>'; });
  }

  function closePanel() {
    store(OPEN, null);
    if (!panel) { return; }
    flush();
    closePop();
    panel.remove();
    panel = null;
    document.documentElement.classList.remove('community-plus-editing');
    setPressed(false);
    // the theme shows the changes only after a reload (12.6)
    if (changed) { window.location.reload(); }
  }

  function setPressed(on) {
    var b = document.getElementById('communityPlusEditButton');
    if (b) { b.setAttribute('aria-pressed', on ? 'true' : 'false'); }
  }

  function field(id, label, value, editable, multi, hint) {
    var lock = editable ? '' : ' readonly title="' + esc(hint) + '"';
    return '<label class="community-plus-field"><span>' + esc(label) + '</span>'
      + (multi ? '<textarea data-f="' + id + '" rows="4"' + lock + '>' + esc(value) + '</textarea>'
        : '<input type="text" data-f="' + id + '" value="' + esc(value) + '"' + lock + (id === 'name' ? ' maxlength="255"' : '') + '>')
      + '</label>';
  }

  // text of a description that may contain HTML, without running anything
  function plain(html) {
    return new DOMParser().parseFromString('<body>' + html, 'text/html').body.textContent;
  }

  // in an album the photo was added to: title and description of the original,
  // read only, with "Use the original" (5.4)
  function original(d) {
    var o = d.original;
    if (!o || (o.name === d.name && o.comment === d.comment)) { return ''; }
    return '<div class="community-plus-orig"><div class="community-plus-orig-head">'
      + (o.album ? esc(cfg.text.originalIn).replace('%s', '<a href="' + esc(o.album.url) + '">' + esc(o.album.name) + '</a>') : esc(t('original')))
      + '</div>'
      + '<div class="community-plus-orig-title">' + (o.name ? esc(o.name) : '<span class="community-plus-nothing">' + esc(o.file_name) + '</span>') + '</div>'
      + (o.comment ? '<div class="community-plus-orig-text">' + esc(plain(o.comment)) + '</div>' : '')
      + (d.can_caption ? '<button type="button" class="community-plus-btn-plain" data-p="useOriginal">' + esc(t('useOriginal')) + '</button>' : '')
      + '</div>';
  }

  function useOriginal() {
    flushParams();
    save({ name: data.original.name, comment: data.original.comment }).then(function (r) {
      if (r && panel) { render(); }
    });
  }

  function render() {
    var d = data, h = '';
    h += field('name', t('title'), d.name, d.can_caption, false, t('lockedCaption')).replace('data-f="name"', 'data-f="name" placeholder="' + esc(d.file_name) + '"');
    h += field('comment', t('description'), d.comment, d.can_caption, true, t('lockedCaption'));
    h += original(d);
    h += '<div class="community-plus-pline"></div>';
    h += field('author', t('author'), d.author, d.can_photo, false, t('lockedPhoto'));
    h += '<label class="community-plus-field"><span>' + esc(t('date')) + '</span><input type="text" value="' + esc(d.date) + '" readonly></label>';
    // no tags in the gallery: no field (12.6)
    if (d.all_tags.length) {
      h += '<div class="community-plus-field"><span>' + esc(t('tags')) + '</span><div class="community-plus-chips">'
        + d.tags.map(function (x) {
          return '<span class="community-plus-chip">' + esc(x.name)
            + (d.can_photo ? '<button type="button" data-untag="' + x.id + '" aria-label="' + esc(t('removeTag', x.name)) + '">' + cfg.icons.x + '</button>' : '') + '</span>';
        }).join('') + (d.tags.length || d.can_photo ? '' : '<span class="community-plus-nothing">–</span>') + '</div>'
        + (d.can_photo ? '<div class="community-plus-tagbox"><input type="text" data-tag-input autocomplete="off" placeholder="' + esc(t('addTag')) + '" aria-label="' + esc(t('addTag')) + '">'
          + '<div class="community-plus-sugg" hidden></div></div>' : '')
        + '</div>';
    }
    panel.querySelector('.community-plus-pb').innerHTML = h;
    panel.querySelector('.community-plus-ph-icons').innerHTML = d.admin_url
      ? '<a class="community-plus-sb" href="' + esc(d.admin_url) + '" data-tip="' + esc(t('adminArea')) + '" aria-label="' + esc(t('adminArea')) + '">' + cfg.icons.gear + '</a>' : '';
    panel.querySelector('.community-plus-by').innerHTML = esc(t('by', d.by))
      + (d.can_transfer ? '<button type="button" class="community-plus-sb community-plus-small community-plus-tipup" data-p="transfer" data-tip="' + esc(t('transfer')) + '" aria-label="' + esc(t('transfer')) + '">' + cfg.icons.transfer + '</button>' : '');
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
    params.image_id = cfg.imageId;
    params.cat_id = cfg.catId;
    return post('communityPlus.photo.update', params).then(function (r) {
      changed = true;
      if (data) { ['name', 'comment', 'author', 'tags'].forEach(function (k) { data[k] = r[k]; }); }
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
  // the page is left (paging, a link): the browser still sends it
  function flushOnLeave() {
    var params = flushParams();
    if (!params) { return; }
    params.image_id = cfg.imageId;
    params.cat_id = cfg.catId;
    if (navigator.sendBeacon) { navigator.sendBeacon(cfg.ws + '&method=communityPlus.photo.update', form(params)); }
  }

  function saveTags(ids) {
    save({ tags: 'true', tag_ids: ids }).then(function (r) {
      if (!r || !panel) { return; }
      render();
      var inp = panel.querySelector('[data-tag-input]');
      if (inp) { inp.focus(); }
    });
  }

  // --- tags -------------------------------------------------------------------------

  var hl = 0;
  function suggest(inp) {
    var box = inp.nextElementSibling, q = inp.value.trim().toLowerCase();
    if (!q) { box.hidden = true; return; }
    var have = data.tags.map(function (x) { return x.id; });
    var m = data.all_tags.filter(function (x) { return have.indexOf(x.id) < 0 && x.name.toLowerCase().indexOf(q) >= 0; }).slice(0, 8);
    hl = 0;
    box.innerHTML = m.length
      ? m.map(function (x, i) { return '<button type="button" data-tag="' + x.id + '"' + (i ? '' : ' class="hl"') + '>' + esc(x.name) + '</button>'; }).join('')
      : '<div class="community-plus-none">' + esc(t('noTag')) + '</div>';
    box.hidden = false;
  }
  function addTag(id) {
    var ids = data.tags.map(function (x) { return x.id; });
    if (ids.indexOf(id) < 0) { ids.push(id); }
    saveTags(ids);
  }

  // --- hand over (12.7) ---------------------------------------------------------------

  var popBtn = null, popPlace = null;
  function closePop(focusBack) {
    if (!pop) { return; }
    pop.remove();
    pop = null;
    popPlace = null;
    var b = popBtn;
    popBtn = null;
    if (b && document.body.contains(b)) { b.setAttribute('aria-expanded', 'false'); if (focusBack) { b.focus(); } }
  }

  // --- add to an album, move to an album (12.4) -------------------------------------

  function openAlbums(btn, key) {
    var again = pop && popBtn === btn;
    closePop(again);
    if (again) { return; }
    flush();
    pop = el('div', 'community-plus-pop community-plus-picker');
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', t(key));
    pop.innerHTML = '<div class="community-plus-psearch">' + cfg.icons.search
      + '<input type="text" autocomplete="off" placeholder="' + esc(t('searchAlbum')) + '" aria-label="' + esc(t('searchAlbum')) + '"></div>'
      + '<div class="community-plus-plist"><div class="community-plus-pempty">…</div></div>';
    document.body.appendChild(pop);
    popBtn = btn;
    btn.setAttribute('aria-expanded', 'true');
    popPlace = function () {
      var r = (window.communityPlusAnchor || function (b) { return b; })(btn).getBoundingClientRect(), w = Math.min(360, window.innerWidth - 32);
      pop.style.width = w + 'px';
      pop.style.left = Math.min(Math.max(16, r.right - w), window.innerWidth - w - 16) + 'px';
      pop.style.top = (r.bottom + 6) + 'px';
      pop.style.maxHeight = Math.max(240, Math.min(560, window.innerHeight - r.bottom - 22)) + 'px';
    };
    popPlace();
    var input = pop.querySelector('input'), list = pop.querySelector('.community-plus-plist'), mine = pop;
    input.focus();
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
      if (e.key !== 'Escape') { e.stopPropagation(); }
    });
    post('communityPlus.albums.targets', {}).then(function (data) {
      if (pop !== mine) { return; }
      window.communityPlusAlbumPicker({
        input: input, list: list, data: data, text: cfg.text, icons: cfg.icons,
        // own photos with "contribute" at the target, others with "manage" (5.4)
        isTarget: function (a) { return a.id !== cfg.catId && a.role >= (cfg.own ? 1 : 3); },
        onPick: function (a) { closePop(); if (key === 'add') { runAdd(a); } else { runMove(a); } }
      });
    }).catch(function () { list.innerHTML = '<div class="community-plus-pempty">' + esc(t('error')) + '</div>'; });
  }

  function runAdd(album) {
    post('communityPlus.images.add', { image_ids: [cfg.imageId], cat_id: album.id, from_cat_id: cfg.catId || 0 }).then(function (r) {
      toast({ text: r.added ? t('added', t('photo1'), r.album.name) : t('allThereOne', r.album.name), open: r.album.url, undo: r.added ? r.undo_id : null });
    }).catch(function () { toast({ text: t('error') }); });
  }

  function runMove(album) {
    if (busy) { return; }
    busy = true;
    post('communityPlus.images.move', { image_ids: [cfg.imageId], cat_id: cfg.catId, to_cat_id: album.id }).then(function (r) {
      // the photo left this album: the next one, as after removing
      goWith(cfg.next, { text: t('moved', t('photo1'), r.album.name), open: r.album.url, undo: r.undo_id, back: cfg.self });
    }).catch(function () { busy = false; toast({ text: t('error') }); });
  }

  function openMembers(btn) {
    if (pop) { var same = popBtn === btn; closePop(same); if (same) { return; } }
    pop = el('div', 'community-plus-pop community-plus-picker');
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', t('transfer'));
    pop.innerHTML = '<div class="community-plus-psearch">' + cfg.icons.search
      + '<input type="text" autocomplete="off" placeholder="' + esc(t('searchMember')) + '" aria-label="' + esc(t('searchMember')) + '"></div>'
      + '<div class="community-plus-plist"><div class="community-plus-pempty">…</div></div>';
    document.body.appendChild(pop);
    popBtn = btn;
    btn.setAttribute('aria-expanded', 'true');
    var input = pop.querySelector('input'), list = pop.querySelector('.community-plus-plist');
    function place() {
      if (!pop) { return; }
      var r = btn.getBoundingClientRect(), w = Math.min(300, window.innerWidth - 32);
      pop.style.width = w + 'px';
      pop.style.left = Math.min(Math.max(16, r.left - 8), window.innerWidth - w - 16) + 'px';
      pop.style.maxHeight = Math.max(200, Math.min(420, r.top - 22)) + 'px';
      pop.style.top = Math.max(8, r.top - pop.offsetHeight - 6) + 'px';
    }
    popPlace = place;
    place();
    input.focus();
    post('communityPlus.members.list', {}).then(function (res) {
      if (!pop) { return; }
      function draw() {
        var q = input.value.trim().toLowerCase();
        var m = res.members.filter(function (x) { return x.id !== data.by_id && x.name.toLowerCase().indexOf(q) >= 0; });
        list.innerHTML = m.length ? m.map(function (x) {
          return '<button type="button" class="community-plus-pick" data-pick="' + x.id + '"><span class="community-plus-pname"><span>' + esc(x.name) + '</span></span></button>';
        }).join('') : '<div class="community-plus-pempty">' + esc(t('noMember')) + '</div>';
        place();
      }
      draw();
      input.addEventListener('input', draw);
      list.addEventListener('click', function (e) {
        var pk = e.target.closest('[data-pick]');
        if (!pk) { return; }
        closePop();
        runTransfer(parseInt(pk.getAttribute('data-pick'), 10));
      });
      pop.addEventListener('keydown', function (e) {
        var picks = Array.prototype.slice.call(list.querySelectorAll('[data-pick]'));
        if (e.target === input) {
          if (e.key === 'Enter' && picks[0]) { e.preventDefault(); picks[0].click(); }
          if (e.key === 'ArrowDown' && picks[0]) { e.preventDefault(); picks[0].focus(); }
          return;
        }
        var i = picks.indexOf(e.target);
        if (i < 0) { return; }
        if (e.key === 'ArrowDown' && i < picks.length - 1) { e.preventDefault(); picks[i + 1].focus(); }
        if (e.key === 'ArrowUp') { e.preventDefault(); (i ? picks[i - 1] : input).focus(); }
      });
    }).catch(function () { list.innerHTML = '<div class="community-plus-pempty">' + esc(t('error')) + '</div>'; });
  }

  function runTransfer(userId) {
    flush();
    var send = function (force) {
      return post('communityPlus.images.transfer', { image_ids: [cfg.imageId], user_id: userId, force: force ? 'true' : 'false' });
    };
    send(false).then(function (r) {
      if (r.confirm !== 'hidden') { return r; }
      return confirmBox(t('hiddenTitleOne', r.name), t('hiddenText1', r.name), t('hiddenButton')).then(function (yes) {
        return yes ? send(true) : null;
      });
    }).then(function (r) {
      if (!r) { return; }
      // the rights in the panel and the toolbar change with the contributor
      goWith(cfg.self, { text: t('transferred', t('photo1'), r.name), undo: r.undo_id, back: cfg.self });
    }).catch(function () { toast({ text: t('error') }); });
  }

  // --- events -------------------------------------------------------------------------

  function listenPanel() {
    panel.addEventListener('input', function (e) {
      var f = e.target.getAttribute('data-f');
      if (f && !e.target.readOnly) {
        pending[f] = e.target.value;
        clearTimeout(timer);
        timer = setTimeout(flush, 800);
      }
      if (e.target.hasAttribute('data-tag-input')) { suggest(e.target); }
    });
    panel.addEventListener('focusout', function (e) {
      if (e.target.getAttribute('data-f')) { flush(); }
      if (e.target.hasAttribute('data-tag-input')) {
        var box = e.target.nextElementSibling;
        setTimeout(function () { if (box && !box.contains(document.activeElement)) { box.hidden = true; } }, 150);
      }
    });
    panel.addEventListener('click', function (e) {
      var b = e.target.closest('[data-p], [data-tag], [data-untag]');
      if (!b) { return; }
      if (b.hasAttribute('data-tag')) { addTag(parseInt(b.getAttribute('data-tag'), 10)); return; }
      if (b.hasAttribute('data-untag')) {
        var id = parseInt(b.getAttribute('data-untag'), 10);
        saveTags(data.tags.map(function (x) { return x.id; }).filter(function (x) { return x !== id; }));
        return;
      }
      var p = b.getAttribute('data-p');
      if (p === 'close') { closePanel(); }
      if (p === 'transfer') { e.stopPropagation(); openMembers(b); }
      if (p === 'useOriginal') { useOriginal(); }
    });
    // keys in the panel do not page the photos of the theme
    panel.addEventListener('keydown', function (e) {
      if (e.target.hasAttribute && e.target.hasAttribute('data-tag-input')) {
        var box = e.target.nextElementSibling, btns = Array.prototype.slice.call(box.querySelectorAll('[data-tag]'));
        if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && !box.hidden && btns.length) {
          e.preventDefault();
          hl = (hl + (e.key === 'ArrowDown' ? 1 : btns.length - 1)) % btns.length;
          btns.forEach(function (x, i) { x.classList.toggle('hl', i === hl); });
        }
        if (e.key === 'Enter') { e.preventDefault(); if (!box.hidden && btns[hl]) { addTag(parseInt(btns[hl].getAttribute('data-tag'), 10)); } }
      }
      if (e.key !== 'Escape') { e.stopPropagation(); }
    });
  }

  function onKey(e) {
    if (e.key !== 'Escape') { return; }
    // the small window of "Share" closes by itself
    if (document.querySelector('.community-plus-share')) { return; }
    if (ask) { e.preventDefault(); ask(false); return; }
    if (pop) { e.preventDefault(); closePop(true); return; }
    if (!panel) { return; }
    var a = document.activeElement;
    if (a && a.hasAttribute && a.hasAttribute('data-tag-input') && !a.nextElementSibling.hidden) { a.nextElementSibling.hidden = true; return; }
    // Esc leaves the field first, then the panel (12.6)
    if (a && panel.contains(a) && a.matches('input, textarea')) { a.blur(); return; }
    closePanel();
  }

  function init() {
    cfg = window.communityPlusPhoto;
    if (!cfg) { return; }
    dark = bgOf(document.body);
    restoreMessage();
    var edit = document.getElementById('communityPlusEditButton');
    var remove = document.getElementById('communityPlusRemoveButton');
    var del = document.getElementById('communityPlusDeleteButton');
    var add = document.getElementById('communityPlusAddButton');
    var move = document.getElementById('communityPlusMoveButton');
    function bind(b, fn) {
      if (!b) { return; }
      b.addEventListener('click', function (e) {
        e.preventDefault();
        // the click must not close the small window it opens
        e.stopPropagation();
        if (b.getAttribute('aria-disabled') === 'true') { return; }
        closeToast();
        fn();
      });
    }
    bind(add, function () { openAlbums(add, 'add'); });
    bind(move, function () { openAlbums(move, 'move'); });
    bind(edit, function () { if (panel) { closePanel(); } else { openPanel(true); } });
    bind(remove, runRemove);
    bind(del, runDelete);
    document.addEventListener('keydown', onKey, true);
    // checked before the click is handled: opening a sub-album in the picker
    // draws the list anew, and the clicked element is then no longer in it
    document.addEventListener('click', function (e) {
      if (pop && !pop.contains(e.target) && !(popBtn && popBtn.contains(e.target))) { closePop(); }
    }, true);
    window.addEventListener('pagehide', flushOnLeave);
    // phones change the height of the window while scrolling: the small window stays
    function replace() { if (popPlace) { popPlace(); } }
    window.addEventListener('resize', replace);
    window.addEventListener('scroll', replace, { passive: true });
    // the panel stays open while paging in this album (12.6)
    if (edit && read(OPEN) === String(cfg.catId)) { openPanel(false); }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
