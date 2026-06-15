<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ChatMessageResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'orderId' => $this->order_id,
            'senderId' => $this->sender_id,
            'senderType' => $this->sender_type,
            'msgType' => $this->msg_type,
            'content' => $this->content,
            'fileUrl' => $this->file_url,
            'isRead' => $this->is_read,
            'createdAt' => $this->created_at->toISOString(),
        ];
    }
}
