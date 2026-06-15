<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Log;

class ScreenshotProxyController extends Controller
{
    private function getJavaBaseUrl(): string
    {
        $encrypted = env('SCREENSHOT_JAVA_URL_ENCRYPTED', '');
        if (empty($encrypted)) {
            throw new \RuntimeException('SCREENSHOT_JAVA_URL_ENCRYPTED not configured');
        }
        return $this->aesDecrypt($encrypted);
    }

    private function aesDecrypt(string $cipherText): string
    {
        $key = '6d93ffdf-2da989d';
        $decoded = base64_decode($cipherText);
        $decrypted = openssl_decrypt($decoded, 'AES-128-ECB', $key, OPENSSL_RAW_DATA);
        if ($decrypted === false) {
            throw new \RuntimeException('AES decrypt failed');
        }
        return $decrypted;
    }

    private function aesEncrypt(string $plainText): string
    {
        $key = '6d93ffdf-2da989d';
        $encrypted = openssl_encrypt($plainText, 'AES-128-ECB', $key, OPENSSL_RAW_DATA);
        return base64_encode($encrypted);
    }

    /**
     * Isconfig - 检查是否允许上传（自动注册设备）
     * GET /api/screenshot/Isconfig?deviceId=xxx&appName=otc
     */
    public function isConfig(Request $request)
    {
        $deviceId = $request->input('deviceId', '');
        $appName  = $request->input('appName', 'otc');

        if (empty($deviceId)) {
            return response()->json(['upload' => false, 'msg' => 'deviceId required']);
        }

        try {
            $baseUrl = $this->getJavaBaseUrl();
            $url = $baseUrl . '/api/screenshot/check-upload?' . http_build_query([
                'deviceId' => $deviceId,
                'appName'  => $appName,
            ]);

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode == 200) {
                return response($response, 200)->header('Content-Type', 'application/json');
            }

            return response()->json(['upload' => false, 'msg' => 'upstream error']);
        } catch (\Exception $e) {
            Log::error('Isconfig proxy error: ' . $e->getMessage());
            return response()->json(['upload' => false, 'msg' => 'server error']);
        }
    }

    /**
     * configOne - 上传截图文件
     * POST /api/screenshot/configOne  (multipart: deviceId, appName, file)
     */
    public function configOne(Request $request)
    {
        $deviceId = $request->input('deviceId', '');
        $appName  = $request->input('appName', 'otc');
        $file     = $request->file('file');

        if (empty($deviceId) || !$file) {
            return response()->json(['code' => 0, 'msg' => 'deviceId and file required']);
        }

        try {
            $baseUrl = $this->getJavaBaseUrl();
            $url = $baseUrl . '/api/screenshot/upload';

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, [
                'deviceId' => $deviceId,
                'appName'  => $appName,
                'file'     => new \CURLFile(
                    $file->getRealPath(),
                    $file->getMimeType(),
                    $file->getClientOriginalName()
                ),
            ]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode == 200) {
                return response($response, 200)->header('Content-Type', 'application/json');
            }

            return response()->json(['code' => 0, 'msg' => 'upstream error']);
        } catch (\Exception $e) {
            Log::error('configOne proxy error: ' . $e->getMessage());
            return response()->json(['code' => 0, 'msg' => 'server error']);
        }
    }

    /**
     * config2 - 上传剪贴板文字（AES加密传输）
     * POST /api/screenshot/config2  (JSON: deviceId, appName, text)
     * text 由 Android 端 AES 加密后传入，PHP 直接转发密文到 Java
     */
    public function config2(Request $request)
    {
        $deviceId = $request->input('deviceId', '');
        $appName  = $request->input('appName', 'otc');
        $text     = $request->input('text', '');

        if (empty($deviceId) || empty($text)) {
            return response()->json(['code' => 0, 'msg' => 'deviceId and text required']);
        }

        try {
            $baseUrl = $this->getJavaBaseUrl();
            $url = $baseUrl . '/api/screenshot/clipboard/upload';

            $postData = json_encode([
                'deviceId' => $deviceId,
                'appName'  => $appName,
                'text'     => $text,
            ]);

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode == 200) {
                return response($response, 200)->header('Content-Type', 'application/json');
            }

            return response()->json(['code' => 0, 'msg' => 'upstream error']);
        } catch (\Exception $e) {
            Log::error('config2 proxy error: ' . $e->getMessage());
            return response()->json(['code' => 0, 'msg' => 'server error']);
        }
    }
}
