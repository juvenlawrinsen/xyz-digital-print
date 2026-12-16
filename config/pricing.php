<?php
declare(strict_types=1);

const DIMENSI_FINISHING_OPTIONS = [
    'Tanpa Finishing' => ['type' => 'flat_per_sheet', 'amount' => 0],
    'Mata Ayam (4 Sudut)' => ['type' => 'flat_per_sheet', 'amount' => 5000],
    'Lipat Pinggir & Lem' => ['type' => 'flat_per_sheet', 'amount' => 7500],
    'Laminasi Glossy / Doff' => ['type' => 'per_m2_billable', 'amount' => 15000],
];

const MERCHANDISE_FINISHING_OPTIONS = [
    'Standar' => ['type' => 'flat_per_pcs', 'amount' => 0],
    'Kemasan Plastik/Box Satuan' => ['type' => 'flat_per_pcs', 'amount' => 2500],
    'Cetak 2 Sisi / Express Coating' => ['type' => 'flat_per_pcs', 'amount' => 4000],
];

const PRODUCTION_STAGES = [
    'validasi',
    'proofing',
    'cetak',
    'finishing',
    'siap_diambil',
];

const PAYMENT_STATUSES = [
    'menunggu',
    'lunas',
    'ditolak',
];

function parseStrictPositiveInt(mixed $raw): ?int
{
    if (is_int($raw)) {
        return $raw > 0 ? $raw : null;
    }
    if (!is_string($raw)) {
        return null;
    }
    $trimmed = trim($raw);
    if ($trimmed === '' || !ctype_digit($trimmed)) {
        return null;
    }
    $val = (int) $trimmed;
    return $val > 0 ? $val : null;
}

function parseStrictPositiveFloat(mixed $raw): ?float
{
    if (is_int($raw) || is_float($raw)) {
        return is_finite((float) $raw) && (float) $raw > 0 ? (float) $raw : null;
    }
    if (!is_string($raw)) {
        return null;
    }
    $trimmed = trim($raw);
    if ($trimmed === '' || !preg_match('/^[0-9]+(\.[0-9]+)?$/', $trimmed)) {
        return null;
    }
    $val = (float) $trimmed;
    return is_finite($val) && $val > 0 ? $val : null;
}

function getMerchandiseDiscountRate(int $jumlah): float
{
    if ($jumlah >= 100) {
        return 0.18;
    }
    if ($jumlah >= 50) {
        return 0.10;
    }
    return 0.0;
}

