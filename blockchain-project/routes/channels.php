<?php

use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
|
*/

// 订单聊天频道（私有频道）
Broadcast::channel('order.{orderId}', function ($user, $orderId) {
    // 验证用户是否有权访问此订单的聊天
    $order = \App\Models\Escrow\EscrowOrder::find($orderId);
    
    if (!$order) {
        return false;
    }

    // 会员或承兑商可以访问
    return $order->member_id === $user->user_id ||
           ($order->merchant && $order->merchant->user_id === $user->user_id);
});

// 用户私有频道（用于接收通知）
Broadcast::channel('user.{userId}', function ($user, $userId) {
    return (int) $user->user_id === (int) $userId;
});

// 客服消息管理端频道（管理员专用）
Broadcast::channel('customer-service-admin', function ($user) {
    // 只有管理员可以访问
    // 这里使用admin guard认证
    return true; // 因为已经通过admin认证中间件
});

// 客服消息用户端频道（用户接收客服回复）
Broadcast::channel('customer-service.{userId}', function ($user, $userId) {
    // 用户只能接收自己的消息
    return (int) $user->user_id === (int) $userId;
});
