/*
 * Community Plus: album picker (KONZEPT.md 12.4), shared by the selection
 * mode (js/select.js) and the photo page (js/photo.js): recent albums, then
 * the tree of all albums; typing searches. Albums the photos may not go to
 * are grey; they only open their sub-albums.
 *
 * window.communityPlusAlbumPicker(opts):
 *   input, list   search field and list of the small window
 *   data          result of communityPlus.albums.targets
 *   isTarget(a)   whether the photos may go to album a
 *   onPick(a)     an album was chosen
 *   text, icons   texts and icons of the page
 */
(function () {
  'use strict';

  function esc(s) {
    return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; });
  }

  window.communityPlusAlbumPicker = function (o) {
    var data = o.data, byId = {}, kids = {}, exp = new Set(), memo = {};
    function t(key) { return o.text[key] !== undefined ? o.text[key] : key; }
    data.albums.forEach(function (a) {
      byId[a.id] = a;
      (kids[a.parent] = kids[a.parent] || []).push(a);
    });

    function isTarget(a) {
      if (!(a.id in memo)) { memo[a.id] = !!o.isTarget(a); }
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
      return a.empty ? '<span class="community-plus-pthumb community-plus-pthumb-empty' + g + '">' + o.icons.emptyalbum + '</span>'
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
          + (sub ? '<button type="button" class="community-plus-chev" data-chev="' + a.id + '" aria-expanded="' + open + '" aria-label="' + esc(t('expand') + ': ' + a.name) + '">' + o.icons.chevron + '</button>'
            : '<span class="community-plus-chev-sp"></span>')
          + (isTarget(a) ? pickBtn(a, false)
            : '<button type="button" class="community-plus-pick community-plus-grey" data-chev="' + a.id + '">' + thumb(a, true) + '<span class="community-plus-pname"><span>' + esc(a.name) + '</span></span></button>')
          + '</div>';
        return row + (sub && open ? tree(a.id, depth + 1) : '');
      }).join('');
    }
    function render() {
      var q = o.input.value.trim().toLowerCase(), h = '';
      if (q) {
        var m = data.albums.filter(function (a) { return isTarget(a) && a.name.toLowerCase().indexOf(q) >= 0; });
        h = m.length ? m.map(function (a) { return pickBtn(a, true); }).join('') : '<div class="community-plus-pempty">' + esc(t('noAlbum')) + '</div>';
      } else {
        var rec = recents(), tr = tree(0, 0);
        if (rec.length) { h += '<div class="community-plus-phead">' + esc(t('recent')) + '</div>' + rec.map(function (a) { return pickBtn(a, true); }).join(''); }
        h += tr ? '<div class="community-plus-phead">' + esc(t('allAlbums')) + '</div>' + tr : '<div class="community-plus-pempty">' + esc(t('noTarget')) + '</div>';
      }
      o.list.innerHTML = h;
    }

    recents().forEach(function (a) { ancestors(a).forEach(function (x) { exp.add(x.id); }); });
    // a single album at the top is opened at once
    var top = (kids[0] || []).filter(shown);
    if (top.length === 1) { exp.add(top[0].id); }
    render();
    o.input.addEventListener('input', render);
    o.list.addEventListener('click', function (e) {
      var pk = e.target.closest('[data-pick]');
      if (pk) {
        o.onPick(byId[parseInt(pk.getAttribute('data-pick'), 10)]);
        return;
      }
      var ch = e.target.closest('[data-chev]');
      if (ch) {
        var id = parseInt(ch.getAttribute('data-chev'), 10), isChev = ch.classList.contains('community-plus-chev');
        if (exp.has(id)) { exp.delete(id); } else { exp.add(id); }
        render();
        var again = o.list.querySelector((isChev ? '.community-plus-chev' : '.community-plus-pick') + '[data-chev="' + id + '"]');
        if (again) { again.focus(); }
      }
    });
  };
})();
