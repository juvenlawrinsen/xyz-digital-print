import { describe, it } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const rootDir = path.resolve(__dirname, '../..');
const require = createRequire(import.meta.url);

const contractPath = fs.existsSync(path.join(rootDir, 'contracts/pricing-preflight.json'))
  ? path.join(rootDir, 'contracts/pricing-preflight.json')
  : path.resolve(rootDir, '../../contracts/pricing-preflight.json');

const contract = JSON.parse(fs.readFileSync(contractPath, 'utf8'));

const calculator = require(path.join(rootDir, 'assets/js/calculator.js'));
const preflight = require(path.join(rootDir, 'assets/js/preflight.js'));

describe('calculator.js parity against contracts/pricing-preflight.json', () => {
  it('matches all 6 contract testVectors exactly', () => {
    for (const vec of contract.testVectors) {
      const result = calculator.calculatePricing({
        kategori: vec.kategori,
        hargaDasar: vec.harga_dasar,
        minimalOrder: 1,
        panjangCm: vec.panjang_cm ?? null,
        lebarCm: vec.lebar_cm ?? null,
        jumlah: vec.jumlah,
        opsiFinishing: vec.opsi_finishing,
      });

      assert.equal(result.ok, true, `Vector ${vec.name} failed`);
      assert.equal(result.subtotal, vec.expected.subtotal, `Subtotal mismatch on ${vec.name}`);

      if (vec.kategori === 'dimensi') {
        assert.equal(result.areaRaw, vec.expected.area_raw, `areaRaw mismatch on ${vec.name}`);
        assert.equal(result.areaBillable, vec.expected.area_billable, `areaBillable mismatch on ${vec.name}`);
        assert.equal(result.minAreaApplied, vec.expected.min_area_applied, `minAreaApplied mismatch on ${vec.name}`);
        assert.equal(result.finishingPerUnit, vec.expected.finishing_per_sheet, `finishing mismatch on ${vec.name}`);
      } else {
        assert.equal(result.discountRate, vec.expected.discount_rate, `discountRate mismatch on ${vec.name}`);
        assert.equal(result.finishingPerUnit, vec.expected.finishing_per_pcs, `finishing mismatch on ${vec.name}`);
      }
    }
  });

  it('rejects invalid dimensions, below-minimal-order quantity, and unknown finishing', () => {
    const badDim = calculator.calculatePricing({
      kategori: 'dimensi',
      hargaDasar: 25000,
      minimalOrder: 1,
      panjangCm: 0,
      lebarCm: 100,
      jumlah: 1,
      opsiFinishing: 'Tanpa Finishing',
    });
    assert.equal(badDim.ok, false);

    const badMin = calculator.calculatePricing({
      kategori: 'merchandise_po',
      hargaDasar: 15000,
      minimalOrder: 20,
      jumlah: 19,
      opsiFinishing: 'Standar',
    });
    assert.equal(badMin.ok, false);

    const badFinish = calculator.calculatePricing({
      kategori: 'dimensi',
      hargaDasar: 25000,
      minimalOrder: 1,
      panjangCm: 100,
      lebarCm: 100,
      jumlah: 1,
      opsiFinishing: 'Finishing Palsu',
    });
    assert.equal(badFinish.ok, false);
  });
});

describe('preflight.js validation & DPI/aspect-ratio rules (AC-7)', () => {
  it('rejects disallowed extensions, disallowed MIME types, and files > 15 MB', () => {
    const exeCheck = preflight.validateFileMeta({ name: 'virus.exe', type: 'application/x-msdownload', size: 1024 }, 'desain');
    assert.equal(exeCheck.ok, false);

    const docxCheck = preflight.validateFileMeta({ name: 'brief.docx', type: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', size: 1024 }, 'desain');
    assert.equal(docxCheck.ok, false);

    const svgCheck = preflight.validateFileMeta({ name: 'vector.svg', type: 'image/svg+xml', size: 1024 }, 'desain');
    assert.equal(svgCheck.ok, false);

    const bigCheck = preflight.validateFileMeta({ name: 'huge.png', type: 'image/png', size: 15728641 }, 'desain');
    assert.equal(bigCheck.ok, false);

    const pdfBukti = preflight.validateFileMeta({ name: 'struk.pdf', type: 'application/pdf', size: 1024 }, 'bukti');
    assert.equal(pdfBukti.ok, false);
  });

  it('accepts valid PDF <= 15 MB with exact contract message', () => {
    const pdfCheck = preflight.validateFileMeta({ name: 'desain.pdf', type: 'application/pdf', size: 204800 }, 'desain');
    assert.equal(pdfCheck.ok, true);
    assert.equal(pdfCheck.isPdf, true);

    const pdfEval = preflight.evaluatePdfPreflight();
    assert.equal(pdfEval.status, 'OK');
    assert.equal(pdfEval.requiresAck, false);
    assert.equal(pdfEval.catatan, contract.preflight.pdfMessage);
  });

  it('flags low DPI and aspect ratio mismatch on dimensi products and passes high-res matching ratio', () => {
    // 300x200px for 300x100cm -> ~2.5 DPI (low) and ratio 1.5 vs 3.0 (50% delta)
    const lowRes = preflight.evaluateImageMetrics({
      kategori: 'dimensi',
      widthPx: 300,
      heightPx: 200,
      panjangCm: 300,
      lebarCm: 100,
    });
    assert.equal(lowRes.status, 'PERINGATAN');
    assert.equal(lowRes.requiresAck, true);
    assert.match(lowRes.catatan, /DPI \(Rendah\)/);
    assert.match(lowRes.catatan, /Rasio selisih/);

    // 9000x3000px for 300x100cm -> ~76 DPI, ratio 3.0 vs 3.0 (0% delta) -> OK
    const goodDim = preflight.evaluateImageMetrics({
      kategori: 'dimensi',
      widthPx: 9000,
      heightPx: 3000,
      panjangCm: 300,
      lebarCm: 100,
    });
    assert.equal(goodDim.status, 'OK');
    assert.equal(goodDim.requiresAck, false);
    assert.match(goodDim.catatan, /^OK \| 9000x3000px \| ~76 DPI \| Rasio cocok$/);

    // Orientation-agnostic aspect ratio: portrait 3000x9000px for landscape 300x100cm -> Rasio cocok (delta 0%)
    const rotatedRatio = preflight.evaluateImageMetrics({
      kategori: 'dimensi',
      widthPx: 3000,
      heightPx: 9000,
      panjangCm: 300,
      lebarCm: 100,
    });
    assert.match(rotatedRatio.catatan, /Rasio cocok/);

    // Portrait 3000x9000px for portrait 100x300cm -> ~76 DPI and Rasio cocok -> OK
    const portraitOk = preflight.evaluateImageMetrics({
      kategori: 'dimensi',
      widthPx: 3000,
      heightPx: 9000,
      panjangCm: 100,
      lebarCm: 300,
    });
    assert.equal(portraitOk.status, 'OK');
    assert.equal(portraitOk.requiresAck, false);
  });

  it('enforces 800x800px minimum on merchandise_po products', () => {
    const smallMerch = preflight.evaluateImageMetrics({
      kategori: 'merchandise_po',
      widthPx: 799,
      heightPx: 900,
    });
    assert.equal(smallMerch.status, 'PERINGATAN');
    assert.equal(smallMerch.requiresAck, true);

    const okMerch = preflight.evaluateImageMetrics({
      kategori: 'merchandise_po',
      widthPx: 800,
      heightPx: 800,
    });
    assert.equal(okMerch.status, 'OK');
    assert.equal(okMerch.requiresAck, false);
  });
});
