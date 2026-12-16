(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    var root = document.querySelector('[data-erapor-editor]');
    if (!root) return;

    var apiUrl = root.dataset.apiUrl;
    var token = root.dataset.csrfToken;
    var status = root.querySelector('[data-erapor-status]');
    var recovery = root.querySelector('[data-erapor-recovery]');
    // Sisakan ruang setinggi bar navigasi mobile (fixed) supaya isian terakhir tidak tertutup.
    var actionBar = root.querySelector('[data-erapor-pager]');
    if (actionBar && window.ResizeObserver) {
      new window.ResizeObserver(function () {
        root.style.setProperty('--report-actions-height', actionBar.getBoundingClientRect().height + 'px');
      }).observe(actionBar);
    }
    var pending = new Map();
    var timer = null;
    var saving = false;
    // Retry the exact immutable batch before sending newer edits. A lost response may already have committed.
    var retryBatch = null;
    var saveFailures = 0;
    var maxAutoRetries = 3;
    var blocked = false;
    var serverStatus = null;
    var lastCompletion = null;
    var lastPpi = null;
    var ppiBusy = false;
    var pages = Array.from(root.querySelectorAll('[data-erapor-page]'));
    var steps = Array.from(root.querySelectorAll('[data-erapor-step]'));
    var currentPage = 0;

    function testRowValue(row) {
      var read = function (key) {
        var input = row.querySelector('[data-ummi-test-field="' + key + '"]');
        return input ? input.value : '';
      };
      var orderText = read('urutan');
      var date = read('tanggal_tes');
      var volume = read('jilid').trim();
      var grade = read('nilai');
      if (!/^\d+$/.test(orderText) || !date || !volume || !grade) return null;
      var order = Number(orderText);
      if (!Number.isSafeInteger(order) || order < 1 || order > 2147483647) return null;
      return {urutan: order, tanggal_tes: date, jilid: volume, nilai: grade};
    }

    // No. baris tes = posisi baris (1, 2, 3, ...), diperbarui saat baris ditambah/dihapus.
    function renumberTests(list) {
      if (!list) return;
      Array.from(list.querySelectorAll('[data-erapor-entry="UMMI_TEST"]')).forEach(function (row, index) {
        var no = row.querySelector('[data-ummi-test-no]');
        if (no) no.textContent = String(index + 1);
      });
    }

    function hasIncompleteTestRows() {
      return Array.from(root.querySelectorAll('[data-erapor-entry="UMMI_TEST"]')).some(function (row) {
        return row.dataset.eraporIncomplete === 'true' && row.dataset.eraporDeleteTest !== 'true';
      });
    }

    // Rapor wajib yang belum lengkap menurut server (rapor opsional seperti Ummi punya required 0).
    function incompleteDocuments() {
      return ((lastCompletion && lastCompletion.documents) || []).filter(function (item) {
        return Number(item.required || 0) > 0 && Number(item.filled || 0) < Number(item.required);
      });
    }

    function updateConfirmState() {
      var busy = pending.size > 0 || retryBatch !== null || saving || blocked || ppiBusy || hasIncompleteTestRows();
      var incomplete = incompleteDocuments();
      setConfirmDisabled(serverStatus !== 'BELUM_DIISI' || busy || incomplete.length > 0);
      setReceptionDisabled(serverStatus !== 'TELAH_DIISI' || busy || incomplete.length > 0);
      updatePagerHint(incomplete);
      root.querySelectorAll('[data-erapor-submit-ppi]').forEach(function (button) {
        var disabled = busy || !lastPpi || !lastPpi.can_submit || root.dataset.canSubmit !== 'true';
        button.disabled = disabled;
        button.classList.toggle('ui-button--disabled', disabled);
        button.classList.toggle('ui-button--primary', !disabled);
      });
    }

    // Di halaman terakhir, jelaskan mengapa Selesaikan Rapor belum aktif dan tawarkan penanda isian kosong.
    function updatePagerHint(incomplete) {
      var hint = root.querySelector('[data-erapor-pager-hint]');
      if (!hint) return;
      var submit = root.querySelector('[data-erapor-pager-submit]');
      var show = Boolean(submit) && currentPage === pages.length - 1 && incomplete.length > 0;
      hint.hidden = !show;
      if (!show) return;
      var names = incomplete.map(function (item) {
        var page = root.querySelector('[data-erapor-page][data-erapor-type="' + CSS.escape(item.jenis) + '"]');
        var heading = page && page.querySelector('h2');
        return (heading ? heading.textContent.trim() : item.jenis) + ' (' + item.filled + '/' + item.required + ')';
      });
      hint.textContent = 'Lengkapi dulu: ' + names.join(', ') + '. ';
      var showButton = document.createElement('button');
      showButton.type = 'button';
      showButton.className = 'erapor-pager-hint-link';
      showButton.dataset.eraporShowMissing = 'true';
      showButton.textContent = 'Tunjukkan yang belum diisi';
      hint.appendChild(showButton);
    }

    function setReceptionDisabled(disabled) {
      root.querySelectorAll('[data-erapor-confirm-reception]').forEach(function (button) {
        button.disabled = disabled;
        button.classList.toggle('ui-button--disabled', disabled);
        button.classList.toggle('ui-button--primary', !disabled);
      });
    }

    // Centang "mulai dari PRA TK" menampilkan Jilid PRA TK; hapus centang menyembunyikannya dan mengosongkan
    // nilainya (server menghapus nilai PRA TK saat setelan disimpan), sehingga harus diisi ulang bila dicentang lagi.
    async function handlePraToggle(field) {
      var card = field.closest('[data-erapor-document]');
      if (!card) return;
      var volumes = Array.from(card.querySelectorAll('[data-ummi-pra-tk="true"]'));
      var praSelects = [];
      volumes.forEach(function (volume) { praSelects = praSelects.concat(Array.from(volume.querySelectorAll('select[data-ummi-reading]'))); });
      if (!field.checked && praSelects.some(function (select) { return select.value !== ''; })) {
        if (!(await askConfirm('Hapus Nilai PRA TK?', 'Nilai Jilid PRA TK yang sudah diisi akan dihapus. Centang lagi bila perlu mengisinya ulang.', 'Hapus'))) {
          field.checked = true;
          return;
        }
      }
      volumes.forEach(function (volume) { volume.hidden = !field.checked; });
      if (!field.checked) {
        praSelects.forEach(function (select) {
          pending.delete(select);
          select.value = '';
          select.dataset.savedValue = '';
          select.removeAttribute('aria-invalid');
          select.dispatchEvent(new CustomEvent('change', {bubbles: false}));
        });
        updateUmmiReadingCount(card);
      }
      noteChange(field);
    }

    function updateUmmiReadingCount(card) {
      var count = card.querySelector('[data-ummi-reading-count]');
      if (!count) return;
      var total = Number(count.dataset.total || 0);
      var filled = Array.from(card.querySelectorAll('[data-ummi-reading]')).filter(function (field) { return field.value !== ''; }).length;
      count.dataset.filled = String(filled);
      count.textContent = 'Terisi ' + filled + ' dari ' + total + ' materi';
    }

    function valueOf(field) {
      if (field.dataset.eraporRadio === 'true') {
        var checked = field.querySelector('input[type="radio"]:checked');
        return checked ? Number(checked.value) : null;
      }
      if (field.dataset.eraporEntry === 'UMMI_TEST') {
        if (field.dataset.eraporDeleteTest === 'true') return null;
        return testRowValue(field);
      }
      if (field.type === 'checkbox') return Boolean(field.checked);
      if (field.tagName === 'SELECT') {
        if (field.value === '') return null;
        return field.dataset.eraporEntry === 'RTS' ? Number(field.value) : field.value;
      }
      return /^[\s\p{Z}]*$/u.test(field.value) ? null : field.value;
    }

    function expectedOf(field) {
      var value = field.dataset.savedValue;
      if (value === undefined || value === '') return null;
      if (field.dataset.eraporEntry === 'UMMI_TEST') {
        try { return JSON.parse(value); } catch (error) { return null; }
      }
      if (field.dataset.eraporKey === 'mulai_pra_tk') return value === 'true';
      return field.dataset.eraporEntry === 'RTS' ? Number(value) : value;
    }

    function setStatus(message, state) {
      status.textContent = message;
      status.dataset.state = state || 'neutral';
    }

    function setConfirmDisabled(disabled) {
      disabled = disabled || hasIncompleteTestRows();
      root.querySelectorAll('[data-erapor-confirm]').forEach(function (button) {
        button.disabled = disabled;
        button.classList.toggle('ui-button--disabled', disabled);
        button.classList.toggle('ui-button--primary', !disabled);
      });
    }

    function schedule() {
      if (timer) window.clearTimeout(timer);
      timer = null;
      if (blocked || saveFailures > maxAutoRetries || navigator.onLine === false) return;
      timer = window.setTimeout(flush, saveFailures ? Math.min(8000, 550 * Math.pow(2, saveFailures)) : 550);
    }

    function noteChange(field) {
      if (field.disabled) return;
      refreshQuestion(field);
      updateSectionCounts();
      pending.set(field, true);
      if (blocked) {
        setStatus('Penyimpanan terhenti. Perubahan di layar belum tersimpan; jangan tutup halaman. Periksa pesan kesalahan sebelum mencoba lagi.', 'error');
        return;
      }
      setConfirmDisabled(true);
      setReceptionDisabled(true);
      updateConfirmState();
      setStatus('Ada perubahan yang belum disimpan…', 'pending');
      schedule();
    }

    function payloadFor(field) {
      var value = valueOf(field);
      var expected = expectedOf(field);
      if (field.dataset.eraporEntry === 'RTS') {
        return {
          indikator_id: Number(field.dataset.eraporIndicatorId),
          nilai: value,
          expected: expected
        };
      }
      return {key: field.dataset.eraporKey, value: value, expected: expected};
    }

    function updateProgress(completion) {
      if (!completion || !Array.isArray(completion.documents)) return;
      var totalRequired = 0;
      var totalFilled = 0;
      completion.documents.forEach(function (item) {
        totalRequired += Number(item.required || 0);
        totalFilled += Number(item.filled || 0);
        var optional = Number(item.required || 0) === 0;
        var detachedPpi = item.jenis === 'PPI' && lastPpi && lastPpi.separate;
        var stepLabel = root.querySelector('[data-erapor-step-progress="' + CSS.escape(item.jenis) + '"]');
        if (stepLabel) stepLabel.textContent = detachedPpi ? 'Terpisah' : (optional ? 'Opsional' : item.filled + ' / ' + item.required);
        var card = root.querySelector('[data-erapor-page][data-erapor-type="' + CSS.escape(item.jenis) + '"]');
        if (!card) return;
        card.dataset.eraporOptional = optional ? 'true' : 'false';
        card.dataset.eraporRequired = item.required;
        card.dataset.eraporFilled = item.filled;
        var label = card.querySelector('[data-erapor-document-progress]');
        if (label) label.textContent = detachedPpi ? lastPpi.progress.filled + ' / ' + lastPpi.progress.required : (optional ? 'Opsional' : item.filled + ' / ' + item.required + ' terisi');
      });
      var count = root.querySelector('[data-erapor-overall-count]');
      var bar = root.querySelector('[data-erapor-overall-bar]');
      if (count) count.textContent = totalFilled + ' dari ' + totalRequired;
      if (bar) {
        bar.style.width = (totalRequired ? Math.min(100, Math.round(totalFilled / totalRequired * 100)) : 0) + '%';
        if (bar.parentElement) bar.parentElement.setAttribute('aria-valuenow', Math.round(parseFloat(bar.style.width)));
      }
    }

    function applyState(data) {
      if (!data) return;
      if (data.ppi) {
        lastPpi = data.ppi;
        root.querySelectorAll('[data-erapor-ppi-progress]').forEach(function (el) { el.textContent = lastPpi.progress.filled + ' / ' + lastPpi.progress.required + ' isian tersimpan'; });
        root.querySelectorAll('[data-erapor-ppi-choice]').forEach(function (el) { el.checked = lastPpi.included; });
      }
      updateProgress(data.completion);
      if (data.session && data.session.status) {
        var statusLine = root.querySelector('.pengisian-rapor-warning');
        if (statusLine && !statusLine.textContent.includes('Status ')) {
          statusLine.textContent += ' · Status ' + data.session.status.replaceAll('_', ' ');
        }
      }
      if (data.completion) lastCompletion = data.completion;
      var currentStatus = (data.session && data.session.status) || data.status || serverStatus;
      serverStatus = root.dataset.canSubmit === 'true' ? currentStatus : null;
      updateConfirmState();
    }

    // Token CSRF sekali pakai per sesi login: tab lain atau jeda >1 jam membuat token halaman ini basi.
    // Respons 419 selalu membawa token baru, jadi setiap permintaan dicoba ulang sekali sebelum dianggap gagal.
    async function request(url, body, retried) {
      var headers = {'Accept': 'application/json'};
      var options = {method: 'GET', credentials: 'same-origin', cache: 'no-store', headers: headers};
      if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
        headers['X-CSRF-Token'] = token;
        options.method = 'POST';
        options.body = JSON.stringify(body);
      }
      var controller = new AbortController();
      options.signal = controller.signal;
      var timeout = window.setTimeout(function () { controller.abort(); }, 20000);
      var response, json;
      try {
        response = await fetch(url, options);
        json = await response.json();
      } finally {
        window.clearTimeout(timeout);
      }
      if (typeof json.csrf_token === 'string') token = json.csrf_token;
      root.dataset.csrfToken = token;
      if (response.status === 419 && body !== undefined && !retried && typeof json.csrf_token === 'string') {
        return request(url, body, true);
      }
      if (!response.ok || json.ok !== true) {
        var error = new Error((json.error && json.error.message) || 'Permintaan tidak berhasil.');
        error.status = response.status;
        error.code = json.error && json.error.code;
        throw error;
      }
      return json.data;
    }

    async function flush() {
      if (saving || blocked || (!retryBatch && pending.size === 0)) return false;
      if (timer) window.clearTimeout(timer);
      timer = null;

      if (!retryBatch) {
        var first = pending.keys().next().value;
        var documentId = first.dataset.eraporDocumentId;
        var fields = Array.from(pending.keys()).filter(function (field) {
          return field.dataset.eraporDocumentId === documentId;
        });
        fields.forEach(function (field) { pending.delete(field); });
        retryBatch = {documentId: documentId, fields: fields, changes: fields.map(payloadFor)};
      }
      var documentId = retryBatch.documentId;
      var fields = retryBatch.fields;
      var changes = retryBatch.changes;
      var url = apiUrl + '/dokumen/' + encodeURIComponent(documentId) + '/simpan';
      saving = true;
      setConfirmDisabled(true);
      setReceptionDisabled(true);
      setStatus('Menyimpan perubahan…', 'saving');

      try {
        var data = await request(url, {changes: changes});
        fields.forEach(function (field, index) {
          // RTS mengirim 'nilai' (bukan 'value'); tanpa ini nilai tersimpan menjadi "undefined" dan perubahan berikutnya ditolak (409).
          var saved = 'nilai' in changes[index] ? changes[index].nilai : changes[index].value;
          if (field.dataset.eraporEntry === 'UMMI_TEST') {
            if (saved === null && field.dataset.eraporDeleteTest === 'true') {
              var parentList = field.parentElement;
              pending.delete(field);
              field.remove();
              renumberTests(parentList);
              return;
            }
            field.dataset.savedValue = saved === null ? '' : JSON.stringify(saved);
            var incompleteTest = testRowValue(field) === null;
            field.dataset.eraporIncomplete = incompleteTest ? 'true' : 'false';
            field.dataset.eraporDeleteTest = 'false';
            var testStatus = field.querySelector('[data-ummi-test-status]');
            if (testStatus) testStatus.textContent = '';
            // An unfinished edit made during the request is not a request to delete the stored test.
            if (incompleteTest) { pending.delete(field); return; }
          } else {
            field.dataset.savedValue = saved === null ? '' : String(saved);
          }
          field.removeAttribute('aria-invalid');
          // The teacher may have edited again while this batch was in flight.
          if (!sameValue(valueOf(field), saved)) pending.set(field, true);
          else pending.delete(field);
        });
        retryBatch = null;
        saveFailures = 0;
        recovery.hidden = true;
        applyState(data);
        if (pending.size === 0 && hasIncompleteTestRows()) setStatus('Lengkapi atau hapus baris tes Ummi yang belum lengkap. Isian lain sudah tersimpan.', 'pending');
        else if (pending.size === 0) setStatus('Semua perubahan tersimpan.', 'success');
        else setStatus('Perubahan tersimpan. Menyimpan perubahan berikutnya…', 'pending');
        return true;
      } catch (error) {
        // Do not replace this batch with newer field values: retrying its original payload is idempotent.
        saveFailures++;
        blocked = [401, 403, 409, 419, 422].includes(error.status);
        if (error.status === 409) {
          setStatus('Data atau status rapor berubah di sisi server. Isian di layar belum tersimpan; jangan tutup halaman. Salin perubahan sebelum memuat ulang.', 'error');
        } else if (error.status === 401) {
          setStatus('Sesi login berakhir. Jangan tutup halaman ini. Login kembali di tab lain, lalu tekan Coba simpan lagi.', 'error');
        } else {
          var message = error.status ? (error.message || 'Gagal menyimpan.') : 'Koneksi terputus atau waktu simpan habis.';
          setStatus(message + ' Isian tetap ditahan di halaman ini. ' + (saveFailures <= maxAutoRetries && !blocked ? 'Penyimpanan akan dicoba kembali.' : 'Tekan Coba simpan lagi atau Simpan Draft setelah koneksi pulih.'), 'error');
        }
        recovery.hidden = false;
        return false;
      } finally {
        saving = false;
        if (!blocked && (retryBatch || pending.size)) schedule();
        updateConfirmState();
      }
    }

    function handleTestRowChange(row) {
      if (blocked || row.dataset.eraporDeleteTest === 'true') return;
      var value = testRowValue(row);
      var statusLine = row.querySelector('[data-ummi-test-status]');
      if (!value) {
        row.dataset.eraporIncomplete = 'true';
        pending.delete(row);
        if (statusLine) statusLine.textContent = '';
        updateConfirmState();
        if (pending.size === 0 && !retryBatch && timer) { window.clearTimeout(timer); timer = null; }
        setStatus('Lengkapi atau hapus baris tes Ummi yang belum lengkap sebelum menyelesaikan rapor.', 'pending');
        return;
      }
      row.dataset.eraporIncomplete = 'false';
      if (statusLine) statusLine.textContent = 'Perubahan akan disimpan otomatis.';
      noteChange(row);
    }

    function newTestToken() {
      var bytes = new Uint8Array(16);
      if (window.crypto && window.crypto.getRandomValues) window.crypto.getRandomValues(bytes);
      else for (var i = 0; i < bytes.length; i++) bytes[i] = Math.floor(Math.random() * 256);
      return Array.from(bytes).map(function (byte) { return byte.toString(16).padStart(2, '0'); }).join('');
    }

    // ---- Halaman per jenis rapor (seperti Google Form) ----
    var pager = root.querySelector('[data-erapor-pager]');
    function showPage(index, scrollToTop) {
      if (!pages.length || index < 0 || index >= pages.length) return;
      currentPage = index;
      pages.forEach(function (page, i) { page.hidden = i !== index; });
      steps.forEach(function (step, i) {
        if (i === index) step.setAttribute('aria-current', 'step');
        else step.removeAttribute('aria-current');
      });
      if (pager) {
        var last = index === pages.length - 1;
        pager.querySelector('[data-erapor-pager-label]').textContent = 'Bagian ' + (index + 1) + ' dari ' + pages.length;
        var prev = pager.querySelector('[data-erapor-prev]');
        prev.disabled = index === 0;
        prev.classList.toggle('ui-button--disabled', index === 0);
        prev.classList.toggle('ui-button--outline', index !== 0);
        var submits = pager.querySelectorAll('[data-erapor-pager-submit]');
        var next = pager.querySelector('[data-erapor-next]');
        // Di halaman terakhir Selanjutnya berganti menjadi Selesaikan Rapor (bila status mengizinkan).
        next.hidden = last && submits.length > 0;
        next.disabled = last;
        next.classList.toggle('ui-button--disabled', last);
        next.classList.toggle('ui-button--primary', !last);
        submits.forEach(function (button) { button.hidden = !last; });
        updatePagerHint(incompleteDocuments());
      }
      // Jangan menulis #bagian-1 saat pertama kali dibuka tanpa hash: Chrome lalu menggulir halaman ke bagian itu sehingga header terlewat.
      if (scrollToTop !== false || window.location.hash) {
        try { window.history.replaceState(null, '', '#bagian-' + (index + 1)); } catch (error) { /* abaikan */ }
      }
      if (steps[index] && steps[index].parentElement) {
        var nav = steps[index].parentElement;
        nav.scrollLeft = Math.max(0, steps[index].offsetLeft - (nav.clientWidth - steps[index].offsetWidth) / 2);
      }
      if (filterMode !== 'all') applyFilter();
      if (scrollToTop) {
        var anchor = root.querySelector('[data-erapor-steps]') || pages[index];
        window.scrollTo({top: Math.max(0, anchor.getBoundingClientRect().top + window.scrollY - 16), behavior: 'smooth'});
      }
    }

    function openSections(element) {
      for (var node = element.parentElement; node && node !== root; node = node.parentElement) {
        if (node.tagName === 'DETAILS') node.open = true;
      }
    }

    function goTo(element) {
      var page = element.closest('[data-erapor-page]');
      if (page) showPage(pages.indexOf(page), false);
      openSections(element);
      element.scrollIntoView({block: 'center', behavior: 'smooth'});
      var target = element.querySelector('input:not([type="hidden"]):not(:disabled), textarea:not(:disabled), .ui-select-trigger, select:not(:disabled)');
      if (target && target.focus) target.focus({preventScroll: true});
    }

    // ---- Hitungan terisi/total per bagian (judul merah) dan sub bagian (judul oranye) ----
    // Isian wajib; pada bagian tanpa isian wajib (rapor opsional seperti Ummi) semua isian dihitung.
    function sectionEntries(scope) {
      var required = Array.from(scope.querySelectorAll('[data-erapor-entry][aria-required="true"]'));
      if (required.length) return required;
      return Array.from(scope.querySelectorAll('select[data-erapor-entry], textarea[data-erapor-entry], [data-erapor-radio]'));
    }

    function updateSectionCounts() {
      root.querySelectorAll('details.erapor-section').forEach(function (section) {
        var summary = section.querySelector(':scope > summary');
        if (!summary) return;
        var badge = summary.querySelector('[data-erapor-section-count]');
        if (!badge) {
          badge = document.createElement('span');
          badge.className = 'erapor-section-count';
          badge.setAttribute('data-erapor-section-count', '');
          summary.insertBefore(badge, summary.querySelector('.ui-disclosure-chevron'));
        }
        var entries = sectionEntries(section);
        var filled = entries.filter(function (entry) { return valueOf(entry) !== null; }).length;
        badge.textContent = filled + '/' + entries.length;
        badge.hidden = entries.length === 0;
        badge.classList.toggle('is-complete', entries.length > 0 && filled === entries.length);
      });
    }

    // ---- Filter isian: tombol menu "Belum Diisi" / "Sudah Diisi" (tanpa pilihan = semua) ----
    // Diterapkan saat filter diklik atau pindah halaman (bukan setiap klik jawaban) agar kartu tidak melompat saat diisi.
    // "Sudah Diisi" = semua isian di kartu terisi; kartu yang baru sebagian terisi hanya muncul di "Belum Diisi".
    var filterMode = 'all';
    var FILTER_LABELS = {empty: 'Belum Diisi', filled: 'Sudah Diisi'};
    function applyFilter() {
      var only = filterMode !== 'all';
      var toggleLabel = root.querySelector('[data-erapor-filter-label]');
      if (toggleLabel) toggleLabel.textContent = only ? 'Tampilkan: ' + FILTER_LABELS[filterMode] : 'Tampilkan';
      var menuToggle = root.querySelector('[data-erapor-filter-menu] [data-action-menu-toggle]');
      if (menuToggle) menuToggle.classList.toggle('is-filter-active', only);
      root.querySelectorAll('[data-erapor-filter]').forEach(function (button) {
        var on = button.dataset.eraporFilter === filterMode;
        button.setAttribute('aria-checked', on ? 'true' : 'false');
        button.classList.toggle('is-selected', on);
      });
      pages.forEach(function (page) {
        page.classList.toggle('is-filtering', only);
        var visible = 0;
        page.querySelectorAll('[data-erapor-question]').forEach(function (card) {
          var entries = sectionEntries(card);
          var allFilled = entries.every(function (entry) { return valueOf(entry) !== null; });
          var hide = only && (filterMode === 'empty' ? allFilled : !allFilled);
          card.classList.toggle('is-filtered', hide);
          if (!hide) visible++;
        });
        page.querySelectorAll('details.erapor-section').forEach(function (section) {
          section.classList.toggle('is-filtered', only && !section.querySelector('[data-erapor-question]:not(.is-filtered)'));
          if (only && !section.classList.contains('is-filtered')) section.open = true;
        });
        var empty = page.querySelector('[data-erapor-filter-empty]');
        if (!empty) {
          empty = document.createElement('p');
          empty.className = 'erapor-filter-empty';
          empty.setAttribute('data-erapor-filter-empty', '');
          page.appendChild(empty);
        }
        empty.textContent = filterMode === 'filled' ? 'Belum ada isian yang sudah diisi di bagian ini.' : 'Tidak ada isian yang belum diisi di bagian ini.';
        empty.hidden = !(only && visible === 0);
      });
    }

    // ---- Penanda isian wajib yang belum diisi ----
    function requiredEntries(scope) {
      return Array.from(scope.querySelectorAll('[data-erapor-entry][aria-required="true"]')).filter(function (field) {
        var page = field.closest('[data-erapor-page]');
        return !page || page.dataset.eraporOptional !== 'true';
      });
    }

    function setQuestionInvalid(card, invalid) {
      card.classList.toggle('is-invalid', invalid);
      var message = card.querySelector('[data-erapor-question-error]');
      if (message) message.hidden = !invalid;
    }

    function updateStepFlags() {
      // Judul yang dilipat ikut ditandai agar isian merah di dalamnya tetap terlihat.
      root.querySelectorAll('details.erapor-section').forEach(function (section) {
        section.classList.toggle('has-invalid', Boolean(section.querySelector('[data-erapor-question].is-invalid')));
      });
      pages.forEach(function (page, i) {
        if (steps[i]) steps[i].classList.toggle('has-invalid', Boolean(page.querySelector('[data-erapor-question].is-invalid')));
      });
    }

    function refreshQuestion(field) {
      var card = field.closest('[data-erapor-question]');
      if (!card || !card.classList.contains('is-invalid')) return;
      if (requiredEntries(card).every(function (entry) { return valueOf(entry) !== null; })) {
        setQuestionInvalid(card, false);
        updateStepFlags();
      }
    }

    function markMissing(fields) {
      root.querySelectorAll('[data-erapor-question].is-invalid').forEach(function (card) { setQuestionInvalid(card, false); });
      var first = null;
      fields.forEach(function (field) {
        var card = field.closest('[data-erapor-question]') || field;
        if (card.hasAttribute('data-erapor-question')) setQuestionInvalid(card, true);
        if (!first) first = card;
      });
      updateStepFlags();
      if (first) goTo(first);
      return fields.length;
    }

    // Pemeriksaan di browser hanya untuk menunjukkan lokasi; server tetap penentu kelengkapan.
    function validateRequired() {
      var missing = requiredEntries(root).filter(function (field) { return valueOf(field) === null; });
      if (!markMissing(missing)) return true;
      setStatus(missing.length + ' isian wajib belum diisi. Lengkapi isian bertanda merah sebelum melanjutkan.', 'error');
      return false;
    }

    function markServerMissing(completion) {
      var fields = [];
      ((completion && completion.documents) || []).forEach(function (item) {
        var page = root.querySelector('[data-erapor-page][data-erapor-type="' + CSS.escape(item.jenis) + '"]');
        (item.missing || []).forEach(function (entry) {
          var field = page && page.querySelector('[data-erapor-key="' + CSS.escape(entry.key) + '"]');
          if (field) fields.push(field);
        });
      });
      markMissing(fields);
    }

    root.addEventListener('input', function (event) {
      var testRow = event.target.closest('[data-erapor-entry="UMMI_TEST"]');
      if (testRow) { handleTestRowChange(testRow); return; }
      var field = event.target.closest('[data-erapor-entry]');
      if (field && field.tagName !== 'SELECT' && field.type !== 'checkbox' && field.dataset.eraporRadio !== 'true') noteChange(field);
    });

    root.addEventListener('change', function (event) {
      var ppiChoiceField = event.target.closest('[data-erapor-ppi-choice]');
      if (ppiChoiceField) { changePpi(false, ppiChoiceField.checked); return; }
      var testRow = event.target.closest('[data-erapor-entry="UMMI_TEST"]');
      if (testRow) { handleTestRowChange(testRow); return; }
      var field = event.target.closest('[data-erapor-entry]');
      if (!field) return;
      if (field.dataset.eraporPraToggle === 'true') { handlePraToggle(field); return; }
      if (field.dataset.ummiReading === 'true') {
        var ummiCard = field.closest('[data-erapor-document]');
        if (ummiCard) updateUmmiReadingCount(ummiCard);
      }
      if (field.tagName === 'SELECT' || field.type === 'checkbox' || field.dataset.eraporRadio === 'true') noteChange(field);
    });

    // ---- Simpan Draft (cadangan manual; autosave tetap berjalan) ----
    // Kumpulkan SEMUA isian yang nilainya berbeda dari nilai tersimpan (termasuk yang terlewat autosave),
    // kirim lewat endpoint simpan per dokumen sampai tidak ada yang tertunda, lalu catat waktu draft.
    function sameValue(a, b) { return JSON.stringify(a) === JSON.stringify(b); }
    function dirtyFields() {
      var fields = Array.from(root.querySelectorAll('[data-erapor-entry]:not([type="radio"])')).filter(function (field) {
        if (field.disabled || !field.dataset.eraporDocumentId) return false;
        if (field.dataset.eraporEntry === 'UMMI_TEST') {
          if (field.dataset.eraporDeleteTest === 'true') return true;
          return testRowValue(field) !== null && !sameValue(testRowValue(field), expectedOf(field));
        }
        return !sameValue(valueOf(field), expectedOf(field));
      });
      return fields;
    }
    function waitSaving() {
      return new Promise(function (resolve) {
        (function check() { if (!saving) resolve(); else window.setTimeout(check, 100); })();
      });
    }
    var draftBusy = false;
    async function saveDraft() {
      if (draftBusy || ppiBusy) return;
      if (blocked) { setStatus('Penyimpanan diblokir. Jangan tutup halaman; periksa pesan kesalahan dan salin isian sebelum memuat ulang.', 'error'); return; }
      saveFailures = 0;
      draftBusy = true;
      var buttons = Array.from(document.querySelectorAll('[data-erapor-draft]'));
      buttons.forEach(function (button) { button.disabled = true; });
      try {
        await waitSaving();
        var dirty = dirtyFields();
        dirty.forEach(function (field) { pending.set(field, true); });
        var total = pending.size + (retryBatch ? retryBatch.fields.length : 0);
        var guard = 0;
        while ((retryBatch || pending.size) && !blocked && guard++ < 50) {
          if (!(await flush())) break;
          await waitSaving();
        }
        if (retryBatch || pending.size || blocked) throw new Error('Sebagian isian belum tersimpan. Periksa koneksi lalu coba lagi.');
        if (hasIncompleteTestRows()) throw new Error('Lengkapi atau hapus baris tes Ummi yang belum lengkap sebelum menyimpan draft.');
        var data = await request(apiUrl + '/draft', {});
        var time = new Date(String(data.draft_at).replace(' ', 'T'));
        var label = 'Tersimpan ' + time.toLocaleDateString('id-ID', {day: '2-digit', month: '2-digit', year: 'numeric'}) + ' ' + time.toLocaleTimeString('id-ID', {hour: '2-digit', minute: '2-digit'}).replace('.', ':');
        document.querySelectorAll('[data-erapor-draft-status]').forEach(function (el) { el.hidden = false; });
        document.querySelectorAll('[data-erapor-draft-time]').forEach(function (el) { el.textContent = label; });
        setStatus('Draft tersimpan.', 'success');
        if (window.uiToast) window.uiToast(total ? 'Draft tersimpan (' + total + ' isian ikut disimpan).' : 'Draft tersimpan. Semua isian sudah aman.', 'success');
      } catch (error) {
        setStatus(error.message || 'Draft gagal disimpan.', 'error');
        if (window.uiToast) window.uiToast(error.message || 'Draft gagal disimpan.', 'error');
      } finally {
        draftBusy = false;
        buttons.forEach(function (button) { button.disabled = false; });
      }
    }
    document.addEventListener('click', function (event) {
      if (event.target.closest('[data-erapor-draft]')) saveDraft();
      var revisionButton = event.target.closest('[data-erapor-revision-submit]');
      if (revisionButton) {
        (async function () {
          if (draftBusy || ppiBusy || blocked) return;
          if (!(await askConfirm('Kirim Ulang Revisi?', 'Perubahan akan dikunci dan dikirim kembali kepada peminta revisi.', 'Kirim Ulang'))) return;
          revisionButton.disabled = true; draftBusy = true;
          try {
            await waitSaving(); dirtyFields().forEach(function (field) { pending.set(field, true); });
            var attempts = 0;
            while ((retryBatch || pending.size) && !blocked && attempts++ < 50) { if (!(await flush())) break; await waitSaving(); }
            if (blocked || pending.size || retryBatch || hasIncompleteTestRows()) throw new Error('Simpan dan lengkapi seluruh perubahan sebelum kirim ulang.');
            await request(apiUrl + '/revisi/kirim', {}); window.location.reload();
          } catch (error) { setStatus(error.message || 'Revisi gagal dikirim.', 'error'); revisionButton.disabled = false; }
          finally { draftBusy = false; }
        })();
      }
    });
    // PPI transitions drain the same immutable autosave queue, then freeze controls while the server locks/submits.
    async function changePpi(submit, include) {
      if (ppiBusy || draftBusy || blocked) return;
      var approved = await askConfirm(submit ? 'Ajukan Rapor PPI?' : 'Ubah Penyertaan PPI?',
        submit ? 'PPI akan dikunci dan diajukan ke Wali Kelas lalu Kepala Sekolah sebagai file tersendiri. Rapor utama tidak diubah.'
          : (include ? 'PPI akan menjadi bagian rapor utama. Isian wajib PPI harus lengkap sebelum Finalisasi.' : 'PPI tidak masuk rapor utama. Semua nilai tetap tersimpan dan dapat diajukan terpisah setelah Finalisasi.'),
        submit ? 'Ajukan Rapor PPI' : 'Simpan Pilihan');
      if (!approved) {
        root.querySelectorAll('[data-erapor-ppi-choice]').forEach(function (el) { el.checked = lastPpi.included; });
        return;
      }
      if (ppiBusy || draftBusy || blocked) return;
      dirtyFields().forEach(function (field) { pending.set(field, true); });
      var controls = Array.from(root.querySelectorAll('input,textarea,select,button')).map(function (el) { var old = el.disabled; el.disabled = true; return [el, old]; });
      ppiBusy = true;
      updateConfirmState();
      var dispatched = false;
      var leaving = false;
      try {
        await waitSaving();
        var guard = 0;
        while ((retryBatch || pending.size) && !blocked && guard++ < 50) {
          if (!(await flush())) break;
          await waitSaving();
        }
        if (retryBatch || pending.size || blocked || hasIncompleteTestRows()) throw new Error('Pastikan seluruh perubahan tersimpan terlebih dahulu.');
        if (submit && (!lastPpi || !lastPpi.can_submit)) throw new Error('Lengkapi seluruh isian wajib PPI sebelum mengajukan.');
        dispatched = true;
        await request(apiUrl + (submit ? '/ppi/ajukan' : '/ppi-pilihan'), submit ? {} : {include: include});
        leaving = true;
        window.location.reload();
      } catch (error) {
        setStatus(error.message || 'Perubahan PPI belum dapat dikonfirmasi. Silakan coba lagi.', 'error');
        if (window.uiToast) window.uiToast(error.message || 'Perubahan PPI belum dapat dikonfirmasi. Silakan coba lagi.', 'error');
        controls.forEach(function (pair) {
          // A lost submission response may already have locked PPI. Retry the action before allowing more edits.
          if (submit && dispatched && pair[0].matches('input,textarea,select') && pair[0].closest('[data-erapor-type="PPI"]')) return;
          pair[0].disabled = pair[1];
        });
        root.querySelectorAll('[data-erapor-ppi-choice]').forEach(function (el) { el.checked = lastPpi.included; });
      } finally {
        if (!leaving) {
          ppiBusy = false;
          updateConfirmState();
        }
      }
    }
    root.addEventListener('click', function (event) {
      var button = event.target.closest('[data-erapor-submit-ppi]');
      if (button && !button.disabled) changePpi(true);
    });

    // Peringatkan bila halaman ditutup saat masih ada isian yang belum tersimpan.
    window.addEventListener('beforeunload', function (event) {
      if (retryBatch || pending.size || saving || hasIncompleteTestRows() || dirtyFields().length) { event.preventDefault(); event.returnValue = ''; }
    });
    window.addEventListener('online', function () {
      if (!blocked && (retryBatch || pending.size)) { saveFailures = 0; schedule(); }
    });

    // Bagikan ke Orang Tua: tautan wa.me terbuka seperti biasa; pembagian dicatat di server (keepalive).
    document.addEventListener('click', function (event) {
      var link = event.target.closest('[data-erapor-share],[data-erapor-share-ppi]');
      if (!link) return;
      var body = new FormData();
      body.append('csrf_token', root.dataset.csrfToken);
      var ppiShare = link.hasAttribute('data-erapor-share-ppi');
      body.append('penerima', ppiShare ? link.dataset.eraporSharePpi : link.dataset.eraporShare);
      fetch(window.location.pathname.replace(/\/$/, '') + (ppiShare ? '/ppi/bagikan' : '/bagikan'), {method: 'POST', body: body, credentials: 'same-origin', keepalive: true})
        .then(function (response) { return response.ok ? response.json() : null; })
        .then(function (data) {
          if (!data || !data.ok) { if (window.uiToast) window.uiToast('Pembagian belum tercatat. Coba lagi.', 'error'); return; }
          document.querySelectorAll(ppiShare ? '[data-erapor-ppi-share-status]' : '[data-erapor-share-status]').forEach(function (status) {
            status.textContent = ppiShare ? 'PPI dibagikan ke orang tua.' : 'Dibagikan ke Orang Tua';
          });
          if (window.uiToast) window.uiToast((ppiShare ? 'PPI' : 'Rapor') + ' dibagikan ke orang tua.', 'success');
        })
        .catch(function () { if (window.uiToast) window.uiToast('Pembagian belum tercatat. Coba lagi.', 'error'); });
    });

    // Konfirmasi memakai modal aplikasi (#erapor-confirm-modal), bukan window.confirm() bawaan browser.
    var confirmModal = root.querySelector('#erapor-confirm-modal');
    // Pindahkan ke <body> agar overlay menutupi action bar fixed (root membentuk stacking context sendiri).
    if (confirmModal) document.body.appendChild(confirmModal);
    function askConfirm(title, message, acceptLabel, showPpiChoice) {
      if (!confirmModal) return Promise.resolve(window.confirm(message));
      var accept = confirmModal.querySelector('[data-erapor-confirm-accept]');
      var cancel = confirmModal.querySelector('[data-erapor-confirm-cancel]');
      var choice = confirmModal.querySelector('[data-erapor-ppi-final-choice]');
      if (choice) {
        choice.hidden = !showPpiChoice;
        if (lastPpi) choice.querySelector('input').checked = lastPpi.included;
      }
      var opener = document.activeElement;
      confirmModal.querySelector('.modal-title').textContent = title;
      confirmModal.querySelector('[data-erapor-confirm-message]').textContent = message;
      accept.textContent = acceptLabel;
      confirmModal.classList.add('is-open');
      document.body.classList.add('modal-open');
      cancel.focus();
      return new Promise(function (resolve) {
        function close(result) {
          confirmModal.classList.remove('is-open');
          document.body.classList.remove('modal-open');
          confirmModal.removeEventListener('click', onClick);
          document.removeEventListener('keydown', onKey);
          if (opener && opener.focus) opener.focus();
          resolve(result);
        }
        function onClick(event) {
          event.stopPropagation();
          if (event.target.closest('[data-erapor-confirm-accept]')) close(true);
          else if (event.target === confirmModal || event.target.closest('[data-erapor-confirm-cancel]')) close(false);
        }
        function onKey(event) {
          if (event.key === 'Escape') close(false);
        }
        confirmModal.addEventListener('click', onClick);
        document.addEventListener('keydown', onKey);
      });
    }

    root.addEventListener('click', async function (event) {
      var step = event.target.closest('[data-erapor-step]');
      if (step) { flush(); showPage(Number(step.dataset.eraporStep), true); return; }
      if (event.target.closest('[data-erapor-prev]')) { flush(); showPage(currentPage - 1, true); return; }
      if (event.target.closest('[data-erapor-next]')) { flush(); showPage(currentPage + 1, true); return; }
      var filterButton = event.target.closest('[data-erapor-filter]');
      // Memilih pilihan yang sedang aktif sekali lagi mematikan filter (kembali menampilkan semua).
      if (filterButton) { var chosen = filterButton.dataset.eraporFilter; filterMode = filterMode === chosen ? 'all' : chosen; applyFilter(); return; }
      var bingStart = event.target.closest('[data-erapor-bing-start]');
      if (bingStart) {
        var bingPage = bingStart.closest('[data-erapor-page]');
        var bingFields = bingPage && bingPage.querySelector('[data-erapor-bing-fields]');
        if (bingFields) bingFields.hidden = false;
        var intro = bingStart.closest('[data-erapor-bing-intro]');
        if (intro) intro.remove();
        updateSectionCounts();
        if (bingFields) { var first = bingFields.querySelector('.ui-select-trigger, select, textarea'); if (first) first.focus(); }
        return;
      }
      var openUrl = event.target.closest('[data-erapor-open-url]');
      if (openUrl) { window.open(openUrl.dataset.eraporOpenUrl, '_blank', 'noopener'); return; }
      if (event.target.closest('[data-erapor-show-missing]')) {
        if (!validateRequired()) return;
        markServerMissing(lastCompletion);
        return;
      }

      var addTest = event.target.closest('[data-erapor-add-test]');
      if (addTest) {
        if (blocked || saving) return;
        if (retryBatch || pending.size) {
          setStatus('Tunggu sampai perubahan lain tersimpan sebelum menambah baris tes.', 'pending');
          return;
        }
        var documentCard = addTest.closest('[data-erapor-document]');
        var template = documentCard && documentCard.querySelector('template[data-ummi-test-template]');
        var list = documentCard && documentCard.querySelector('[data-ummi-test-list]');
        if (!template || !list) return;
        var holder = document.createElement('div');
        holder.innerHTML = template.innerHTML.replaceAll('__TOKEN__', newTestToken());
        var row = holder.firstElementChild;
        if (!row) return;
        var orderInput = row.querySelector('[data-ummi-test-field="urutan"]');
        row.dataset.eraporKey = 'tes:' + orderInput.name.slice(-32);
        // Urutan otomatis: satu di atas urutan terbesar yang sudah ada.
        var maxOrder = Array.from(list.querySelectorAll('[data-ummi-test-field="urutan"]')).reduce(function (max, input) {
          return Math.max(max, Number(input.value) || 0);
        }, 0);
        orderInput.value = String(maxOrder + 1);
        list.appendChild(row);
        renumberTests(list);
        updateConfirmState();
        var dateInput = row.querySelector('[data-ummi-test-field="tanggal_tes"]');
        if (dateInput) dateInput.focus();
        setStatus('Baris tes ditambahkan. Lengkapi seluruh kolom, atau hapus baris ini, sebelum Selesaikan Rapor.', 'pending');
        return;
      }

      var tooltip = event.target.closest('[data-ui-tooltip]');
      if (tooltip && tooltip.closest('summary')) { event.preventDefault(); tooltip.focus(); return; }

      var removeTest = event.target.closest('[data-erapor-remove-test]');
      if (removeTest) {
        var testRow = removeTest.closest('[data-erapor-entry="UMMI_TEST"]');
        if (!testRow || blocked || saving || retryBatch) return;
        if (!testRow.dataset.savedValue) {
          pending.delete(testRow);
          var testList = testRow.parentElement;
          testRow.remove();
          renumberTests(testList);
          updateConfirmState();
          if (!pending.size && !saving) setStatus(hasIncompleteTestRows() ? 'Lengkapi atau hapus baris tes Ummi yang belum lengkap sebelum Selesaikan Rapor.' : 'Baris tes kosong dihapus. Semua perubahan tersimpan.', hasIncompleteTestRows() ? 'pending' : 'success');
          return;
        }
        if (!(await askConfirm('Hapus Catatan Tes?', 'Catatan tes ini akan dihapus dari Rapor Ummi.', 'Hapus'))) return;
        if (blocked || saving) return;
        testRow.dataset.eraporDeleteTest = 'true';
        testRow.dataset.eraporIncomplete = 'false';
        var testStatus = testRow.querySelector('[data-ummi-test-status]');
        if (testStatus) testStatus.textContent = 'Penghapusan akan disimpan…';
        noteChange(testRow);
        return;
      }

      var initUmmi = event.target.closest('[data-erapor-ummi-init]');
      if (initUmmi) {
        if (blocked || saving || retryBatch || pending.size) {
          setStatus('Simpan perubahan yang tertunda terlebih dahulu, lalu mulai pengisian Ummi.', 'pending');
          return;
        }
        saving = true;
        initUmmi.disabled = true;
        setConfirmDisabled(true);
        setReceptionDisabled(true);
        setStatus('Menyiapkan setelan periode Ummi…', 'saving');
        try {
          await request(apiUrl + '/dokumen/' + encodeURIComponent(initUmmi.dataset.eraporDocumentId) + '/simpan', {changes: []});
          // Initialization has been acknowledged; do not trigger the unsaved-change unload guard.
          // If another section was edited during the request, retain it instead of reloading over it.
          if (retryBatch || pending.size) {
            setStatus('Setelan Ummi tersimpan. Tunggu perubahan lain tersimpan, lalu tekan Mulai pengisian Ummi lagi.', 'pending');
            return;
          }
          saving = false;
          window.location.reload();
          return;
        } catch (error) {
          if (error.status === 401) { window.location.assign(root.dataset.loginUrl); return; }
          blocked = error.status === 409 || error.status === 419 || error.status === 422 || error.status === 403;
          setStatus(error.message || 'Setelan periode Ummi belum dapat dibuat.', 'error');
          if (blocked) recovery.hidden = false;
        } finally {
          saving = false;
          initUmmi.disabled = blocked;
          if (!blocked && (retryBatch || pending.size)) schedule();
          if (!blocked) updateConfirmState();
        }
        return;
      }

      var retry = event.target.closest('[data-erapor-retry]');
      if (retry) {
        blocked = false;
        saveFailures = 0;
        recovery.hidden = true;
        schedule();
        return;
      }
      var reload = event.target.closest('[data-erapor-reload]');
      if (reload) {
        if (await askConfirm('Muat Ulang Sesi?', 'Perubahan yang belum tersimpan di halaman ini akan hilang.', 'Muat Ulang')) window.location.reload();
        return;
      }
      var confirmButton = event.target.closest('[data-erapor-confirm]');
      var receiveButton = event.target.closest('[data-erapor-confirm-reception]');
      if ((!confirmButton && !receiveButton) || (confirmButton && confirmButton.disabled)
        || (receiveButton && receiveButton.disabled) || retryBatch || pending.size || saving || blocked) return;
      if (hasIncompleteTestRows()) {
        setStatus('Lengkapi atau hapus baris tes Ummi yang belum lengkap sebelum melanjutkan.', 'error');
        var incompleteRow = Array.from(root.querySelectorAll('[data-erapor-entry="UMMI_TEST"]')).find(function (row) {
          return row.dataset.eraporIncomplete === 'true' && row.dataset.eraporDeleteTest !== 'true';
        });
        if (incompleteRow) goTo(incompleteRow);
        return;
      }
      if (!validateRequired()) return;
      var receiving = Boolean(receiveButton);
      var confirmation = receiving
        ? 'Finalisasi mengunci rapor utama dan mengirimkannya ke antrean persetujuan. PPI yang tidak disertakan tetap tersimpan dan dapat diajukan tersendiri.'
        : 'Konfirmasi ini menandai pengisian guru telah selesai. Anda masih dapat meninjau dan mengubah isian sebelum Finalisasi.';
      if (!(await askConfirm(receiving ? 'Finalisasi Rapor?' : 'Selesaikan Rapor?', confirmation,
        receiving ? 'Finalisasi' : 'Selesaikan Rapor', receiving && Boolean(lastPpi)))) return;
      if (retryBatch || pending.size || saving || blocked || ppiBusy) return;
      var controls = Array.from(root.querySelectorAll('input,textarea,select,button')).map(function (el) { var old = el.disabled; el.disabled = true; return [el, old]; });
      var leaving = false;
      var previousPpiIncluded = lastPpi && lastPpi.included;
      ppiBusy = true;
      updateConfirmState();
      try {
        var body = {};
        var ppiChoice = confirmModal && confirmModal.querySelector('[data-erapor-ppi-final-choice] input');
        if (receiving && lastPpi && ppiChoice) body.include_ppi = ppiChoice.checked;
        var result = await request(apiUrl + (receiving ? '/konfirmasi-penerimaan' : '/konfirmasi-isi'), body);
        if (result.result === 'confirmed' || result.result === 'already_confirmed'
          || (result.ppi && result.ppi.included !== previousPpiIncluded)) {
          // A changed inclusion choice also changes completeness, labels and capabilities. Render them afresh.
          leaving = true;
          window.location.reload();
          return;
        }
        applyState(result);
        markServerMissing(result.completion);
        setStatus('Masih ada isian wajib yang belum lengkap. Lengkapi isian bertanda merah.', 'error');
      } catch (error) {
        if (error.status === 401) { window.location.assign(root.dataset.loginUrl); return; }
        blocked = error.status === 403 || error.status === 409 || error.status === 419 || error.status === 422;
        if (blocked) recovery.hidden = false;
        setStatus(error.message || 'Konfirmasi belum dapat dilakukan.', 'error');
        setConfirmDisabled(blocked || serverStatus !== 'BELUM_DIISI');
        setReceptionDisabled(blocked || serverStatus !== 'TELAH_DIISI');
      } finally {
        if (!leaving) {
          controls.forEach(function (pair) { pair[0].disabled = pair[1]; });
          ppiBusy = false;
          updateConfirmState();
        }
      }
    });

    try {
      var initial = JSON.parse(root.querySelector('[data-erapor-initial-state]').textContent);
      applyState(initial);
      root.querySelectorAll('[data-erapor-document]').forEach(function (card) { updateUmmiReadingCount(card); });
      updateSectionCounts();
      var hashPage = /^#bagian-(\d+)$/.exec(window.location.hash);
      var revisionPage = initial.revision && initial.revision.status === 'OPEN'
        ? pages.findIndex(function (page) { return initial.revision.documents.some(function (doc) { return Number(doc.dokumen_id) === Number(page.dataset.eraporDocument); }); }) : 0;
      showPage(hashPage ? Math.min(pages.length, Number(hashPage[1])) - 1 : Math.max(0, revisionPage), false);
    } catch (error) {
      setStatus('Ringkasan sesi tidak dapat dibaca. Muat ulang halaman sebelum mengubah nilai.', 'error');
      blocked = true;
    }
  });
})();
