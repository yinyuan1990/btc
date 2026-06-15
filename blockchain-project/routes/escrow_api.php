<?php

/**
 * 托管交易 API 路由
 * 注意：这个文件被 api.php 引入，但需要使用完整的控制器命名空间
 */

// 撮合引擎回调（无需认证）
$api->group(['prefix' => 'escrow/callback'], function ($api) {
    $api->post('match', 'Escrow\\CallbackController@matchCallback');
});

// 公开 API（无需认证）
$api->group(['prefix' => 'escrow'], function ($api) {
    // 汇率相关（公开）
    $api->get('rate/okx', 'Escrow\\RateController@getOkxRate');
    $api->get('rate/current', 'Escrow\\RateController@getCurrentRate');

    // 挂单相关（公开）
    $api->get('listing/list', 'Escrow\\ListingController@list');
    $api->get('listing/{id}', 'Escrow\\ListingController@detail');

    // C2C快捷交易相关（公开）
    $api->get('c2c/getPaymentMethods', 'Escrow\\C2CController@getPaymentMethods');

    // 收款账户（公开，用于查看平台收款方式）
    $api->get('payment-account/list', 'Escrow\\PaymentAccountController@list');
    $api->get('payment-account/{id}', 'Escrow\\PaymentAccountController@detail');

    // 新手指南（公开）
    $api->get('guide', function () {
        $config = \App\Models\SystemConfig::where('key', 'guide_file')->first();
        $value = $config ? $config->value : null;
        return response()->json(['code' => 0, 'data' => $value]);
    });

    // 承兑商收款方式（公开，用于买家查看，已脱敏）
    $api->get('merchant/{merchantId}/payment-methods', 'Escrow\\MerchantPaymentMethodController@getMerchantPaymentMethods');

    // 承兑商申请要求（公开）
    $api->get('merchant/apply/requirements', 'Escrow\\MerchantApplyController@getRequirements');
});

