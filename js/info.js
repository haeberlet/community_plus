/*
 * Community Plus: "View rights" in the toolbar of an album (KONZEPT.md 14,
 * question 17), for members without the symbol "Rights", with the same
 * symbol: who has which rights here, owners first, read only. A small
 * window below the symbol.
 */
(function () {
  'use strict';

  var cfg, btn, pop = null;

  function t(key) {
    var s = cfg.text[key], args = Array.prototype.slice.call(arguments, 1), i = 0;
    return String(s).replace(/%[sd]/g, function () { return String(args[i++]); });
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

  function place() {
    var r = (window.communityPlusAnchor || function (b) { return b; })(btn).getBoundingClientRect(), w = Math.min(360, window.innerWidth - 32);
    pop.style.width = w + 'px';
    pop.style.left = Math.max(16, Math.min(r.right - w, window.innerWidth - w - 16)) + 'px';
    pop.style.top = (r.bottom + 6) + 'px';
    pop.style.maxHeight = Math.max(200, window.innerHeight - r.bottom - 22) + 'px';
  }

  var openGroups = {};

  // names of a group, the own one first (question 17)
  function people(list) {
    return '<span class="community-plus-people">' + list.map(function (p) {
      return esc(p.name) + (p.me ? ' ' + esc(t('you')) : '');
    }).join(', ') + '</span>';
  }

  function entry(e) {
    var count = e.type === 'group' && e.count !== null ? esc(e.count === 1 ? t('memberOne') : t('members', e.count)) : '';
    var group = '';
    if (e.type === 'group') {
      var more = count + (e.mine ? ' · ' + esc(t('belongs')) : '');
      group = e.people && e.people.length
        ? ' <button type="button" class="community-plus-gm" data-gm="' + esc(e.subject) + '" aria-expanded="' + !!openGroups[e.subject] + '" title="' + esc(t('showMembers')) + '">· ' + more + ' ' + cfg.chev + '</button>'
        : ' <span class="community-plus-muted">· ' + more + '</span>';
    }
    var who = esc(e.name) + group + (e.me ? ' <span class="community-plus-muted">' + esc(t('you')) + '</span>' : '');
    return '<li><span>' + who + '</span>'
      + (openGroups[e.subject] && e.people ? people(e.people) : '')
      + (e.from ? '<span class="community-plus-info-from">' + esc(t('from', e.from)) + '</span>' : '') + '</li>';
  }

  var last = null;
  function render(d) {
    last = d;
    var role = cfg.roles[d.mine], h = '';
    h += '<p class="community-plus-info-mine">' + (role
      ? '<b>' + esc(t('mine', role.name)) + '</b><span>' + esc(role.text) + '</span>'
      : '<span>' + esc(t('none')) + '</span>') + '</p>';
    [4, 3, 2, 1].forEach(function (r) {
      var list = d.entries.filter(function (e) { return e.role === r; });
      if (!list.length) { return; }
      h += '<div class="community-plus-info-group"><h5>' + esc(cfg.roles[r].name)
        + (r === 4 ? ' <span class="community-plus-muted">· ' + esc(t('gives')) + '</span>' : '') + '</h5>'
        + '<ul>' + list.map(entry).join('') + '</ul></div>';
    });
    if (d.no_owner) { h += '<p class="community-plus-info-admin">' + esc(t('admin')) + '</p>'; }
    pop.querySelector('.community-plus-info-body').innerHTML = h;
  }

  function open() {
    pop = document.createElement('div');
    pop.className = 'community-plus-pop community-plus-info' + (isDark() ? ' community-plus-dark' : '');
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-labelledby', 'communityPlusInfoTitle');
    pop.innerHTML = '<div class="community-plus-info-head"><h4 id="communityPlusInfoTitle">…</h4>'
      + '<button type="button" class="community-plus-info-x" aria-label="' + esc(t('close')) + '">✕</button></div>'
      + '<div class="community-plus-info-body"><p class="community-plus-muted">…</p></div>';
    document.body.appendChild(pop);
    btn.setAttribute('aria-expanded', 'true');
    place();
    pop.addEventListener('click', function (e) {
      e.stopPropagation();
      if (e.target.closest('.community-plus-info-x')) { close(true); }
      var g = e.target.closest('[data-gm]');
      if (g && last) {
        var key = g.getAttribute('data-gm');
        openGroups[key] = !openGroups[key];
        render(last);
        var again = pop.querySelector('[data-gm="' + key + '"]');
        if (again) { again.focus(); }
      }
    });
    pop.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { close(true); }
      e.stopPropagation();
    });
    pop.querySelector('.community-plus-info-x').focus();
    var mine = pop;
    fetch(cfg.ws + '&method=communityPlus.album.info&cat_id=' + cfg.catId, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (pop !== mine) { return; }
        if (j.stat !== 'ok') { throw new Error(); }
        pop.querySelector('h4').textContent = t('title', j.result.name);
        render(j.result);
        place();
      })
      .catch(function () { if (pop === mine) { pop.querySelector('.community-plus-info-body').innerHTML = '<p>' + esc(t('error')) + '</p>'; } });
  }

  function close(focusBack) {
    if (!pop) { return; }
    pop.remove();
    pop = null;
    btn.setAttribute('aria-expanded', 'false');
    if (focusBack) { btn.focus(); }
  }

  function start() {
    cfg = window.communityPlusInfo;
    btn = document.getElementById('communityPlusInfoButton');
    if (!cfg || !btn) { return; }
    btn.setAttribute('aria-haspopup', 'dialog');
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      if (pop) { close(true); } else { open(); }
    });
    document.addEventListener('click', function (e) { if (pop && !pop.contains(e.target)) { close(false); } });
    document.addEventListener('keydown', function (e) { if (pop && e.key === 'Escape') { close(true); } });
    window.addEventListener('resize', function () { if (pop) { place(); } });
    window.addEventListener('scroll', function () { if (pop) { place(); } }, { passive: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
