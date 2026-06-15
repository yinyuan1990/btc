<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\ApiController;
use App\Services\Escrow\ChatCryptoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerServiceController extends ApiController
{
    protected $chatCrypto;

    public function __construct(ChatCryptoService $chatCrypto)
    {
        $this->chatCrypto = $chatCrypto;
    }

    /**
     * 获取客服聊天消息
     */
    public function getMessages()
    {
        $user = auth('api')->user();
        $userId = $user->user_id ?? $user->id; // 使用user_id作为主键

        // 标记客服发送的未读消息为已读
        DB::table('customer_service_messages')
            ->where('user_id', $userId)
            ->where('sender_type', 3) // 客服发送的
            ->where('is_read', 0)
            ->update(['is_read' => 1]);

        $messages = DB::table('customer_service_messages')
            ->where('user_id', $userId)
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function ($msg) {
                // 解密消息内容
                $msg->content = $this->chatCrypto->decrypt($msg->content);
                $msg->createdAt = $msg->created_at;
                $msg->senderId = $msg->sender_id;
                $msg->senderType = $msg->sender_type;
                $msg->msgType = $msg->msg_type;
                $msg->fileUrl = $msg->file_url;
                $msg->isRead = $msg->is_read;
                
                // 移除下划线字段
                unset($msg->created_at, $msg->updated_at, $msg->sender_id, $msg->sender_type, $msg->msg_type, $msg->file_url, $msg->is_read, $msg->user_id);
                
                return $msg;
            });

        return $this->successWithData($messages->values()->all());
    }

    /**
     * 获取未读消息数量
     */
    public function getUnreadCount()
    {
        $user = auth('api')->user();
        $userId = $user->user_id ?? $user->id;

        // 统计客服发送的未读消息数量
        $unreadCount = DB::table('customer_service_messages')
            ->where('user_id', $userId)
            ->where('sender_type', 3) // 客服发送的
            ->where('is_read', 0)
            ->count();

        return $this->successWithData(['unreadCount' => $unreadCount]);
    }

    /**
     * 发送消息给客服
     */
    public function sendMessage(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'content' => 'required|string',
            'msg_type' => 'required|integer|in:1,2',
        ])) return $vr;

        $user = auth('api')->user();
        $userId = $user->user_id ?? $user->id; // 使用user_id作为主键

        // 加密消息内容
        $encryptedContent = $this->chatCrypto->encrypt($request->content);

        $messageId = DB::table('customer_service_messages')->insertGetId([
            'user_id' => $userId,
            'order_id' => $request->order_id ?? null,
            'sender_id' => $userId,
            'sender_type' => 1, // 用户
            'msg_type' => $request->msg_type,
            'content' => $encryptedContent,
            'file_url' => $request->file_url ?? null,
            'is_read' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 获取刚插入的消息
        $message = DB::table('customer_service_messages')
            ->where('id', $messageId)
            ->first();

        // 构建消息对象（解密后）
        $messageData = [
            'id' => $message->id,
            'userId' => $message->user_id,
            'orderId' => $message->order_id,
            'senderId' => $message->sender_id,
            'senderType' => $message->sender_type,
            'msgType' => $message->msg_type,
            'content' => $request->content, // 使用原始内容
            'fileUrl' => $message->file_url,
            'isRead' => $message->is_read,
            'createdAt' => $message->created_at,
        ];

        // 触发WebSocket事件（发送给用户）
        event(new \App\Events\NewCustomerServiceMessage($userId, $messageData));

        // 触发WebSocket事件（发送给管理端）
        event(new \App\Events\NewCustomerServiceMessageToAdmin($userId, $messageData));

        return $this->successWithData(['id' => $messageId], '发送成功');
    }

    /**
     * 获取我的工单列表
     */
    public function getTickets()
    {
        $user = auth('api')->user();
        $userId = $user->user_id ?? $user->id; // 兼容不同的主键字段

        // 状态映射：数据库字符串 -> 前端数字
        $statusMap = [
            'pending' => 0,
            'processing' => 1,
            'resolved' => 2,
            'closed' => 3,
        ];

        $tickets = DB::table('customer_service_tickets')
            ->where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($ticket) use ($statusMap) {
                // 从description中提取title（第一行）
                $descriptionLines = explode("\n\n", $ticket->description, 2);
                $title = $descriptionLines[0] ?? '';
                $content = $descriptionLines[1] ?? '';
                
                $ticket->ticketNo = $ticket->ticket_no;
                $ticket->issueType = $ticket->issue_type;
                $ticket->orderNo = $ticket->order_no; // 使用order_no
                $ticket->title = $title;
                $ticket->content = $content;
                $ticket->createdAt = $ticket->created_at;
                $ticket->updatedAt = $ticket->updated_at;
                $ticket->resolvedAt = $ticket->resolved_at;
                $ticket->adminId = $ticket->admin_id;
                // 将字符串状态转换为数字状态
                $ticket->status = $statusMap[$ticket->status] ?? 0;
                
                // 解析附件JSON
                if ($ticket->attachments) {
                    $ticket->images = json_decode($ticket->attachments, true);
                } else {
                    $ticket->images = [];
                }
                
                unset($ticket->created_at, $ticket->updated_at, $ticket->resolved_at, $ticket->admin_id, $ticket->user_id, $ticket->ticket_no, $ticket->issue_type, $ticket->order_no, $ticket->description, $ticket->attachments, $ticket->admin_reply);
                
                return $ticket;
            });

        return $this->successWithData($tickets->values()->all());
    }

    /**
     * 提交工单
     */
    public function submitTicket(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'title' => 'required|string|max:200',
            'content' => 'required|string|max:2000',
            'issue_type' => 'required|string|in:order,account,payment,other',
        ])) return $vr;

        $user = auth('api')->user();
        $userId = $user->user_id ?? $user->id; // 兼容不同的主键字段

        // 生成工单编号
        $ticketNo = 'WO' . date('Ymd') . str_pad(DB::table('customer_service_tickets')->whereDate('created_at', today())->count() + 1, 3, '0', STR_PAD_LEFT);

        $ticketId = DB::table('customer_service_tickets')->insertGetId([
            'ticket_no' => $ticketNo,
            'user_id' => $userId,
            'issue_type' => $request->issue_type,
            'order_no' => $request->order_id ?? null, // 使用order_no而不是order_id
            'description' => $request->title . "\n\n" . $request->content, // 合并title和content到description
            'attachments' => $request->images ? json_encode($request->images) : null, // 使用attachments而不是images
            'status' => 'pending', // 使用字符串状态
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->successWithData([
            'id' => $ticketId,
            'ticketNo' => $ticketNo,
        ], '工单已提交');
    }

    /**
     * 获取工单详情
     */
    public function getTicketDetail($id)
    {
        $user = auth('api')->user();
        $userId = $user->user_id ?? $user->id; // 兼容不同的主键字段

        // 状态映射：数据库字符串 -> 前端数字
        $statusMap = [
            'pending' => 0,
            'processing' => 1,
            'resolved' => 2,
            'closed' => 3,
        ];

        $ticket = DB::table('customer_service_tickets')
            ->where('id', $id)
            ->where('user_id', $userId)
            ->first();

        if (!$ticket) {
            return $this->error('工单不存在');
        }

        // 从description中提取title（第一行）
        $descriptionLines = explode("\n\n", $ticket->description, 2);
        $title = $descriptionLines[0] ?? '';
        $content = $descriptionLines[1] ?? '';
        
        $ticket->ticketNo = $ticket->ticket_no;
        $ticket->issueType = $ticket->issue_type;
        $ticket->orderNo = $ticket->order_no; // 使用order_no
        $ticket->title = $title;
        $ticket->content = $content;
        $ticket->createdAt = $ticket->created_at;
        $ticket->updatedAt = $ticket->updated_at;
        $ticket->resolvedAt = $ticket->resolved_at;
        $ticket->adminId = $ticket->admin_id;
        $ticket->adminReply = $ticket->admin_reply;
        // 将字符串状态转换为数字状态
        $ticket->status = $statusMap[$ticket->status] ?? 0;
        
        // 解析附件JSON
        if ($ticket->attachments) {
            $ticket->images = json_decode($ticket->attachments, true);
        } else {
            $ticket->images = [];
        }
        
        unset($ticket->created_at, $ticket->updated_at, $ticket->resolved_at, $ticket->admin_id, $ticket->user_id, $ticket->ticket_no, $ticket->issue_type, $ticket->order_no, $ticket->description, $ticket->attachments, $ticket->admin_reply);

        return $this->successWithData($ticket);
    }

    /**
     * 获取工单聊天记录
     */
    public function getTicketMessages($id)
    {
        $user = auth('api')->user();
        $userId = $user->user_id ?? $user->id; // 兼容不同的主键字段

        // 验证工单是否属于当前用户
        $ticket = DB::table('customer_service_tickets')
            ->where('id', $id)
            ->where('user_id', $userId)
            ->first();

        if (!$ticket) {
            return $this->error('工单不存在');
        }

        // 标记客服发送的未读消息为已读
        DB::table('customer_service_messages')
            ->where('user_id', $userId)
            ->where('order_id', $id) // order_id用来存储工单ID
            ->where('sender_type', 3) // 客服发送的
            ->where('is_read', 0)
            ->update(['is_read' => 1]);

        // 获取工单相关的消息
        $messages = DB::table('customer_service_messages')
            ->where('user_id', $userId)
            ->where('order_id', $id) // order_id用来存储工单ID
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function ($msg) {
                // 解密消息内容
                $msg->content = $this->chatCrypto->decrypt($msg->content);
                $msg->createdAt = $msg->created_at;
                $msg->senderId = $msg->sender_id;
                $msg->senderType = $msg->sender_type;
                $msg->msgType = $msg->msg_type;
                $msg->fileUrl = $msg->file_url;
                $msg->isRead = $msg->is_read;
                
                // 移除下划线字段
                unset($msg->created_at, $msg->updated_at, $msg->sender_id, $msg->sender_type, $msg->msg_type, $msg->file_url, $msg->is_read, $msg->user_id, $msg->order_id);
                
                return $msg;
            });

        return $this->successWithData($messages->values()->all());
    }

    /**
     * 工单补充消息
     */
    public function replyTicket(Request $request, $id)
    {
        if ($vr = $this->verifyField($request->all(), [
            'content' => 'required|string',
            'msg_type' => 'required|integer|in:1,2',
        ])) return $vr;

        $user = auth('api')->user();
        $userId = $user->user_id ?? $user->id; // 兼容不同的主键字段

        // 验证工单是否属于当前用户
        $ticket = DB::table('customer_service_tickets')
            ->where('id', $id)
            ->where('user_id', $userId)
            ->first();

        if (!$ticket) {
            return $this->error(1001, '工单不存在');
        }

        // 检查工单状态，已完成或已关闭的工单不能补充消息
        if (in_array($ticket->status, ['resolved', 'closed'])) {
            return $this->error(1002, '该工单已关闭，无法补充消息');
        }

        // 加密消息内容
        $encryptedContent = $this->chatCrypto->encrypt($request->content);

        // 插入工单消息
        $messageId = DB::table('customer_service_messages')->insertGetId([
            'user_id' => $userId,
            'order_id' => $id, // order_id用来存储工单ID
            'sender_id' => $userId,
            'sender_type' => 1, // 用户
            'msg_type' => $request->msg_type,
            'content' => $encryptedContent,
            'file_url' => $request->file_url ?? null,
            'is_read' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 更新工单的更新时间
        DB::table('customer_service_tickets')
            ->where('id', $id)
            ->update(['updated_at' => now()]);

        // 获取刚插入的消息
        $message = DB::table('customer_service_messages')
            ->where('id', $messageId)
            ->first();

        // 构建消息对象（解密后）
        $messageData = [
            'id' => $message->id,
            'userId' => $message->user_id,
            'orderId' => $message->order_id,
            'senderId' => $message->sender_id,
            'senderType' => $message->sender_type,
            'msgType' => $message->msg_type,
            'content' => $request->content, // 使用原始内容
            'fileUrl' => $message->file_url,
            'isRead' => $message->is_read,
            'createdAt' => $message->created_at,
        ];

        // 触发WebSocket事件（发送给管理端）
        event(new \App\Events\NewCustomerServiceMessageToAdmin($userId, $messageData));

        return $this->successWithData(['id' => $messageId], '补充成功');
    }
}
