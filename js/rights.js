/*
 * Community Plus: rights dialog of an album (KONZEPT.md 12.8).
 * Pattern of the share dialog of Google Drive: a field to add members and
 * groups that opens the whole list on a click and filters it while typing,
 * one line per entry with its role, inherited entries below.
 * Every change is saved at once; "Done" only closes.
 */
(function () {
  'use strict';

  var cfg, data, root, menuFor = null, savedTimer = null, hl = 0, openGroups = {};

  function t(key) {
    var s = cfg.text[key] || key, args = Array.prototype.slice.call(arguments, 1);
    return s.replace(/%[sd]/g, function () { return args.length ? String(args.shift()) : ''; });
  }
  function esc(s) {
    return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; });
  }
  function svg(d, size) {
    return '<svg viewBox="0 0 24 24" width="' + (size || 18) + '" height="' + (size || 18) + '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>';
  }
  var I = {
    close: '<path d="M6 6l12 12M18 6L6 18"/>',
    search: '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/>',
    group: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6.5 6.5 0 0 1 3.5 6"/>',
    user: '<circle cx="12" cy="8" r="3.8"/><path d="M5 20a7 7 0 0 1 14 0"/>',
    chev: '<path d="M6 9l6 6 6-6"/>',
    check: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
    warn: '<path d="M12 3.5L2.5 20h19z"/><path d="M12 10v4.5M12 17.5h.01"/>'
  };

  // --- web service ------------------------------------------------------------

  function call(method, params, post) {
    var url = cfg.ws + '&method=' + method, opts = { credentials: 'same-origin' };
    var body = new URLSearchParams(params);
    if (post) {
      body.append('pwg_token', cfg.token);
      opts.method = 'POST';
      opts.body = body;
    } else {
      url += '&' + body.toString();
    }
    return fetch(url, opts).then(function (r) { return r.json(); }).then(function (j) {
      if (j.stat !== 'ok') { throw new Error(j.message || t('error')); }
      return j.result;
    });
  }

  // --- theme: light or dark, taken from the page --------------------------------

  function isDark() {
    var el = document.body, c;
    while (el) {
      c = getComputedStyle(el).backgroundColor;
      var m = c.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/);
      if (m && (m[4] === undefined || parseFloat(m[4]) > 0.5)) {
        return (0.299 * m[1] + 0.587 * m[2] + 0.114 * m[3]) < 128;
      }
      el = el.parentElement;
    }
    return false;
  }

  // --- dialog -----------------------------------------------------------------

  function open() {
    if (!root) {
      root = document.createElement('div');
      root.className = 'community-plus-dlg-bg' + (isDark() ? ' community-plus-dark' : '');
      root.innerHTML = '<div class="community-plus-dlg" role="dialog" aria-modal="true" aria-labelledby="communityPlusRightsTitle">'
        + '<div class="community-plus-dh"><h2 id="communityPlusRightsTitle"></h2><button type="button" class="community-plus-ib" data-cp="close" aria-label="' + esc(t('close')) + '">' + svg(I.close, 20) + '</button></div>'
        + '<div class="community-plus-db"><div class="community-plus-add">' + svg(I.search)
        + '<input type="text" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="communityPlusRightsList" placeholder="' + esc(t('search')) + '" aria-label="' + esc(t('search')) + '">'
        + '<button type="button" class="community-plus-combo" data-cp="list" tabindex="-1" aria-label="' + esc(t('showList')) + '">' + svg(I.chev, 16) + '</button>'
        + '<div class="community-plus-sugg" id="communityPlusRightsList" role="listbox" hidden></div></div>'
        + '<div class="community-plus-direct"></div><div class="community-plus-inherited"></div></div>'
        + '<div class="community-plus-df"><span class="community-plus-saved">✓ ' + esc(t('saved')) + '</span><button type="button" class="community-plus-btn" data-cp="close">' + esc(t('done')) + '</button></div>'
        + '</div><div class="community-plus-menu" role="menu" hidden></div>';
      document.body.appendChild(root);
      bind();
    }
    root.hidden = false;
    document.documentElement.classList.add('community-plus-noscroll');
    call('communityPlus.rights.get', { cat_id: cfg.catId }, false).then(function (r) {
      data = r;
      render();
      root.querySelector('input').focus();
    }).catch(function (e) { alert(e.message); close(); });
  }

  function close() {
    closeMenu();
    if (root) { root.hidden = true; }
    document.documentElement.classList.remove('community-plus-noscroll');
    var b = document.getElementById('communityPlusRightsButton');
    if (b) { b.focus(); }
  }

  var ORDER = { all: 0, group: 1, user: 2 };
  function sorted(list) {
    return list.slice().sort(function (a, b) {
      return a.type === b.type ? a.name.localeCompare(b.name) : ORDER[a.type] - ORDER[b.type];
    });
  }

  function who(e) {
    var sub = '';
    if (e.type === 'all') { sub = '<span class="community-plus-sub">· ' + esc(t('everyMember')) + '</span>'; }
    else if (e.type === 'group') { sub = groupSub(e, 'gm'); }
    var warn = '';
    if (!e.sees) {
      var tip = (e.type === 'all' ? t('allNotSeen') : e.type === 'group' ? t('groupNotSeen') : t('notSeen')) + ' ' + (data.is_admin ? t('adminHint') : t('onlyAdmin'));
      warn = '<span class="community-plus-warn" tabindex="0" data-tip="' + esc(tip) + '" aria-label="' + esc(tip) + '">' + svg(I.warn, 17) + '</span>';
    }
    return '<div class="community-plus-who">' + svg(e.type === 'user' ? I.user : I.group) + '<span class="community-plus-name">' + esc(e.name) + (e.me ? ' ' + esc(t('you')) : '') + '</span>' + sub + warn + '</div>';
  }

  // groups: number, "you belong to it", and when the settings show them the
  // names to open (question 17)
  function groupSub(e, attr) {
    var more = esc(e.count === 1 ? t('memberOne') : t('members', e.count)) + (e.mine ? ' · ' + esc(t('belongs')) : '');
    if (!e.people || !e.people.length) { return '<span class="community-plus-sub">· ' + more + '</span>'; }
    return '<button type="button" class="community-plus-sub community-plus-gm" data-' + attr + '="' + esc(e.subject) + '" aria-expanded="' + !!openGroups[e.subject] + '" title="' + esc(t('showMembers')) + '">· ' + more + svg(I.chev, 14) + '</button>';
  }
  function people(e) {
    if (!openGroups[e.subject] || !e.people) { return ''; }
    return '<div class="community-plus-people">' + e.people.map(function (p) {
      return esc(p.name) + (p.me ? ' ' + esc(t('you')) : '');
    }).join(', ') + '</div>';
  }

  function render() {
    root.querySelector('h2').textContent = t('title', data.album.name);
    var d = sorted(data.direct);
    root.querySelector('.community-plus-direct').innerHTML = d.length
      ? d.map(function (e) {
          return '<div class="community-plus-row" data-subject="' + esc(e.subject) + '">' + who(e)
            + '<button type="button" class="community-plus-role" data-role="' + esc(e.subject) + '" aria-haspopup="menu">' + esc(cfg.roles[e.role].name) + svg(I.chev, 14) + '</button></div>' + people(e);
        }).join('')
      : '<p class="community-plus-empty">' + esc(t('empty')) + '</p>';
    root.querySelector('.community-plus-inherited').innerHTML = data.inherited.map(function (g) {
      return '<h3>' + esc(t('from', g.album_name)) + '</h3>' + sorted(g.entries).map(function (e) {
        return '<div class="community-plus-row">' + who(e) + '<span class="community-plus-roletext">' + esc(cfg.roles[e.role].name) + '</span></div>' + people(e);
      }).join('');
    }).join('');
  }

  function saved() {
    var s = root.querySelector('.community-plus-saved');
    s.classList.add('on');
    clearTimeout(savedTimer);
    savedTimer = setTimeout(function () { s.classList.remove('on'); }, 1800);
  }

  function setRole(subject, role) {
    return call('communityPlus.rights.set', { cat_id: cfg.catId, subject: subject, role: role }, true).then(function (r) {
      data = r;
      render();
      saved();
    }).catch(function (e) { alert(e.message); });
  }

  // --- adding -----------------------------------------------------------------

  // the whole list without typing (like "Hand over", 12.7): "All members",
  // then groups, then members, each alphabetically; typing filters it
  function suggest(keep) {
    keep = typeof keep === 'number' ? keep : 0;
    var input = root.querySelector('input'), q = input.value.trim().toLowerCase(), box = root.querySelector('.community-plus-sugg');
    var list = sorted(data.candidates.filter(function (c) { return !q || c.name.toLowerCase().indexOf(q) >= 0; }));
    var last = null;
    hl = 0;
    box.innerHTML = list.length ? list.map(function (c) {
      var why = c.there ? t('already') : c.start_role === null ? t('hasOwner') : c.inherited ? t('hasFromAbove', cfg.roles[c.inherited].name) : '';
      var extra = c.type === 'all' ? ' · ' + t('everyMember') : c.type === 'group' ? ' · ' + (c.count === 1 ? t('memberOne') : t('members', c.count)) + (c.mine ? ' · ' + t('belongs') : '') : '';
      var heading = '';
      if (c.type !== last && c.type !== 'all') { heading = '<div class="community-plus-sh">' + esc(t(c.type === 'group' ? 'groups' : 'people')) + '</div>'; }
      last = c.type;
      var btn = '<button type="button" role="option" data-add="' + esc(c.subject) + '"' + (c.there || c.start_role === null ? ' disabled' : '') + '>'
        + svg(c.type === 'user' ? I.user : I.group) + '<span>' + esc(c.name + extra) + '</span>' + (why ? '<small>' + esc(why) + '</small>' : '') + '</button>';
      // a group shows its members before it is added (question 17)
      if (c.type === 'group' && c.people && c.people.length) {
        return heading + '<div class="community-plus-srow">' + btn
          + '<button type="button" class="community-plus-gm-c" data-gmc="' + esc(c.subject) + '" aria-expanded="' + !!openGroups[c.subject] + '" aria-label="' + esc(t('showMembers') + ': ' + c.name) + '" title="' + esc(t('showMembers')) + '">' + svg(I.chev, 16) + '</button></div>'
          + people(c);
      }
      return heading + btn;
    }).join('') : '<div class="community-plus-none">' + esc(t('noMatch')) + '</div>';
    var first = box.querySelector('button[data-add]:not(:disabled)');
    if (first) { first.classList.add('hl'); }
    box.hidden = false;
    box.scrollTop = keep || 0;
    input.setAttribute('aria-expanded', 'true');
  }

  function hideList() {
    var box = root.querySelector('.community-plus-sugg');
    box.hidden = true;
    root.querySelector('input').setAttribute('aria-expanded', 'false');
  }

  function add(subject) {
    var c = data.candidates.filter(function (x) { return x.subject === subject; })[0];
    if (!c || c.there || c.start_role === null) { return; }
    var input = root.querySelector('input');
    input.value = '';
    hideList();
    setRole(subject, c.start_role).then(function () {
      var row = root.querySelector('.community-plus-row[data-subject="' + subject + '"]');
      if (row) { row.classList.add('community-plus-new'); }
      input.focus();
    });
  }

  // --- role menu --------------------------------------------------------------

  function openMenu(btn) {
    var subject = btn.getAttribute('data-role');
    var e = data.direct.filter(function (x) { return x.subject === subject; })[0];
    var m = root.querySelector('.community-plus-menu'), h = '';
    for (var r = 1; r <= 4; r++) {
      var dis = e.selectable.indexOf(r) < 0 || (e.protected && r < 4);
      h += '<button type="button" role="menuitemradio" aria-checked="' + (r === e.role) + '" data-set="' + r + '"' + (dis ? ' disabled' : '') + '>'
        + '<span class="community-plus-ck">' + (r === e.role ? svg(I.check, 16) : '') + '</span><span class="community-plus-t">' + esc(cfg.roles[r].name) + '</span><span class="community-plus-d">' + esc(cfg.roles[r].text) + '</span></button>';
    }
    h += '<hr><button type="button" role="menuitem" class="community-plus-rm" data-set="0"' + (e.protected ? ' disabled' : '') + '><span class="community-plus-ck"></span><span class="community-plus-t">' + esc(t('remove')) + '</span></button>';
    if (e.protected) { h += '<div class="community-plus-why">' + esc(t('protected')) + '</div>'; }
    else if (e.inherited) {
      var src = '';
      data.inherited.forEach(function (g) { g.entries.forEach(function (x) { if (x.subject === subject) { src = g.album_name; } }); });
      h += '<div class="community-plus-why">' + esc(t('inheritedHint', cfg.roles[e.inherited].name, src)) + '</div>';
    }
    m.innerHTML = h;
    m.hidden = false;
    menuFor = subject;
    var rect = btn.getBoundingClientRect();
    m.style.left = Math.max(16, Math.min(rect.right - m.offsetWidth, window.innerWidth - m.offsetWidth - 16)) + 'px';
    var below = rect.bottom + 4, above = rect.top - m.offsetHeight - 4;
    m.style.top = (below + m.offsetHeight < window.innerHeight - 8 || above < 8 ? below : above) + 'px';
    var cur = m.querySelector('[aria-checked="true"]:not(:disabled)') || m.querySelector('button:not(:disabled)');
    if (cur) { cur.focus(); }
  }

  function closeMenu(focusBack) {
    if (!root) { return; }
    var m = root.querySelector('.community-plus-menu');
    if (m.hidden) { return; }
    m.hidden = true;
    if (focusBack && menuFor) {
      var b = root.querySelector('[data-role="' + menuFor + '"]');
      if (b) { b.focus(); }
    }
    menuFor = null;
  }

  // --- events -----------------------------------------------------------------

  function bind() {
    var input = root.querySelector('input');
    input.addEventListener('input', suggest);
    input.addEventListener('click', function () { if (root.querySelector('.community-plus-sugg').hidden) { suggest(); } });
    input.addEventListener('keydown', function (e) {
      var box = root.querySelector('.community-plus-sugg');
      if (e.key === 'ArrowDown' && box.hidden) { e.preventDefault(); suggest(); return; }
      var btns = box.hidden ? [] : Array.prototype.slice.call(box.querySelectorAll('button[data-add]:not(:disabled)'));
      if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && btns.length) {
        e.preventDefault();
        hl = (hl + (e.key === 'ArrowDown' ? 1 : btns.length - 1)) % btns.length;
        btns.forEach(function (b, i) { b.classList.toggle('hl', i === hl); });
        btns[hl].scrollIntoView({ block: 'nearest' });
      }
      if (e.key === 'Enter' && btns[hl]) { e.preventDefault(); add(btns[hl].getAttribute('data-add')); }
      if (e.key === 'Escape' && !box.hidden) {
        e.stopPropagation();
        hideList();
      }
    });

    root.addEventListener('click', function (e) {
      var el = e.target.closest('[data-cp="close"]');
      if (el || e.target === root) { return close(); }
      if (e.target.closest('[data-cp="list"]')) {
        if (root.querySelector('.community-plus-sugg').hidden) { suggest(); } else { hideList(); }
        root.querySelector('input').focus();
        return;
      }
      el = e.target.closest('[data-gm]');
      if (el) {
        openGroups[el.getAttribute('data-gm')] = !openGroups[el.getAttribute('data-gm')];
        render();
        var again = root.querySelector('[data-gm="' + el.getAttribute('data-gm') + '"]');
        if (again) { again.focus(); }
        return;
      }
      el = e.target.closest('[data-gmc]');
      if (el) {
        var key = el.getAttribute('data-gmc'), box = root.querySelector('.community-plus-sugg');
        openGroups[key] = !openGroups[key];
        suggest(box.scrollTop);
        var b2 = root.querySelector('[data-gmc="' + key + '"]');
        if (b2) { b2.focus(); }
        return;
      }
      el = e.target.closest('[data-add]');
      if (el && !el.disabled) { return add(el.getAttribute('data-add')); }
      el = e.target.closest('[data-role]');
      if (el) { return menuFor === el.getAttribute('data-role') ? closeMenu() : openMenu(el); }
      el = e.target.closest('[data-set]');
      if (el && !el.disabled) {
        var subject = menuFor, role = parseInt(el.getAttribute('data-set'), 10);
        closeMenu();
        return setRole(subject, role);
      }
      if (!e.target.closest('.community-plus-menu')) { closeMenu(); }
      if (!e.target.closest('.community-plus-add')) { hideList(); }
    });

    root.querySelector('.community-plus-menu').addEventListener('keydown', function (e) {
      var items = Array.prototype.slice.call(this.querySelectorAll('button:not(:disabled)')), i = items.indexOf(document.activeElement);
      if (e.key === 'ArrowDown') { e.preventDefault(); items[(i + 1) % items.length].focus(); }
      if (e.key === 'ArrowUp') { e.preventDefault(); items[(i - 1 + items.length) % items.length].focus(); }
    });

    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape' || !root || root.hidden) { return; }
      if (!root.querySelector('.community-plus-menu').hidden) { closeMenu(true); } else { close(); }
    });
    window.addEventListener('resize', function () { closeMenu(); });
  }

  function start() {
    cfg = window.communityPlusRights;
    var b = document.getElementById('communityPlusRightsButton');
    if (!cfg || !b) { return; }
    b.addEventListener('click', function (e) { e.preventDefault(); open(); });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
