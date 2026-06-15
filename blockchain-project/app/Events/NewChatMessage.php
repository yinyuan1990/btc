<?php

namespace App\Events;

use App\Models\Escrow\OrderChat;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * 新聊天消息事件
 * 通过 WebSocket 实时推送
 */
class NewChatMessage implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public OrderChat $message;

    public function __construct(OrderChat $message)
    {
        $this->message = $message;
    }

    /**
     * 广播到私有频道
     */
    public function broadcastOn()
    {
        return new PrivateChannel('order.' . $this->message->order_id);
    }

    /**
     * 广播事件名称
     */
    public function broadcastAs()
    {
        return 'NewChatMessage';
    }

    /**
     * 广播数据
     */
    public function broadcastWith()
    {
        return [
            'id' => $this->message->id,
            'order_id' => $this->message->order_id,
            'sender_id' => $this->message->sender_id,
            'sender_type' => $this->message->sender_type,
            'content' => $this->message->content,
            'file_url' => $this->message->file_url,
            'file_type' => $this->message->file_type,
            'created_at' => $this->message->created_at->toIso8601String(),
            'sender' => [
                'id' => $this->message->sender->user_id ?? null,
                'username' => $this->message->sender->username ?? '系统',
            ],
        ];
    }
}
