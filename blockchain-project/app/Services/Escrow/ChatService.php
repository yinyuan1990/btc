<?php

namespace App\Services\Escrow;

use App\Models\Escrow\OrderChat;
use App\Models\Escrow\EscrowOrder;
use App\Events\NewChatMessage;

class ChatService
{
    protected ChatCryptoService $crypto;

    public function __construct(ChatCryptoService $crypto)
    {
        $this->crypto = $crypto;
    }

    /**
     * 发送消息
     */
    public function sendMessage(
        int $orderId,
        int $senderId,
        int $senderType,
        string $content,
        ?string $fileUrl = null,
        int $msgType = 1
    ): OrderChat {
        $chat = OrderChat::create([
            'order_id' => $orderId,
            'sender_id' => $senderId,
            'sender_type' => $senderType,
            'msg_type' => $msgType,
            'content' => $this->crypto->encrypt($content),
            'file_url' => $fileUrl,
            'is_read' => false,
        ]);

        // 加载关联数据
        $chat->load('sender');
        // 解密后再返回
        $chat->content = $this->crypto->decrypt($chat->content);

        // 通过 WebSocket 实时推送
        broadcast(new NewChatMessage($chat))->toOthers();

        return $chat;
    }

    /**
     * 发送系统消息
     */
    public function sendSystemMessage(int $orderId, string $content): OrderChat
    {
        $chat = OrderChat::create([
            'order_id' => $orderId,
            'sender_id' => 0, // 系统消息sender_id为0
            'sender_type' => 3, // 系统消息
            'msg_type' => 1, // 文本
            'content' => $this->crypto->encrypt($content),
            'is_read' => false,
        ]);

        $chat->content = $content;
        return $chat;
    }

    /**
     * 获取聊天记录（按时间升序）
     */
    public function getMessages(int $orderId, int $page = 1, int $perPage = 50, bool $includeArchived = false): array
    {
        $query = OrderChat::where('order_id', $orderId);
        
        // 如果不需要包含归档记录，则过滤掉已归档的
        if (!$includeArchived) {
            $query->where('is_archived', 0);
        }
        
        $messages = $query->with('sender:user_id,username')
            ->orderBy('created_at', 'asc')
            ->paginate($perPage, ['*'], 'page', $page);

        $items = $messages->items();
        foreach ($items as $msg) {
            $msg->content = $this->crypto->decrypt($msg->content);
        }

        return [
            'data' => $items,
            'total' => $messages->total(),
            'current_page' => $messages->currentPage(),
            'last_page' => $messages->lastPage(),
        ];
    }

    /**
     * 获取完整聊天记录（包括归档的，用于申诉）
     */
    public function getFullMessages(int $orderId): array
    {
        $messages = OrderChat::where('order_id', $orderId)
            ->with('sender:user_id,username')
            ->orderBy('created_at', 'asc')
            ->get();

        foreach ($messages as $msg) {
            $msg->content = $this->crypto->decrypt($msg->content);
        }

        return $messages->toArray();
    }

    /**
     * 标记消息已读
     */
    public function markAsRead(int $orderId, int $userId): bool
    {
        return OrderChat::where('order_id', $orderId)
            ->where('sender_id', '!=', $userId)
            ->where('is_read', false)
            ->update(['is_read' => true]) >= 0;
    }

    /**
     * 获取未读消息数
     */
    public function getUnreadCount(int $userId): int
    {
        // 获取用户相关的所有订单
        $orderIds = EscrowOrder::where('member_id', $userId)
            ->orWhereHas('merchant', function ($q) use ($userId) {
                $q->where('user_id', $userId);
            })
            ->pluck('id');

        return OrderChat::whereIn('order_id', $orderIds)
            ->where('sender_id', '!=', $userId)
            ->where('is_read', false)
            ->count();
    }
}
