<?php
/*
 * @Descripttion: 
 * @version: 
 * @Author: GuaPi
 * @Date: 2021-07-29 10:40:49
 * @LastEditors: GuaPi
 * @LastEditTime: 2021-08-09 17:47:51
 */

namespace App\Http\Controllers\Api\V1;

use App\Models\Country;
use App\Models\InsideTradePair;
use App\Models\Translate;
use App\Models\User;
use App\Services\HuobiService\HuobiapiService;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Cache;

class CommonController extends ApiController
{
    //

    public function getTranslate2(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'lang' => '',
        ])) return $vr;

        $lang = $request->input('lang', 'zh-CN');

        $data = Translate::getTranslate($lang);
        return $this->successWithData($data);
    }

    public function getTranslate(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'lang' => '',
        ])) return $vr;

        $lang = $request->input('lang', 'zh-CN');

        $data = Translate::getTranslate($lang);
        return $this->successWithData($data);
    }

    public function uploadImage(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'image' => 'required|image|max:5120', // 最大5MB
        ])) return $vr;

        try {
            $disk_type = 'public';
            $disk = \Illuminate\Support\Facades\Storage::disk($disk_type);
            
            // 上传到 chat 目录（用于聊天图片）
            $re = $disk->put('chat', $request->image);
            
            if (!$re) {
                throw new \Exception('文件上传失败');
            }
            
            $data = ['url' => getFullPath($re), 'path' => $re];
            return $this->successWithData($data, '上传成功');
        } catch (\Exception $e) {
            \Log::error('用户端图片上传失败', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return $this->error('上传失败: ' . $e->getMessage());
        }
    }

    public function getCountryList()
    {
        $data = Country::getForeverCachedCountry();
        return $this->successWithData($data);
    }
}
