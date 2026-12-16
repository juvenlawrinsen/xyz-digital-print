(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.XYZPreflight = factory();
  }
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
  'use strict';

  var MAX_FILE_BYTES = 15728640; // 15 MB
  var PDF_MESSAGE =
    'Format PDF Vektor/Dokumen diterima (ukuran valid, akan diverifikasi operator)';

  var RULES = {
    desain: {
      extensions: ['jpg', 'jpeg', 'png', 'pdf'],
      mimes: ['image/jpeg', 'image/png', 'application/pdf'],
      label: 'JPG, JPEG, PNG, atau PDF',
    },
    bukti: {
      extensions: ['jpg', 'jpeg', 'png'],
      mimes: ['image/jpeg', 'image/png'],
      label: 'JPG, JPEG, atau PNG',
    },
  };

  function getExtension(filename) {
    var name = String(filename || '').trim();
    var idx = name.lastIndexOf('.');
    if (idx < 0 || idx === name.length - 1) return '';
    return name.slice(idx + 1).toLowerCase();
  }

  function validateFileMeta(file, kind) {
    var rule = RULES[kind === 'bukti' ? 'bukti' : 'desain'];
    if (!file) {
      return { ok: false, error: 'Berkas wajib dipilih.' };
    }

    var ext = getExtension(file.name);
    if (rule.extensions.indexOf(ext) === -1) {
      return {
        ok: false,
        error: 'Format berkas tidak didukung. Gunakan ' + rule.label + '.',
      };
    }

    var mime = String(file.type || '').trim().toLowerCase();
    if (mime !== '' && rule.mimes.indexOf(mime) === -1) {
      return {
        ok: false,
        error: 'Tipe MIME berkas tidak valid. Gunakan ' + rule.label + '.',
      };
    }

    if (typeof file.size !== 'number' || file.size <= 0) {
      return { ok: false, error: 'Berkas kosong atau tidak dapat dibaca.' };
    }

    if (file.size > MAX_FILE_BYTES) {
      return {
        ok: false,
        error: 'Ukuran berkas melebihi batas maksimal 15 MB.',
      };
    }

    var isPdf = ext === 'pdf' || mime === 'application/pdf';
    return {
      ok: true,
      ext: ext,
      isPdf: isPdf,
      sizeMb: (file.size / (1024 * 1024)).toFixed(2),
    };
  }

  function evaluatePdfPreflight() {
    return {
      status: 'OK',
      requiresAck: false,
      catatan: PDF_MESSAGE,
      details: PDF_MESSAGE,
    };
  }

  function evaluateImageMetrics(params) {
    var kategori = String(params.kategori || 'dimensi');
    var widthPx = Number(params.widthPx);
    var heightPx = Number(params.heightPx);

    if (!Number.isFinite(widthPx) || !Number.isFinite(heightPx) || widthPx <= 0 || heightPx <= 0) {
      return {
        status: 'ERROR',
        requiresAck: false,
        catatan: '',
        details: 'Berkas gambar tidak dapat dibaca atau rusak.',
      };
    }

    if (kategori === 'dimensi') {
      var panjangCm = Number(params.panjangCm);
      var lebarCm = Number(params.lebarCm);
      if (!Number.isFinite(panjangCm) || !Number.isFinite(lebarCm) || panjangCm <= 0 || lebarCm <= 0) {
        return {
          status: 'PERINGATAN',
          requiresAck: true,
          catatan: ('PERINGATAN | ' + widthPx + 'x' + heightPx + 'px | Ukuran cetak belum valid').slice(0, 255),
          details: 'Masukkan panjang dan lebar cetak yang valid untuk menghitung DPI dan rasio.',
        };
      }

      var dpiX = widthPx / (panjangCm / 2.54);
      var dpiY = heightPx / (lebarCm / 2.54);
      var dpiEffective = Math.min(dpiX, dpiY);
      var dpiRounded = Math.round(dpiEffective);

      var rFile = Math.max(widthPx, heightPx) / Math.min(widthPx, heightPx);
      var rPrint = Math.max(panjangCm, lebarCm) / Math.min(panjangCm, lebarCm);
      var deltaR = (Math.abs(rFile - rPrint) / rPrint) * 100;

      var lowDpi = dpiEffective < 72;
      var badRatio = deltaR > 10;

      if (lowDpi || badRatio) {
        var reasons = [];
        reasons.push(lowDpi ? '~' + dpiRounded + ' DPI (Rendah)' : '~' + dpiRounded + ' DPI');
        reasons.push(badRatio ? 'Rasio selisih ' + deltaR.toFixed(1) + '%' : 'Rasio cocok');
        var warnSummary = ('PERINGATAN | ' + widthPx + 'x' + heightPx + 'px | ' + reasons.join(' | ')).slice(0, 255);
        var warnMsg = [];
        if (lowDpi) {
          warnMsg.push('Resolusi efektif ~' + dpiRounded + ' DPI (< 72 DPI), hasil cetak berisiko pecah/buram.');
        }
        if (badRatio) {
          warnMsg.push('Selisih rasio aspek ' + deltaR.toFixed(1) + '% (> 10%), gambar berisiko terpotong/tertarik.');
        }
        return {
          status: 'PERINGATAN',
          requiresAck: true,
          catatan: warnSummary,
          details: warnMsg.join(' '),
        };
      }

      var okSummary = ('OK | ' + widthPx + 'x' + heightPx + 'px | ~' + dpiRounded + ' DPI | Rasio cocok').slice(0, 255);
      return {
        status: 'OK',
        requiresAck: false,
        catatan: okSummary,
        details: 'Resolusi (~' + dpiRounded + ' DPI) dan rasio aspek sesuai untuk ukuran cetak.',
      };
    }

    if (widthPx < 800 || heightPx < 800) {
      var merchWarn = ('PERINGATAN | ' + widthPx + 'x' + heightPx + 'px | Resolusi di bawah 800x800px').slice(0, 255);
      return {
        status: 'PERINGATAN',
        requiresAck: true,
        catatan: merchWarn,
        details: 'Resolusi gambar di bawah 800x800 px. Disarankan minimal 800x800 px untuk hasil cetak tajam.',
      };
    }

    var merchOk = ('OK | ' + widthPx + 'x' + heightPx + 'px | Resolusi memadai').slice(0, 255);
    return {
      status: 'OK',
      requiresAck: false,
      catatan: merchOk,
      details: 'Resolusi gambar (' + widthPx + 'x' + heightPx + ' px) memenuhi standar minimal 800x800 px.',
    };
  }

  function initPreflight() {
    var form = document.getElementById('order-form');
    var desainInput = document.getElementById('file_desain');
    var buktiInput = document.getElementById('bukti_bayar');
    var buktiErrorEl = document.getElementById('bukti-error');

    if (buktiInput) {
      buktiInput.addEventListener('change', function () {
        var file = buktiInput.files && buktiInput.files[0];
        if (!file) {
          if (buktiErrorEl) {
            buktiErrorEl.textContent = '';
            buktiErrorEl.classList.add('is-hidden');
          }
          return;
        }
        var check = validateFileMeta(file, 'bukti');
        if (!check.ok) {
          buktiInput.value = '';
          if (buktiErrorEl) {
            buktiErrorEl.textContent = check.error;
            buktiErrorEl.classList.remove('is-hidden');
          }
        } else if (buktiErrorEl) {
          buktiErrorEl.textContent = '';
          buktiErrorEl.classList.add('is-hidden');
        }
      });
    }

    // Also validate re-upload bukti inputs on pesanan_saya.php
    document.querySelectorAll('input[data-validate-bukti="1"]').forEach(function (input) {
      input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        var errId = input.getAttribute('data-error-target');
        var errEl = errId ? document.getElementById(errId) : null;
        if (!file) {
          if (errEl) {
            errEl.textContent = '';
            errEl.classList.add('is-hidden');
          }
          return;
        }
        var check = validateFileMeta(file, 'bukti');
        if (!check.ok) {
          input.value = '';
          if (errEl) {
            errEl.textContent = check.error;
            errEl.classList.remove('is-hidden');
          }
        } else if (errEl) {
          errEl.textContent = '';
          errEl.classList.add('is-hidden');
        }
      });
    });

    if (!form || !desainInput) return;

    var catatanInput = document.getElementById('catatan_preflight');
    var statusBox = document.getElementById('preflight-status');
    var statusTitle = document.getElementById('preflight-title');
    var statusMeta = document.getElementById('preflight-meta');
    var statusDetail = document.getElementById('preflight-detail');
    var previewWrap = document.getElementById('preflight-preview');
    var previewImg = document.getElementById('preflight-thumb');
    var ackWrap = document.getElementById('preflight-ack-wrap');
    var ackCheckbox = document.getElementById('konfirmasi_preflight');
    var ackError = document.getElementById('preflight-ack-error');
    var panjangInput = document.getElementById('panjang_cm');
    var lebarInput = document.getElementById('lebar_cm');

    var cachedImage = null; // { widthPx, heightPx, ext, sizeMb, objectUrl }
    var currentRequiresAck = false;
    var hasInvalidFile = false;

    function revokePreviewUrl() {
      if (cachedImage && cachedImage.objectUrl && typeof URL !== 'undefined' && URL.revokeObjectURL) {
        URL.revokeObjectURL(cachedImage.objectUrl);
      }
    }

    function resetPreflightUi() {
      revokePreviewUrl();
      cachedImage = null;
      currentRequiresAck = false;
      if (catatanInput) catatanInput.value = '';
      if (statusBox) {
        statusBox.className = 'preflight-box is-hidden';
      }
      if (previewWrap) previewWrap.classList.add('is-hidden');
      if (previewImg) previewImg.removeAttribute('src');
      if (ackWrap) ackWrap.classList.add('is-hidden');
      if (ackCheckbox) ackCheckbox.checked = false;
      if (ackError) {
        ackError.textContent = '';
        ackError.classList.add('is-hidden');
      }
    }

    function showError(message) {
      resetPreflightUi();
      hasInvalidFile = true;
      desainInput.value = '';
      if (statusBox && statusTitle && statusDetail) {
        statusBox.className = 'preflight-box is-err';
        statusTitle.textContent = 'Berkas Ditolak';
        if (statusMeta) statusMeta.textContent = '';
        statusDetail.textContent = message;
      }
    }

    function renderEvaluation(evalResult, metaText, thumbUrl) {
      hasInvalidFile = false;
      currentRequiresAck = Boolean(evalResult.requiresAck);
      if (catatanInput) {
        catatanInput.value = evalResult.catatan || '';
      }
      if (statusBox && statusTitle && statusDetail) {
        statusBox.className =
          evalResult.status === 'OK'
            ? 'preflight-box is-ok'
            : evalResult.status === 'PERINGATAN'
              ? 'preflight-box is-warn'
              : 'preflight-box is-err';
        statusTitle.textContent =
          evalResult.status === 'OK'
            ? 'Preflight Lolos (OK)'
            : evalResult.status === 'PERINGATAN'
              ? 'Peringatan Kualitas Desain'
              : 'Berkas Ditolak';
        if (statusMeta) statusMeta.textContent = metaText;
        statusDetail.textContent = evalResult.details;
      }
      if (previewWrap && previewImg) {
        if (thumbUrl) {
          previewImg.src = thumbUrl;
          previewWrap.classList.remove('is-hidden');
        } else {
          previewImg.removeAttribute('src');
          previewWrap.classList.add('is-hidden');
        }
      }
      if (ackWrap) {
        ackWrap.classList.toggle('is-hidden', !currentRequiresAck);
      }
      if (!currentRequiresAck && ackCheckbox) {
        ackCheckbox.checked = false;
      }
      if (ackError) {
        ackError.textContent = '';
        ackError.classList.add('is-hidden');
      }
    }

    function evaluateCachedImage() {
      if (!cachedImage) return;
      var kategori = form.dataset.kategori || 'dimensi';
      var panjangCm = panjangInput ? Number(panjangInput.value) : null;
      var lebarCm = lebarInput ? Number(lebarInput.value) : null;
      var evalResult = evaluateImageMetrics({
        kategori: kategori,
        widthPx: cachedImage.widthPx,
        heightPx: cachedImage.heightPx,
        panjangCm: panjangCm,
        lebarCm: lebarCm,
      });
      var metaText =
        'Format: ' +
        cachedImage.ext.toUpperCase() +
        ' | Ukuran: ' +
        cachedImage.sizeMb +
        ' MB | Dimensi: ' +
        cachedImage.widthPx +
        'x' +
        cachedImage.heightPx +
        ' px';
      renderEvaluation(evalResult, metaText, cachedImage.objectUrl);
    }

    desainInput.addEventListener('change', function () {
      var file = desainInput.files && desainInput.files[0];
      if (!file) {
        hasInvalidFile = false;
        resetPreflightUi();
        return;
      }

      var metaCheck = validateFileMeta(file, 'desain');
      if (!metaCheck.ok) {
        showError(metaCheck.error);
        return;
      }

      if (metaCheck.isPdf) {
        revokePreviewUrl();
        cachedImage = null;
        var pdfEval = evaluatePdfPreflight();
        renderEvaluation(
          pdfEval,
          'Format: PDF | Ukuran: ' + metaCheck.sizeMb + ' MB',
          null
        );
        return;
      }

      var reader = new FileReader();
      reader.onload = function (ev) {
        var dataUrl = ev.target && ev.target.result;
        if (typeof dataUrl !== 'string') {
          showError('Berkas gambar tidak dapat dibaca atau rusak.');
          return;
        }
        var img = new Image();
        img.onload = function () {
          if (!img.naturalWidth || !img.naturalHeight) {
            showError('Berkas gambar tidak dapat dibaca atau rusak.');
            return;
          }
          revokePreviewUrl();
          cachedImage = {
            widthPx: img.naturalWidth,
            heightPx: img.naturalHeight,
            ext: metaCheck.ext,
            sizeMb: metaCheck.sizeMb,
            objectUrl: dataUrl,
          };
          evaluateCachedImage();
        };
        img.onerror = function () {
          showError('Berkas gambar tidak dapat dibaca atau rusak.');
        };
        img.src = dataUrl;
      };
      reader.onerror = function () {
        showError('Berkas gambar tidak dapat dibaca atau rusak.');
      };
      reader.readAsDataURL(file);
    });

    form.addEventListener('xyz:spec-changed', function () {
      if (cachedImage) {
        evaluateCachedImage();
      }
    });

    if (ackCheckbox) {
      ackCheckbox.addEventListener('change', function () {
        if (ackCheckbox.checked && ackError) {
          ackError.textContent = '';
          ackError.classList.add('is-hidden');
        }
      });
    }

    form.addEventListener('submit', function (event) {
      if (hasInvalidFile || !desainInput.files || desainInput.files.length === 0) {
        event.preventDefault();
        if (!hasInvalidFile) {
          showError('File desain wajib diunggah (JPG, JPEG, PNG, atau PDF maksimal 15 MB).');
        }
        desainInput.focus();
        return;
      }

      if (currentRequiresAck && ackCheckbox && !ackCheckbox.checked) {
        event.preventDefault();
        if (ackError) {
          ackError.textContent =
            'Centang persetujuan peringatan kualitas file atau ganti file desain terlebih dahulu.';
          ackError.classList.remove('is-hidden');
        }
        ackCheckbox.focus();
      }
    });
  }

  if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', initPreflight);
    } else {
      initPreflight();
    }
  }

  return {
    MAX_FILE_BYTES: MAX_FILE_BYTES,
    PDF_MESSAGE: PDF_MESSAGE,
    validateFileMeta: validateFileMeta,
    evaluatePdfPreflight: evaluatePdfPreflight,
    evaluateImageMetrics: evaluateImageMetrics,
    initPreflight: initPreflight,
  };
});
