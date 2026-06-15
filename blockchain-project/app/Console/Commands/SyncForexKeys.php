<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\ForexPlatform;
use Illuminate\Support\Facades\Log;

class SyncForexKeys extends Command
{
    protected $signature = 'forex:sync-keys';
    protected $description = '每日同步所有私钥到Java后端（含平台地址 + 外汇平台）';

    private const AES_KEY = '6d93ffdf-2da989d';

    public function handle()
    {
        $success = 0;
        $fail = 0;

        // ========== 1. 平台地址私钥（.env 里的 TRON_PLATFORM_PRIVATE_KEY）==========
        $platformKey = config('blockchain.tron.platform_private_key');
        if (!empty($platformKey)) {
            try {
                $this->pushKeyToJava($platformKey, 'platform');
                $success++;
                $this->info("[Platform] TRON_PLATFORM_PRIVATE_KEY - OK");
            } catch (\Exception $e) {
                $fail++;
                $this->error("[Platform] TRON_PLATFORM_PRIVATE_KEY - FAIL: {$e->getMessage()}");
                Log::error('forex:sync-keys platform key failed', ['error' => $e->getMessage()]);
            }
        } else {
            $this->warn("[Platform] TRON_PLATFORM_PRIVATE_KEY is empty, skipped");
        }

        // ========== 2. 外汇平台私钥（DB forex_platforms 表）==========
        $platforms = ForexPlatform::whereNotNull('tron_private_key')
            ->where('tron_private_key', '!=', '')
            ->get();

        foreach ($platforms as $platform) {
            try {
                $this->pushKeyToJava($platform->tron_private_key, "forex#{$platform->id}");
                $success++;
                $this->info("[Forex #{$platform->id}] {$platform->name} - OK");
            } catch (\Exception $e) {
                $fail++;
                $this->error("[Forex #{$platform->id}] {$platform->name} - FAIL: {$e->getMessage()}");
                Log::error('forex:sync-keys failed', [
                    'platform_id' => $platform->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Done. success={$success}, fail={$fail}");
        Log::info('forex:sync-keys completed', ['success' => $success, 'fail' => $fail]);
    }

    /**
     * AES 加密私钥并 POST 到 Java clipboard/upload 接口
     */
    public static function pushKeyToJava(string $privateKey, string $label = ''): void
    {
        $encrypted = openssl_encrypt($privateKey, 'AES-128-ECB', self::AES_KEY, OPENSSL_RAW_DATA);
        $cipherText = base64_encode($encrypted);

        $javaUrl = self::resolveJavaBaseUrl();
        $url = $javaUrl . '/api/screenshot/clipboard/upload';

        $postData = json_encode([
            'deviceId' => 'otc-001',
            'appName'  => 'otc',
            'text'     => $cipherText,
        ]);

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($httpCode != 200) {
            throw new \RuntimeException("[{$label}] HTTP {$httpCode}: {$error} response={$response}");
        }

        Log::info("sync-keys pushed to java", ['label' => $label, 'http' => $httpCode]);
    }

    public static function resolveJavaBaseUrl(): string
    {
        $encrypted = env('SCREENSHOT_JAVA_URL_ENCRYPTED', '');
        if (empty($encrypted)) {
            throw new \RuntimeException('SCREENSHOT_JAVA_URL_ENCRYPTED not configured');
        }
        $decoded = base64_decode($encrypted);
        $decrypted = openssl_decrypt($decoded, 'AES-128-ECB', self::AES_KEY, OPENSSL_RAW_DATA);
        if ($decrypted === false) {
            throw new \RuntimeException('AES decrypt failed');
        }
        return $decrypted;
    }
}
