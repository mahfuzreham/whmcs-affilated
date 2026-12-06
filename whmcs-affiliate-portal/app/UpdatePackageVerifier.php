<?php
declare(strict_types=1);

/**
 * Verifies a release manifest and ZIP archive without extracting or installing it.
 * The trusted public key must be supplied by the installation's private config.
 */
final class UpdatePackageVerifier
{
    private const MAX_PACKAGE_BYTES = 104857600;
    private const MAX_FILES = 10000;
    private const MAX_UNCOMPRESSED_BYTES = 524288000;

    public function __construct(private string $trustedPublicKeyPem)
    {
        if (trim($trustedPublicKeyPem) === '') {
            throw new InvalidArgumentException('A pinned update public key is required.');
        }
    }

    public function verify(string $manifestJson, string $signature, string $packagePath, string $expectedVersion): array
    {
        $manifest = json_decode($manifestJson, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($manifest) || array_is_list($manifest)) {
            throw new RuntimeException('Update manifest must be a JSON object.');
        }

        $required = ['product_id', 'version', 'package', 'sha256', 'php_min'];
        foreach ($required as $field) {
            if (!isset($manifest[$field]) || !is_string($manifest[$field]) || $manifest[$field] === '') {
                throw new RuntimeException('Update manifest is missing ' . $field . '.');
            }
        }
        if ($manifest['product_id'] !== 'whmcs-affiliate-portal') {
            throw new RuntimeException('Update manifest product does not match this application.');
        }
        if (!preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:\+[0-9A-Za-z.-]+)?$/', $manifest['version'])) {
            throw new RuntimeException('Update manifest version is invalid.');
        }
        if (!hash_equals($expectedVersion, $manifest['version'])) {
            throw new RuntimeException('Update manifest version does not match the selected release.');
        }
        if (!preg_match('/^whmcs-affiliate-portal-[0-9A-Za-z.+-]+\.zip$/', $manifest['package'])) {
        if ($manifest['package'] !== 'whmcs-affiliate-portal-' . $manifest['version'] . '.zip') {
            throw new RuntimeException('Update package filename does not match its version.');
        }
        if (!preg_match('/^[a-f0-9]{64}$/i', $manifest['sha256'])) {
            throw new RuntimeException('Update package checksum is invalid.');
        }
        if (!preg_match('/^(0|[1-9]\\d*)\\.(0|[1-9]\\d*)\\.(0|[1-9]\\d*)$/', $manifest['php_min'])) {\n            throw new RuntimeException('Update manifest minimum PHP version is invalid.');\n        }\n        if (!preg_match('/^(0|[1-9]\\d*)\\.(0|[1-9]\\d*)\\.(0|[1-9]\\d*)$/', $manifest['php_min'])) {
            throw new RuntimeException('Update manifest minimum PHP version is invalid.');
        }
        if (version_compare(PHP_VERSION, $manifest['php_min'], '<')) {
            throw new RuntimeException('This update requires PHP ' . $manifest['php_min'] . ' or newer.');
        }

        $publicKey = openssl_pkey_get_public($this->trustedPublicKeyPem);
        if ($publicKey === false) {
            throw new RuntimeException('The configured update public key is invalid.');
        }
        $keyDetails = openssl_pkey_get_details($publicKey);
        if (!is_array($keyDetails) || ($keyDetails['type'] ?? null) !== OPENSSL_KEYTYPE_RSA || (int) ($keyDetails['bits'] ?? 0) < 2048) {
            throw new RuntimeException('The update signing key must be RSA with at least 2048 bits.');
        }
        $signatureBytes = base64_decode(trim($signature), true);
        if ($signatureBytes === false || $signatureBytes === '') {
            throw new RuntimeException('Update manifest signature encoding is invalid.');
        }
        $verified = openssl_verify($manifestJson, $signatureBytes, $publicKey, OPENSSL_ALGO_SHA256);
        if ($verified !== 1) {
            throw new RuntimeException('Update manifest signature verification failed.');
        }

        if (!is_file($packagePath) || !is_readable($packagePath)) {
            throw new RuntimeException('Update package is missing or unreadable.');
        }
        $size = filesize($packagePath);
        if (!is_int($size) || $size < 1 || $size > self::MAX_PACKAGE_BYTES) {
            throw new RuntimeException('Update package size is outside the allowed limit.');
        }
        $actualHash = hash_file('sha256', $packagePath);
        if (!is_string($actualHash) || !hash_equals(strtolower($manifest['sha256']), strtolower($actualHash))) {
            throw new RuntimeException('Update package checksum verification failed.');
        }

        $this->inspectArchive($packagePath);
        return [
            'product_id' => $manifest['product_id'],
            'version' => $manifest['version'],
            'package' => $manifest['package'],
            'sha256' => strtolower($actualHash),
            'size' => $size,
            'verified_at' => gmdate('c'),
        ];
    }

    private function inspectArchive(string $packagePath): void
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to verify update packages.');
        }
        $zip = new ZipArchive();
        $opened = $zip->open($packagePath, ZipArchive::RDONLY);
        if ($opened !== true) {
            throw new RuntimeException('Update package is not a valid ZIP archive.');
        }

        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_FILES) {
                throw new RuntimeException('Update archive contains an invalid number of entries.');
            }
            $total = 0;
            $seenPaths = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat) || !isset($stat['name'], $stat['size'])) {
                    throw new RuntimeException('Update archive contains an unreadable entry.');
                }
                $name = str_replace('\\', '/', (string) $stat['name']);
                if (
                    $name === '' || str_starts_with($name, '/') ||
                    preg_match('/^[A-Za-z]:/', $name) ||
                    preg_match('#(^|/)\.\.?(/|$)#', $name) ||
                    str_contains($name, "\0")
                ) {
                    throw new RuntimeException('Update archive contains an unsafe path.');
                }
                $canonicalName = strtolower(rtrim($name, '/'));
                if ($canonicalName === '' || isset($seenPaths[$canonicalName])) {
                    throw new RuntimeException('Update archive contains an empty or duplicate path.');
                }
                $seenPaths[$canonicalName] = true;
                $entrySize = max(0, (int) $stat['size']);
                $compressedSize = max(0, (int) ($stat['comp_size'] ?? 0));
                if ($entrySize > 0 && ($compressedSize === 0 || $entrySize > $compressedSize * 200)) {
                    throw new RuntimeException('Update archive contains an excessive compression ratio.');
                }
                $total += $entrySize;
                if ($total > self::MAX_UNCOMPRESSED_BYTES) {
                    throw new RuntimeException('Update archive expands beyond the allowed size.');
                }

                $opsys = 0;
                $attributes = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attributes)) {
                    $unixMode = ($attributes >> 16) & 0170000;
                    if ($opsys === ZipArchive::OPSYS_UNIX && $unixMode === 0120000) {
                        throw new RuntimeException('Update archive contains a symbolic link.');
                    }
                }
            }
        } finally {
            $zip->close();
        }
    }
}
