/*
 * Community Plus: selection mode (KONZEPT.md 12.3 to 12.9).
 * "Select" in the toolbar of the theme turns the header of the page into
 * the selection header: the title stays, the count becomes "12 of 312
 * selected · Select all · Clear selection", the buttons become the actions.
 * Every thumbnail gets a circle; a click selects, shift-click selects a
 * range, dragging with the mouse paints. The page knows all photos of the
 * album or list (cfg.ids), also those the theme has not loaded yet; the
 * server checks every action again.
 * In the trash the thumbnails also carry "Restore" and "Delete for good",
 * and a click opens a large view of its own (12.9).
 */
(function () {
  'use strict';

  var cfg, own, deletable, order, sel = new Set(), active = false, anchor = null, anchorOn = true;
  var head = null, actions = [], countEl = null, pop = null, popKey = null, ask = null, toastEl = null;
  var drag = null, dragEndedAt = 0, busy = false, dark = false, viewer = null, viewIndex = -1;
  var KEY = 'communityPlusSelect';
  var PHOTO_RE = /picture\.php(?:\?\/|\/)(\d+)/;

  // --- small helpers ----------------------------------------------------------

  function t(key) {
    var s = key, args = Array.prototype.slice.call(arguments, 1), i = 0;
    if (typeof key === 'string') { s = cfg.text[key] !== undefined ? cfg.text[key] : key; }
    return String(s).replace(/%(?:(\d+)\$)?[sd]/g, function (m, pos) {
      var v = pos ? args[pos - 1] : args[i++];
      return v === undefined ? '' : String(v);
    });
  }
  function photos(n) { return n === 1 ? t('photo1') : t('photoN', n); }
  function names(list) {
    var q = list.map(function (n) { return t('quote', n); });
    if (q.length < 2) { return q.join(''); }
    var last = q.pop();
    return t('and', q.join(', '), last);
  }
  function esc(s) {
    return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; });
  }
  function bgOf(start) {
    var el = start;
    while (el) {
      var c = getComputedStyle(el).backgroundColor, m = c.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/);
      if (m && (m[4] === undefined || parseFloat(m[4]) > 0.5)) { return { css: c, dark: (0.299 * m[1] + 0.587 * m[2] + 0.114 * m[3]) < 128 }; }
      el = el.parentElement;
    }
    return { css: '#ffffff', dark: false };
  }
  function el(tag, cls, html) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls + (dark ? ' community-plus-dark' : ''); }
    if (html !== undefined) { e.innerHTML = html; }
    return e;
  }
  function selectedIds() { return order.filter(function (id) { return sel.has(id); }); }
  function isOwn(id) { return own.has(id); }

  function post(method, params) {
    var body = new URLSearchParams();
    body.append('pwg_token', cfg.token);
    Object.keys(params || {}).forEach(function (k) {
      var v = params[k];
      if (Array.isArray(v)) { v.forEach(function (x) { body.append(k + '[]', x); }); }
      else { body.append(k, v); }
    });
    return fetch(cfg.ws + '&method=' + method, { method: 'POST', credentials: 'same-origin', body: body })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.stat !== 'ok') { throw new Error(j.message || 'error'); }
        return j.result;
      });
  }

  // --- rules (the server decides again) -----------------------------------------

  function canRemove(id) { return cfg.context === 'album' && cfg.role >= (isOwn(id) ? 1 : 3); }
  // own photos in at least one album where the user may contribute, or in
  // no album (7.4); the page says which
  function canDelete(id) { return cfg.admin || deletable.has(id); }
  function canTransfer(id) { return cfg.admin || isOwn(id); }
  function canAddTo(id, album) { return album.role >= (isOwn(id) ? 1 : 3); }

  // photos of the selection an action may start with, before the target
  function candidates(key) {
    var ids = selectedIds();
    if (key === 'move' || key === 'remove') { return ids.filter(canRemove); }
    if (key === 'delete') { return ids.filter(canDelete); }
    if (key === 'transfer') { return ids.filter(canTransfer); }
    return ids;
  }

  function actionsOf() {
    if (cfg.context === 'trash') { return ['restore', 'purge']; }
    if (cfg.context === 'album') { return ['add', 'move', 'remove', 'delete', 'transfer']; }
    return ['add', 'delete', 'transfer'];
  }

  // --- thumbnails -------------------------------------------------------------

  function container() { return document.getElementById('thumbnails') || document.querySelector('.thumbnails') || document.querySelector('main') || document.body; }

  function decorate() {
    var anchors = container().querySelectorAll('a[href*="picture.php"]');
    Array.prototype.forEach.call(anchors, function (a) {
      var m = (a.getAttribute('href') || '').match(PHOTO_RE);
      if (!m || a.offsetParent === null) { return; }
      var id = parseInt(m[1], 10);
      if (order.indexOf(id) < 0) { return; }
      var box = a.closest('.col-outer, li, .card') || a.parentNode;
      if (box.hasAttribute('data-cp-id')) { return; }
      var img = box.querySelector('img');
      var wrap = img ? img.parentNode : a;
      // Modus: the image is wider than its frame and pushed to the left; the
      // circle and the labels go into the visible frame
      var br = box.getBoundingClientRect(), wr = wrap.getBoundingClientRect();
      if (getComputedStyle(box).position !== 'static' && (wr.left < br.left - 1 || wr.right > br.right + 1)) { wrap = box; }
      box.setAttribute('data-cp-id', id);
      box.classList.add('community-plus-thumb');
      if (getComputedStyle(wrap).position === 'static') { wrap.classList.add('community-plus-imgwrap'); }
      if (getComputedStyle(wrap).display === 'inline') { wrap.classList.add('community-plus-inlinewrap'); }
      wrap.appendChild(el('span', 'community-plus-check'));
      if (cfg.labels && cfg.labels[id]) {
        var label = el('span', 'community-plus-label' + (cfg.context === 'trash' ? ' community-plus-label-top' : ''));
        label.textContent = cfg.labels[id];
        wrap.appendChild(label);
      }
      if (cfg.context === 'trash') {
        var acts = el('span', 'community-plus-tacts');
        acts.innerHTML = '<button type="button" class="community-plus-tact" data-ta="restore" data-tip="' + esc(t('restore')) + '" aria-label="' + esc(t('restore')) + '">' + cfg.icons.restore + '</button>'
          + '<button type="button" class="community-plus-tact community-plus-tact-r" data-ta="purge" data-tip="' + esc(t('purge')) + '" aria-label="' + esc(t('purge')) + '">' + cfg.icons.purge + '</button>';
        wrap.appendChild(acts);
      }
      box.classList.toggle('community-plus-on', sel.has(id));
    });
  }

  function paintThumbs() {
    Array.prototype.forEach.call(document.querySelectorAll('[data-cp-id]'), function (box) {
      box.classList.toggle('community-plus-on', sel.has(parseInt(box.getAttribute('data-cp-id'), 10)));
    });
  }

  // --- the header of the theme becomes the selection header --------------------------

  function findHead() {
    var btn = document.getElementById('communityPlusSelectButton');
    var ul = btn.closest('ul') || btn.parentNode;
    var box = btn.closest('nav, .titrePage, header') || ul.parentNode;
    var title = box.querySelector('.navbar-brand') || box.querySelector('h2') || box.querySelector('h1');
    return { ul: ul, box: box, title: title };
  }

  function makeHead() {
    head = findHead();
    var line = document.createElement('span');
    line.className = 'community-plus-selline';
    line.hidden = true;
    line.innerHTML = '<span class="community-plus-selcount"></span>'
      + '<span class="community-plus-dot">·</span><button type="button" class="community-plus-link" data-cp="all">' + esc(t('selectAll')) + '</button>'
      + '<span class="community-plus-dot">·</span><button type="button" class="community-plus-link" data-cp="none">' + esc(t('selectNone')) + '</button>';
    if (head.title && head.title.classList.contains('navbar-brand')) { head.title.appendChild(line); }
    else if (head.title) { head.title.parentNode.insertBefore(line, head.title.nextSibling); }
    else { head.box.insertBefore(line, head.box.firstChild); }
    head.line = line;
    countEl = line.querySelector('.community-plus-selcount');
    line.addEventListener('click', onHead);

    // the actions, then a line and "Done" at the far right (12.3)
    var items = actionsOf().map(function (key) { return [key, cfg.icons[key], t(key)]; });
    items.push(['done', cfg.icons.close, t('done')]);
    items.forEach(function (it) {
      var li = document.createElement('li');
      li.className = 'community-plus-selli nav-item' + (it[0] === 'done' ? ' community-plus-selli-done' : '');
      li.hidden = true;
      var popup = (it[0] === 'add' || it[0] === 'move' || it[0] === 'transfer');
      li.innerHTML = '<button type="button" class="community-plus-sb" ' + (it[0] === 'done' ? 'data-cp="done"' : 'data-act="' + it[0] + '"')
        + ' data-tip="' + esc(it[2]) + '" aria-label="' + esc(it[2]) + '"' + (popup ? ' aria-haspopup="dialog" aria-expanded="false"' : '') + '>' + it[1] + '</button>';
      head.ul.appendChild(li);
      li.addEventListener('click', onHead);
      actions.push(li);
    });
  }

  function actBtn(key) { return head && head.ul.querySelector('[data-act="' + key + '"]'); }

  function update() {
    if (!head) { return; }
    var ids = selectedIds();
    countEl.textContent = t('countOf', ids.length, order.length);
    head.line.querySelector('[data-cp="all"]').disabled = ids.length === order.length;
    head.line.querySelector('[data-cp="none"]').disabled = !ids.length;
    actionsOf().forEach(function (key) {
      actBtn(key).disabled = busy || !candidates(key).length;
    });
    paintThumbs();
  }

  function enter() {
    if (active) { return; }
    active = true;
    closeViewer();
    if (!head) { makeHead(); }
    var root = document.documentElement;
    root.classList.add('community-plus-selecting');
    head.box.classList.add('community-plus-selhead');
    head.ul.classList.add('community-plus-selul');
    head.line.hidden = false;
    actions.forEach(function (li) { li.hidden = false; });
    // the header stays at the top while scrolling (12.3)
    var pos = getComputedStyle(head.box).position;
    if (pos !== 'sticky' && pos !== 'fixed') {
      head.box.classList.add('community-plus-stick');
      head.box.style.backgroundColor = bgOf(head.box).css;
    }
    sel.clear();
    anchor = null;
    decorate();
    update();
    var done = head.ul.querySelector('[data-cp="done"]');
    if (done) { done.focus(); }
  }

  function exit() {
    closePop();
    active = false;
    sel.clear();
    anchor = null;
    if (head) {
      head.box.classList.remove('community-plus-selhead', 'community-plus-stick');
      head.box.style.backgroundColor = '';
      head.ul.classList.remove('community-plus-selul');
      head.line.hidden = true;
      actions.forEach(function (li) { li.hidden = true; });
    }
    document.documentElement.classList.remove('community-plus-selecting');
    paintThumbs();
    var btn = document.getElementById('communityPlusSelectButton');
    if (btn) { btn.focus(); }
  }

  function onHead(e) {
    var b = e.target.closest('button');
    if (!b || b.disabled) { return; }
    e.preventDefault();
    var cp = b.getAttribute('data-cp'), act = b.getAttribute('data-act');
    if (cp === 'done') { exit(); return; }
    if (cp === 'all') { order.forEach(function (id) { sel.add(id); }); update(); return; }
    if (cp === 'none') { sel.clear(); anchor = null; update(); return; }
    if (act === 'add' || act === 'move') { togglePop(act, openAlbums); return; }
    if (act === 'transfer') { togglePop(act, openMembers); return; }
    if (act === 'remove') { runRemove(); return; }
    if (act === 'delete') { runDelete(); return; }
    if (act === 'restore') { runRestore(selectedIds()); return; }
    if (act === 'purge') { runPurge(selectedIds()); }
  }

  // --- selecting by click, shift-click and dragging ------------------------------

  function toggle(id, shift) {
    var i = order.indexOf(id);
    if (shift && anchor !== null) {
      var a = Math.min(anchor, i), b = Math.max(anchor, i);
      for (var k = a; k <= b; k++) { if (anchorOn) { sel.add(order[k]); } else { sel.delete(order[k]); } }
    } else {
      anchorOn = !sel.has(id);
      if (anchorOn) { sel.add(id); } else { sel.delete(id); }
      anchor = i;
    }
    update();
  }

  function boxAt(x, y) {
    var e = document.elementFromPoint(x, y);
    return e && e.closest('[data-cp-id]');
  }

  function paint(box) {
    var id = parseInt(box.getAttribute('data-cp-id'), 10);
    if (drag.on) { sel.add(id); } else { sel.delete(id); }
    drag.last = order.indexOf(id);
    box.classList.toggle('community-plus-on', drag.on);
    if (!drag.frame) {
      drag.frame = requestAnimationFrame(function () { if (drag) { drag.frame = 0; } update(); });
    }
  }

  function sweep(x0, y0, x1, y1) {
    var n = Math.max(1, Math.ceil(Math.hypot(x1 - x0, y1 - y0) / 12));
    for (var k = 1; k <= n; k++) {
      var box = boxAt(x0 + (x1 - x0) * k / n, y0 + (y1 - y0) * k / n);
      if (box) { paint(box); }
    }
  }

  function autoScroll() {
    if (!drag || !drag.active) { return; }
    var top = head ? Math.max(0, head.box.getBoundingClientRect().bottom) : 0, bottom = window.innerHeight, edge = 70, v = 0;
    if (drag.y < top + edge) { v = -Math.min(1, (top + edge - drag.y) / edge) * 20; }
    else if (drag.y > bottom - edge) { v = Math.min(1, (drag.y - (bottom - edge)) / edge) * 20; }
    if (v) { window.scrollBy(0, v); sweep(drag.x, drag.y, drag.x, drag.y); }
    requestAnimationFrame(autoScroll);
  }

  function endDrag() {
    if (!drag) { return; }
    if (drag.active) {
      anchor = drag.last !== null ? drag.last : order.indexOf(drag.start);
      anchorOn = drag.on;
      dragEndedAt = performance.now();
      update();
    }
    drag = null;
  }

  function listen() {
    window.addEventListener('click', function (e) {
      var box = e.target.closest && e.target.closest('[data-cp-id]');
      if (!box) { return; }
      var id = parseInt(box.getAttribute('data-cp-id'), 10);
      // "Restore" and "Delete for good" on a thumbnail of the trash
      var ta = e.target.closest('[data-ta]');
      if (ta && !active) {
        e.preventDefault();
        e.stopPropagation();
        if (ta.getAttribute('data-ta') === 'restore') { runRestore([id]); } else { runPurge([id]); }
        return;
      }
      if (!active) {
        // the trash has its own large view (12.9)
        if (cfg.context === 'trash' && cfg.photos && cfg.photos[id]) {
          e.preventDefault();
          e.stopPropagation();
          openViewer(id);
        }
        return;
      }
      // in the selection mode, a click on a thumbnail selects instead of opening
      e.preventDefault();
      e.stopPropagation();
      if (performance.now() - dragEndedAt < 150) { return; }
      toggle(id, e.shiftKey);
    }, true);

    document.addEventListener('pointerdown', function (e) {
      if (!active || e.pointerType !== 'mouse' || e.button !== 0 || e.shiftKey) { return; }
      var box = e.target.closest && e.target.closest('[data-cp-id]');
      if (!box) { return; }
      var id = parseInt(box.getAttribute('data-cp-id'), 10);
      drag = { start: id, x0: e.clientX, y0: e.clientY, x: e.clientX, y: e.clientY, on: !sel.has(id), active: false, last: null, frame: 0 };
    });
    document.addEventListener('pointermove', function (e) {
      if (!drag) { return; }
      if (!e.buttons) { endDrag(); return; }
      if (!drag.active) {
        if (Math.hypot(e.clientX - drag.x0, e.clientY - drag.y0) < 6) { return; }
        drag.active = true;
        var first = document.querySelector('[data-cp-id="' + drag.start + '"]');
        if (first) { paint(first); }
        requestAnimationFrame(autoScroll);
      }
      sweep(drag.x, drag.y, e.clientX, e.clientY);
      drag.x = e.clientX;
      drag.y = e.clientY;
    });
    document.addEventListener('pointerup', endDrag);
    document.addEventListener('pointercancel', endDrag);
    document.addEventListener('dragstart', function (e) {
      if (active && e.target.closest && e.target.closest('[data-cp-id]')) { e.preventDefault(); }
    });

    document.addEventListener('keydown', function (e) {
      if (viewer && !ask) {
        if (e.key === 'Escape') { closeViewer(); return; }
        if (e.key === 'ArrowLeft') { stepViewer(-1); return; }
        if (e.key === 'ArrowRight') { stepViewer(1); return; }
      }
      if (e.key !== 'Escape') { return; }
      if (ask) { closeAsk(); }
      else if (pop) { closePop(true); }
      else if (active) { exit(); }
    });

    // a click outside the small window closes it and does nothing else
    document.addEventListener('click', function (e) {
      if (pop && !pop.contains(e.target) && !ask) {
        var b = e.target.closest && e.target.closest('[data-act="' + popKey + '"]');
        if (b) { return; }
        e.stopPropagation();
        e.preventDefault();
        closePop();
      }
    }, true);
    window.addEventListener('resize', placePop);
    window.addEventListener('scroll', placePop, { passive: true });

    new MutationObserver(function () { decorate(); }).observe(container(), { childList: true, subtree: true });
  }

  // --- small windows below the icons ------------------------------------------------

  function togglePop(key, open) {
    if (pop && popKey === key) { closePop(true); return; }
    closePop();
    popKey = key;
    pop = el('div', 'community-plus-pop community-plus-picker');
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', t(key));
    document.body.appendChild(pop);
    actBtn(key).setAttribute('aria-expanded', 'true');
    open(key);
    placePop();
  }

  function closePop(focusBack) {
    if (!pop) { return; }
    var b = actBtn(popKey);
    pop.remove();
    pop = null;
    if (b) { b.setAttribute('aria-expanded', 'false'); if (focusBack) { b.focus(); } }
    popKey = null;
  }

  function placePop() {
    if (!pop) { return; }
    var r = actBtn(popKey).getBoundingClientRect(), w = Math.min(popKey === 'transfer' ? 300 : 360, window.innerWidth - 32);
    pop.style.width = w + 'px';
    pop.style.left = Math.min(Math.max(16, r.right - w), window.innerWidth - w - 16) + 'px';
    pop.style.top = (r.bottom + 6) + 'px';
    pop.style.maxHeight = Math.max(240, Math.min(560, window.innerHeight - r.bottom - 22)) + 'px';
  }

  function popFrame(placeholder) {
    pop.innerHTML = '<div class="community-plus-psearch">' + cfg.icons.search
      + '<input type="text" autocomplete="off" placeholder="' + esc(placeholder) + '" aria-label="' + esc(placeholder) + '"></div>'
      + '<div class="community-plus-plist"></div>';
    var input = pop.querySelector('input'), list = pop.querySelector('.community-plus-plist');
    pop.addEventListener('keydown', function (e) {
      var picks = Array.prototype.slice.call(list.querySelectorAll('[data-pick]'));
      var focusables = Array.prototype.slice.call(list.querySelectorAll('.community-plus-pick'));
      if (e.target === input) {
        if (e.key === 'Enter') { e.preventDefault(); if (picks[0]) { picks[0].click(); } }
        if (e.key === 'ArrowDown' && focusables[0]) { e.preventDefault(); focusables[0].focus(); }
        return;
      }
      var i = focusables.indexOf(e.target);
      if (i < 0) { return; }
      if (e.key === 'ArrowDown' && i < focusables.length - 1) { e.preventDefault(); focusables[i + 1].focus(); }
      if (e.key === 'ArrowUp') { e.preventDefault(); (i > 0 ? focusables[i - 1] : input).focus(); }
    });
    setTimeout(function () { input.focus(); }, 0);
    return { input: input, list: list };
  }

  // --- album picker (12.4) ------------------------------------------------------

  function openAlbums(key) {
    var f = popFrame(t('searchAlbum'));
    f.list.innerHTML = '<div class="community-plus-pempty">…</div>';
    post('communityPlus.albums.targets', {}).then(function (data) {
      if (!pop || popKey !== key) { return; }
      albumPicker(key, f, data);
    }).catch(function () { f.list.innerHTML = '<div class="community-plus-pempty">' + esc(t('error')) + '</div>'; });
  }

  function albumPicker(key, f, data) {
    var byId = {}, kids = {}, exp = new Set(), memo = {};
    data.albums.forEach(function (a) {
      byId[a.id] = a;
      (kids[a.parent] = kids[a.parent] || []).push(a);
    });
    var start = candidates(key);

    function allowed(a) {
      if (cfg.context === 'album' && a.id === cfg.catId) { return []; }
      return start.filter(function (id) { return canAddTo(id, a); });
    }
    function isTarget(a) {
      if (!(a.id in memo)) { memo[a.id] = allowed(a).length > 0; }
      return memo[a.id];
    }
    function anyBelow(a) { return (kids[a.id] || []).some(function (c) { return isTarget(c) || anyBelow(c); }); }
    function shown(a) { return isTarget(a) || anyBelow(a); }
    function ancestors(a) { var r = []; var p = byId[a.parent]; while (p) { r.unshift(p); p = byId[p.parent]; } return r; }
    function pathOf(a) { return ancestors(a).map(function (x) { return x.name; }).join(' › '); }
    function thumb(a, grey) {
      var g = grey ? ' community-plus-grey' : '';
      if (a.thumb) { return '<span class="community-plus-pthumb' + g + '" style="background-image:url(&quot;' + esc(a.thumb) + '&quot;)"></span>'; }
      // an empty album shows the placeholder of section 11, others a plain square
      return a.empty ? '<span class="community-plus-pthumb community-plus-pthumb-empty' + g + '">' + cfg.icons.emptyalbum + '</span>'
        : '<span class="community-plus-pthumb' + g + '"></span>';
    }
    function pickBtn(a, withPath) {
      return '<button type="button" class="community-plus-pick" data-pick="' + a.id + '">' + thumb(a)
        + '<span class="community-plus-pname"><span>' + esc(a.name)
        + (a.id === data.home ? ' <span class="community-plus-ppath">· ' + esc(t('yourAlbum')) + '</span>' : '') + '</span>'
        + (withPath && a.parent ? '<span class="community-plus-ppath">' + esc(pathOf(a)) + '</span>' : '') + '</span></button>';
    }
    function recents() {
      var ids = data.recent.slice();
      if (data.home && ids.indexOf(data.home) < 0) { ids.push(data.home); }
      return ids.map(function (id) { return byId[id]; }).filter(function (a) { return a && isTarget(a); }).slice(0, 5);
    }
    function tree(pid, depth) {
      return (kids[pid] || []).filter(shown).map(function (a) {
        var sub = (kids[a.id] || []).some(shown), open = exp.has(a.id);
        var row = '<div class="community-plus-trow" style="--cp-d:' + depth + '">'
          + (sub ? '<button type="button" class="community-plus-chev" data-chev="' + a.id + '" aria-expanded="' + open + '" aria-label="' + esc(t('expand') + ': ' + a.name) + '">' + cfg.icons.chevron + '</button>'
            : '<span class="community-plus-chev-sp"></span>')
          + (isTarget(a) ? pickBtn(a, false)
            : '<button type="button" class="community-plus-pick community-plus-grey" data-chev="' + a.id + '">' + thumb(a, true) + '<span class="community-plus-pname"><span>' + esc(a.name) + '</span></span></button>')
          + '</div>';
        return row + (sub && open ? tree(a.id, depth + 1) : '');
      }).join('');
    }
    function render() {
      var q = f.input.value.trim().toLowerCase(), h = '';
      if (q) {
        var m = data.albums.filter(function (a) { return isTarget(a) && a.name.toLowerCase().indexOf(q) >= 0; });
        h = m.length ? m.map(function (a) { return pickBtn(a, true); }).join('') : '<div class="community-plus-pempty">' + esc(t('noAlbum')) + '</div>';
      } else {
        var rec = recents(), tr = tree(0, 0);
        if (rec.length) { h += '<div class="community-plus-phead">' + esc(t('recent')) + '</div>' + rec.map(function (a) { return pickBtn(a, true); }).join(''); }
        h += tr ? '<div class="community-plus-phead">' + esc(t('allAlbums')) + '</div>' + tr : '<div class="community-plus-pempty">' + esc(t('noTarget')) + '</div>';
      }
      f.list.innerHTML = h;
    }

    recents().forEach(function (a) { ancestors(a).forEach(function (x) { exp.add(x.id); }); });
    // a single album at the top is opened at once
    var top = (kids[0] || []).filter(shown);
    if (top.length === 1) { exp.add(top[0].id); }
    render();
    f.input.addEventListener('input', render);
    f.list.addEventListener('click', function (e) {
      var pk = e.target.closest('[data-pick]');
      if (pk) {
        var a = byId[parseInt(pk.getAttribute('data-pick'), 10)];
        closePop();
        runAlbumAction(key, a, allowed(a));
        return;
      }
      var ch = e.target.closest('[data-chev]');
      if (ch) {
        var id = parseInt(ch.getAttribute('data-chev'), 10), isChev = ch.classList.contains('community-plus-chev');
        if (exp.has(id)) { exp.delete(id); } else { exp.add(id); }
        render();
        var again = f.list.querySelector((isChev ? '.community-plus-chev' : '.community-plus-pick') + '[data-chev="' + id + '"]');
        if (again) { again.focus(); }
      }
    });
  }

  // --- member picker (12.7) ------------------------------------------------------

  function openMembers(key) {
    var f = popFrame(t('searchMember'));
    f.list.innerHTML = '<div class="community-plus-pempty">…</div>';
    post('communityPlus.members.list', {}).then(function (data) {
      if (!pop || popKey !== key) { return; }
      function render() {
        var q = f.input.value.trim().toLowerCase();
        var m = data.members.filter(function (x) { return x.name.toLowerCase().indexOf(q) >= 0; });
        f.list.innerHTML = m.length ? m.map(function (x) {
          return '<button type="button" class="community-plus-pick" data-pick="' + x.id + '" data-name="' + esc(x.name) + '"><span class="community-plus-pname"><span>' + esc(x.name) + '</span></span></button>';
        }).join('') : '<div class="community-plus-pempty">' + esc(t('noMember')) + '</div>';
      }
      render();
      f.input.addEventListener('input', render);
      f.list.addEventListener('click', function (e) {
        var pk = e.target.closest('[data-pick]');
        if (!pk) { return; }
        closePop();
        runTransfer(parseInt(pk.getAttribute('data-pick'), 10), pk.getAttribute('data-name'));
      });
    }).catch(function () { f.list.innerHTML = '<div class="community-plus-pempty">' + esc(t('error')) + '</div>'; });
  }

  // --- questions ------------------------------------------------------------------

  function confirmBox(title, text, label, danger) {
    return new Promise(function (resolve) {
      closeAsk();
      var bg = el('div', 'community-plus-dlg-bg');
      bg.innerHTML = '<div class="community-plus-dlg community-plus-ask" role="alertdialog" aria-modal="true" aria-labelledby="communityPlusAskTitle">'
        + '<h2 id="communityPlusAskTitle">' + esc(title) + '</h2><p>' + esc(text) + '</p>'
        + '<div class="community-plus-ask-btns"><button type="button" class="community-plus-btn-plain" data-a="no">' + esc(t('cancel')) + '</button>'
        + '<button type="button" class="community-plus-btn' + (danger ? ' community-plus-btn-danger' : '') + '" data-a="yes">' + esc(label) + '</button></div></div>';
      document.body.appendChild(bg);
      ask = { bg: bg, resolve: resolve };
      bg.addEventListener('click', function (e) {
        var b = e.target.closest('[data-a]');
        if (b) { finishAsk(b.getAttribute('data-a') === 'yes'); }
        else if (e.target === bg) { finishAsk(false); }
      });
      bg.querySelector(danger ? '[data-a="no"]' : '[data-a="yes"]').focus();
    });
  }
  function finishAsk(yes) {
    if (!ask) { return; }
    var a = ask;
    ask = null;
    a.bg.remove();
    a.resolve(yes);
  }
  function closeAsk() { finishAsk(false); }

  // Only part of the selection may take the action: ask first (12.3)
  function confirmPartial(key, okCount, total, albumName) {
    var n = total - okCount;
    if (!n) { return Promise.resolve(true); }
    var why = key;
    // a manager may remove photos of others from the album, but not delete them (7.4)
    if (key === 'delete' && cfg.context === 'album' && cfg.role >= 3) { why = 'deleteRemove'; }
    // deleting: photos of others, and own photos only in albums without
    // the right to delete
    var others = key === 'delete' ? selectedIds().filter(function (id) { return !isOwn(id); }).length : n;
    var locked = n - others, parts = [];
    if (others) {
      parts.push((others === 1 ? t('partialOthers1') : t('partialOthersN', others)) + ' '
        + t((others === 1 ? cfg.text.partialWhy1 : cfg.text.partialWhyN)[why], albumName || ''));
    }
    if (locked) { parts.push(locked === 1 ? t('partialLocked1') : t('partialLockedN', locked)); }
    var text = parts.join(' ');
    return confirmBox(t(cfg.text.partialTitle[key], okCount, total), text, t(cfg.text.partialButton[key], photos(okCount)));
  }

  // --- messages and reloads ---------------------------------------------------------

  // a message stays until the next action, until the page is left or until
  // it is closed (12.3)
  function closeToasts() {
    Array.prototype.forEach.call(document.querySelectorAll('.community-plus-toast'), function (x) { x.remove(); });
    toastEl = null;
  }

  function toast(msg) {
    closeToasts();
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
      var what = b.getAttribute('data-cp');
      if (what === 'open') { forget(); window.location.href = msg.open; }
      if (what === 'undo') { undo(msg); }
      mine.remove();
    });
  }

  function remember(state) {
    try { sessionStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {}
  }
  function forget() {
    try { sessionStorage.removeItem(KEY); } catch (e) {}
  }

  // the page changes: reload it, the selection mode ends, the message stays
  function reloadWith(msg) {
    if (msg) { remember({ page: location.pathname + location.search, msg: msg }); }
    window.location.reload();
  }

  function undo(msg) {
    post('communityPlus.undo', { undo_id: msg.undo }).then(function () {
      if (msg.reloadOnUndo) { reloadWith(null); return; }
      if (msg.ownBack) { msg.ownBack.forEach(function (id) { own.add(id); }); }
      if (msg.deletableBefore) { deletable = new Set(msg.deletableBefore); }
      update();
    }).catch(function () { toast({ text: t('error') }); });
  }

  function failed() { busy = false; update(); toast({ text: t('error') }); }

  // on "Meine Fotos" adding or handing over changes the list or its labels
  function listChanges() { return cfg.context === 'mine'; }

  // --- actions ------------------------------------------------------------------

  function runAlbumAction(key, album, ok) {
    confirmPartial(key, ok.length, selectedIds().length, album.name).then(function (yes) {
      if (!yes) { return; }
      busy = true;
      update();
      var params = { image_ids: ok, cat_id: key === 'add' ? album.id : cfg.catId };
      if (key === 'add') { params.from_cat_id = cfg.catId || 0; } else { params.to_cat_id = album.id; }
      post(key === 'add' ? 'communityPlus.images.add' : 'communityPlus.images.move', params).then(function (r) {
        busy = false;
        if (key === 'add') {
          var text = r.added
            ? t('added', photos(r.added), r.album.name) + (r.already ? ' ' + (r.already === 1 ? t('alreadyOne') : t('alreadyMany', r.already)) : '')
            : (r.already === 1 ? t('allThereOne', r.album.name) : t('allThereMany', r.already, r.album.name));
          var msg = { text: text, open: r.album.url, undo: r.undo_id };
          if (listChanges()) { reloadWith(Object.assign(msg, { reloadOnUndo: true })); return; }
          msg.deletableBefore = Array.from(deletable);
          r.handled.filter(isOwn).forEach(function (id) { deletable.add(id); });
          exit();
          toast(msg);
        } else {
          reloadWith({ text: t('moved', photos(r.moved + r.already), r.album.name), open: r.album.url, undo: r.undo_id, reloadOnUndo: true });
        }
      }).catch(failed);
    });
  }

  function runRemove() {
    closePop();
    var ok = candidates('remove');
    confirmPartial('remove', ok.length, selectedIds().length).then(function (yes) {
      if (!yes) { return; }
      busy = true;
      update();
      post('communityPlus.images.remove', { image_ids: ok, cat_id: cfg.catId }).then(function (r) {
        var text = t('removed', photos(r.removed), r.album.name);
        // photos in no album afterwards stay in "Meine Fotos" (7.3)
        if (r.loose) {
          var allOwn = r.loose_own === r.loose;
          if (r.removed === 1) { text += ' ' + (allOwn ? t('looseOwn1') : t('looseOther1', r.loose_name || '')); }
          else if (r.loose === 1) { text += ' ' + (allOwn ? t('looseSomeOwn1') : t('looseSomeOther1', r.loose_name || '')); }
          else { text += ' ' + (allOwn ? t('looseSomeOwnN', r.loose) : t('looseSomeOtherN', r.loose)); }
        }
        reloadWith({ text: text, undo: r.undo_id, reloadOnUndo: true });
      }).catch(failed);
    });
  }

  function runDelete() {
    closePop();
    var ok = candidates('delete');
    confirmPartial('delete', ok.length, selectedIds().length).then(function (yes) {
      if (!yes) { return; }
      busy = true;
      update();
      post('communityPlus.images.delete', { image_ids: ok }).then(function (r) {
        // nothing reached, e.g. the rights changed meanwhile: the selection stays
        if (!r.deleted) {
          busy = false;
          update();
          toast({ text: ok.length === 1 ? t('notDeleted1') : t('notDeletedN') });
          return;
        }
        // from all albums, or copies in albums without access stay (7.4)
        var one = r.deleted === 1, text;
        if (!r.copies) {
          text = (one ? t('deletedAll1') : t('deletedAllN', r.deleted)) + ' ' + (one ? t('kept1', cfg.trashDays) : t('keptN', cfg.trashDays));
        } else {
          text = (one ? t('deletedMine1') : t('deletedMineN', r.deleted)) + ' ' + (r.copies === 1 ? t('copies1') : t('copiesN', r.copies))
            + ' ' + (one ? t('kept1', cfg.trashDays) : t('keptCopies', cfg.trashDays));
        }
        reloadWith({ text: text, undo: r.undo_id, reloadOnUndo: true });
      }).catch(failed);
    });
  }

  function runTransfer(userId, name) {
    var ok = candidates('transfer');
    confirmPartial('transfer', ok.length, selectedIds().length).then(function (yes) {
      if (!yes) { return; }
      busy = true;
      update();
      var send = function (force) {
        return post('communityPlus.images.transfer', { image_ids: ok, user_id: userId, force: force ? 'true' : 'false' });
      };
      send(false).then(function (r) {
        if (r.confirm !== 'hidden') { return r; }
        var title = r.total === 1 ? t('hiddenTitleOne', r.name)
          : (r.hidden === r.total ? t('hiddenTitleAll', r.name, r.total) : t('hiddenTitleSome', r.name, r.hidden));
        return confirmBox(title, t(r.hidden === 1 ? 'hiddenText1' : 'hiddenText', r.name), t('hiddenButton')).then(function (yes2) {
          return yes2 ? send(true) : null;
        });
      }).then(function (r) {
        busy = false;
        if (!r) { update(); return; }
        var msg = { text: t('transferred', photos(r.transferred), r.name), undo: r.undo_id };
        if (listChanges()) { reloadWith(Object.assign(msg, { reloadOnUndo: true })); return; }
        var wasOwn = r.handled.filter(isOwn);
        msg.deletableBefore = Array.from(deletable);
        r.handled.forEach(function (id) { own.delete(id); deletable.delete(id); });
        exit();
        msg.ownBack = wasOwn;
        toast(msg);
      }).catch(failed);
    });
  }

  function runRestore(ids) {
    if (!ids.length) { return; }
    busy = true;
    update();
    post('communityPlus.trash.restore', { image_ids: ids }).then(function (r) {
      var n = r.handled.length, text, open = null;
      if (r.own) {
        text = r.albums.length ? (n === 1 ? t('restoredOwn1') : t('restoredOwnN', n)) : (n === 1 ? t('restoredLoose1') : t('restoredLooseN', n));
      } else {
        text = r.albums.length === 1 ? t('restoredTo', photos(n), r.albums[0].name)
          : (r.albums.length ? t('restoredMany', photos(n), r.albums.length) : t('restored', photos(n)));
      }
      if (r.albums.length === 1) { open = r.albums[0].url; }
      if (r.gone.length) { text += ' ' + t('gone', names(r.gone)); }
      if (r.norole.length) { text += ' ' + t('norole', names(r.norole)); }
      reloadWith({ text: text, open: open, undo: r.undo_id, reloadOnUndo: true });
    }).catch(failed);
  }

  function runPurge(ids) {
    if (!ids.length) { return; }
    post('communityPlus.trash.purge', { image_ids: ids, preview: 'true' }).then(function (p) {
      var stay = p.count - p.gone, one = p.count === 1, rest;
      if (!p.gone) { rest = one ? t('purgeAllStay1') : t('purgeAllStay'); }
      else if (!stay) { rest = one ? t('purgeAllGo1') : t('purgeAllGo'); }
      else if (p.gone === 1) { rest = stay === 1 ? t('purgeOne1') : t('purgeOne', stay); }
      else { rest = stay === 1 ? t('purgeSome1', p.gone) : t('purgeSome', p.gone, stay); }
      var text = (one ? t('purgeNoRestore1') : t('purgeNoRestore')) + ' ' + rest;
      return confirmBox(one ? t('purgeTitleOne') : t('purgeTitleMany', p.count), text, t('purge'), true);
    }).then(function (yes) {
      if (!yes) { return; }
      busy = true;
      update();
      return post('communityPlus.trash.purge', { image_ids: ids }).then(function (r) {
        reloadWith({ text: t('purged', photos(r.handled.length)) });
      });
    }).catch(failed);
  }

  // --- large view of the trash (12.9) ------------------------------------------

  function viewable() { return order.filter(function (id) { return cfg.photos && cfg.photos[id]; }); }

  function openViewer(id) {
    var list = viewable();
    viewIndex = list.indexOf(id);
    if (viewIndex < 0) { return; }
    if (!viewer) {
      viewer = el('div', 'community-plus-viewer');
      viewer.setAttribute('role', 'dialog');
      viewer.setAttribute('aria-modal', 'true');
      document.body.appendChild(viewer);
      viewer.addEventListener('click', function (e) {
        var b = e.target.closest('[data-v]');
        if (!b || b.disabled) { return; }
        var v = b.getAttribute('data-v'), cur = viewable()[viewIndex];
        if (v === 'close') { closeViewer(); }
        else if (v === 'prev') { stepViewer(-1); }
        else if (v === 'next') { stepViewer(1); }
        else if (v === 'restore') { runRestore([cur]); }
        else if (v === 'purge') { runPurge([cur]); }
      });
    }
    document.documentElement.classList.add('community-plus-noscroll');
    renderViewer();
  }

  function renderViewer() {
    var list = viewable(), id = list[viewIndex], p = cfg.photos[id];
    function btn(v, icon, label) {
      return '<button type="button" class="community-plus-sb community-plus-vb" data-v="' + v + '" data-tip="' + esc(label) + '" aria-label="' + esc(label) + '">' + icon + '</button>';
    }
    viewer.innerHTML = '<div class="community-plus-vbar"><span class="community-plus-vcount">' + (viewIndex + 1) + ' / ' + list.length + '</span>'
      + '<span class="community-plus-vicons">' + btn('restore', cfg.icons.restore, t('restore')) + btn('purge', cfg.icons.purge, t('purge'))
      + '<span class="community-plus-sep"></span>' + btn('close', cfg.icons.close, t('close')) + '</span></div>'
      + '<div class="community-plus-vstage"><img src="' + esc(p.src) + '" alt="' + esc(p.title) + '">'
      + '<button type="button" class="community-plus-vnav community-plus-vprev" data-v="prev" aria-label="' + esc(t('prev')) + '"' + (viewIndex ? '' : ' disabled') + '>' + cfg.icons.prev + '</button>'
      + '<button type="button" class="community-plus-vnav community-plus-vnext" data-v="next" aria-label="' + esc(t('next')) + '"' + (viewIndex < list.length - 1 ? '' : ' disabled') + '>' + cfg.icons.next + '</button></div>'
      + '<div class="community-plus-vinfo"><h2>' + esc(p.title) + '</h2><p>' + esc(cfg.labels[id] || '') + '</p></div>';
    viewer.querySelector('[data-v="close"]').focus();
  }

  function stepViewer(d) {
    var list = viewable(), i = viewIndex + d;
    if (i < 0 || i >= list.length) { return; }
    viewIndex = i;
    renderViewer();
  }

  function closeViewer() {
    if (!viewer) { return; }
    viewer.remove();
    viewer = null;
    document.documentElement.classList.remove('community-plus-noscroll');
  }

  // --- start ------------------------------------------------------------------

  function restore() {
    var raw = null;
    try { raw = sessionStorage.getItem(KEY); sessionStorage.removeItem(KEY); } catch (e) {}
    if (!raw) { return; }
    var state = JSON.parse(raw);
    if (state.page !== location.pathname + location.search) { return; }
    if (state.msg) { toast(state.msg); }
  }

  function init() {
    cfg = window.communityPlusSelect;
    if (!cfg) { return; }
    dark = bgOf(document.body).dark;
    order = cfg.ids;
    own = new Set(cfg.own);
    deletable = new Set(cfg.deletable || []);
    // the next action closes the message of the last one: a button of the
    // plugin in the toolbar, the buttons on a photo in the trash and in its
    // large view
    document.addEventListener('click', function (e) {
      if (e.target.closest && e.target.closest('.community-plus-tb, [data-ta], [data-v="restore"], [data-v="purge"]')) { closeToasts(); }
    }, true);
    var btn = document.getElementById('communityPlusSelectButton');
    // a page without photos: only the message of the last action
    if (!btn) { restore(); return; }
    btn.addEventListener('click', function (e) { e.preventDefault(); if (active) { exit(); } else { enter(); } });
    decorate();
    listen();
    restore();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
