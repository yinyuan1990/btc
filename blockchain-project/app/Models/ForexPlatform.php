<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class ForexPlatform extends Model
{
    protected $table = 'forex_platforms';

    protected $fillable = [
        'name', 'appid', 'secret', 'callback_url', 'wallet_address',
        'tron_address', 'tron_private_key', 'pool_balance', 'total_deposited',
        'ip_whitelist', 'status',
        'buy_fee_rate', 'sell_fee_rate', 'withdraw_fee',
        'login_account', 'login_password',
    ];

    protected $casts = [
        'ip_whitelist' => 'array',
        'status' => 'integer',
        'pool_balance' => 'decimal:6',
        'total_deposited' => 'decimal:6',
        'buy_fee_rate' => 'decimal:3',
        'sell_fee_rate' => 'decimal:3',
        'withdraw_fee' => 'decimal:6',
    ];

    protected $hidden = ['secret', 'tron_private_key', 'login_password'];

    public function isActive(): bool
    {
        return $this->status === 1;
    }

    public static function generateAppId(): string
    {
        return 'FX' . strtoupper(bin2hex(random_bytes(8)));
    }

    public static function generateSecret(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Generate a TRON address + private key using secp256k1
     * Returns ['address' => 'T...', 'private_key' => 'hex...']
     */
    public static function generateTronWallet(): array
    {
        try {
            $ec = new \Elliptic\EC('secp256k1');
            $key = $ec->genKeyPair();
            $privateKey = $key->getPrivate('hex');

            $pubHex = $key->getPublic(false, 'hex');
            // Remove 04 prefix (uncompressed public key marker)
            $pubHex = substr($pubHex, 2);

            $hash = \kornrunner\Keccak::hash(hex2bin($pubHex), 256);
            // Take last 20 bytes
            $addressHex = '41' . substr($hash, -40);

            // Base58Check encode
            $address = self::hexToBase58Check($addressHex);

            return [
                'address' => $address,
                'private_key' => $privateKey,
            ];
        } catch (\Exception $e) {
            Log::error('Failed to generate TRON wallet', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    private static function hexToBase58Check(string $hex): string
    {
        $bytes = hex2bin($hex);
        $hash1 = hash('sha256', $bytes, true);
        $hash2 = hash('sha256', $hash1, true);
        $checksum = substr($hash2, 0, 4);
        $payload = $bytes . $checksum;

        $base58chars = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
        $num = gmp_init(bin2hex($payload), 16);
        $result = '';
        $zero = gmp_init(0);
        $base = gmp_init(58);

        while (gmp_cmp($num, $zero) > 0) {
            list($num, $rem) = gmp_div_qr($num, $base);
            $result = $base58chars[gmp_intval($rem)] . $result;
        }

        // Leading zero bytes
        for ($i = 0; $i < strlen($payload) && $payload[$i] === "\x00"; $i++) {
            $result = '1' . $result;
        }

        return $result;
    }
}
