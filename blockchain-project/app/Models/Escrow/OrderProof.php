<?php

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;

class OrderProof extends Model
{
    protected $table = 'order_proofs';

    protected $fillable = [
        'order_id', 'uploader_id', 'uploader_type', 'proof_type', 'file_url',
        'file_type', 'status', 'reviewed_by', 'review_reason', 'reviewed_at'
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];

    const UPLOADER_MEMBER = 1;
    const UPLOADER_MERCHANT = 2;

    const PROOF_PAYMENT = 1;   // 付款凭证
    const PROOF_RECEIPT = 2;  // 收款凭证

    const STATUS_PENDING = 0;
    const STATUS_APPROVED = 1;
    const STATUS_REJECTED = 2;

    public function order()
    {
        return $this->belongsTo(EscrowOrder::class, 'order_id');
    }

    public function uploader()
    {
        return $this->belongsTo(\App\Models\User::class, 'uploader_id', 'user_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(\App\Models\User::class, 'reviewed_by', 'user_id');
    }
}
