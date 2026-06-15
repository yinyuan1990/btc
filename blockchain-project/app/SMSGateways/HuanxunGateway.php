<?php

namespace App\SMSGateways;

use Overtrue\EasySms\Contracts\MessageInterface;
use Overtrue\EasySms\Contracts\PhoneNumberInterface;
use Overtrue\EasySms\Gateways\Gateway;
use Overtrue\EasySms\Support\Config;
use Overtrue\EasySms\Traits\HasHttpRequest;

class HuanxunGateway extends Gateway
{
    use HasHttpRequest;

    // 环讯短信接口（新网关地址）
    const ENDPOINT_URL = 'https://api.hxsms.com/sms/Api/ReturnJson/Send.do';

    /**
     * Send a short message.
     *
     * @param \Overtrue\EasySms\Contracts\PhoneNumberInterface $to
     * @param \Overtrue\EasySms\Contracts\MessageInterface $message
     * @param \Overtrue\EasySms\Support\Config $config
     *
     * @return array
     */
    public function send(PhoneNumberInterface $to, MessageInterface $message, Config $config)
    {
        $params = [
            'SpCode' => $config->get('sp_code'),
            'LoginName' => $config->get('login_name'),
            'Password' => $config->get('password'),
            'MessageContent' => $message->getContent(),
            'UserNumber' => $to->getNumber(),
            'SerialNumber' => time() . rand(1000, 9999),
            'ScheduleTime' => '',
            'subPort' => ''
        ];

        // 使用 form 表单格式提交（application/x-www-form-urlencoded）
        $options = [
            'verify' => false,
            'timeout' => 10,
            'form_params' => $params
        ];

        $result = $this->request('post', self::ENDPOINT_URL, $options);

        // 解析返回的JSON
        $response = json_decode($result, true);

        if (isset($response['result']) && $response['result'] == '0') {
            return $response;
        }

        throw new \Exception($response['description'] ?? '短信发送失败');
    }
}
