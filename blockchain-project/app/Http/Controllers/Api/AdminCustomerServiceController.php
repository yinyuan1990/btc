<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\ApiController;
use App\Services\Escrow\ChatCryptoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminCustomerServiceController extends ApiController
{
    protected $chatCrypto;

    public function __construct(ChatCryptoService $chatCrypto)
    {
        $this->chatCrypto = $chatCrypto;
    }

    /**
     * 获取所有有消息的用户列表
     */
    public function getUsers()
    {
        $users = DB::table('customer_service_messages')
            ->select(
                'user_id',
                DB::raw('MAX(created_at) as last_msg_time'),
                DB::raw('SUM(CASE WHEN sender_type = 1 AND is_read = 0 THEN 1 ELSE 0 END) as unread_count')
            )
            ->groupBy('user_id')
            ->orderByDesc('unread_count')
            ->orderByDesc('last_msg_time')
            ->get();

        $data = [];
        foreach ($users as $user) {
            $userInfo = DB::table('users')->where('user_id', $user->user_id)->first();
            $lastMessage = DB::table('customer_service_messages')
                ->where('user_id', $user->user_id)
                ->orderBy('created_at', 'desc')
                ->first();

            $data[] = [
                'id' => $user->user_id,
                'user_id' => $user->user_id,
                'user_name' => $userInfo->username ?? $userInfo->name ?? '用户' . $user->user_id,
                'user_phone' => $userInfo->phone ?? '',
                'last_message' => $this->chatCrypto->decrypt($lastMessage->content ?? ''),
                'last_message_time' => $lastMessage->created_at ?? '',
                'unread_count' => (int) $user->unread_count,
                'assigned_admin_id' => $userInfo->assigned_admin_id ?? null,
                'assigned_admin_name' => $userInfo->assigned_admin_name ?? null,
                'assigned_at' => $userInfo->assigned_at ?? null,
            ];
        }

        return $this->successWithData($data);
    }

    /**
     * 认领用户（防止抢单）
     */
    public function claimUser($userId)
    {
        $admin = auth('admin')->user();
        $adminId = $admin->id;
        $adminName = $admin->username ?? $admin->name ?? '客服' . $adminId;

        try {
            // 使用数据库锁防止并发抢单
            DB::beginTransaction();
            
            // 锁定该用户记录（FOR UPDATE）
            $user = DB::table('users')
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();
            
            if (!$user) {
                DB::rollBack();
                return $this->error('用户不存在');
            }
            
            // 检查是否已被认领
            if ($user->assigned_admin_id) {
                DB::rollBack();
                
                // 如果是自己认领的，返回成功
                if ($user->assigned_admin_id == $adminId) {
                    return $this->success('该用户已由您负责');
                }
                
                return $this->error('该用户已被 ' . ($user->assigned_admin_name ?? '其他客服') . ' 接入');
            }
            
            // 认领用户
            DB::table('users')
                ->where('user_id', $userId)
                ->update([
                    'assigned_admin_id' => $adminId,
                    'assigned_admin_name' => $adminName,
                    'assigned_at' => now(),
                ]);
            
            DB::commit();
            
            return $this->successWithData([
                'assigned_admin_id' => $adminId,
                'assigned_admin_name' => $adminName,
            ], '成功接入该用户');
            
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->error('认领失败: ' . $e->getMessage());
        }
    }

    /**
     * 释放用户（取消认领）
     */
    public function releaseUser($userId)
    {
        $admin = auth('admin')->user();
        $adminId = $admin->id;

        try {
            DB::beginTransaction();
            
            $user = DB::table('users')
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();
            
            if (!$user) {
                DB::rollBack();
                return $this->error('用户不存在');
            }
            
            // 只能释放自己认领的用户
            if ($user->assigned_admin_id != $adminId) {
                DB::rollBack();
                return $this->error('该用户不是由您负责');
            }
            
            // 释放用户
            DB::table('users')
                ->where('user_id', $userId)
                ->update([
                    'assigned_admin_id' => null,
                    'assigned_admin_name' => null,
                    'assigned_at' => null,
                ]);
            
            DB::commit();
            
            return $this->success('已释放该用户');
            
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->error('释放失败: ' . $e->getMessage());
        }
    }

    /**
     * 获取指定用户的聊天消息
     */
    public function getUserMessages($userId)
    {
        // 标记该用户的未读消息为已读
        DB::table('customer_service_messages')
            ->where('user_id', $userId)
            ->where('sender_type', 1) // 用户发送的
            ->where('is_read', 0)
            ->update(['is_read' => 1]);

        $messages = DB::table('customer_service_messages')
            ->where('user_id', $userId)
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function ($msg) {
                return [
                    'id' => $msg->id,
                    'userId' => $msg->user_id,
                    'orderId' => $msg->order_id,
                    'senderId' => $msg->sender_id,
                    'senderType' => $msg->sender_type,
                    'msgType' => $msg->msg_type,
                    'content' => $this->chatCrypto->decrypt($msg->content),
                    'fileUrl' => $msg->file_url,
                    'isRead' => $msg->is_read,
                    'createdAt' => $msg->created_at,
                ];
            });

        return $this->successWithData($messages->values()->all());
    }

    /**
     * 回复用户消息
     */
    public function reply(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'user_id' => 'required|integer',
            'content' => 'required|string',
        ])) return $vr;

        $adminId = auth('admin')->id();
        $userId = $request->user_id;
        $content = $request->content;
        // 支持图片消息：msg_type=2 表示图片，file_url 为图片地址
        $msgType = (int) $request->input('msg_type', 1);
        $fileUrl = $request->input('file_url');

        // 加密消息内容
        $encryptedContent = $this->chatCrypto->encrypt($content);

        // 插入消息
        $messageId = DB::table('customer_service_messages')->insertGetId([
            'user_id' => $userId,
            'sender_id' => $adminId,
            'sender_type' => 3, // 客服
            'msg_type' => $msgType,
            'content' => $encryptedContent,
            'file_url' => $fileUrl,
            'is_read' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 标记用户的消息为已读
        DB::table('customer_service_messages')
            ->where('user_id', $userId)
            ->where('sender_type', 1)
            ->where('is_read', 0)
            ->update(['is_read' => 1]);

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
            'content' => $content, // 使用原始内容
            'fileUrl' => $message->file_url,
            'isRead' => $message->is_read,
            'createdAt' => $message->created_at,
        ];

        // 触发WebSocket事件（发送给用户）
        event(new \App\Events\NewCustomerServiceMessage($userId, $messageData));

        return $this->successWithData(['id' => $messageId], '回复成功');
    }

    /**
     * 上传图片
     */
    public function uploadImage(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'image' => 'required|image|max:5120',
        ])) return $vr;

        try {
            $file = $request->file('image');
            $extension = strtolower($file->getClientOriginalExtension()) ?: 'png';
            $filename = 'chat/' . date('Ymd') . '/' . uniqid() . '.' . $extension;

            $disk = \Illuminate\Support\Facades\Storage::disk('minio');
            $disk->put($filename, file_get_contents($file->getRealPath()), 'public');
            $url = $disk->url($filename);

            \Log::info('客服图片上传成功 [MinIO]', ['path' => $filename, 'url' => $url]);

            return $this->successWithData(['url' => $url, 'path' => $filename], '上传成功');
        } catch (\Exception $e) {
            \Log::error('客服图片上传失败', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return $this->error('上传失败: ' . $e->getMessage());
        }
    }
}
