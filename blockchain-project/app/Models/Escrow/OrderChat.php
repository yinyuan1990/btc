<?php

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;

class OrderChat extends Model
{
    protected $table = 'order_chats';

    protected $fillable = [
        'order_id', 'sender_id', 'sender_type', 'msg_type', 'content', 'file_url', 'is_read', 'is_archived', 'archived_at', 'archive_storage'
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'is_archived' => 'boolean',
        'archived_at' => 'datetime',
    ];

    const SENDER_MEMBER = 1;
    const SENDER_MERCHANT = 2;
    const SENDER_SYSTEM = 3; // 系统/客服消息

    const MSG_TEXT = 1;
    const MSG_IMAGE = 2;
    const MSG_VIDEO = 3;

    public function order()
    {
        return $this->belongsTo(EscrowOrder::class, 'order_id');
    }

    public function sender()
    {
        return $this->belongsTo(\App\Models\User::class, 'sender_id', 'user_id');
    }

    // 别名，用于兼容
    public function user()
    {
        return $this->sender();
    }
}
