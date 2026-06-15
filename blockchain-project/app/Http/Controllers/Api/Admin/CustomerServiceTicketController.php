<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\ApiController;
use App\Services\Escrow\ChatCryptoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerServiceTicketController extends ApiController
{
    protected $chatCrypto;

    public function __construct(ChatCryptoService $chatCrypto)
    {
        $this->chatCrypto = $chatCrypto;
    }
    /**
     * 获取工单列表
     */
    public function getTickets(Request $request)
    {
        $status = $request->input('status'); // pending, processing, resolved, closed
        $issueType = $request->input('issue_type');
        $keyword = $request->input('keyword');
        $page = $request->input('page', 1);
        $pageSize = $request->input('page_size', 20);

        $query = DB::table('customer_service_tickets')
            ->leftJoin('users', 'customer_service_tickets.user_id', '=', 'users.user_id')
            ->select(
                'customer_service_tickets.*',
                'users.username as user_name',
                'users.phone as user_phone'
            );

        // 筛选条件
        if ($status) {
            $query->where('customer_service_tickets.status', $status);
        }

        if ($issueType) {
            $query->where('customer_service_tickets.issue_type', $issueType);
        }

        if ($keyword) {
            $query->where(function ($q) use ($keyword) {
                $q->where('customer_service_tickets.ticket_no', 'like', "%{$keyword}%")
                    ->orWhere('customer_service_tickets.description', 'like', "%{$keyword}%")
                    ->orWhere('users.username', 'like', "%{$keyword}%")
                    ->orWhere('users.phone', 'like', "%{$keyword}%");
            });
        }

        // 获取总数
        $total = $query->count();

        // 分页
        $tickets = $query->orderBy('customer_service_tickets.created_at', 'desc')
            ->skip(($page - 1) * $pageSize)
            ->take($pageSize)
            ->get()
            ->map(function ($ticket) {
                // 从description中提取title
                $descriptionLines = explode("\n\n", $ticket->description, 2);
                $title = $descriptionLines[0] ?? '';
                $content = $descriptionLines[1] ?? '';

                return [
                    'id' => $ticket->id,
                    'ticketNo' => $ticket->ticket_no,
                    'userId' => $ticket->user_id,
                    'userName' => $ticket->user_name,
                    'userPhone' => $ticket->user_phone,
                    'issueType' => $ticket->issue_type,
                    'orderNo' => $ticket->order_no,
                    'title' => $title,
                    'content' => $content,
                    'status' => $ticket->status,
                    'attachments' => $ticket->attachments ? json_decode($ticket->attachments, true) : [],
                    'adminId' => $ticket->admin_id,
                    'adminReply' => $ticket->admin_reply,
                    'createdAt' => $ticket->created_at,
                    'updatedAt' => $ticket->updated_at,
                    'resolvedAt' => $ticket->resolved_at,
                ];
            });

        return $this->successWithData([
            'list' => $tickets,
            'total' => $total,
            'page' => $page,
            'pageSize' => $pageSize,
        ]);
    }

    /**
     * 获取工单详情
     */
    public function getTicketDetail($id)
    {
        $ticket = DB::table('customer_service_tickets')
            ->leftJoin('users', 'customer_service_tickets.user_id', '=', 'users.user_id')
            ->where('customer_service_tickets.id', $id)
            ->select(
                'customer_service_tickets.*',
                'users.username as user_name',
                'users.phone as user_phone'
            )
            ->first();

        if (!$ticket) {
            return $this->error('工单不存在');
        }

        // 从description中提取title
        $descriptionLines = explode("\n\n", $ticket->description, 2);
        $title = $descriptionLines[0] ?? '';
        $content = $descriptionLines[1] ?? '';

        return $this->successWithData([
            'id' => $ticket->id,
            'ticketNo' => $ticket->ticket_no,
            'userId' => $ticket->user_id,
            'userName' => $ticket->user_name,
            'userPhone' => $ticket->user_phone,
            'issueType' => $ticket->issue_type,
            'orderNo' => $ticket->order_no,
            'title' => $title,
            'content' => $content,
            'status' => $ticket->status,
            'attachments' => $ticket->attachments ? json_decode($ticket->attachments, true) : [],
            'adminId' => $ticket->admin_id,
            'adminReply' => $ticket->admin_reply,
            'createdAt' => $ticket->created_at,
            'updatedAt' => $ticket->updated_at,
            'resolvedAt' => $ticket->resolved_at,
        ]);
    }

    /**
     * 处理工单（接单）
     */
    public function processTicket(Request $request, $id)
    {
        $admin = auth('admin')->user();
        $adminId = $admin->admin_id ?? $admin->id;

        $ticket = DB::table('customer_service_tickets')->where('id', $id)->first();

        if (!$ticket) {
            return $this->error('工单不存在');
        }

        if ($ticket->status !== 'pending') {
            return $this->error('该工单已被处理');
        }

        DB::table('customer_service_tickets')
            ->where('id', $id)
            ->update([
                'status' => 'processing',
                'admin_id' => $adminId,
                'updated_at' => now(),
            ]);

        return $this->success('接单成功');
    }

    /**
     * 回复工单
     */
    public function replyTicket(Request $request, $id)
    {
        if ($vr = $this->verifyField($request->all(), [
            'reply' => 'required|string',
        ])) return $vr;

        $admin = auth('admin')->user();
        $adminId = $admin->admin_id ?? $admin->id;

        $ticket = DB::table('customer_service_tickets')->where('id', $id)->first();

        if (!$ticket) {
            return $this->error('工单不存在');
        }

        DB::table('customer_service_tickets')
            ->where('id', $id)
            ->update([
                'admin_reply' => $request->reply,
                'admin_id' => $adminId,
                'updated_at' => now(),
            ]);

        return $this->success('回复成功');
    }

    /**
     * 获取工单消息列表
     */
    public function getTicketMessages($id)
    {
        $ticket = DB::table('customer_service_tickets')->where('id', $id)->first();

        if (!$ticket) {
            return $this->error('工单不存在');
        }

        // 获取工单相关的消息
        $messages = DB::table('customer_service_messages')
            ->where('user_id', $ticket->user_id)
            ->where('order_id', $id) // order_id用来存储工单ID
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function ($msg) {
                // 解密消息内容
                $msg->content = $this->chatCrypto->decrypt($msg->content);
                
                return [
                    'id' => $msg->id,
                    'userId' => $msg->user_id,
                    'orderId' => $msg->order_id,
                    'senderId' => $msg->sender_id,
                    'senderType' => $msg->sender_type,
                    'msgType' => $msg->msg_type,
                    'content' => $msg->content,
                    'fileUrl' => $msg->file_url,
                    'isRead' => $msg->is_read,
                    'createdAt' => $msg->created_at,
                ];
            });

        return $this->successWithData($messages->values()->all());
    }

    /**
     * 管理员发送工单消息
     */
    public function sendMessage(Request $request, $id)
    {
        if ($vr = $this->verifyField($request->all(), [
            'content' => 'required|string',
            'msg_type' => 'required|integer|in:1,2',
        ])) return $vr;

        $admin = auth('admin')->user();
        $adminId = $admin->admin_id ?? $admin->id;

        $ticket = DB::table('customer_service_tickets')->where('id', $id)->first();

        if (!$ticket) {
            return $this->error('工单不存在');
        }

        // 加密消息内容
        $encryptedContent = $this->chatCrypto->encrypt($request->content);

        // 插入工单消息
        $messageId = DB::table('customer_service_messages')->insertGetId([
            'user_id' => $ticket->user_id,
            'order_id' => $id, // order_id用来存储工单ID
            'sender_id' => $adminId,
            'sender_type' => 3, // 客服
            'msg_type' => $request->msg_type,
            'content' => $encryptedContent,
            'file_url' => $request->file_url ?? null,
            'is_read' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 更新工单的更新时间和管理员ID
        DB::table('customer_service_tickets')
            ->where('id', $id)
            ->update([
                'admin_id' => $adminId,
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
        event(new \App\Events\NewCustomerServiceMessage($ticket->user_id, $messageData));

        return $this->successWithData(['id' => $messageId], '发送成功');
    }

    /**
     * 完成工单
     */
    public function resolveTicket(Request $request, $id)
    {
        $admin = auth('admin')->user();
        $adminId = $admin->admin_id ?? $admin->id;

        $ticket = DB::table('customer_service_tickets')->where('id', $id)->first();

        if (!$ticket) {
            return $this->error('工单不存在');
        }

        DB::table('customer_service_tickets')
            ->where('id', $id)
            ->update([
                'status' => 'resolved',
                'admin_id' => $adminId,
                'resolved_at' => now(),
                'updated_at' => now(),
            ]);

        return $this->success('工单已完成');
    }

    /**
     * 关闭工单
     */
    public function closeTicket(Request $request, $id)
    {
        $admin = auth('admin')->user();
        $adminId = $admin->admin_id ?? $admin->id;

        $ticket = DB::table('customer_service_tickets')->where('id', $id)->first();

        if (!$ticket) {
            return $this->error('工单不存在');
        }

        DB::table('customer_service_tickets')
            ->where('id', $id)
            ->update([
                'status' => 'closed',
                'admin_id' => $adminId,
                'updated_at' => now(),
            ]);

        return $this->success('工单已关闭');
    }

    /**
     * 获取工单统计
     */
    public function getStats()
    {
        $stats = [
            'pending' => DB::table('customer_service_tickets')->where('status', 'pending')->count(),
            'processing' => DB::table('customer_service_tickets')->where('status', 'processing')->count(),
            'resolved' => DB::table('customer_service_tickets')->where('status', 'resolved')->count(),
            'closed' => DB::table('customer_service_tickets')->where('status', 'closed')->count(),
            'total' => DB::table('customer_service_tickets')->count(),
        ];

        return $this->successWithData($stats);
    }
}
