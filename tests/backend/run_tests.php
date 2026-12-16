<?php
declare(strict_types=1);

$dir = __DIR__;
$tests = [
    $dir . '/unit_pricing_upload_test.php',
    $dir . '/integration_http_mariadb_test.php',
];

foreach ($tests as $testFile) {
    echo "Running " . basename($testFile) . "...\n";
    passthru('php ' . escapeshellarg($testFile), $exitCode);
    if ($exitCode !== 0) {
        exit($exitCode);
    }
}

echo "ALL_BACKEND_TESTS_PASS\n";
