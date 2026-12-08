(function () {
  'use strict';

  // Header Pengisian Rapor selalu terlihat (sticky) agar Simpan Draft / Pratinjau PDF / Selesaikan Rapor tidak perlu
  // dicari dengan menggulir ke atas. Saat halaman digulir, header menjadi ringkas; tinggi aslinya tetap dicadangkan
  // lewat margin-bottom supaya isi di bawahnya tidak melompat. Tombol "Kembali ke atas" muncul setelah menggulir jauh.
  document.addEventListener('DOMContentLoaded', function () {
    var header = document.querySelector('[data-erapor-editor] .pengisian-header-card');
    var toTop = document.querySelector('[data-erapor-scroll-top]');
    var compact = false;
    var naturalTop = 0;
    var ticking = false;
    var ENTER = 80;   // px melewati posisi awal header sebelum ringkas
    var EXIT = 20;    // histeresis agar tidak berkedip di ambang batas
    var SHOW_TOP = 480;

    function measure() {
      if (!header || compact) return;
      naturalTop = header.getBoundingClientRect().top + window.pageYOffset;
    }

    function setCompact(on) {
      if (!header || on === compact) return;
      if (on) {
        var full = header.offsetHeight;
        header.classList.add('is-compact');
        header.style.marginBottom = Math.max(0, full - header.offsetHeight) + 'px';
      } else {
        header.classList.remove('is-compact');
        header.style.marginBottom = '';
      }
      compact = on;
    }

    function update() {
      ticking = false;
      var y = window.pageYOffset;
      if (header) {
        if (!compact && y > naturalTop + ENTER) setCompact(true);
        else if (compact && y < naturalTop + EXIT) setCompact(false);
      }
      if (toTop) toTop.hidden = y < SHOW_TOP;
    }

    function onScroll() {
      if (ticking) return;
      ticking = true;
      window.requestAnimationFrame(update);
    }

    measure();
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', function () {
      if (compact) { setCompact(false); }
      measure();
      onScroll();
    });
    if (toTop) {
      toTop.addEventListener('click', function () {
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
      });
    }
    update();
  });
})();
