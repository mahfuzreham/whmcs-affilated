<?php
declare(strict_types=1);

/**
 * CoinGecko aggregated Tether/BDT market rate provider.
 * Cached for 60 seconds; rejects rates older than 10 minutes.
 */
final class UsdtRateProvider
{
    public function __construct(private string $cacheDir) {}

    /** @return array{rate:float,provider:string,updated_at:int} */
    public function getBdtRate(): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('cURL is required for live USDT/BDT conversion.');
        }
        if (!is_dir($this->cacheDir) && !@mkdir($this->cacheDir, 0700, true) && !is_dir($this->cacheDir)) {
            throw new RuntimeException('Cannot create USDT rate cache directory.');
        }
        $cacheFile = rtrim($this->cacheDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'usdt-bdt.json';
        if (is_file($cacheFile) && (time() - (int)filemtime($cacheFile)) < 60) {
            $cached = json_decode((string)file_get_contents($cacheFile), true);
            if (is_array($cached) && isset($cached['rate'], $cached['updated_at']) && (time() - (int)$cached['updated_at']) <= 600) {
                return ['rate'=>(float)$cached['rate'],'provider'=>'CoinGecko USDT/BDT','updated_at'=>(int)$cached['updated_at']];
            }
        }

        $url = 'https://api.coingecko.com/api/v3/simple/price?ids=tether&vs_currencies=bdt&include_last_updated_at=true';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Accept: application/json','User-Agent: WHMCS-Affiliate-Portal/1.0'],
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($body === false || $status !== 200) {
            throw new RuntimeException('Live USDT/BDT rate unavailable (HTTP '.$status.'): '.substr($error,0,160));
        }
        $data = json_decode((string)$body, true);
        $rate = (float)($data['tether']['bdt'] ?? 0);
        $updated = (int)($data['tether']['last_updated_at'] ?? 0);
        if ($rate <= 0 || $updated <= 0 || abs(time() - $updated) > 600) {
            throw new RuntimeException('USDT/BDT provider returned an invalid or stale rate.');
        }
        $record = ['rate'=>$rate,'updated_at'=>$updated];
        @file_put_contents($cacheFile, json_encode($record, JSON_THROW_ON_ERROR), LOCK_EX);
        @chmod($cacheFile, 0600);
        return ['rate'=>$rate,'provider'=>'CoinGecko USDT/BDT','updated_at'=>$updated];
    }
}
