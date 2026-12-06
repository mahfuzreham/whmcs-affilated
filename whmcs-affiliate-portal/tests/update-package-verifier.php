<?php
declare(strict_types=1);

/**
 * CLI security tests for UpdatePackageVerifier.
 * Run: php tests/update-package-verifier.php
 */
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/UpdatePackageVerifier.php';

function test_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
}
function test_rejects(callable $callback, string $message): void {
    try { $callback(); } catch (Throwable) { return; }
    throw new RuntimeException('FAIL: expected rejection: ' . $message);
}
if (!extension_loaded('openssl') || !extension_loaded('zip')) {
    fwrite(STDERR, "SKIP: OpenSSL and ZipArchive extensions are required.\n");
    exit(77);
}

$dir = sys_get_temp_dir() . '/update-verifier-' . bin2hex(random_bytes(6));
if (!mkdir($dir, 0700)) throw new RuntimeException('Unable to create test directory.');
$key = openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
if ($key === false) throw new RuntimeException('Unable to generate test key.');
openssl_pkey_export($key, $privatePem);
$details = openssl_pkey_get_details($key);
$publicPem = $details['key'];
$zipPath = $dir . '/whmcs-affiliate-portal-1.2.2.zip';

try {
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Unable to create test ZIP.');
    $zip->addFromString('whmcs-affiliate-portal/app/example.php', '<?php echo "safe";');
    $zip->close();

    $manifest = [
        'product_id'=>'whmcs-affiliate-portal',
        'version'=>'1.2.2',
        'package'=>'whmcs-affiliate-portal-1.2.2.zip',
        'sha256'=>hash_file('sha256',$zipPath),
        'php_min'=>'8.2.0',
    ];
    $json = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    if (!openssl_sign($json,$signature,$privatePem,OPENSSL_ALGO_SHA256)) throw new RuntimeException('Unable to sign test manifest.');
    $verifier = new UpdatePackageVerifier($publicPem);
    $signature = base64_encode($signature);
    $result = $verifier->verify($json,$signature,$zipPath,'1.2.2');
    test_assert($result['version']==='1.2.2','valid signed package accepted');
    test_rejects(fn()=> $verifier->verify($json,$signature,$zipPath,'1.2.3'),'selected version mismatch');

    $wrongPackage = $manifest;
    $wrongPackage['package'] = 'whmcs-affiliate-portal-9.9.9.zip';
    $wrongPackageJson = json_encode($wrongPackage, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    openssl_sign($wrongPackageJson, $wrongPackageSignature, $privatePem, OPENSSL_ALGO_SHA256);
    test_rejects(fn()=> $verifier->verify($wrongPackageJson, base64_encode($wrongPackageSignature), $zipPath, '1.2.2'), 'package filename must match manifest version');

    $badPhpMinimum = $manifest;
    $badPhpMinimum['php_min'] = 'not-a-version';
    $badPhpJson = json_encode($badPhpMinimum, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    openssl_sign($badPhpJson, $badPhpSignature, $privatePem, OPENSSL_ALGO_SHA256);
    test_rejects(fn()=> $verifier->verify($badPhpJson, base64_encode($badPhpSignature), $zipPath, '1.2.2'), 'invalid PHP minimum version rejected');

    $weakKey = openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>1024]);
    if ($weakKey !== false) {
        $weakDetails = openssl_pkey_get_details($weakKey);
        $weakVerifier = new UpdatePackageVerifier($weakDetails['key']);
        test_rejects(fn()=> $weakVerifier->verify($json, $signature, $zipPath, '1.2.2'), 'RSA keys below 2048 bits rejected');
    }

    $tampered = $manifest;
    $tampered['version']='1.2.3';
    $tamperedJson=json_encode($tampered,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    test_rejects(fn()=> $verifier->verify($tamperedJson,$signature,$zipPath,'1.2.3'),'tampered manifest signature rejected');

    $badHash=$manifest;
    $badHash['sha256']=str_repeat('0',64);
    $badHashJson=json_encode($badHash,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    openssl_sign($badHashJson,$badHashSignature,$privatePem,OPENSSL_ALGO_SHA256);
    test_rejects(fn()=> $verifier->verify($badHashJson,base64_encode($badHashSignature),$zipPath,'1.2.2'),'checksum mismatch rejected');

    $traversalPath=$dir.'/whmcs-affiliate-portal-1.2.2.zip';
    $zip=new ZipArchive();
    $zip->open($traversalPath,ZipArchive::CREATE|ZipArchive::OVERWRITE);
    $zip->addFromString('..\\outside.php','<?php');
    $zip->close();
    $traversalManifest=$manifest;
    $traversalManifest['sha256']=hash_file('sha256',$traversalPath);
    $traversalJson=json_encode($traversalManifest,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    openssl_sign($traversalJson,$traversalSignature,$privatePem,OPENSSL_ALGO_SHA256);
    test_rejects(fn()=> $verifier->verify($traversalJson,base64_encode($traversalSignature),$traversalPath,'1.2.2'),'ZIP traversal path rejected');

    $backslashPath=$dir.'/whmcs-affiliate-portal-1.2.2.zip';
    $zip=new ZipArchive();
    $zip->open($backslashPath,ZipArchive::CREATE|ZipArchive::OVERWRITE);
    $zip->addFromString('..\\\\outside.php','<?php');
    $zip->close();
    $backslashManifest=$manifest;
    $backslashManifest['sha256']=hash_file('sha256',$backslashPath);
    $backslashJson=json_encode($backslashManifest,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    openssl_sign($backslashJson,$backslashSignature,$privatePem,OPENSSL_ALGO_SHA256);
    test_rejects(fn()=> $verifier->verify($backslashJson,base64_encode($backslashSignature),$backslashPath,'1.2.2'),'ZIP backslash traversal path rejected');

    echo "PASS: signed package accepted; version, signature, checksum and traversal attacks rejected.\n";
} finally {
    foreach (glob($dir.'/*') ?: [] as $file) @unlink($file);
    @rmdir($dir);
}
