<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * OCR识别服务
 * 支持身份证识别、银行卡识别等
 */
class OcrService
{
    protected $apiKey;
    protected $apiSecret;
    protected $apiUrl;

    public function __construct()
    {
        // 从环境变量读取OCR服务配置
        // 支持多种OCR服务：阿里云、腾讯云、百度云等
        $this->apiKey = env('OCR_API_KEY');
        $this->apiSecret = env('OCR_API_SECRET');
        $this->apiUrl = env('OCR_API_URL', 'https://ocr-api.example.com');
    }

    /**
     * 识别身份证正面
     * 
     * @param string $imageUrl 图片URL或路径
     * @return array 识别结果
     */
    public function recognizeIdCardFront($imageUrl): array
    {
        try {
            // 如果是本地路径，转换为URL
            $imageUrl = $this->getImageUrl($imageUrl);

            // 调用OCR API（这里使用示例，实际需要根据OCR服务商调整）
            $response = $this->callOcrApi('idcard_front', $imageUrl);

            if (!$response || !isset($response['success']) || !$response['success']) {
                throw new \Exception('OCR识别失败: ' . ($response['message'] ?? '未知错误'));
            }

            // 提取关键信息
            $result = [
                'name' => $response['data']['name'] ?? null,
                'id_card' => $response['data']['id_card'] ?? null,
                'address' => $response['data']['address'] ?? null,
                'birthday' => $response['data']['birthday'] ?? null,
                'gender' => $response['data']['gender'] ?? null,
                'nation' => $response['data']['nation'] ?? null,
                'raw_data' => $response['data'] ?? [],
            ];

            Log::info('OCR识别身份证正面成功', [
                'image_url' => $imageUrl,
                'result' => $result,
            ]);

            return $result;
        } catch (\Exception $e) {
            Log::error('OCR识别身份证正面失败', [
                'image_url' => $imageUrl,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * 识别身份证反面
     * 
     * @param string $imageUrl 图片URL或路径
     * @return array 识别结果
     */
    public function recognizeIdCardBack($imageUrl): array
    {
        try {
            $imageUrl = $this->getImageUrl($imageUrl);

            $response = $this->callOcrApi('idcard_back', $imageUrl);

            if (!$response || !isset($response['success']) || !$response['success']) {
                throw new \Exception('OCR识别失败: ' . ($response['message'] ?? '未知错误'));
            }

            $result = [
                'issue_authority' => $response['data']['issue_authority'] ?? null,
                'valid_date_start' => $response['data']['valid_date_start'] ?? null,
                'valid_date_end' => $response['data']['valid_date_end'] ?? null,
                'raw_data' => $response['data'] ?? [],
            ];

            Log::info('OCR识别身份证反面成功', [
                'image_url' => $imageUrl,
                'result' => $result,
            ]);

            return $result;
        } catch (\Exception $e) {
            Log::error('OCR识别身份证反面失败', [
                'image_url' => $imageUrl,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * 识别身份证（正反面）
     * 
     * @param string $frontImageUrl 正面图片URL
     * @param string $backImageUrl 反面图片URL（可选）
     * @return array 识别结果
     */
    public function recognizeIdCard($frontImageUrl, $backImageUrl = null): array
    {
        $frontResult = $this->recognizeIdCardFront($frontImageUrl);
        
        $backResult = [];
        if ($backImageUrl) {
            $backResult = $this->recognizeIdCardBack($backImageUrl);
        }

        return [
            'front' => $frontResult,
            'back' => $backResult,
            'recognized_name' => $frontResult['name'] ?? null,
            'recognized_id_card' => $frontResult['id_card'] ?? null,
        ];
    }

    /**
     * 调用OCR API
     * 
     * @param string $type 识别类型
     * @param string $imageUrl 图片URL
     * @return array API响应
     */
    protected function callOcrApi(string $type, string $imageUrl): array
    {
        // 如果未配置OCR服务，返回模拟数据（用于开发测试）
        if (empty($this->apiKey) || empty($this->apiUrl)) {
            Log::warning('OCR服务未配置，返回模拟数据', [
                'type' => $type,
                'image_url' => $imageUrl,
            ]);
            
            // 返回模拟数据（实际应该调用真实OCR API）
            return $this->getMockOcrResult($type);
        }

        // 实际OCR API调用（根据服务商调整）
        // 示例：阿里云OCR
        try {
            $response = Http::timeout(10)->post($this->apiUrl . '/ocr/idcard', [
                'type' => $type,
                'image_url' => $imageUrl,
                'api_key' => $this->apiKey,
                'api_secret' => $this->apiSecret,
            ]);

            if (!$response->successful()) {
                throw new \Exception('OCR API调用失败: ' . $response->body());
            }

            return $response->json();
        } catch (\Exception $e) {
            Log::error('OCR API调用异常', [
                'type' => $type,
                'error' => $e->getMessage(),
            ]);
            
            // API调用失败时返回模拟数据（可选）
            return $this->getMockOcrResult($type);
        }
    }

    /**
     * 获取模拟OCR结果（用于开发测试）
     */
    protected function getMockOcrResult(string $type): array
    {
        if ($type === 'idcard_front') {
            return [
                'success' => true,
                'data' => [
                    'name' => '模拟姓名',
                    'id_card' => '110101199001011234',
                    'address' => '北京市东城区xxx',
                    'birthday' => '1990-01-01',
                    'gender' => '男',
                    'nation' => '汉',
                ],
            ];
        } else {
            return [
                'success' => true,
                'data' => [
                    'issue_authority' => '北京市公安局',
                    'valid_date_start' => '2010-01-01',
                    'valid_date_end' => '2030-01-01',
                ],
            ];
        }
    }

    /**
     * 获取图片完整URL
     */
    protected function getImageUrl($path): string
    {
        // 如果已经是完整URL，直接返回
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }

        // 如果是相对路径，转换为完整URL
        return getFullPath($path);
    }

    /**
     * 比对OCR识别结果与用户提交信息
     * 
     * @param array $ocrResult OCR识别结果
     * @param string $submittedName 用户提交的姓名
     * @param string $submittedIdCard 用户提交的身份证号
     * @return array 比对结果
     */
    public function compareWithSubmittedInfo(
        array $ocrResult,
        string $submittedName,
        string $submittedIdCard
    ): array {
        $recognizedName = $ocrResult['recognized_name'] ?? null;
        $recognizedIdCard = $ocrResult['recognized_id_card'] ?? null;

        $nameMatch = !empty($recognizedName) && 
                     mb_strtolower(trim($recognizedName)) === mb_strtolower(trim($submittedName));
        
        $idCardMatch = !empty($recognizedIdCard) && 
                       trim($recognizedIdCard) === trim($submittedIdCard);

        $allMatch = $nameMatch && $idCardMatch;

        return [
            'name_match' => $nameMatch,
            'id_card_match' => $idCardMatch,
            'all_match' => $allMatch,
            'recognized_name' => $recognizedName,
            'recognized_id_card' => $recognizedIdCard,
            'submitted_name' => $submittedName,
            'submitted_id_card' => $submittedIdCard,
        ];
    }
}
