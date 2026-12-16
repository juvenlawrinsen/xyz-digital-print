(function () {
  'use strict';

  function initNavbarToggle() {
    var toggle = document.getElementById('nav-toggle');
    var menu = document.getElementById('nav-menu');
    if (!toggle || !menu) return;

    toggle.addEventListener('click', function () {
      var isOpen = menu.classList.toggle('is-open');
      toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });
  }

  function initPrintButton() {
    var printBtn = document.getElementById('btn-print-nota');
    if (!printBtn) return;
    printBtn.addEventListener('click', function () {
      window.print();
    });
  }

  function initAdminCetakGuard() {
    var form = document.getElementById('admin-production-form');
    if (!form) return;

    var stageSelect = document.getElementById('status_produksi');
    var overrideWrap = document.getElementById('override-cetak-wrap');
    var overrideCheck = document.getElementById('override_cetak');
    var noteInput = document.getElementById('keterangan');
    var guardError = document.getElementById('cetak-guard-error');
    var isBlocked = form.getAttribute('data-cetak-blocked') === '1';

    if (!stageSelect || !isBlocked) return;

    function needsGuard(stage) {
      return stage === 'cetak' || stage === 'finishing' || stage === 'siap_diambil';
    }

    function syncGuardUi() {
      var active = needsGuard(stageSelect.value);
      if (overrideWrap) {
        overrideWrap.classList.toggle('is-hidden', !active);
      }
      if (!active && guardError) {
        guardError.textContent = '';
        guardError.classList.add('is-hidden');
      }
    }

    stageSelect.addEventListener('change', syncGuardUi);
    syncGuardUi();

    form.addEventListener('submit', function (event) {
      if (!needsGuard(stageSelect.value)) return;
      var checked = overrideCheck && overrideCheck.checked;
      var note = noteInput ? noteInput.value.trim() : '';
      if (!checked || note === '') {
        event.preventDefault();
        if (guardError) {
          guardError.textContent =
            'Pesanan belum lunas dan/atau pratinjau belum disetujui. Centang opsi override dan isi keterangan wajib.';
          guardError.classList.remove('is-hidden');
        }
        if (!checked && overrideCheck) {
          overrideCheck.focus();
        } else if (noteInput) {
          noteInput.focus();
        }
      }
    });
  }

  function init() {
    initNavbarToggle();
    initPrintButton();
    initAdminCetakGuard();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