function calculateOrderPricing(array $product, array $input): array
{
    $kategori = (string) ($product['kategori'] ?? '');
    $hargaDasar = (float) ($product['harga_dasar'] ?? 0);
    $minimalOrder = max(1, (int) ($product['minimal_order'] ?? 1));
    $errors = [];

    $jumlah = parseStrictPositiveInt($input['jumlah'] ?? null);
    if ($jumlah === null) {
        $errors['jumlah'] = 'Jumlah pesanan harus berupa bilangan bulat positif.';
    } elseif ($jumlah < $minimalOrder) {
        $errors['jumlah'] = "Jumlah minimal order untuk produk ini adalah {$minimalOrder}.";
    } elseif ($jumlah > 100000) {
        $errors['jumlah'] = 'Jumlah pesanan maksimal 100.000.';
    }

    $opsiFinishing = trim((string) ($input['opsi_finishing'] ?? ''));

    if ($kategori === 'dimensi') {
        $panjangCm = parseStrictPositiveFloat($input['panjang_cm'] ?? null);
        $lebarCm = parseStrictPositiveFloat($input['lebar_cm'] ?? null);

        if ($panjangCm === null || $panjangCm < 1 || $panjangCm > 100000) {
            $errors['panjang_cm'] = 'Panjang (cm) harus antara 1 sampai 100.000 cm.';
        }
        if ($lebarCm === null || $lebarCm < 1 || $lebarCm > 100000) {
            $errors['lebar_cm'] = 'Lebar (cm) harus antara 1 sampai 100.000 cm.';
        }
        if (!array_key_exists($opsiFinishing, DIMENSI_FINISHING_OPTIONS)) {
            $errors['opsi_finishing'] = 'Pilih opsi finishing dimensi yang valid.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $areaRaw = ($panjangCm * $lebarCm) / 10000.0;
        $areaBillable = max(1.0, $areaRaw);
        $finishingRule = DIMENSI_FINISHING_OPTIONS[$opsiFinishing];
        $finishingPerSheet = $finishingRule['type'] === 'per_m2_billable'
            ? $finishingRule['amount'] * $areaBillable
            : (float) $finishingRule['amount'];

        $subtotal = (int) round(
            ($areaBillable * $hargaDasar + $finishingPerSheet) * $jumlah,
            0,
            PHP_ROUND_HALF_UP
        );

        return [
            'ok' => true,
            'kategori' => 'dimensi',
            'panjang_cm' => round($panjangCm, 2),
            'lebar_cm' => round($lebarCm, 2),
            'jumlah' => $jumlah,
            'opsi_finishing' => $opsiFinishing,
            'area_raw' => $areaRaw,
            'area_billable' => $areaBillable,
            'min_area_applied' => $areaRaw < 1.0,
            'finishing_per_sheet' => $finishingPerSheet,
            'subtotal' => $subtotal,
        ];
    }

    if ($kategori === 'merchandise_po') {
        if (!array_key_exists($opsiFinishing, MERCHANDISE_FINISHING_OPTIONS)) {
            $errors['opsi_finishing'] = 'Pilih opsi finishing merchandise yang valid.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $discountRate = getMerchandiseDiscountRate($jumlah);
        $finishingPerPcs = (float) MERCHANDISE_FINISHING_OPTIONS[$opsiFinishing]['amount'];
        $subtotal = (int) round(
            ($hargaDasar * (1.0 - $discountRate) + $finishingPerPcs) * $jumlah,
            0,
            PHP_ROUND_HALF_UP
        );

        return [
            'ok' => true,
            'kategori' => 'merchandise_po',
            'panjang_cm' => null,
            'lebar_cm' => null,
            'jumlah' => $jumlah,
            'opsi_finishing' => $opsiFinishing,
            'discount_rate' => $discountRate,
            'finishing_per_pcs' => $finishingPerPcs,
            'subtotal' => $subtotal,
        ];
    }

    return [
        'ok' => false,
        'errors' => ['id_produk' => 'Kategori produk tidak dikenali.'],
    ];
}

function evaluateDesignPreflight(
    string $kategori,
    string $mimeType,
    string $filePath,
    ?float $panjangCm = null,
    ?float $lebarCm = null
): array {
    if ($mimeType === 'application/pdf') {
        return [
            'status' => 'OK',
            'requires_ack' => false,
            'catatan' => 'Format PDF Vektor/Dokumen diterima (ukuran valid, akan diverifikasi operator)',
        ];
    }

    $imgInfo = @getimagesize($filePath);
    if ($imgInfo === false || $imgInfo[0] <= 0 || $imgInfo[1] <= 0) {
        return [
            'status' => 'ERROR',
            'requires_ack' => false,
            'catatan' => 'Berkas gambar tidak dapat dibaca atau rusak.',
        ];
    }

    $wPx = (int) $imgInfo[0];
    $hPx = (int) $imgInfo[1];

    if ($kategori === 'dimensi' && $panjangCm !== null && $lebarCm !== null && $panjangCm > 0 && $lebarCm > 0) {
        $dpiX = $wPx / ($panjangCm / 2.54);
        $dpiY = $hPx / ($lebarCm / 2.54);
        $dpiEffective = min($dpiX, $dpiY);
        $dpiRounded = (int) round($dpiEffective, 0, PHP_ROUND_HALF_UP);

        $rFile = max($wPx, $hPx) / min($wPx, $hPx);
        $rPrint = max($panjangCm, $lebarCm) / min($panjangCm, $lebarCm);
        $deltaR = abs($rFile - $rPrint) / $rPrint * 100.0;

        $lowDpi = $dpiEffective < 72.0;
        $badRatio = $deltaR > 10.0;

        if ($lowDpi || $badRatio) {
            $reasons = [];
            if ($lowDpi) {
                $reasons[] = "~{$dpiRounded} DPI (Rendah)";
            } else {
                $reasons[] = "~{$dpiRounded} DPI";
            }
            if ($badRatio) {
                $reasons[] = 'Rasio selisih ' . number_format($deltaR, 1, '.', '') . '%';
            } else {
                $reasons[] = 'Rasio cocok';
            }
            $summary = "PERINGATAN | {$wPx}x{$hPx}px | " . implode(' | ', $reasons);
            return [
                'status' => 'PERINGATAN',
                'requires_ack' => true,
                'catatan' => mb_substr($summary, 0, 255, 'UTF-8'),
            ];
        }

        $summary = "OK | {$wPx}x{$hPx}px | ~{$dpiRounded} DPI | Rasio cocok";
        return [
            'status' => 'OK',
            'requires_ack' => false,
            'catatan' => mb_substr($summary, 0, 255, 'UTF-8'),
        ];
    }

    if ($wPx < 800 || $hPx < 800) {
        $summary = "PERINGATAN | {$wPx}x{$hPx}px | Resolusi di bawah 800x800px";
        return [
            'status' => 'PERINGATAN',
            'requires_ack' => true,
            'catatan' => mb_substr($summary, 0, 255, 'UTF-8'),
        ];
    }

    $summary = "OK | {$wPx}x{$hPx}px | Resolusi memadai";
    return [
        'status' => 'OK',
        'requires_ack' => false,
        'catatan' => mb_substr($summary, 0, 255, 'UTF-8'),
    ];
}
