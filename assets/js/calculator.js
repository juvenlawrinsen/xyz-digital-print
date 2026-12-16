(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.XYZCalculator = factory();
  }
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
  'use strict';

  var DIMENSI_FINISHING = {
    'Tanpa Finishing': { type: 'flat_per_sheet', amount: 0 },
    'Mata Ayam (4 Sudut)': { type: 'flat_per_sheet', amount: 5000 },
    'Lipat Pinggir & Lem': { type: 'flat_per_sheet', amount: 7500 },
    'Laminasi Glossy / Doff': { type: 'per_m2_billable', amount: 15000 },
  };

  var MERCHANDISE_FINISHING = {
    'Standar': { type: 'flat_per_pcs', amount: 0 },
    'Kemasan Plastik/Box Satuan': { type: 'flat_per_pcs', amount: 2500 },
    'Cetak 2 Sisi / Express Coating': { type: 'flat_per_pcs', amount: 4000 },
  };

  function formatRp(amount) {
    var rounded = Math.round(Number(amount) || 0);
    return 'Rp' + rounded.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }

  function getMerchandiseDiscountRate(jumlah) {
    if (jumlah >= 100) return 0.18;
    if (jumlah >= 50) return 0.10;
    return 0.0;
  }

  function calculatePricing(params) {
    var kategori = String(params.kategori || '');
    var hargaDasar = Number(params.hargaDasar);
    var minimalOrder = Math.max(1, parseInt(params.minimalOrder, 10) || 1);
    var jumlah = Number(params.jumlah);
    var opsiFinishing = String(params.opsiFinishing || '');

    if (!Number.isFinite(hargaDasar) || hargaDasar <= 0) {
      return { ok: false, error: 'Harga dasar produk tidak valid.' };
    }
    if (!Number.isInteger(jumlah) || jumlah < minimalOrder || jumlah > 100000) {
      return {
        ok: false,
        error: 'Jumlah minimal order untuk produk ini adalah ' + minimalOrder + '.',
      };
    }

    if (kategori === 'dimensi') {
      var panjangCm = Number(params.panjangCm);
      var lebarCm = Number(params.lebarCm);
      if (!Number.isFinite(panjangCm) || panjangCm < 1 || panjangCm > 100000) {
        return { ok: false, error: 'Panjang (cm) harus antara 1 sampai 100.000 cm.' };
      }
      if (!Number.isFinite(lebarCm) || lebarCm < 1 || lebarCm > 100000) {
        return { ok: false, error: 'Lebar (cm) harus antara 1 sampai 100.000 cm.' };
      }
      if (!Object.prototype.hasOwnProperty.call(DIMENSI_FINISHING, opsiFinishing)) {
        return { ok: false, error: 'Pilih opsi finishing dimensi yang valid.' };
      }

      var areaRaw = (panjangCm * lebarCm) / 10000;
      var areaBillable = Math.max(1.0, areaRaw);
      var rule = DIMENSI_FINISHING[opsiFinishing];
      var finishingPerSheet =
        rule.type === 'per_m2_billable' ? rule.amount * areaBillable : rule.amount;
      var subtotal = Math.round((areaBillable * hargaDasar + finishingPerSheet) * jumlah);

      return {
        ok: true,
        kategori: 'dimensi',
        areaRaw: areaRaw,
        areaBillable: areaBillable,
        minAreaApplied: areaRaw < 1.0,
        finishingPerUnit: finishingPerSheet,
        subtotal: subtotal,
      };
    }

    if (kategori === 'merchandise_po') {
      if (!Object.prototype.hasOwnProperty.call(MERCHANDISE_FINISHING, opsiFinishing)) {
        return { ok: false, error: 'Pilih opsi finishing merchandise yang valid.' };
      }

      var discountRate = getMerchandiseDiscountRate(jumlah);
      var finishingPerPcs = MERCHANDISE_FINISHING[opsiFinishing].amount;
      var merchSubtotal = Math.round(
        (hargaDasar * (1 - discountRate) + finishingPerPcs) * jumlah
      );

      return {
        ok: true,
        kategori: 'merchandise_po',
        discountRate: discountRate,
        finishingPerUnit: finishingPerPcs,
        subtotal: merchSubtotal,
      };
    }

    return { ok: false, error: 'Kategori produk tidak dikenali.' };
  }

  function initCalculator() {
    var form = document.getElementById('order-form');
    if (!form) return;

    var productSelect = document.getElementById('id_produk');
    var panjangInput = document.getElementById('panjang_cm');
    var lebarInput = document.getElementById('lebar_cm');
    var jumlahInput = document.getElementById('jumlah');
    var finishingSelect = document.getElementById('opsi_finishing');

    var dimensiFields = document.getElementById('dimensi-fields');
    var merchTierBox = document.getElementById('merchandise-tier-box');
    var minOrderHint = document.getElementById('minimal-order-hint');

    var sumProduct = document.getElementById('summary-product');
    var sumBasePrice = document.getElementById('summary-base-price');
    var sumAreaRow = document.getElementById('summary-area-row');
    var sumAreaVal = document.getElementById('summary-area');
    var sumMinNotice = document.getElementById('summary-min-area-notice');
    var sumDiscountRow = document.getElementById('summary-discount-row');
    var sumDiscountVal = document.getElementById('summary-discount');
    var sumFinishingVal = document.getElementById('summary-finishing');
    var sumQtyVal = document.getElementById('summary-qty');
    var sumTotalVal = document.getElementById('summary-total');
    var sumEtaVal = document.getElementById('summary-estimasi');
    var calcErrorEl = document.getElementById('calculator-error');

    function getSelectedMeta() {
      if (productSelect && productSelect.selectedOptions && productSelect.selectedOptions[0]) {
        var opt = productSelect.selectedOptions[0];
        return {
          nama: opt.dataset.nama || opt.textContent.trim(),
          kategori: opt.dataset.kategori || form.dataset.kategori || 'dimensi',
          hargaDasar: Number(opt.dataset.hargaDasar || form.dataset.hargaDasar || 0),
          minimalOrder: parseInt(opt.dataset.minimalOrder || form.dataset.minimalOrder || '1', 10) || 1,
          estimasiHari: parseInt(opt.dataset.estimasiHari || form.dataset.estimasiHari || '1', 10) || 1,
        };
      }
      return {
        nama: form.dataset.nama || '',
        kategori: form.dataset.kategori || 'dimensi',
        hargaDasar: Number(form.dataset.hargaDasar || 0),
        minimalOrder: parseInt(form.dataset.minimalOrder || '1', 10) || 1,
        estimasiHari: parseInt(form.dataset.estimasiHari || '1', 10) || 1,
      };
    }

    function syncFinishingOptions(kategori) {
      if (!finishingSelect) return;
      var map = kategori === 'dimensi' ? DIMENSI_FINISHING : MERCHANDISE_FINISHING;
      var currentVal = finishingSelect.value;
      var keys = Object.keys(map);
      var alreadyMatches =
        finishingSelect.options.length === keys.length &&
        keys.every(function (k, idx) {
          return finishingSelect.options[idx].value === k;
        });
      if (alreadyMatches) return;

      finishingSelect.replaceChildren();
      keys.forEach(function (label) {
        var opt = document.createElement('option');
        opt.value = label;
        var rule = map[label];
        var suffix = '';
        if (rule.amount > 0) {
          suffix =
            rule.type === 'per_m2_billable'
              ? ' (+' + formatRp(rule.amount) + '/m²)'
              : kategori === 'dimensi'
                ? ' (+' + formatRp(rule.amount) + '/lembar)'
                : ' (+' + formatRp(rule.amount) + '/pcs)';
        } else {
          suffix = ' (+Rp0)';
        }
        opt.textContent = label + suffix;
        if (label === currentVal) {
          opt.selected = true;
        }
        finishingSelect.appendChild(opt);
      });
    }

    function syncCategoryUi(meta, resetQtyIfBelowMin) {
      form.dataset.kategori = meta.kategori;
      form.dataset.hargaDasar = String(meta.hargaDasar);
      form.dataset.minimalOrder = String(meta.minimalOrder);
      form.dataset.estimasiHari = String(meta.estimasiHari);

      var isDimensi = meta.kategori === 'dimensi';
      if (dimensiFields) {
        dimensiFields.classList.toggle('is-hidden', !isDimensi);
      }
      if (panjangInput) {
        panjangInput.required = isDimensi;
        panjangInput.disabled = !isDimensi;
      }
      if (lebarInput) {
        lebarInput.required = isDimensi;
        lebarInput.disabled = !isDimensi;
      }
      if (merchTierBox) {
        merchTierBox.classList.toggle('is-hidden', isDimensi);
      }
      if (jumlahInput) {
        jumlahInput.min = String(meta.minimalOrder);
        if (resetQtyIfBelowMin) {
          var curQty = parseInt(jumlahInput.value, 10);
          if (!Number.isInteger(curQty) || curQty < meta.minimalOrder) {
            jumlahInput.value = String(meta.minimalOrder);
          }
        }
      }
      if (minOrderHint) {
        minOrderHint.textContent = 'Minimal order: ' + meta.minimalOrder + (isDimensi ? ' lembar' : ' pcs');
      }
      syncFinishingOptions(meta.kategori);
    }

    function updateTierHighlight(jumlah) {
      var rows = document.querySelectorAll('[data-tier-row]');
      rows.forEach(function (row) {
        var tier = row.getAttribute('data-tier-row');
        var active =
          (tier === '0' && jumlah > 0 && jumlah < 50) ||
          (tier === '10' && jumlah >= 50 && jumlah <= 99) ||
          (tier === '18' && jumlah >= 100);
        row.classList.toggle('is-active-tier', active);
      });
    }

    function recalculate() {
      var meta = getSelectedMeta();
      var rawQty = jumlahInput ? jumlahInput.value.trim() : '1';
      var parsedQty = /^[0-9]+$/.test(rawQty) ? parseInt(rawQty, 10) : NaN;

      if (sumProduct) sumProduct.textContent = meta.nama;
      if (sumBasePrice) {
        sumBasePrice.textContent =
          formatRp(meta.hargaDasar) + (meta.kategori === 'dimensi' ? ' / m²' : ' / pcs');
      }
      if (sumEtaVal) {
        sumEtaVal.textContent = meta.estimasiHari + ' hari (+ antrean aktif)';
      }
      if (sumQtyVal) {
        sumQtyVal.textContent = Number.isInteger(parsedQty) ? String(parsedQty) : '—';
      }

      updateTierHighlight(Number.isInteger(parsedQty) ? parsedQty : 0);

      var result = calculatePricing({
        kategori: meta.kategori,
        hargaDasar: meta.hargaDasar,
        minimalOrder: meta.minimalOrder,
        panjangCm: panjangInput ? Number(panjangInput.value) : null,
        lebarCm: lebarInput ? Number(lebarInput.value) : null,
        jumlah: parsedQty,
        opsiFinishing: finishingSelect ? finishingSelect.value : '',
      });

      if (!result.ok) {
        if (calcErrorEl) {
          calcErrorEl.textContent = result.error;
          calcErrorEl.classList.remove('is-hidden');
        }
        if (sumTotalVal) sumTotalVal.textContent = '—';
        if (sumFinishingVal) sumFinishingVal.textContent = '—';
        if (sumAreaRow) sumAreaRow.classList.toggle('is-hidden', meta.kategori !== 'dimensi');
        if (sumAreaVal) sumAreaVal.textContent = '—';
        if (sumMinNotice) sumMinNotice.classList.add('is-hidden');
        if (sumDiscountRow) sumDiscountRow.classList.toggle('is-hidden', meta.kategori !== 'merchandise_po');
        if (sumDiscountVal) sumDiscountVal.textContent = '0%';
        return;
      }

      if (calcErrorEl) {
        calcErrorEl.textContent = '';
        calcErrorEl.classList.add('is-hidden');
      }

      if (result.kategori === 'dimensi') {
        if (sumAreaRow) sumAreaRow.classList.remove('is-hidden');
        if (sumAreaVal) {
          sumAreaVal.textContent =
            result.areaRaw.toFixed(2) + ' m² (tagih ' + result.areaBillable.toFixed(2) + ' m²)';
        }
        if (sumMinNotice) {
          sumMinNotice.classList.toggle('is-hidden', !result.minAreaApplied);
        }
        if (sumDiscountRow) sumDiscountRow.classList.add('is-hidden');
        if (sumFinishingVal) {
          sumFinishingVal.textContent = formatRp(result.finishingPerUnit) + ' / lembar';
        }
      } else {
        if (sumAreaRow) sumAreaRow.classList.add('is-hidden');
        if (sumMinNotice) sumMinNotice.classList.add('is-hidden');
        if (sumDiscountRow) sumDiscountRow.classList.remove('is-hidden');
        if (sumDiscountVal) {
          sumDiscountVal.textContent = Math.round(result.discountRate * 100) + '%';
        }
        if (sumFinishingVal) {
          sumFinishingVal.textContent = formatRp(result.finishingPerUnit) + ' / pcs';
        }
      }

      if (sumTotalVal) {
        sumTotalVal.textContent = formatRp(result.subtotal);
      }
    }

    function notifySpecChanged() {
      form.dispatchEvent(new CustomEvent('xyz:spec-changed'));
    }

    if (productSelect) {
      productSelect.addEventListener('change', function () {
        var meta = getSelectedMeta();
        syncCategoryUi(meta, true);
        recalculate();
        notifySpecChanged();
      });
    }

    [panjangInput, lebarInput].forEach(function (el) {
      if (!el) return;
      el.addEventListener('input', function () {
        recalculate();
        notifySpecChanged();
      });
    });

    if (jumlahInput) {
      jumlahInput.addEventListener('input', recalculate);
    }
    if (finishingSelect) {
      finishingSelect.addEventListener('change', recalculate);
    }

    syncCategoryUi(getSelectedMeta(), false);
    recalculate();
  }

  if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', initCalculator);
    } else {
      initCalculator();
    }
  }

  return {
    DIMENSI_FINISHING: DIMENSI_FINISHING,
    MERCHANDISE_FINISHING: MERCHANDISE_FINISHING,
    formatRp: formatRp,
    getMerchandiseDiscountRate: getMerchandiseDiscountRate,
    calculatePricing: calculatePricing,
    initCalculator: initCalculator,
  };
});
