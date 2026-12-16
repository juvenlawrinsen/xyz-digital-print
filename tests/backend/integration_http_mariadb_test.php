<?php
declare(strict_types=1);

function assertCond(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException("Integration assertion failed: {$msg}");
    }
}

function findFreePort(): int
{
    $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($sock === false) {
        throw new RuntimeException("Failed to allocate port: {$errstr}");
    }
    $name = stream_socket_get_name($sock, false);
    fclose($sock);
    $parts = explode(':', (string) $name);
    return (int) end($parts);
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if ($items === false) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            rrmdir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

function httpReq(
    string $baseUrl,
    string $method,
    string $path,
    string $cookieFile,
    array $fields = [],
    array $files = []
): array {
    $ch = curl_init($baseUrl . $path);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($files !== []) {
            $postData = $fields;
            foreach ($files as $field => [$filePath, $mime, $name]) {
                $postData[$field] = new CURLFile($filePath, $mime, $name);
            }
            curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
        } else {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
        }
    }

    $raw = curl_exec($ch);
    if ($raw === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException("cURL error on {$method} {$path}: {$err}");
    }

    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $rawHeaders = substr($raw, 0, $headerSize);
    $body = substr($raw, $headerSize);
    $headers = [];
    foreach (explode("\r\n", $rawHeaders) as $line) {
        $pos = strpos($line, ':');
        if ($pos !== false) {
            $k = strtolower(trim(substr($line, 0, $pos)));
            $v = trim(substr($line, $pos + 1));
            $headers[$k] = $v;
        }
    }

    $json = json_decode($body, true);
    return [
        'status' => $status,
        'headers' => $headers,
        'body' => $body,
        'json' => is_array($json) ? $json : null,
    ];
}

function rawHttpGetStatus(int $port, string $rawTarget): int
{
    $fp = @stream_socket_client("tcp://127.0.0.1:{$port}", $errno, $errstr, 5);
    if ($fp === false) {
        throw new RuntimeException("Raw socket connect failed: {$errstr}");
    }
    fwrite($fp, "GET {$rawTarget} HTTP/1.1\r\nHost: 127.0.0.1:{$port}\r\nConnection: close\r\n\r\n");
    $line = fgets($fp);
    fclose($fp);
    if (!is_string($line) || preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m) !== 1) {
        throw new RuntimeException("Unexpected HTTP status line for {$rawTarget}: " . var_export($line, true));
    }
    return (int) $m[1];
}

function createStubViews(string $viewsDir): void
{
    mkdir($viewsDir . '/admin', 0755, true);
    $stub = <<<'PHP'
<?php
header('Content-Type: application/json; charset=UTF-8');
$payload = [
    'view' => basename(__FILE__),
    'csrf_token' => csrfToken(),
    'current_user' => currentUser(),
    'flash' => flashGet(),
    'data' => get_defined_vars(),
];
unset($payload['data']['payload'], $payload['data']['viewFile'], $payload['data']['viewsDir'], $payload['data']['viewRelPath'], $payload['data']['viewData']);
echo json_encode($payload, JSON_UNESCAPED_UNICODE);
PHP;

    $files = [
        'home.php',
        'login.php',
        'register.php',
        'pesan.php',
        'lacak.php',
        'nota.php',
        'pesanan_saya.php',
        'admin/dashboard.php',
        'admin/detail_pesanan.php',
        'admin/produk.php',
    ];
    foreach ($files as $rel) {
        file_put_contents($viewsDir . '/' . $rel, $stub);
    }
}

function makePngFile(string $path, int $w, int $h): void
{
    $im = imagecreatetruecolor($w, $h);
    $bg = imagecolorallocate($im, 245, 247, 250);
    imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, $bg);
    imagepng($im, $path);
    imagedestroy($im);
}

$rootDir = dirname(__DIR__, 2);
$tmpBase = sys_get_temp_dir() . '/xyz_backend_int_' . bin2hex(random_bytes(4));
mkdir($tmpBase, 0700, true);

