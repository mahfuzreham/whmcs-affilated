<?php
declare(strict_types=1);

/**
 * Read-only stable release metadata client.
 *
 * This class never downloads or writes application code. Package verification,
 * backup/restore and installation are deliberately not part of this class.
 */
final class UpdateManager
{
    private const CACHE_TTL = 3600;
    private const MAX_RESPONSE = 1048576;

    public function __construct(
        private string $owner,
        private string $repository,
        private string $storagePath
    ) {
        if (
            !preg_match('/^[A-Za-z0-9_.-]{1,100}$/', $owner) ||
            !preg_match('/^[A-Za-z0-9_.-]{1,100}$/', $repository)
        ) {
            throw new InvalidArgumentException('Invalid update repository configuration.');
        }
    }

    public function latestStable(bool $refresh = false): array
    {
        $cache = rtrim($this->storagePath, '/') . '/cache/update-release.json';
        if (!$refresh && is_file($cache) && (time() - (int) filemtime($cache)) < self::CACHE_TTL) {
            $raw = @file_get_contents($cache);
            $cached = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($cached) && isset($cached['checked_at']) && array_key_exists('release', $cached)) {
                return $cached;
            }
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP cURL extension is required to check releases.');
        }

        $url = 'https://api.github.com/repos/' . rawurlencode($this->owner)
            . '/' . rawurlencode($this->repository) . '/releases?per_page=20';
        $body = '';
        $tooLarge = false;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_HTTPHEADER => [
                'Accept: application/vnd.github+json',
                'User-Agent: WHMCS-Affiliate-Portal-Updater',
                'X-GitHub-Api-Version: 2022-11-28',
            ],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooLarge): int {
                if (strlen($body) + strlen($chunk) > self::MAX_RESPONSE) {
                    $tooLarge = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);

        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($tooLarge) {
            throw new RuntimeException('GitHub Releases response exceeded the allowed size.');
        }
        if ($ok !== true) {
            throw new RuntimeException('Release service request failed: ' . ($error !== '' ? $error : 'unknown cURL error'));
        }
        if ($status !== 200) {
            throw new RuntimeException('GitHub Releases returned HTTP ' . $status . '.');
        }

        $releases = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($releases)) {
            throw new RuntimeException('Invalid release service response.');
        }

        $candidates = [];
        foreach ($releases as $release) {
            if (!is_array($release) || !empty($release['draft']) || !empty($release['prerelease'])) {
                continue;
            }

            $tag = (string) ($release['tag_name'] ?? '');
            if (!preg_match('/^v?(0|[1-9]\\d*)\\.(0|[1-9]\\d*)\\.(0|[1-9]\\d*)(?:\\+[0-9A-Za-z.-]+)?$/', $tag)) {
                continue;
            }

            $releaseUrl = (string) ($release['html_url'] ?? '');
            $parsedUrl = parse_url($releaseUrl);
            if (($parsedUrl['scheme'] ?? '') !== 'https' || strtolower((string) ($parsedUrl['host'] ?? '')) !== 'github.com') {
                $releaseUrl = '';
            }

            $assets = [];
            foreach (($release['assets'] ?? []) as $asset) {
                if (!is_array($asset)) {
                    continue;
                }
                $assets[] = [
                    'name' => (string) ($asset['name'] ?? ''),
                    'size' => max(0, (int) ($asset['size'] ?? 0)),
                    'content_type' => (string) ($asset['content_type'] ?? ''),
                ];
            }

            $candidates[] = [
                'tag' => $tag,
                'version' => ltrim($tag, 'v'),
                'name' => (string) ($release['name'] ?? $tag),
                'published_at' => (string) ($release['published_at'] ?? ''),
                'html_url' => $releaseUrl,
                'body' => (string) ($release['body'] ?? ''),
                'assets' => $assets,
            ];
        }

        usort(
            $candidates,
            static fn(array $a, array $b): int => version_compare($b['version'], $a['version'])
        );
        $result = [
            'checked_at' => gmdate('c'),
            'release' => $candidates[0] ?? null,
        ];

        $dir = dirname($cache);
        if (!app_ensure_dir($dir, 0700)) {
            throw new RuntimeException('Private update cache directory is not writable.');
        }
        if (!app_write_file(
            $cache,
            json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            0600
        )) {
            throw new RuntimeException('Unable to write private update cache.');
        }

        return $result;
    }

    public static function compare(string $installed, string $latest): int
    {
        return version_compare(ltrim($latest, 'v'), ltrim($installed, 'v'));
    }
}
