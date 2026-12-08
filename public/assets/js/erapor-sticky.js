(function () {
  'use strict';

  // Header Pengisian Rapor menempel di atas dengan satu keadaan tetap (tanpa mode ringkas), jadi tidak bergeser saat digulir.
  // File ini hanya: (1) menyimpan tinggi header ke --erapor-header-h agar scroll-to tidak tertutup header, dan
  // (2) menampilkan tombol "Kembali ke atas" setelah menggulir jauh.
  document.addEventListener('DOMContentLoaded', function () {
    var header = document.querySelector('[data-erapor-editor] [data-erapor-header]');
    var toTop = document.querySelector('[data-erapor-scroll-top]');
    var ticking = false;
    var SHOW_TOP = 480;

    function syncHeaderHeight() {
      if (!header) return;
      document.documentElement.style.setProperty('--erapor-header-h', Math.ceil(header.getBoundingClientRect().height) + 16 + 'px');
    }

    function update() {
      ticking = false;
      if (toTop) toTop.hidden = window.pageYOffset < SHOW_TOP;
    }

    function onScroll() {
      if (ticking) return;
      ticking = true;
      window.requestAnimationFrame(update);
    }

    // Filter "Tampilkan": di desktop berada di grup aksi (sebelah Pratinjau); di mobile grup itu disembunyikan, jadi
    // elemen yang sama dipindah ke baris progres. Satu elemen saja, supaya JS filter tidak bingung.
    var filterMenu = document.querySelector('[data-erapor-editor] [data-erapor-filter-menu]');
    var actions = header && header.querySelector('.pengisian-header-actions');
    var metaRow = header && header.querySelector('.pengisian-header-row--meta');
    var mobile = window.matchMedia ? window.matchMedia('(max-width: 40rem)') : null;
    function placeFilter() {
      if (!filterMenu || !actions || !metaRow || !mobile) return;
      if (mobile.matches) { if (filterMenu.parentElement !== metaRow) metaRow.appendChild(filterMenu); }
      else if (filterMenu.parentElement !== actions) actions.insertBefore(filterMenu, actions.firstChild);
    }
    placeFilter();
    if (mobile) { if (mobile.addEventListener) mobile.addEventListener('change', placeFilter); else if (mobile.addListener) mobile.addListener(placeFilter); }

    if (header) {
      syncHeaderHeight();
      if (window.ResizeObserver) new window.ResizeObserver(syncHeaderHeight).observe(header);
      else window.addEventListener('resize', syncHeaderHeight);
    }
    window.addEventListener('scroll', onScroll, { passive: true });
    if (toTop) {
      toTop.addEventListener('click', function () {
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
      });
    }
    update();
  });
})();
