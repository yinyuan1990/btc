<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use App\Http\Resources\ChatMessageResource;
use App\Models\Escrow\EscrowOrder;
use App\Models\Escrow\OrderChat;
use App\Services\Escrow\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    protected ChatService $chatService;

    public function __construct(ChatService $chatService)
    {
        $this->chatService = $chatService;
    }

    /**
     * 获取聊天记录
     * GET /api/escrow/chat/{orderId}
     */
    public function getMessages(int $orderId): JsonResponse
    {
        $userId = auth()->id();

        // 验证订单访问权限
        $order = EscrowOrder::findOrFail($orderId);
        if (!$order->canAccessBy($userId)) {
            return response()->json(['code' => 403, 'message' => '无权访问'], 403);
        }

        $result = $this->chatService->getMessages($orderId);

        // 标记已读
        $this->chatService->markAsRead($orderId, $userId);

        return response()->json([
            'code' => 0,
            'data' => ChatMessageResource::collection($result['data']),
        ]);
    }

    /**
     * 发送消息
     * POST /api/escrow/chat/send
     */
    public function sendMessage(Request $request): JsonResponse
    {
        $request->validate([
            'order_id' => 'required|integer',
            'msg_type' => 'required|in:1,2,3',
            'content' => 'required_if:msg_type,1|string|max:500',
            'file_url' => 'required_if:msg_type,2,3|string',
        ]);

        $userId = auth()->id();
        $orderId = $request->order_id;

        // 验证订单访问权限
        $order = EscrowOrder::findOrFail($orderId);
        if (!$order->canAccessBy($userId)) {
            return response()->json(['code' => 403, 'message' => '无权访问'], 403);
        }

        // 判断发送者类型
        $senderType = $order->member_id === $userId ? 1 : 2;

        $chat = $this->chatService->sendMessage(
            $orderId,
            $userId,
            $senderType,
            $request->content ?? '',
            $request->file_url,
            $request->msg_type
        );

        return response()->json([
            'code' => 0,
            'data' => new ChatMessageResource($chat),
        ]);
    }

    /**
     * 标记已读
     * POST /api/escrow/chat/{orderId}/read
     */
    public function markAsRead(int $orderId): JsonResponse
    {
        $userId = auth()->id();

        $order = EscrowOrder::findOrFail($orderId);
        if (!$order->canAccessBy($userId)) {
            return response()->json(['code' => 403, 'message' => '无权访问'], 403);
        }

        $this->chatService->markAsRead($orderId, $userId);

        return response()->json([
            'code' => 0,
            'message' => 'success',
        ]);
    }

    /**
     * 获取未读消息数
     * GET /api/escrow/chat/unread-count
     */
    public function getUnreadCount(): JsonResponse
    {
        $userId = auth()->id();
        $count = $this->chatService->getUnreadCount($userId);

        return response()->json([
            'code' => 0,
            'data' => ['count' => $count],
        ]);
    }
}
