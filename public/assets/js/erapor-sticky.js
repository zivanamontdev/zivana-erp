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
