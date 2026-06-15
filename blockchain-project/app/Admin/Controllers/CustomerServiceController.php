<?php

namespace App\Admin\Controllers;

use App\Http\Controllers\Controller;
use App\Services\Escrow\ChatCryptoService;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerServiceController extends Controller
{
    use HasResourceActions;

    protected $chatCrypto;

    public function __construct(ChatCryptoService $chatCrypto)
    {
        $this->chatCrypto = $chatCrypto;
    }

    /**
     * Index interface.
     *
     * @param Content $content
     * @return Content
     */
    public function index(Content $content)
    {
        return $content
            ->header('客服消息管理')
            ->description('查看和回复用户消息')
            ->body($this->grid());
    }

    /**
     * Show interface.
     *
     * @param mixed   $id
     * @param Content $content
     * @return Content
     */
    public function show($id, Content $content)
    {
        return $content
            ->header('消息详情')
            ->description('查看消息详情')
            ->body($this->detail($id));
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new \stdClass());

        // 获取所有有消息的用户
        $users = DB::table('customer_service_messages')
            ->select('user_id')
            ->groupBy('user_id')
            ->get();

        $data = [];
        foreach ($users as $user) {
            $userInfo = DB::table('users')->where('id', $user->user_id)->first();
            $lastMessage = DB::table('customer_service_messages')
                ->where('user_id', $user->user_id)
                ->orderBy('created_at', 'desc')
                ->first();
            
            $unreadCount = DB::table('customer_service_messages')
                ->where('user_id', $user->user_id)
                ->where('sender_type', 1) // 用户发送的
                ->where('is_read', 0)
                ->count();

            $data[] = (object)[
                'id' => $user->user_id,
                'user_id' => $user->user_id,
                'user_name' => $userInfo->name ?? '未知',
                'user_phone' => $userInfo->phone ?? '',
                'last_message' => $this->chatCrypto->decrypt($lastMessage->content ?? ''),
                'last_message_time' => $lastMessage->created_at ?? '',
                'unread_count' => $unreadCount,
            ];
        }

        $grid->model()->setCollection(collect($data));

        $grid->column('user_id', 'User ID');
        $grid->column('user_name', '用户名');
        $grid->column('user_phone', '手机号');
        $grid->column('last_message', '最后消息')->limit(50);
        $grid->column('last_message_time', '最后消息时间');
        $grid->column('unread_count', '未读消息')->badge('danger');

        $grid->actions(function ($actions) {
            $actions->disableDelete();
            $actions->disableEdit();
            $actions->add(new \Encore\Admin\Grid\Actions\Show());
        });

        $grid->disableCreateButton();
        $grid->disableExport();
        $grid->disableBatchActions();

        return $grid;
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     * @return Show
     */
    protected function detail($id)
    {
        $show = new Show((object)['id' => $id]);

        // 获取用户信息
        $user = DB::table('users')->where('id', $id)->first();
        
        $show->field('user_id', 'User ID')->as(function () use ($id) {
            return $id;
        });
        $show->field('user_name', '用户名')->as(function () use ($user) {
            return $user->name ?? '未知';
        });
        $show->field('user_phone', '手机号')->as(function () use ($user) {
            return $user->phone ?? '';
        });

        // 获取聊天记录
        $messages = DB::table('customer_service_messages')
            ->where('user_id', $id)
            ->orderBy('created_at', 'asc')
            ->get();

        $show->field('messages', '聊天记录')->unescape()->as(function () use ($messages) {
            $html = '<div style="max-height: 500px; overflow-y: auto; border: 1px solid #ddd; padding: 15px; background: #f5f5f5;">';
            
            foreach ($messages as $msg) {
                $content = $this->chatCrypto->decrypt($msg->content);
                $time = $msg->created_at;
                $isUser = $msg->sender_type == 1;
                
                $align = $isUser ? 'left' : 'right';
                $bgColor = $isUser ? '#e3f2fd' : '#c8e6c9';
                $sender = $isUser ? '用户' : '客服';
                
                $html .= "<div style='text-align: {$align}; margin-bottom: 15px;'>";
                $html .= "<div style='display: inline-block; max-width: 70%; padding: 10px; background: {$bgColor}; border-radius: 8px;'>";
                $html .= "<div style='font-size: 12px; color: #666; margin-bottom: 5px;'>{$sender} · {$time}</div>";
                $html .= "<div style='word-wrap: break-word;'>{$content}</div>";
                $html .= "</div></div>";
            }
            
            $html .= '</div>';
            
            // 添加回复表单
            $html .= '<div style="margin-top: 20px;">';
            $html .= '<form action="/admin/customer-service/reply" method="POST">';
            $html .= csrf_field();
            $html .= "<input type='hidden' name='user_id' value='{$this->id}' />";
            $html .= '<div class="form-group">';
            $html .= '<label>回复消息</label>';
            $html .= '<textarea name="content" class="form-control" rows="3" required></textarea>';
            $html .= '</div>';
            $html .= '<button type="submit" class="btn btn-primary">发送</button>';
            $html .= '</form>';
            $html .= '</div>';
            
            return $html;
        });

        $show->panel()->tools(function ($tools) {
            $tools->disableEdit();
            $tools->disableDelete();
        });

        return $show;
    }

    /**
     * 回复用户消息
     */
    public function reply(Request $request)
    {
        $request->validate([
            'user_id' => 'required|integer',
            'content' => 'required|string',
        ]);

        $adminId = auth('admin')->id();
        $userId = $request->user_id;
        $content = $request->content;

        // 加密消息内容
        $encryptedContent = $this->chatCrypto->encrypt($content);

        // 插入消息
        $messageId = DB::table('customer_service_messages')->insertGetId([
            'user_id' => $userId,
            'sender_id' => $adminId,
            'sender_type' => 3, // 客服
            'msg_type' => 1, // 文本消息
            'content' => $encryptedContent,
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

        // 触发WebSocket事件
        event(new \App\Events\NewCustomerServiceMessage($userId, $messageData));

        admin_toastr('回复成功', 'success');
        return back();
    }
}

    /**
     * 获取所有有消息的用户列表（管理端API）
     */
    public function getUsers()
    {
        // 获取所有有消息的用户
        $users = DB::table('customer_service_messages')
            ->select('user_id')
            ->groupBy('user_id')
            ->get();

        $data = [];
        foreach ($users as $user) {
            $userInfo = DB::table('users')->where('id', $user->user_id)->first();
            $lastMessage = DB::table('customer_service_messages')
                ->where('user_id', $user->user_id)
                ->orderBy('created_at', 'desc')
                ->first();
            
            $unreadCount = DB::table('customer_service_messages')
                ->where('user_id', $user->user_id)
                ->where('sender_type', 1) // 用户发送的
                ->where('is_read', 0)
                ->count();

            $data[] = [
                'id' => $user->user_id,
                'user_id' => $user->user_id,
                'user_name' => $userInfo->name ?? '未知',
                'user_phone' => $userInfo->phone ?? '',
                'last_message' => $this->chatCrypto->decrypt($lastMessage->content ?? ''),
                'last_message_time' => $lastMessage->created_at ?? '',
                'unread_count' => $unreadCount,
            ];
        }

        return response()->json($data);
    }

    /**
     * 获取指定用户的聊天消息（管理端API）
     */
    public function getUserMessages($userId)
    {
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

        return response()->json($messages->values()->all());
    }

    /**
     * 回复用户消息（管理端API）
     */
    public function replyApi(Request $request)
    {
        $request->validate([
            'user_id' => 'required|integer',
            'content' => 'required|string',
        ]);

        $adminId = auth('admin')->id();
        $userId = $request->user_id;
        $content = $request->content;

        // 加密消息内容
        $encryptedContent = $this->chatCrypto->encrypt($content);

        // 插入消息
        $messageId = DB::table('customer_service_messages')->insertGetId([
            'user_id' => $userId,
            'sender_id' => $adminId,
            'sender_type' => 3, // 客服
            'msg_type' => 1, // 文本消息
            'content' => $encryptedContent,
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

        return response()->json(['message' => '回复成功']);
    }
