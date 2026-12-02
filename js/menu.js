/*
 * Community Plus: entries in the name menu of the theme, next to "Logout"
 * and "Profile" (KONZEPT.md 7.1): "My home album", "My photos", for admins
 * "All photos", and "Deleted photos" with the number of photos in the
 * trash when there are any. The themes build this menu differently, so the
 * entries go in front of the logout link in the same markup.
 */
(function () {
  'use strict';

  function esc(s) {
    return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; });
  }

  function label(e) {
    return esc(e.name) + (e.count ? ' <span class="community-plus-menu-count">' + e.count + '</span>' : '');
  }

  function init() {
    var cfg = window.communityPlusMenu;
    if (!cfg || !cfg.entries || !cfg.entries.length) { return; }
    var logout = document.querySelector('a[href*="act=logout"]');
    if (!logout) { return; }
    var parent = logout.parentNode;

    // Bootstrap Darkroom: a dropdown of links
    if (parent.classList.contains('dropdown-menu')) {
      var frag = document.createDocumentFragment();
      cfg.entries.forEach(function (e) {
        var a = document.createElement('a');
        a.className = 'dropdown-item community-plus-menu-item';
        a.href = e.url;
        a.innerHTML = label(e);
        frag.appendChild(a);
      });
      var div = document.createElement('div');
      div.className = 'dropdown-divider';
      frag.appendChild(div);
      parent.insertBefore(frag, logout);
      return;
    }

    // default theme, elegant and others: a list
    if (parent.tagName === 'LI' && parent.parentNode) {
      cfg.entries.forEach(function (e) {
        var li = document.createElement('li');
        li.className = 'community-plus-menu-item';
        li.innerHTML = '<a href="' + esc(e.url) + '">' + label(e) + '</a>';
        parent.parentNode.insertBefore(li, parent);
      });
      return;
    }

    // Modus: "Hello Tom! Logout Profile" in one line; the name opens a
    // small menu with the entries, like the login menu of the theme
    var dl = logout.closest('dl');
    if (dl && !dl.querySelector('dd')) {
      var dd = document.createElement('dd');
      dd.className = 'community-plus-menu-dd';
      dd.innerHTML = '<ul>' + cfg.entries.map(function (e) {
        return '<li><a href="' + esc(e.url) + '">' + label(e) + '</a></li>';
      }).join('') + '</ul>';
      dl.appendChild(dd);
      dl.classList.add('community-plus-menu-dl');
      // only "Hello Tom !" opens the menu, not "Logout" and "Profile" next to it
      var dt = logout.parentNode, nodes = [];
      if (dt.tagName === 'DT') {
        for (var n = dt.firstChild; n && n !== logout; n = n.nextSibling) {
          if (n.nodeType === 1 && (n.tagName === 'BUTTON' || n.querySelector('button'))) { continue; }
          nodes.push(n);
        }
      }
      if (nodes.length) {
        var name = document.createElement('span');
        name.className = 'community-plus-menu-name';
        dt.insertBefore(name, nodes[0]);
        nodes.forEach(function (x) { name.appendChild(x); });
        dl.classList.add('community-plus-menu-byname');
      }
      return;
    }

    // anything else: links before "Logout"
    cfg.entries.forEach(function (e) {
      var a = document.createElement('a');
      a.className = 'community-plus-menu-item';
      a.href = e.url;
      a.innerHTML = label(e);
      parent.insertBefore(a, logout);
      parent.insertBefore(document.createTextNode(' '), logout);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
