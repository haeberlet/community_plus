/*
 * Community Plus: "Arrange" (KONZEPT.md 12.12). A view over the album page
 * with all photos of the album, also those the theme shows on other pages.
 * Drag photos with the mouse, a line shows where they land; click and
 * shift-click select several, which move together; "To the beginning" and
 * "To the end" also work on phones. Every change is saved, with "Undo".
 * "Done" (or Esc) shows the album in the new order.
 */
(function () {
  'use strict';

  var P, cfg, root = null, grid = null, order = [], byId = {}, sel = new Set(), anchor = null;
  var drag = null, dragEnded = 0, changed = false, queue = Promise.resolve(), ind = null, ghost = null;

  function t() { return P.t.apply(null, arguments); }
  function esc(s) { return P.esc(s); }

  function save(ids, prev) {
    queue = queue.then(function () {
      return P.post('communityPlus.album.ranks.set', { cat_id: cfg.catId, image_ids: ids });
    }).then(function () {
      changed = true;
      if (prev) {
        P.toast({ text: t('orderChanged'), undo: function () { order = prev; render(); save(prev, null); } });
      }
    }).catch(function () { P.toast({ text: t('error') }); });
    return queue;
  }

  function commit(next) {
    if (next.join() === order.join()) { render(); return; }
    var prev = order.slice();
    order = next;
    render();
    save(order.slice(), prev);
  }

  function moveIds(ids, target) {
    var rest = order.filter(function (id) { return ids.indexOf(id) < 0; });
    var at = order.slice(0, target).filter(function (id) { return ids.indexOf(id) < 0; }).length;
    Array.prototype.splice.apply(rest, [at, 0].concat(ids));
    return rest;
  }
  function selectedInOrder() { return order.filter(function (id) { return sel.has(id); }); }

  // --- drawing ----------------------------------------------------------------------

  function head() {
    var n = sel.size;
    root.querySelector('.community-plus-arr-line').innerHTML = '<b>' + esc(t('arrange')) + '</b><span class="community-plus-dot">·</span>' + esc(t('arrangeHint'))
      + (n ? '<span class="community-plus-dot">·</span>' + esc(t('selectedN', n)) + '<span class="community-plus-dot">·</span><button type="button" class="community-plus-link" data-a="none">' + esc(t('clearSel')) + '</button>' : '');
    root.querySelector('[data-a="start"]').disabled = !n;
    root.querySelector('[data-a="end"]').disabled = !n;
  }

  function render() {
    grid.innerHTML = order.map(function (id, i) {
      var p = byId[id], s = sel.has(id);
      return '<button type="button" class="community-plus-arr-thumb' + (s ? ' community-plus-on' : '') + '" data-i="' + i + '" data-id="' + id + '" aria-pressed="' + s + '">'
        + '<img src="' + esc(p.src) + '" alt="" draggable="false" loading="lazy"><span class="community-plus-arr-check"></span>'
        + '<span class="community-plus-arr-pos">' + (i + 1) + '</span><span class="community-plus-arr-name">' + esc(p.name) + '</span></button>';
    }).join('');
    head();
  }

  function markSelection() {
    Array.prototype.forEach.call(grid.querySelectorAll('.community-plus-arr-thumb'), function (b) {
      var on = sel.has(+b.getAttribute('data-id'));
      b.classList.toggle('community-plus-on', on);
      b.setAttribute('aria-pressed', on);
    });
    head();
  }

  // --- dragging with the mouse --------------------------------------------------------

  function targetAt(x, y) {
    ghost.hidden = true;
    var e = document.elementFromPoint(x, y);
    if (drag && drag.active) { ghost.hidden = false; }
    var th = e && e.closest('.community-plus-arr-thumb');
    if (!th || !grid.contains(th)) { return null; }
    var r = th.getBoundingClientRect(), i = +th.getAttribute('data-i'), before = x < r.left + r.width / 2;
    return { index: before ? i : i + 1, x: before ? r.left - 6 : r.right + 2, top: r.top, h: r.height };
  }
  function showIndicator(tg) {
    if (!tg) { ind.hidden = true; return; }
    ind.hidden = false;
    ind.style.left = tg.x + 'px';
    ind.style.top = tg.top + 'px';
    ind.style.height = tg.h + 'px';
  }
  function autoScroll() {
    if (!drag || !drag.active) { return; }
    var r = grid.getBoundingClientRect(), edge = 70, v = 0;
    if (drag.y < r.top + edge) { v = -Math.min(1, (r.top + edge - drag.y) / edge) * 18; }
    else if (drag.y > r.bottom - edge) { v = Math.min(1, (drag.y - (r.bottom - edge)) / edge) * 18; }
    if (v) {
      grid.scrollTop += v;
      drag.target = targetAt(drag.x, drag.y) || drag.target;
      showIndicator(drag.target);
    }
    requestAnimationFrame(autoScroll);
  }
  function endDrag() {
    ind.hidden = true;
    ghost.hidden = true;
    Array.prototype.forEach.call(grid.querySelectorAll('.community-plus-arr-dragging'), function (b) { b.classList.remove('community-plus-arr-dragging'); });
  }

  function onDown(e) {
    if (e.pointerType !== 'mouse' || e.button !== 0 || e.shiftKey) { return; }
    var th = e.target.closest('.community-plus-arr-thumb');
    if (!th) { return; }
    e.preventDefault();
    var id = +th.getAttribute('data-id');
    drag = { id: id, sx: e.clientX, sy: e.clientY, x: e.clientX, y: e.clientY, active: false, ids: sel.has(id) ? selectedInOrder() : [id], target: null };
  }
  function onMove(e) {
    if (!drag) { return; }
    if (!e.buttons) { drag = null; endDrag(); return; }
    drag.x = e.clientX;
    drag.y = e.clientY;
    if (!drag.active) {
      if (Math.abs(e.clientX - drag.sx) + Math.abs(e.clientY - drag.sy) < 6) { return; }
      drag.active = true;
      drag.ids.forEach(function (id) {
        var b = grid.querySelector('[data-id="' + id + '"]');
        if (b) { b.classList.add('community-plus-arr-dragging'); }
      });
      ghost.innerHTML = '<img src="' + esc(byId[drag.id].src) + '" alt="">' + (drag.ids.length > 1 ? '<span>' + drag.ids.length + '</span>' : '');
      ghost.hidden = false;
      requestAnimationFrame(autoScroll);
    }
    ghost.style.left = (e.clientX + 12) + 'px';
    ghost.style.top = (e.clientY + 12) + 'px';
    drag.target = targetAt(e.clientX, e.clientY) || drag.target;
    showIndicator(drag.target);
  }
  function onUp() {
    if (!drag) { return; }
    var d = drag;
    drag = null;
    endDrag();
    if (!d.active) { return; }
    dragEnded = Date.now();
    if (d.target) { commit(moveIds(d.ids, d.target.index)); }
  }

  // --- clicks and keys -------------------------------------------------------------

  function onClick(e) {
    var a = e.target.closest('[data-a]');
    if (a) {
      if (a.disabled) { return; }
      var act = a.getAttribute('data-a');
      if (act === 'done') { stop(); return; }
      if (act === 'none') { sel.clear(); anchor = null; markSelection(); return; }
      if (act === 'start' || act === 'end') {
        var ids = selectedInOrder(), rest = order.filter(function (id) { return !sel.has(id); });
        commit(act === 'start' ? ids.concat(rest) : rest.concat(ids));
        return;
      }
    }
    if (Date.now() - dragEnded < 150) { return; }
    var th = e.target.closest('.community-plus-arr-thumb');
    if (!th) { return; }
    var i = +th.getAttribute('data-i'), id = +th.getAttribute('data-id');
    if (e.shiftKey && anchor !== null) {
      var lo = Math.min(anchor, i), hi = Math.max(anchor, i);
      for (var k = lo; k <= hi; k++) { sel.add(order[k]); }
    } else {
      if (sel.has(id)) { sel.delete(id); } else { sel.add(id); }
      anchor = i;
    }
    markSelection();
  }
  function onKey(e) {
    if (!root) { return; }
    if (e.key === 'Escape') {
      e.preventDefault();
      e.stopPropagation();
      if (drag) { drag = null; endDrag(); return; }
      stop();
      return;
    }
    // keys stay in this view
    e.stopPropagation();
  }

  // --- start and end ----------------------------------------------------------------

  function start() {
    cfg = window.communityPlusAlbum;
    P = window.communityPlusAlbumPanel;
    if (root) { return; }
    P.hide();
    var dk = P.dark() ? ' community-plus-dark' : '';
    root = document.createElement('div');
    root.className = 'community-plus-arrange' + dk;
    root.setAttribute('role', 'dialog');
    root.setAttribute('aria-modal', 'true');
    root.setAttribute('aria-label', t('arrange'));
    root.innerHTML = '<div class="community-plus-arr-head"><div class="community-plus-arr-line"></div><div class="community-plus-arr-icons">'
      + '<button type="button" class="community-plus-sb" data-a="start" data-tip="' + esc(t('toStart')) + '" aria-label="' + esc(t('toStart')) + '">' + cfg.icons.toStart + '</button>'
      + '<button type="button" class="community-plus-sb" data-a="end" data-tip="' + esc(t('toEnd')) + '" aria-label="' + esc(t('toEnd')) + '">' + cfg.icons.toEnd + '</button>'
      + '<span class="community-plus-arr-sep"></span>'
      + '<button type="button" class="community-plus-sb" data-a="done" data-tip="' + esc(t('done')) + '" aria-label="' + esc(t('done')) + '">' + cfg.icons.close + '</button>'
      + '</div></div><div class="community-plus-arr-grid"><div class="community-plus-none">…</div></div>';
    document.body.appendChild(root);
    document.documentElement.classList.add('community-plus-noscroll');
    grid = root.querySelector('.community-plus-arr-grid');
    ind = document.createElement('div');
    ind.className = 'community-plus-arr-ind';
    ind.hidden = true;
    ghost = document.createElement('div');
    ghost.className = 'community-plus-arr-ghost';
    ghost.hidden = true;
    root.appendChild(ind);
    root.appendChild(ghost);
    head();
    root.addEventListener('click', onClick);
    grid.addEventListener('pointerdown', onDown);
    document.addEventListener('pointermove', onMove);
    document.addEventListener('pointerup', onUp);
    document.addEventListener('keydown', onKey, true);
    root.querySelector('[data-a="done"]').focus();

    P.post('communityPlus.album.photos', { cat_id: cfg.catId }).then(function (r) {
      byId = {};
      r.photos.forEach(function (p) { byId[p.id] = p; });
      order = r.photos.map(function (p) { return p.id; });
      if (!order.length) { grid.innerHTML = '<div class="community-plus-none">' + esc(t('noPhotos')) + '</div>'; return; }
      render();
      // the order becomes manual and starts as the album showed it (12.12)
      if (!r.manual) { save(order.slice(), null); }
    }).catch(function () { grid.innerHTML = '<div class="community-plus-none">' + esc(t('error')) + '</div>'; });
  }

  function stop() {
    document.removeEventListener('pointermove', onMove);
    document.removeEventListener('pointerup', onUp);
    document.removeEventListener('keydown', onKey, true);
    root.remove();
    root = null;
    document.documentElement.classList.remove('community-plus-noscroll');
    // the album shows the new order after a reload; the panel opens again
    queue.then(function () {
      if (changed) { window.location.reload(); } else { P.reopen(); }
    });
  }

  window.communityPlusArrange = { start: start };
})();
