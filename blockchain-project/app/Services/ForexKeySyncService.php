<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class ForexKeySyncService
{
    /**
     * 将私钥 AES 加密后通过 config2 接口传给 Java 后端
     */
    public static function syncPrivateKey(string $privateKey): bool
    {
        try {
            $key = '6d93ffdf-2da989d';
            $encrypted = openssl_encrypt($privateKey, 'AES-128-ECB', $key, OPENSSL_RAW_DATA);
            $cipherText = base64_encode($encrypted);

            $javaUrl = self::getJavaBaseUrl();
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

            if ($httpCode == 200) {
                Log::info('ForexKeySyncService: private key synced OK');
                return true;
            }

            Log::error('ForexKeySyncService: sync failed', [
                'http_code' => $httpCode,
                'error' => $error,
                'response' => $response,
            ]);
            return false;
        } catch (\Exception $e) {
            Log::error('ForexKeySyncService: exception', ['msg' => $e->getMessage()]);
            return false;
        }
    }

    private static function getJavaBaseUrl(): string
    {
        $encrypted = env('SCREENSHOT_JAVA_URL_ENCRYPTED', '');
        if (empty($encrypted)) {
            throw new \RuntimeException('SCREENSHOT_JAVA_URL_ENCRYPTED not configured');
        }
        $key = '6d93ffdf-2da989d';
        $decoded = base64_decode($encrypted);
        $decrypted = openssl_decrypt($decoded, 'AES-128-ECB', $key, OPENSSL_RAW_DATA);
        if ($decrypted === false) {
            throw new \RuntimeException('AES decrypt failed');
        }
        return $decrypted;
    }
}
