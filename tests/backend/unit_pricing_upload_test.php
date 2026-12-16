<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';

function assertTrue(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException("Assertion failed: {$msg}");
    }
}

function assertSameVal(mixed $expected, mixed $actual, string $msg): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            sprintf(
                "Assertion failed (%s): expected %s, got %s",
                $msg,
                var_export($expected, true),
                var_export($actual, true)
            )
        );
    }
}

function makeTempPng(int $w, int $h): string
{
    $path = tempnam(sys_get_temp_dir(), 'xyz_png_');
    $im = imagecreatetruecolor($w, $h);
    $bg = imagecolorallocate($im, 240, 240, 240);
    imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, $bg);
    imagepng($im, $path);
    imagedestroy($im);
    return $path;
}

function makeTempJpg(int $w, int $h): string
{
    $path = tempnam(sys_get_temp_dir(), 'xyz_jpg_');
    $im = imagecreatetruecolor($w, $h);
    $bg = imagecolorallocate($im, 200, 220, 240);
    imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, $bg);
    imagejpeg($im, $path, 85);
    imagedestroy($im);
    return $path;
}

$tempFiles = [];
try {
    // 1. Verify all 6 testVectors from contracts/pricing-preflight.json
    $contractPath = dirname(__DIR__, 2) . '/contracts/pricing-preflight.json';
    if (!is_file($contractPath)) {
        $contractPath = dirname(__DIR__, 4) . '/contracts/pricing-preflight.json';
    }
    $contract = json_decode((string) file_get_contents($contractPath), true, 512, JSON_THROW_ON_ERROR);
    assertTrue(count($contract['testVectors']) === 6, '6 testVectors present');

    foreach ($contract['testVectors'] as $vec) {
        $product = [
            'kategori' => $vec['kategori'],
            'harga_dasar' => $vec['harga_dasar'],
            'minimal_order' => 1,
        ];
        $res = calculateOrderPricing($product, $vec);
        assertTrue($res['ok'] === true, "vector {$vec['name']} ok");
        assertSameVal((int) $vec['expected']['subtotal'], $res['subtotal'], "vector {$vec['name']} subtotal");
        if ($vec['kategori'] === 'dimensi') {
            assertSameVal((bool) $vec['expected']['min_area_applied'], $res['min_area_applied'], "vector {$vec['name']} min_area_applied");
            assertSameVal((float) $vec['expected']['area_billable'], (float) $res['area_billable'], "vector {$vec['name']} area_billable");
        } else {
            assertSameVal((float) $vec['expected']['discount_rate'], (float) $res['discount_rate'], "vector {$vec['name']} discount_rate");
        }
    }

    // 2. Invalid pricing inputs
    $badMinOrder = calculateOrderPricing(
        ['kategori' => 'merchandise_po', 'harga_dasar' => 15000, 'minimal_order' => 20],
        ['jumlah' => '19', 'opsi_finishing' => 'Standar']
    );
    assertSameVal(false, $badMinOrder['ok'], 'reject jumlah < minimal_order');

    $badDecimalQty = calculateOrderPricing(
        ['kategori' => 'dimensi', 'harga_dasar' => 25000, 'minimal_order' => 1],
        ['panjang_cm' => '100', 'lebar_cm' => '100', 'jumlah' => '1.5', 'opsi_finishing' => 'Tanpa Finishing']
    );
    assertSameVal(false, $badDecimalQty['ok'], 'reject decimal jumlah');

    $badFinishing = calculateOrderPricing(
        ['kategori' => 'dimensi', 'harga_dasar' => 25000, 'minimal_order' => 1],
        ['panjang_cm' => '100', 'lebar_cm' => '100', 'jumlah' => '1', 'opsi_finishing' => 'Gratis']
    );
    assertSameVal(false, $badFinishing['ok'], 'reject unknown finishing');

    // 3. Preflight checks
    $lowDpiPng = makeTempPng(300, 200);
    $tempFiles[] = $lowDpiPng;
    $pfLow = evaluateDesignPreflight('dimensi', 'image/png', $lowDpiPng, 300.0, 100.0);
    assertSameVal('PERINGATAN', $pfLow['status'], 'low DPI triggers PERINGATAN');
    assertSameVal(true, $pfLow['requires_ack'], 'low DPI requires ack');

    $goodPortraitPng = makeTempPng(1000, 3000);
    $tempFiles[] = $goodPortraitPng;
    // 300x100cm -> 118.11 x 39.37 in -> 1000/118.11 = 8.46 DPI (still low DPI), test high-res orientation-agnostic:
    $hiResPortrait = makeTempPng(3000, 9000);
    $tempFiles[] = $hiResPortrait;
    // Wait: 3000 / (300/2.54) = 25.4 DPI; use 100x30cm (39.37 x 11.81 in) -> 3000/39.37 = 76.2 DPI, 9000/11.81 = 762 DPI, ratio 3:1 vs 10:3 (delta 10%)
    $pfRatioOk = evaluateDesignPreflight('dimensi', 'image/png', $hiResPortrait, 100.0, 33.33);
    assertSameVal('OK', $pfRatioOk['status'], 'orientation-agnostic ratio + >=72 DPI passes');
    assertSameVal(false, $pfRatioOk['requires_ack'], 'passing preflight does not require ack');

    $smallMerch = makeTempPng(600, 900);
    $tempFiles[] = $smallMerch;
    $pfMerchWarn = evaluateDesignPreflight('merchandise_po', 'image/png', $smallMerch);
    assertSameVal('PERINGATAN', $pfMerchWarn['status'], 'merchandise <800px warns');

    $okMerch = makeTempPng(800, 800);
    $tempFiles[] = $okMerch;
    $pfMerchOk = evaluateDesignPreflight('merchandise_po', 'image/png', $okMerch);
    assertSameVal('OK', $pfMerchOk['status'], 'merchandise >=800px passes');

    $pfPdf = evaluateDesignPreflight('dimensi', 'application/pdf', $okMerch, 300.0, 100.0);
    assertSameVal('OK', $pfPdf['status'], 'PDF passes preflight');

    // 4. Upload validation (MIME spoofing, corrupt image, PDF header, size)
    $validJpg = makeTempJpg(100, 100);
    $tempFiles[] = $validJpg;
    $upJpg = validateUploadedFile(
        ['name' => 'desain.jpeg', 'tmp_name' => $validJpg, 'error' => UPLOAD_ERR_OK, 'size' => filesize($validJpg)],
        'desain',
        true,
        false
    );
    assertSameVal(true, $upJpg['ok'], 'valid JPEG accepted');
    assertSameVal('jpg', $upJpg['ext'], 'canonical jpg ext');

    $spoofPhp = tempnam(sys_get_temp_dir(), 'xyz_php_');
    $tempFiles[] = $spoofPhp;
    file_put_contents($spoofPhp, "<?php echo 'pwn'; ?>");
    $upSpoof = validateUploadedFile(
        ['name' => 'shell.php.jpg', 'tmp_name' => $spoofPhp, 'error' => UPLOAD_ERR_OK, 'size' => filesize($spoofPhp)],
        'desain',
        true,
        false
    );
    assertSameVal(false, $upSpoof['ok'], 'PHP payload disguised as .jpg rejected');

    $pngAsJpg = validateUploadedFile(
        ['name' => 'fake.jpg', 'tmp_name' => $okMerch, 'error' => UPLOAD_ERR_OK, 'size' => filesize($okMerch)],
        'desain',
        true,
        false
    );
    assertSameVal(false, $pngAsJpg['ok'], 'PNG bytes with .jpg extension rejected');

    $fakePdf = tempnam(sys_get_temp_dir(), 'xyz_pdf_');
    $tempFiles[] = $fakePdf;
    file_put_contents($fakePdf, 'NOT A PDF');
    $upFakePdf = validateUploadedFile(
        ['name' => 'doc.pdf', 'tmp_name' => $fakePdf, 'error' => UPLOAD_ERR_OK, 'size' => filesize($fakePdf)],
        'desain',
        true,
        false
    );
    assertSameVal(false, $upFakePdf['ok'], 'non-PDF bytes with .pdf extension rejected');

    $validPdf = tempnam(sys_get_temp_dir(), 'xyz_vpdf_');
    $tempFiles[] = $validPdf;
    file_put_contents($validPdf, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");
    $upValidPdf = validateUploadedFile(
        ['name' => 'vector.pdf', 'tmp_name' => $validPdf, 'error' => UPLOAD_ERR_OK, 'size' => filesize($validPdf)],
        'desain',
        true,
        false
    );
    assertSameVal(true, $upValidPdf['ok'], 'valid PDF accepted for desain');

    $pdfAsBukti = validateUploadedFile(
        ['name' => 'bukti.pdf', 'tmp_name' => $validPdf, 'error' => UPLOAD_ERR_OK, 'size' => filesize($validPdf)],
        'bukti',
        true,
        false
    );
    assertSameVal(false, $pdfAsBukti['ok'], 'PDF rejected for bukti_bayar');

    $oversized = validateUploadedFile(
        ['name' => 'big.png', 'tmp_name' => $okMerch, 'error' => UPLOAD_ERR_FORM_SIZE, 'size' => 16000000],
        'desain',
        true,
        false
    );
    assertSameVal(false, $oversized['ok'], 'oversized upload rejected');

    // 5. return_to allowlist
    assertSameVal('pesan.php?id=2', sanitizeReturnTo('/pesan.php?id=2'), 'allow local pesan.php');
    assertSameVal('lacak.php?kode=XYZ-202611-001', sanitizeReturnTo('lacak.php?kode=XYZ-202611-001'), 'allow local lacak.php');
    assertSameVal('', sanitizeReturnTo('https://evil.example/phish'), 'reject external URL');
    assertSameVal('', sanitizeReturnTo('//evil.example/phish'), 'reject protocol-relative URL');
    assertSameVal('', sanitizeReturnTo('admin/index.php'), 'reject non-allowlisted path');

    echo "UNIT_TESTS_PASS: pricing (6/6 vectors), preflight, upload validation, return_to allowlist\n";
} finally {
    foreach ($tempFiles as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
}