$dbDataDir = $tmpBase . '/mariadb_data';
$dbSocket = $tmpBase . '/mariadb.sock';
$dbPidFile = $tmpBase . '/mariadb.pid';
$dbLogFile = $tmpBase . '/mariadb.log';
$dbPort = findFreePort();
$httpPort = findFreePort();
$viewsDir = $tmpBase . '/views';
$fixturesDir = $tmpBase . '/fixtures';
mkdir($dbDataDir, 0700, true);
mkdir($fixturesDir, 0700, true);
createStubViews($viewsDir);

$dbProc = null;
$phpProc = null;
$createdUploads = [];

try {
    // 1. Initialize and start isolated user-space MariaDB 11.8.8
    $installCmd = sprintf(
        'mariadb-install-db --no-defaults --datadir=%s --auth-root-authentication-method=normal > %s 2>&1',
        escapeshellarg($dbDataDir),
        escapeshellarg($tmpBase . '/install.log')
    );
    exec($installCmd, $out, $rc);
    assertCond($rc === 0, 'mariadb-install-db succeeded');

    $dbCmd = sprintf(
        'exec /usr/sbin/mariadbd --no-defaults --datadir=%s --socket=%s --port=%d --bind-address=127.0.0.1 --pid-file=%s --log-error=%s',
        escapeshellarg($dbDataDir),
        escapeshellarg($dbSocket),
        $dbPort,
        escapeshellarg($dbPidFile),
        escapeshellarg($dbLogFile)
    );
    $dbProc = proc_open($dbCmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $dbPipes);
    assertCond(is_resource($dbProc), 'mariadbd started');

    $pdo = null;
    for ($i = 0; $i < 50; $i++) {
        try {
            $pdo = new PDO("mysql:host=127.0.0.1;port={$dbPort};charset=utf8mb4", 'root', '', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            break;
        } catch (PDOException) {
            usleep(100000);
        }
    }
    assertCond($pdo instanceof PDO, 'connected to user-space MariaDB');

    // Import database.sql
    $importCmd = sprintf(
        'mariadb --protocol=TCP --host=127.0.0.1 --port=%d -u root < %s 2>&1',
        $dbPort,
        escapeshellarg($rootDir . '/database.sql')
    );
    exec($importCmd, $impOut, $impRc);
    assertCond($impRc === 0, 'database.sql imported cleanly: ' . implode("\n", $impOut));

    $pdo->exec('USE xyz_digital_print');
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    assertCond(count($tables) === 5, '5 tables created');

    // 2. Start php -S with router.php
    $env = array_merge($_ENV, [
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => (string) $dbPort,
        'DB_NAME' => 'xyz_digital_print',
        'DB_USER' => 'root',
        'DB_PASS' => '',
        'DB_SOCKET' => '',
        'XYZ_VIEWS_DIR' => $viewsDir,
    ]);
    $phpCmd = sprintf('exec php -S 127.0.0.1:%d %s', $httpPort, escapeshellarg($rootDir . '/router.php'));
    $phpProc = proc_open(
        $phpCmd,
        [0 => ['pipe', 'r'], 1 => ['file', $tmpBase . '/php.log', 'a'], 2 => ['file', $tmpBase . '/php.log', 'a']],
        $phpPipes,
        $rootDir,
        $env
    );
    assertCond(is_resource($phpProc), 'php -S started');

    $baseUrl = "http://127.0.0.1:{$httpPort}";
    $ready = false;
    for ($i = 0; $i < 40; $i++) {
        $fp = @fsockopen('127.0.0.1', $httpPort, $e1, $e2, 0.2);
        if ($fp !== false) {
            fclose($fp);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    assertCond($ready, 'php -S listening');

    $guestCookie = $tmpBase . '/guest.cookies';
    $budiCookie = $tmpBase . '/budi.cookies';
    $otherCookie = $tmpBase . '/other.cookies';
    $adminCookie = $tmpBase . '/admin.cookies';

    // 3. Router blocks direct access to uploads/, config/, database.sql, router.php (including /./, //, %2e, .. bypasses)
    foreach (['/uploads/desain/seed_desain_001.png', '/uploads/.htaccess', '/config/database.php', '/database.sql', '/router.php'] as $blocked) {
        $r = httpReq($baseUrl, 'GET', $blocked, $guestCookie);
        assertCond($r['status'] === 403, "router blocks {$blocked} with 403 (got {$r['status']})");
    }
    foreach ([
        '/./uploads/desain/seed_desain_001.png',
        '/./uploads/bukti/seed_bukti_001.png',
        '/./uploads/proof/seed_proof_001.png',
        '//uploads/desain/seed_desain_001.png',
        '/%2e/uploads/desain/seed_desain_001.png',
        '/./database.sql',
        '/./router.php',
        '/./views/admin/detail_pesanan.php',
        '/./config/database.php',
        '/uploads/../database.sql',
    ] as $rawBlocked) {
        $st = rawHttpGetStatus($httpPort, $rawBlocked);
        assertCond($st === 403, "router blocks raw {$rawBlocked} with 403 (got {$st})");
    }

    // 4. Home catalog & public tracking (non-PII)
    $home = httpReq($baseUrl, 'GET', '/index.php', $guestCookie);
    assertCond($home['status'] === 200 && count($home['json']['data']['products']) === 6, 'home lists 6 active products');

    $trackGuest = httpReq($baseUrl, 'GET', '/lacak.php?kode=XYZ-202611-001', $guestCookie);
    assertCond($trackGuest['status'] === 200, 'guest lacak.php returns 200');
    assertCond($trackGuest['json']['data']['order']['kode_pesanan'] === 'XYZ-202611-001', 'lacak finds seed order');
    assertCond(!array_key_exists('email', $trackGuest['json']['data']['order']), 'lacak excludes email');
    assertCond(!array_key_exists('no_telepon', $trackGuest['json']['data']['order']), 'lacak excludes no_telepon');
    assertCond(!array_key_exists('bukti_bayar', $trackGuest['json']['data']['order']), 'lacak excludes bukti_bayar');
    assertCond(!array_key_exists('file_desain', $trackGuest['json']['data']['order']), 'lacak excludes file_desain');

    // 5. Guest access denied on nota.php, file.php, admin/index.php, checkout_proses.php
    assertCond(httpReq($baseUrl, 'GET', '/nota.php?kode=XYZ-202611-001', $guestCookie)['status'] === 302, 'guest nota redirects');
    assertCond(httpReq($baseUrl, 'GET', '/file.php?type=desain&id=1', $guestCookie)['status'] === 401, 'guest file.php returns 401');
    assertCond(httpReq($baseUrl, 'GET', '/admin/index.php', $guestCookie)['status'] === 302, 'guest admin redirects');
    assertCond(httpReq($baseUrl, 'POST', '/checkout_proses.php', $guestCookie)['status'] === 302, 'guest checkout redirects');

    // 6. Register new customer (tampered role=admin ignored) & login
    $regPage = httpReq($baseUrl, 'GET', '/register.php', $otherCookie);
    $regCsrf = $regPage['json']['csrf_token'];
    $regBadCsrf = httpReq($baseUrl, 'POST', '/register.php', $otherCookie, [
        'csrf_token' => 'bad',
        'nama_lengkap' => 'Siti',
        'email' => 'siti@mail.test',
        'no_telepon' => '081299998888',
        'password' => 'Siti123!',
        'password_confirm' => 'Siti123!',
    ]);
    assertCond($regBadCsrf['status'] === 403, 'register rejects bad CSRF with 403');

    $regOk = httpReq($baseUrl, 'POST', '/register.php', $otherCookie, [
        'csrf_token' => $regCsrf,
        'nama_lengkap' => 'Siti Rahma',
        'email' => 'siti@mail.test',
        'no_telepon' => '081299998888',
        'password' => 'Siti123!',
        'password_confirm' => 'Siti123!',
        'role' => 'admin',
    ]);
    assertCond($regOk['status'] === 302, 'register succeeds with 302');

    $loginSitiPage = httpReq($baseUrl, 'GET', '/login.php?return_to=https://evil.example', $otherCookie);
    assertCond($loginSitiPage['json']['data']['returnTo'] === '', 'external return_to stripped');
    $loginSiti = httpReq($baseUrl, 'POST', '/login.php', $otherCookie, [
        'csrf_token' => $loginSitiPage['json']['csrf_token'],
        'email' => 'siti@mail.test',
        'password' => 'Siti123!',
    ]);
    assertCond($loginSiti['status'] === 302 && str_ends_with($loginSiti['headers']['location'], '/index.php'), 'customer login redirects to index.php');

    // Verify Siti cannot access Budi's nota, file, or proofing (IDOR -> 403)
    assertCond(httpReq($baseUrl, 'GET', '/nota.php?kode=XYZ-202611-001', $otherCookie)['status'] === 403, 'IDOR nota blocked 403');
    assertCond(httpReq($baseUrl, 'GET', '/file.php?type=desain&id=1', $otherCookie)['status'] === 403, 'IDOR file blocked 403');
    assertCond(httpReq($baseUrl, 'GET', '/admin/index.php', $otherCookie)['status'] === 403, 'customer admin blocked 403');

    // 7. Login Budi & Admin
    $budiLoginPage = httpReq($baseUrl, 'GET', '/login.php?return_to=pesan.php?id=1', $budiCookie);
    $budiLogin = httpReq($baseUrl, 'POST', '/login.php', $budiCookie, [
        'csrf_token' => $budiLoginPage['json']['csrf_token'],
        'email' => 'budi@mail.test',
        'password' => 'Budi123!',
        'return_to' => 'pesan.php?id=1',
    ]);
    assertCond($budiLogin['status'] === 302 && str_contains($budiLogin['headers']['location'], 'pesan.php?id=1'), 'Budi login honors safe return_to');

    $adminLoginPage = httpReq($baseUrl, 'GET', '/login.php', $adminCookie);
    $adminLogin = httpReq($baseUrl, 'POST', '/login.php', $adminCookie, [
        'csrf_token' => $adminLoginPage['json']['csrf_token'],
        'email' => 'admin@xyzprint.test',
        'password' => 'Admin123!',
    ]);
    assertCond($adminLogin['status'] === 302 && str_contains($adminLogin['headers']['location'], 'admin/index.php'), 'Admin login redirects to admin/index.php');

    // 8. Checkout validation, preflight ack, server pricing parity, and concurrent checkouts
    $pesanPage = httpReq($baseUrl, 'GET', '/pesan.php?id=1', $budiCookie);
    $budiCsrf = $pesanPage['json']['csrf_token'];

    $lowDpiFile = $fixturesDir . '/low_dpi.png';
    makePngFile($lowDpiFile, 300, 200);
    $hiResFile = $fixturesDir . '/hi_res.png';
    makePngFile($hiResFile, 1200, 1200);
    $buktiFile = $fixturesDir . '/bukti.png';
    makePngFile($buktiFile, 400, 600);

    // Missing konfirmasi_preflight on low-DPI image -> 422
    $noAck = httpReq($baseUrl, 'POST', '/checkout_proses.php', $budiCookie, [
        'csrf_token' => $budiCsrf,
        'id_produk' => '1',
        'panjang_cm' => '300',
        'lebar_cm' => '100',
        'jumlah' => '1',
        'opsi_finishing' => 'Tanpa Finishing',
        'catatan_preflight' => 'OK | tampered',
    ], [
        'file_desain' => [$lowDpiFile, 'image/png', 'low_dpi.png'],
    ]);
    assertCond($noAck['status'] === 422, 'server rejects low-DPI without konfirmasi_preflight (422)');

    // Valid checkout with tampered client total -> server computes exact 360000
    $okCheckout = httpReq($baseUrl, 'POST', '/checkout_proses.php', $budiCookie, [
        'csrf_token' => $budiCsrf,
        'id_produk' => '2',
        'panjang_cm' => '200',
        'lebar_cm' => '150',
        'jumlah' => '2',
        'opsi_finishing' => 'Laminasi Glossy / Doff',
        'total_harga' => '1',
        'subtotal' => '1',
        'konfirmasi_preflight' => '1',
    ], [
        'file_desain' => [$hiResFile, 'image/png', 'desain.png'],
        'bukti_bayar' => [$buktiFile, 'image/png', 'bukti.png'],
    ]);
    assertCond($okCheckout['status'] === 302 && str_contains($okCheckout['headers']['location'], 'nota.php?kode=XYZ-'), 'valid checkout redirects to nota.php');
    parse_str((string) parse_url($okCheckout['headers']['location'], PHP_URL_QUERY), $q);
    $newKode = (string) ($q['kode'] ?? '');
    assertCond(preg_match('/^XYZ-[0-9]{6}-[0-9]{3}$/', $newKode) === 1, "generated kode {$newKode}");

    $orderRow = $pdo->prepare('SELECT p.*, d.file_desain, d.subtotal FROM pesanan p JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan WHERE p.kode_pesanan = ?');
    $orderRow->execute([$newKode]);
    $created = $orderRow->fetch(PDO::FETCH_ASSOC);
    assertCond((int) $created['total_harga'] === 360000 && (int) $created['subtotal'] === 360000, 'server recomputed exact 360000');
    // Seed had 2 active orders (proofing + cetak), so intdiv(2, 5) = 0 -> today + 2 days
    $expectedEta = (new DateTimeImmutable('today'))->modify('+2 days')->format('Y-m-d');
    assertCond($created['estimasi_selesai'] === $expectedEta, "estimasi_selesai matches queue formula ({$expectedEta})");
    $createdUploads[] = $rootDir . '/uploads/desain/' . $created['file_desain'];
    $createdUploads[] = $rootDir . '/uploads/bukti/' . $created['bukti_bayar'];

    // Owner can view nota and file.php with nosniff
    $notaRes = httpReq($baseUrl, 'GET', '/nota.php?kode=' . urlencode($newKode), $budiCookie);
    assertCond($notaRes['status'] === 200, 'owner views nota.php');
    $fileRes = httpReq($baseUrl, 'GET', '/file.php?type=desain&id=' . $created['id_pesanan'], $budiCookie);
    assertCond($fileRes['status'] === 200 && ($fileRes['headers']['x-content-type-options'] ?? '') === 'nosniff', 'owner downloads file.php with nosniff');

    // Concurrent checkouts (5 parallel curl_multi requests)
    $mh = curl_multi_init();
    $handles = [];
    for ($i = 0; $i < 5; $i++) {
        $ch = curl_init($baseUrl . '/checkout_proses.php');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $budiCookie);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, [
            'csrf_token' => $budiCsrf,
            'id_produk' => '4',
            'jumlah' => '50',
            'opsi_finishing' => 'Kemasan Plastik/Box Satuan',
            'file_desain' => new CURLFile($hiResFile, 'image/png', "conc_{$i}.png"),
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[] = $ch;
    }
    do {
        $mrc = curl_multi_exec($mh, $active);
        if ($active) {
            curl_multi_select($mh);
        }
    } while ($active && $mrc === CURLM_OK);

    $concCodes = [];
    foreach ($handles as $ch) {
        $raw = curl_multi_getcontent($ch);
        $st = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        assertCond($st === 302, "concurrent checkout returned 302 (got {$st})");
        if (preg_match('/Location: .*kode=(XYZ-[0-9]{6}-[0-9]{3})/i', (string) $raw, $m)) {
            $concCodes[] = $m[1];
        }
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);
    assertCond(count(array_unique($concCodes)) === 5, '5 concurrent checkouts produced 5 unique codes');

    foreach ($concCodes as $cc) {
        $r = $pdo->prepare('SELECT d.file_desain FROM pesanan p JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan WHERE p.kode_pesanan = ?');
        $r->execute([$cc]);
        $fn = $r->fetchColumn();
        if (is_string($fn)) {
            $createdUploads[] = $rootDir . '/uploads/desain/' . $fn;
        }
    }

    // 9. Admin cetak guard, proof upload, customer proofing lock, and product CRUD
    $adminDash = httpReq($baseUrl, 'GET', '/admin/index.php', $adminCookie);
    $adminCsrf = $adminDash['json']['csrf_token'];
    $newOrderId = (int) $created['id_pesanan'];

    // Cetak guard blocks moving to cetak before lunas + disetujui
    $guardBlocked = httpReq($baseUrl, 'POST', '/admin/detail_pesanan.php?id=' . $newOrderId, $adminCookie, [
        'csrf_token' => $adminCsrf,
        'id_pesanan' => (string) $newOrderId,
        'action' => 'update_production',
        'status_produksi' => 'cetak',
        'keterangan' => 'Coba cetak langsung',
    ]);
    assertCond($guardBlocked['status'] === 422, 'cetak guard blocks premature cetak (422)');

    // Override with empty keterangan still blocked (422)
    $overrideEmptyNote = httpReq($baseUrl, 'POST', '/admin/detail_pesanan.php?id=' . $newOrderId, $adminCookie, [
        'csrf_token' => $adminCsrf,
        'id_pesanan' => (string) $newOrderId,
        'action' => 'update_production',
        'status_produksi' => 'cetak',
        'override_cetak' => '1',
        'keterangan' => '   ',
    ]);
    assertCond($overrideEmptyNote['status'] === 422, 'cetak override with empty keterangan rejected (422)');

    // Test ditolak -> re-upload bukti_bayar resets to menunggu on pesanan_saya.php
    $rejectPay = httpReq($baseUrl, 'POST', '/admin/detail_pesanan.php?id=' . $newOrderId, $adminCookie, [
        'csrf_token' => $adminCsrf,
        'id_pesanan' => (string) $newOrderId,
        'action' => 'verify_payment',
        'status_bayar' => 'ditolak',
    ]);
    assertCond($rejectPay['status'] === 302, 'admin marks payment ditolak');

    $reuploadOk = httpReq($baseUrl, 'POST', '/pesanan_saya.php', $budiCookie, [
        'csrf_token' => $budiCsrf,
        'id_pesanan' => (string) $newOrderId,
    ], [
        'bukti_bayar' => [$buktiFile, 'image/png', 'bukti_reupload.png'],
    ]);
    assertCond($reuploadOk['status'] === 302, 'customer re-uploads bukti when ditolak');
    $reupRow = $pdo->prepare('SELECT status_bayar, bukti_bayar FROM pesanan WHERE id_pesanan = ?');
    $reupRow->execute([$newOrderId]);
    $reupData = $reupRow->fetch(PDO::FETCH_ASSOC);
    assertCond($reupData['status_bayar'] === 'menunggu', 're-upload resets status_bayar to menunggu');
    $createdUploads[] = $rootDir . '/uploads/bukti/' . $reupData['bukti_bayar'];

    // Verify payment -> lunas
    $verifyPay = httpReq($baseUrl, 'POST', '/admin/detail_pesanan.php?id=' . $newOrderId, $adminCookie, [
        'csrf_token' => $adminCsrf,
        'id_pesanan' => (string) $newOrderId,
        'action' => 'verify_payment',
        'status_bayar' => 'lunas',
    ]);
    assertCond($verifyPay['status'] === 302, 'admin verifies payment');

    // Customer cannot re-upload bukti once lunas (409)
    $reuploadBlocked = httpReq($baseUrl, 'POST', '/pesanan_saya.php', $budiCookie, [
        'csrf_token' => $budiCsrf,
        'id_pesanan' => (string) $newOrderId,
    ], [
        'bukti_bayar' => [$buktiFile, 'image/png', 'bukti2.png'],
    ]);
    assertCond($reuploadBlocked['status'] === 409, 're-upload bukti blocked when lunas (409)');

    // Admin uploads proof
    $proofFile = $fixturesDir . '/proof.png';
    makePngFile($proofFile, 600, 450);
    $upProof = httpReq($baseUrl, 'POST', '/admin/detail_pesanan.php?id=' . $newOrderId, $adminCookie, [
        'csrf_token' => $adminCsrf,
        'id_pesanan' => (string) $newOrderId,
        'action' => 'upload_proof',
        'catatan_proof' => 'Silakan cek warna',
    ], [
        'file_proof' => [$proofFile, 'image/png', 'proof.png'],
    ]);
    assertCond($upProof['status'] === 302, 'admin uploads proof');
    $pfRow = $pdo->prepare('SELECT file_proof FROM detail_pesanan WHERE id_pesanan = ?');
    $pfRow->execute([$newOrderId]);
    $createdUploads[] = $rootDir . '/uploads/proof/' . $pfRow->fetchColumn();

    // Non-owner Siti cannot approve/revise Budi's proof (403)
    $sitiCsrf = httpReq($baseUrl, 'GET', '/index.php', $otherCookie)['json']['csrf_token'];
    $sitiProof = httpReq($baseUrl, 'POST', '/proofing_aksi.php', $otherCookie, [
        'csrf_token' => $sitiCsrf,
        'id_pesanan' => (string) $newOrderId,
        'aksi' => 'setujui',
    ]);
    assertCond($sitiProof['status'] === 403, 'non-owner proofing blocked 403');

    // Budi requests revision with empty note -> 422, then valid note -> 302
    $emptyRev = httpReq($baseUrl, 'POST', '/proofing_aksi.php', $budiCookie, [
        'csrf_token' => $budiCsrf,
        'id_pesanan' => (string) $newOrderId,
        'aksi' => 'revisi',
        'catatan_revisi' => '   ',
    ]);
    assertCond($emptyRev['status'] === 422, 'empty revision note rejected 422');

    $okRev = httpReq($baseUrl, 'POST', '/proofing_aksi.php', $budiCookie, [
        'csrf_token' => $budiCsrf,
        'id_pesanan' => (string) $newOrderId,
        'aksi' => 'revisi',
        'catatan_revisi' => 'Perbesar font judul',
    ]);
    assertCond($okRev['status'] === 302, 'revision note accepted');

    // Admin uploads revised proof, Budi approves -> locked (409 on repeat & admin upload)
    $upProof2 = httpReq($baseUrl, 'POST', '/admin/detail_pesanan.php?id=' . $newOrderId, $adminCookie, [
        'csrf_token' => $adminCsrf,
        'id_pesanan' => (string) $newOrderId,
        'action' => 'upload_proof',
        'catatan_proof' => 'Revisi selesai',
    ], [
        'file_proof' => [$proofFile, 'image/png', 'proof2.png'],
    ]);
    assertCond($upProof2['status'] === 302, 'admin uploads revised proof');
    $pfRow->execute([$newOrderId]);
    $createdUploads[] = $rootDir . '/uploads/proof/' . $pfRow->fetchColumn();

    $approve = httpReq($baseUrl, 'POST', '/proofing_aksi.php', $budiCookie, [
        'csrf_token' => $budiCsrf,
        'id_pesanan' => (string) $newOrderId,
        'aksi' => 'setujui',
    ]);
    assertCond($approve['status'] === 302, 'owner approves proof');

    $repeatApprove = httpReq($baseUrl, 'POST', '/proofing_aksi.php', $budiCookie, [
        'csrf_token' => $budiCsrf,
        'id_pesanan' => (string) $newOrderId,
        'aksi' => 'revisi',
        'catatan_revisi' => 'Ubah lagi',
    ]);
    assertCond($repeatApprove['status'] === 409, 'locked proof rejects customer action (409)');

    $lockedAdminProof = httpReq($baseUrl, 'POST', '/admin/detail_pesanan.php?id=' . $newOrderId, $adminCookie, [
        'csrf_token' => $adminCsrf,
        'id_pesanan' => (string) $newOrderId,
        'action' => 'upload_proof',
    ], [
        'file_proof' => [$proofFile, 'image/png', 'proof3.png'],
    ]);
    assertCond($lockedAdminProof['status'] === 409, 'locked proof rejects admin upload (409)');

    // Now cetak -> finishing -> siap_diambil succeeds
    foreach (['cetak', 'finishing', 'siap_diambil'] as $stage) {
        $updStage = httpReq($baseUrl, 'POST', '/admin/detail_pesanan.php?id=' . $newOrderId, $adminCookie, [
            'csrf_token' => $adminCsrf,
            'id_pesanan' => (string) $newOrderId,
            'action' => 'update_production',
            'status_produksi' => $stage,
            'keterangan' => "Masuk tahap {$stage}",
        ]);
        assertCond($updStage['status'] === 302, "admin advances stage to {$stage}");
    }

    // Admin dashboard filter & search
    $filteredDash = httpReq($baseUrl, 'GET', '/admin/index.php?status=siap_diambil&q=' . urlencode($newKode), $adminCookie);
    assertCond($filteredDash['status'] === 200 && count($filteredDash['json']['data']['orders']) === 1, 'admin filter+search finds updated order');

    // Admin override cetak with non-empty keterangan on one of the concurrent orders
    $concId = (int) $pdo->query("SELECT id_pesanan FROM pesanan WHERE kode_pesanan = " . $pdo->quote($concCodes[0]))->fetchColumn();
    $overrideOk = httpReq($baseUrl, 'POST', '/admin/detail_pesanan.php?id=' . $concId, $adminCookie, [
        'csrf_token' => $adminCsrf,
        'id_pesanan' => (string) $concId,
        'action' => 'update_production',
        'status_produksi' => 'cetak',
        'override_cetak' => '1',
        'keterangan' => 'Pelanggan VIP bayar di tempat',
    ]);
    assertCond($overrideOk['status'] === 302, 'cetak override with non-empty keterangan succeeds');

    // Admin product CRUD + inactive product rejected on checkout
    $addProd = httpReq($baseUrl, 'POST', '/admin/produk.php', $adminCookie, [
        'csrf_token' => $adminCsrf,
        'id_produk' => '',
        'nama_produk' => 'X-Banner 60x160',
        'kategori' => 'dimensi',
        'harga_dasar' => '55000',
        'minimal_order' => '1',
        'estimasi_hari' => '2',
        'status_aktif' => '0',
    ]);
    assertCond($addProd['status'] === 302, 'admin creates inactive product');
    $newProdId = (string) $pdo->query("SELECT id_produk FROM produk WHERE nama_produk = 'X-Banner 60x160'")->fetchColumn();
    $inactiveCheckout = httpReq($baseUrl, 'POST', '/checkout_proses.php', $budiCookie, [
        'csrf_token' => $budiCsrf,
        'id_produk' => $newProdId,
        'panjang_cm' => '60',
        'lebar_cm' => '160',
        'jumlah' => '1',
        'opsi_finishing' => 'Tanpa Finishing',
    ], [
        'file_desain' => [$hiResFile, 'image/png', 'xbanner.png'],
    ]);
    assertCond($inactiveCheckout['status'] === 422, 'inactive product rejected on checkout (422)');

    // Logout clears session
    $logout = httpReq($baseUrl, 'POST', '/logout.php', $budiCookie, ['csrf_token' => $budiCsrf]);
    assertCond($logout['status'] === 302, 'logout redirects');
    assertCond(httpReq($baseUrl, 'GET', '/pesanan_saya.php', $budiCookie)['status'] === 302, 'logged-out user redirected from pesanan_saya.php');

    echo "INTEGRATION_TESTS_PASS: MariaDB 11.8.8 + php -S HTTP end-to-end (auth, CSRF, RBAC/IDOR, pricing parity, 5x concurrent checkout, proofing lock, cetak guard, product CRUD)\n";
} finally {
    foreach ($createdUploads as $uf) {
        if (is_string($uf) && is_file($uf) && !str_contains(basename($uf), 'seed_')) {
            @unlink($uf);
        }
    }
    if (is_resource($phpProc)) {
        proc_terminate($phpProc);
        proc_close($phpProc);
    }
    if (is_resource($dbProc)) {
        proc_terminate($dbProc);
        proc_close($dbProc);
    }
    rrmdir($tmpBase);
}
