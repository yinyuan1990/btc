<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class EscrowOrderResource extends JsonResource
{
    public function toArray($request)
    {
        $userId = auth('api')->id();
        $isMerchant = false;
        if ($this->merchant && $this->merchant->user_id == $userId) {
            $isMerchant = true;
        }

        $listingPrice = null;
        $merchantUsdtAmount = null;
        if ($this->source === 'forex' && $this->listing_price) {
            $listingPrice = (string) $this->listing_price;
            $merchantUsdtAmount = bcdiv((string) $this->cny_amount, $listingPrice, 6);
        }

        return [
            'id' => $this->id,
            'orderNo' => $this->order_no,
            'memberId' => $this->member_id,
            'merchantId' => $this->merchant_id,
            'orderType' => $this->order_type,
            'isMerchant' => $isMerchant,
            'usdtAmount' => $this->usdt_amount,
            'cnyAmount' => $this->cny_amount,
            'price' => $this->price,
            'listingPrice' => $listingPrice,
            'merchantUsdtAmount' => $merchantUsdtAmount,
            'payType' => $this->pay_type,
            'status' => $this->status,
            'chainTxHash' => $this->chain_tx_hash,
            'timeoutAt' => $this->timeout_at ? $this->timeout_at->toISOString() : null,
            'lockedAt' => $this->locked_at ? $this->locked_at->toISOString() : null,
            'paidAt' => $this->paid_at ? $this->paid_at->toISOString() : null,
            'completedAt' => $this->completed_at ? $this->completed_at->toISOString() : null,
            'createdAt' => $this->created_at->toISOString(),
            'source' => $this->source,
            'merchant' => [
                'id' => $this->merchant ? $this->merchant->id : null,
                'user' => [
                    'username' => ($this->merchant && $this->merchant->user) ? $this->merchant->user->username : '未知商家',
                    'nickname' => ($this->merchant && $this->merchant->user) ? $this->merchant->user->username : '未知商家',
                ],
            ],
        ];
    }
}
