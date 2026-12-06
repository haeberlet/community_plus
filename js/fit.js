/*
 * Community Plus: Bootstrap Darkroom shows its toolbar on one line from 992px
 * on and cuts off what does not fit, e.g. on an iPad held across with a long
 * album path. Then the toolbar folds into the menu button, as on narrower
 * screens (KONZEPT.md 12.2). Not in the selection mode, whose header has
 * fewer buttons.
 *
 * The open menu becomes a sheet from below the toolbar to the bottom of the
 * screen: the toolbar stays at the top (sticky-top), so the end of a menu
 * longer than the screen could not be reached, and swiping moved the photos.
 * Every entry closes the menu, except those that open a list in it (sort
 * order, sizes, calendar); small windows of Community Plus then open below
 * the menu button (window.communityPlusAnchor).
 */
(function () {
  'use strict';

  var wide = window.matchMedia('(min-width: 992px)'), navs = [], queued = false;

  function overflows(nav) {
    var box = nav.querySelector('.container-fluid, .container') || nav;
    var ul = nav.querySelector('.navbar-collapse .navbar-nav');
    var brand = nav.querySelector('.navbar-brand');
    if (!ul) { return false; }
    var b = box.getBoundingClientRect(), u = ul.getBoundingClientRect();
    var pad = parseFloat(getComputedStyle(box).paddingRight) || 0;
    if (box.scrollWidth > box.clientWidth + 1 || u.right > b.right - pad + 1) { return true; }
    return !!brand && brand.getBoundingClientRect().right > u.left + 1;
  }

  function fit() {
    queued = false;
    var selecting = document.documentElement.classList.contains('community-plus-selecting');
    navs.forEach(function (nav) {
      nav.classList.add('navbar-expand-lg');
      nav.classList.remove('community-plus-fold');
      if (wide.matches && !selecting && overflows(nav)) {
        nav.classList.remove('navbar-expand-lg');
        nav.classList.add('community-plus-fold');
      }
    });
    sheets();
  }

  function bgOf(start) {
    for (var el = start; el; el = el.parentElement) {
      var c = getComputedStyle(el).backgroundColor, m = c.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*([\d.]+))?\)/);
      if (m && (m[4] === undefined || parseFloat(m[4]) > 0.5)) { return c; }
    }
    return '#ffffff';
  }

  function sheet(nav) {
    var c = nav.querySelector('.navbar-collapse'), toggler = nav.querySelector('.navbar-toggler');
    if (!c || !toggler) { return; }
    var open = (c.classList.contains('show') || c.classList.contains('collapsing'))
      && getComputedStyle(toggler).display !== 'none'
      && !document.documentElement.classList.contains('community-plus-selecting');
    if (open) {
      // the toolbar to the top of the screen first: the sheet gets the whole height
      var at = nav.getBoundingClientRect().top;
      if (!nav.classList.contains('community-plus-menu-open') && at > 1) { window.scrollBy(0, at); }
      var box = nav.querySelector('.container-fluid, .container') || nav;
      nav.style.setProperty('--cp-menu-top', Math.max(0, toggler.getBoundingClientRect().bottom + 8) + 'px');
      var brand = nav.querySelector('.navbar-brand') || box;
      nav.style.setProperty('--cp-menu-pad', Math.round(brand.getBoundingClientRect().left) + 'px');
      nav.style.setProperty('--cp-menu-bg', bgOf(nav));
    }
    nav.classList.toggle('community-plus-menu-open', open);
  }

  function sheets() { navs.forEach(sheet); }

  function folded(nav) {
    var t = nav.querySelector('.navbar-toggler');
    return !!t && getComputedStyle(t).display !== 'none';
  }

  function closeMenu(nav) {
    var c = nav.querySelector('.navbar-collapse');
    if (window.jQuery && window.jQuery.fn && window.jQuery.fn.collapse) { window.jQuery(c).collapse('hide'); }
    else { c.classList.remove('show'); }
  }

  // the element a small window opens below: the button, or the menu button when the button
  // stands in the folded menu, which closes
  window.communityPlusAnchor = function (btn) {
    var nav = btn && btn.closest ? btn.closest('nav') : null;
    if (!nav || navs.indexOf(nav) < 0 || !folded(nav)) { return btn; }
    var c = nav.querySelector('.navbar-collapse');
    return c && c.contains(btn) ? nav.querySelector('.navbar-toggler') : btn;
  };

  function queue() {
    if (!queued) { queued = true; requestAnimationFrame(fit); }
  }

  function init() {
    navs = Array.prototype.filter.call(document.querySelectorAll('nav.navbar-expand-lg'), function (nav) {
      return nav.querySelector('.community-plus-tb');
    });
    if (!navs.length) { return; }
    fit();
    window.addEventListener('resize', queue);
    window.addEventListener('load', queue);
    if (document.fonts && document.fonts.ready) { document.fonts.ready.then(queue); }
    new MutationObserver(queue).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
    navs.forEach(function (nav) {
      var c = nav.querySelector('.navbar-collapse');
      if (!c) { return; }
      new MutationObserver(function () { sheet(nav); }).observe(c, { attributes: true, attributeFilter: ['class'] });
      // before the entry does its work, so that it sees the menu closing
      c.addEventListener('click', function (e) {
        if (!folded(nav) || !c.classList.contains('show')) { return; }
        var a = e.target.closest && e.target.closest('a, button');
        if (!a || a.classList.contains('dropdown-toggle') || a.getAttribute('data-toggle') === 'dropdown') { return; }
        closeMenu(nav);
      }, true);
      // the theme starts the slideshow at the touch already; the click then lands on the slideshow
      c.addEventListener('touchstart', function (e) {
        if (folded(nav) && c.classList.contains('show') && e.target.closest && e.target.closest('#startSlideshow')) { closeMenu(nav); }
      }, { capture: true, passive: true });
    });
    window.addEventListener('scroll', sheets, { passive: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
