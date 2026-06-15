<?php

namespace App\Models\Escrow;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class MemberAsset extends Model
{
    protected $table = 'member_assets';

    protected $fillable = [
        'user_id', 'usdt_balance', 'usdt_frozen', 'cny_balance', 'cny_frozen'
    ];

    protected $casts = [
        'usdt_balance' => 'decimal:6',
        'usdt_frozen' => 'decimal:6',
        'cny_balance' => 'decimal:2',
        'cny_frozen' => 'decimal:2',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getAvailableUsdt(): string
    {
        return bcsub($this->usdt_balance, $this->usdt_frozen, 6);
    }

    public function getAvailableCny(): string
    {
        return bcsub($this->cny_balance, $this->cny_frozen, 2);
    }

    public static function getOrCreate(int $userId): self
    {
        return self::firstOrCreate(
            ['user_id' => $userId],
            ['usdt_balance' => 0, 'usdt_frozen' => 0, 'cny_balance' => 0, 'cny_frozen' => 0]
        );
    }
}
