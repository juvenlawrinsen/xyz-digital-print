<?php
declare(strict_types=1);

const MAX_UPLOAD_BYTES = 15728640; // 15 MB

const UPLOAD_RULES = [
    'desain' => [
        'dir' => 'desain',
        'extensions' => ['jpg', 'jpeg', 'png', 'pdf'],
        'mimes' => [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'application/pdf' => 'pdf',
        ],
    ],
    'proof' => [
        'dir' => 'proof',
        'extensions' => ['jpg', 'jpeg', 'png', 'pdf'],
        'mimes' => [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'application/pdf' => 'pdf',
        ],
    ],
    'bukti' => [
        'dir' => 'bukti',
        'extensions' => ['jpg', 'jpeg', 'png'],
        'mimes' => [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
        ],
    ],
];

function validateUploadedFile(
    ?array $file,
    string $kind,
    bool $required = true,
    bool $requireIsUploadedFile = true
): array {
    if (!isset(UPLOAD_RULES[$kind])) {
        return ['ok' => false, 'error' => 'Jenis unggahan tidak dikenali.'];
    }

    if ($file === null || !isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        if ($required) {
            return ['ok' => false, 'error' => 'Berkas wajib diunggah.'];
        }
        return ['ok' => true, 'present' => false];
    }

    $errCode = (int) $file['error'];
    if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'error' => 'Ukuran berkas maksimal 15 MB.'];
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Gagal mengunggah berkas. Silakan coba lagi.'];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_file($tmpPath)) {
        return ['ok' => false, 'error' => 'Berkas sementara tidak ditemukan.'];
    }
    if ($requireIsUploadedFile && !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'Sumber unggahan berkas tidak valid.'];
    }

    $size = @filesize($tmpPath);
    if ($size === false || $size <= 0) {
        return ['ok' => false, 'error' => 'Berkas kosong atau tidak dapat dibaca.'];
    }
    if ($size > MAX_UPLOAD_BYTES) {
        return ['ok' => false, 'error' => 'Ukuran berkas maksimal 15 MB.'];
    }

    $rule = UPLOAD_RULES[$kind];
    $origName = (string) ($file['name'] ?? '');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if ($ext === '' || !in_array($ext, $rule['extensions'], true)) {
        $allowedLabel = strtoupper(implode(', ', array_unique(array_map(
            static fn(string $e): string => $e === 'jpeg' ? 'JPG' : $e,
            $rule['extensions']
        ))));
        return ['ok' => false, 'error' => "Format berkas tidak didukung. Gunakan {$allowedLabel}."];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $realMime = $finfo->file($tmpPath);
    if (!is_string($realMime) || !isset($rule['mimes'][$realMime])) {
        return ['ok' => false, 'error' => 'Tipe MIME berkas tidak valid atau tidak sesuai format yang diizinkan.'];
    }

    $canonicalExt = $rule['mimes'][$realMime];
    $extMatchesMime = ($canonicalExt === 'jpg' && ($ext === 'jpg' || $ext === 'jpeg'))
        || ($canonicalExt === $ext);
    if (!$extMatchesMime) {
        return ['ok' => false, 'error' => 'Ekstensi berkas tidak cocok dengan isi berkas sebenarnya.'];
    }

    if ($realMime === 'application/pdf') {
        $header = @file_get_contents($tmpPath, false, null, 0, 5);
        if (!is_string($header) || $header !== '%PDF-') {
            return ['ok' => false, 'error' => 'Berkas PDF tidak valid atau rusak.'];
        }
    } else {
        $imgInfo = @getimagesize($tmpPath);
        if ($imgInfo === false || $imgInfo[0] <= 0 || $imgInfo[1] <= 0) {
            return ['ok' => false, 'error' => 'Berkas gambar rusak atau bukan gambar JPG/PNG yang valid.'];
        }
        $expectedImgType = $realMime === 'image/jpeg' ? IMAGETYPE_JPEG : IMAGETYPE_PNG;
        if ((int) $imgInfo[2] !== $expectedImgType) {
            return ['ok' => false, 'error' => 'Isi gambar tidak sesuai dengan format JPG/PNG yang dideklarasikan.'];
        }
    }

    return [
        'ok' => true,
        'present' => true,
        'tmp_path' => $tmpPath,
        'mime' => $realMime,
        'ext' => $canonicalExt,
        'size' => $size,
    ];
}

function buildStoredFilename(string $kind, string $kodePesanan, string $ext): string
{
    $kodeClean = preg_replace('/[^A-Za-z0-9]/', '', $kodePesanan) ?: 'ORDER';
    $ts = time();
    $rand = bin2hex(random_bytes(4));
    return "{$kind}_{$kodeClean}_{$ts}_{$rand}.{$ext}";
}

function getUploadDirectory(string $kind): string
{
    if (!isset(UPLOAD_RULES[$kind])) {
        throw new InvalidArgumentException('Invalid upload kind');
    }
    $dir = dirname(__DIR__) . '/uploads/' . UPLOAD_RULES[$kind]['dir'];
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    return $dir;
}

function storeValidatedUpload(
    array $validated,
    string $kind,
    string $kodePesanan,
    bool $useMoveUploadedFile = true,
    ?string $targetFilename = null
): string {
    $filename = $targetFilename ?? buildStoredFilename($kind, $kodePesanan, (string) $validated['ext']);
    $dir = getUploadDirectory($kind);
    $destPath = $dir . '/' . $filename;
    $tmpPath = (string) $validated['tmp_path'];

    $moved = $useMoveUploadedFile
        ? @move_uploaded_file($tmpPath, $destPath)
        : @rename($tmpPath, $destPath);

    if (!$moved) {
        throw new RuntimeException('Gagal menyimpan berkas unggahan ke server.');
    }
    @chmod($destPath, 0640);
    return $filename;
}

function deleteStoredUpload(string $kind, ?string $filename): void
{
    if (!is_string($filename) || $filename === '') {
        return;
    }
    $safeName = basename($filename);
    if ($safeName !== $filename || str_contains($safeName, '..')) {
        return;
    }
    $dir = realpath(getUploadDirectory($kind));
    if ($dir === false) {
        return;
    }
    $target = $dir . '/' . $safeName;
    if (is_file($target)) {
        @unlink($target);
    }
}