// 托管交易路由组（需要认证 + 用户状态检查）
$api->group(['prefix' => 'escrow', 'middleware' => ['auth.api', 'check.user.status']], function ($api) {

    // 心跳 — 在线状态的唯一写入点（中间件不再写）
    $api->get('heartbeat', function () {
        $user = auth('api')->user();
        if (!$user) {
            return response()->json(['code' => 0, 'message' => 'ok']);
        }

        \Illuminate\Support\Facades\Cache::put(
            'user-is-online-' . $user->user_id,
            true,
            now()->addSeconds(15)
        );

        // 承兑商额外返回接单状态
        $merchant = \App\Models\Escrow\OtcMerchant::where('user_id', $user->user_id)
            ->where('status', \App\Models\Escrow\OtcMerchant::STATUS_ACTIVE)
            ->first();

        return response()->json([
            'code' => 0,
            'message' => 'ok',
            'data' => [
                'isMerchant' => (bool) $merchant,
                'switchOn' => $merchant ? (bool) $merchant->global_switch_status : false,
            ],
        ]);
    });

    // KYC实名认证
    $api->get('user/kyc/status', 'Escrow\\KycController@getStatus');
    $api->post('user/kyc/submit', 'Escrow\\KycController@submit');
    $api->get('user/kyc/info', 'Escrow\\KycController@getKycInfo');

    // 订单相关
    $api->post('order/create', 'Escrow\\OrderController@create');
    $api->get('order/list', 'Escrow\\OrderController@list');
    $api->get('order/{id}', 'Escrow\\OrderController@detail');
    $api->post('order/{id}/confirm-paid', 'Escrow\\OrderController@confirmPaid');
    $api->post('order/{id}/cancel', 'Escrow\\OrderController@cancel');
    $api->post('order/{id}/release', 'Escrow\\OrderController@release');
    $api->post('order/{id}/arbitration', 'Escrow\\OrderController@startArbitration');
    $api->post('order/{id}/dispute-not-paid', 'Escrow\\OrderController@disputeNotPaid');

    // 资产相关
    $api->get('asset/balance', 'Escrow\\AssetController@balance');
    $api->get('asset/logs', 'Escrow\\AssetController@logs');

    // 聊天相关
    $api->get('chat/{orderId}', 'Escrow\\ChatController@getMessages');
    $api->post('chat/send', 'Escrow\\ChatController@sendMessage');
    $api->post('chat/{orderId}/read', 'Escrow\\ChatController@markAsRead');
    $api->get('chat/unread-count', 'Escrow\\ChatController@getUnreadCount');

    // 图片上传（用于聊天）
    $api->post('upload/image', 'Escrow\\UploadController@uploadImage');

    // 客服相关
    $api->get('customer-service/messages', 'Escrow\\CustomerServiceController@getMessages');
    $api->get('customer-service/unread-count', 'Escrow\\CustomerServiceController@getUnreadCount');
    $api->post('customer-service/send', 'Escrow\\CustomerServiceController@sendMessage');
    $api->get('customer-service/tickets', 'Escrow\\CustomerServiceController@getTickets');
    $api->post('customer-service/ticket/submit', 'Escrow\\CustomerServiceController@submitTicket');
    $api->get('customer-service/ticket/{id}', 'Escrow\\CustomerServiceController@getTicketDetail');
    $api->get('customer-service/ticket/{id}/messages', 'Escrow\\CustomerServiceController@getTicketMessages');
    $api->post('customer-service/ticket/{id}/reply', 'Escrow\\CustomerServiceController@replyTicket');

    // 充提币相关
    $api->get('crypto/deposit-address', 'Escrow\\CryptoDepositWithdrawController@getDepositAddress');
    $api->get('crypto/deposit-records', 'Escrow\\CryptoDepositWithdrawController@getDepositRecords');
    $api->post('crypto/withdraw/apply', 'Escrow\\CryptoDepositWithdrawController@applyWithdraw');
    $api->get('crypto/withdraw/balance', 'Escrow\\CryptoDepositWithdrawController@getWithdrawBalance');
    $api->get('crypto/withdraw-records', 'Escrow\\CryptoDepositWithdrawController@getWithdrawRecords');
    $api->get('crypto/gas-fee', 'Escrow\\CryptoDepositWithdrawController@getGasFee');
    $api->post('crypto/withdraw/send-sms', 'Escrow\\CryptoDepositWithdrawController@sendWithdrawSmsCode');

    // 收款方式管理
    $api->get('payment-method/my-list', 'Escrow\\MerchantPaymentMethodController@getMyPaymentMethods');
    $api->post('payment-method/add', 'Escrow\\MerchantPaymentMethodController@addPaymentMethod');
    $api->put('payment-method/{id}', 'Escrow\\MerchantPaymentMethodController@updatePaymentMethod');
    $api->delete('payment-method/{id}', 'Escrow\\MerchantPaymentMethodController@deletePaymentMethod');

    // 会员收款方式（Task 25）
    $api->get('user-payment/my-list', 'Escrow\\UserPaymentController@myList');
    $api->post('user-payment/add', 'Escrow\\UserPaymentController@add');
    $api->put('user-payment/{id}', 'Escrow\\UserPaymentController@update');
    $api->delete('user-payment/{id}', 'Escrow\\UserPaymentController@delete');
    $api->post('user-payment/{id}/set-default', 'Escrow\\UserPaymentController@setDefault');

    // 收U钱包地址（Task 26）
    $api->get('user-wallet-address/default', 'Escrow\\UserWalletAddressController@getDefault');
    $api->post('user-wallet-address/default', 'Escrow\\UserWalletAddressController@setDefault');

    // 邀请信息
    $api->get('invite/info', 'Escrow\\InviteController@info');
    $api->get('invite/referrals', 'Escrow\\InviteController@referrals');

    // 推广中心
    $api->get('promotion/rules', 'Escrow\\PromotionController@getRules');
    $api->get('promotion/stats', 'Escrow\\PromotionController@getStats');

    // 承兑商申请（需要登录）
    $api->post('merchant/apply', 'Escrow\\MerchantApplyController@apply');
    $api->get('merchant/apply/status', 'Escrow\\MerchantApplyController@getStatus');
    $api->get('promotion/referrals', 'Escrow\\PromotionController@getReferrals');
    $api->get('promotion/commissions', 'Escrow\\PromotionController@getCommissions');
    $api->post('promotion/withdraw/apply', 'Escrow\\PromotionController@applyWithdraw');
    $api->get('promotion/withdraw/records', 'Escrow\\PromotionController@getWithdrawals');

    // 凭证相关
    $api->post('proof/upload', 'Escrow\\ProofController@upload');
    $api->get('proof/{orderId}', 'Escrow\\ProofController@getProofs');

    // 承兑商相关
    $api->group(['prefix' => 'merchant'], function ($api) {
        // 承兑商信息
        $api->get('info', 'Escrow\\MerchantController@getInfo');

        // 全局开关
        $api->get('global-switch', 'Escrow\\MerchantSwitchController@getStatus');
        $api->post('global-switch', 'Escrow\\MerchantSwitchController@toggle');

        // 挂单管理
        $api->get('listings', 'Escrow\\MerchantController@getMyListings');
        $api->post('listing/create', 'Escrow\\MerchantController@createListing');
        $api->put('listing/{id}', 'Escrow\\MerchantController@updateListing');
        $api->post('listing/{id}/deactivate', 'Escrow\\MerchantController@deactivateListing');
        $api->delete('listing/{id}', 'Escrow\\MerchantController@deleteListing');

        // 保证金管理
        $api->post('deposit', 'Escrow\\MerchantController@depositMargin');
        $api->post('withdraw-request', 'Escrow\\MerchantController@requestWithdrawMargin');
        $api->post('withdraw-execute', 'Escrow\\MerchantController@executeWithdrawMargin');
        $api->get('withdraw-status', 'Escrow\\MerchantController@withdrawStatus');

        // 总代理佣金
        $api->get('ga-commission/logs', 'Escrow\\MerchantController@gaCommissionLogs');

        // 分润配置
        $api->post('profit-share', 'Escrow\\MerchantController@setProfitShare');
        $api->get('profit-share', 'Escrow\\MerchantController@getProfitShare');

        // 代理管理
        $api->get('agents/stats', 'Escrow\\MerchantAgentController@stats');
        $api->get('agents/referrals', 'Escrow\\MerchantAgentController@referrals');
    });

    // 保证金充值/提现申请
    $api->post('deposit/apply', 'Escrow\\DepositController@applyDeposit');
    $api->post('withdraw/apply', 'Escrow\\DepositController@applyWithdraw');
    $api->get('deposit/platform-address', 'Escrow\\DepositController@getPlatformAddress');
    $api->get('deposit/records', 'Escrow\\DepositController@myDeposits');
    $api->get('withdraw/records', 'Escrow\\DepositController@myWithdrawals');

    // 提现相关（{id} 通配符路由必须在 withdraw/records 等固定路由之后）
    $api->post('withdraw/usdt', 'Escrow\\WithdrawController@createUsdtWithdraw');
    $api->post('withdraw/cny', 'Escrow\\WithdrawController@createCnyWithdraw');
    $api->get('withdraw/list', 'Escrow\\WithdrawController@list');
    $api->get('withdraw/{id}', 'Escrow\\WithdrawController@detail');
});

