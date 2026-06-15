<?php

namespace App\Services\Escrow;

/**
 * 简单的聊天消息加解密服务（AES-256-CBC）
 * 存储时加密，返回给前端前解密，避免明文落库。
 */
class ChatCryptoService
{
    protected string $key;
    protected string $cipher = 'AES-256-CBC';

    public function __construct()
    {
        // 从 APP_KEY 派生 32 字节密钥
        $appKey = config('app.key');
        $this->key = substr(hash('sha256', (string)$appKey), 0, 32);
    }

    public function encrypt(string $plain): string
    {
        $iv = random_bytes(openssl_cipher_iv_length($this->cipher));
        $cipher = openssl_encrypt($plain, $this->cipher, $this->key, 0, $iv);
        // 结果：iv:ciphertext（base64）
        return base64_encode($iv) . ':' . $cipher;
    }

    public function decrypt(?string $cipherText): string
    {
        if (!$cipherText) {
            return '';
        }
        // 兼容已是明文的老数据
        if (!str_contains($cipherText, ':')) {
            return $cipherText;
        }
        [$ivB64, $cipher] = explode(':', $cipherText, 2);
        $iv = base64_decode($ivB64);
        $plain = openssl_decrypt($cipher, $this->cipher, $this->key, 0, $iv);
        return $plain === false ? '' : $plain;
    }
}

