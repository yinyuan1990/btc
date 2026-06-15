<?php
use Illuminate\Support\Facades\Route;

// 登录/注册（无需认证）
Route::post('admin-api/login', 'Api\Admin\AuthController@login');
Route::post('admin-api/register', 'Api\Admin\AuthController@register');

Route::group(['prefix' => 'admin-api', 'middleware' => ['auth:admin']], function () {

    // ==================== 认证 ====================
    Route::post('logout', 'Api\Admin\AuthController@logout');
    Route::get('user/info', function () {
        $admin = auth('admin')->user();
        $permissions = $admin->role === 'super_admin' ? ['*'] : ($admin->permissions ?? []);
        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'id' => $admin->id,
                'username' => $admin->username,
                'role' => $admin->role,
                'permissions' => $permissions,
            ]
        ]);
    });

    // ==================== 操作日志 ====================
    Route::get('admin/logs/export', 'Api\Admin\AdminLogController@export');
    Route::get('admin/logs/{id}', 'Api\Admin\AdminLogController@detail')->where('id', '[0-9]+');
    Route::get('admin/logs', 'Api\Admin\AdminLogController@list');

    // ==================== 用户管理 ====================
    Route::get('admin/users', 'Admin\UserController@index');
    Route::get('admin/users/export', 'Admin\UserController@export');
    Route::get('admin/users/{id}', 'Admin\UserController@show');
    Route::post('admin/users/{id}/freeze', 'Admin\UserController@freeze');
    Route::post('admin/users/{id}/ban', 'Admin\UserController@ban');
    Route::post('admin/users/{id}/unfreeze', 'Admin\UserController@unfreeze');

    // KYC审核
    Route::get('admin/kyc/pending', 'Admin\UserController@pendingKyc');
    Route::post('admin/kyc/{id}/approve', 'Admin\UserController@approveKyc');
    Route::post('admin/kyc/{id}/reject', 'Admin\UserController@rejectKyc');

    // 承兑商审核
    Route::get('admin/merchants/pending', 'Admin\UserController@pendingMerchants');
    Route::post('admin/merchants/{id}/approve', 'Admin\UserController@approveMerchant');
    Route::post('admin/merchants/{id}/reject', 'Admin\UserController@rejectMerchant');

    // ==================== 订单管理 ====================
    Route::get('admin/order/list', 'Api\Admin\OrderManageController@list');
    Route::get('admin/order/stats', 'Api\Admin\OrderManageController@stats');
    Route::get('admin/order/trend', 'Api\Admin\OrderManageController@trend');
    Route::get('admin/order/{id}', 'Api\Admin\OrderManageController@detail');
    Route::get('admin/order/{id}/chat', 'Api\Admin\OrderManageController@getChatMessages');
    Route::post('admin/order/{id}/chat/send', 'Api\Admin\OrderManageController@sendChatMessage');
    Route::post('admin/order/{id}/force-release', 'Api\Admin\OrderManageController@forceRelease');
    Route::post('admin/order/{id}/force-cancel', 'Api\Admin\OrderManageController@forceCancel');
    Route::get('admin/order/{id}/profit-log', 'Api\Admin\OrderManageController@profitLog');
    Route::get('admin/profit-logs', 'Api\Admin\OrderManageController@profitLogs');

    // ==================== 挂单管理 ====================
    Route::get('admin/listing/list', 'Api\Admin\ListingManageController@list');
    Route::get('admin/listing/stats', 'Api\Admin\ListingManageController@stats');
    Route::post('admin/listing/{id}/force-offline', 'Api\Admin\ListingManageController@forceOffline');
    Route::post('admin/listing/{id}/force-online', 'Api\Admin\ListingManageController@forceOnline');

    // ==================== 买卖U流动明细 ====================
    Route::get('admin/fund-flow/list', 'Api\Admin\FundFlowController@list');
    Route::get('admin/fund-flow/stats', 'Api\Admin\FundFlowController@stats');

    // ==================== 仲裁管理 ====================
    Route::get('admin/arbitration/list', 'Api\Admin\ArbitrationController@list');
    Route::get('admin/arbitration/stats', 'Api\Admin\ArbitrationController@stats');
    Route::get('admin/arbitration/{id}', 'Api\Admin\ArbitrationController@detail');
    Route::post('admin/arbitration/{id}/execute', 'Api\Admin\ArbitrationController@execute');

    // ==================== 承兑商管理 ====================
    Route::get('admin/merchant/list', 'Api\Admin\MerchantManageController@list');
    Route::get('admin/merchant/stats', 'Api\Admin\MerchantManageController@stats');
    Route::get('admin/merchant/{id}', 'Api\Admin\MerchantManageController@detail');
    Route::post('admin/merchant/{id}/approve', 'Api\Admin\MerchantManageController@approve');
    Route::post('admin/merchant/{id}/toggle-freeze', 'Api\Admin\MerchantManageController@toggleFreeze');
    Route::post('admin/merchant/{id}/freeze', 'Api\Admin\MerchantManageController@freeze');
    Route::post('admin/merchant/{id}/ban', 'Api\Admin\MerchantManageController@ban');
    Route::post('admin/merchant/{id}/unfreeze', 'Api\Admin\MerchantManageController@unfreeze');
    Route::post('admin/merchant/{id}/fee-rate', 'Api\Admin\MerchantManageController@updateFeeRate');
    Route::post('admin/merchant/{id}/set-general-agent', 'Api\Admin\MerchantManageController@setGeneralAgent');

    // ==================== 凭证审核 ====================
    Route::get('admin/proof/pending', 'Api\Admin\ProofReviewController@pending');
    Route::get('admin/proof/stats', 'Api\Admin\ProofReviewController@stats');
    Route::get('admin/proof/{id}', 'Api\Admin\ProofReviewController@detail');
    Route::post('admin/proof/{id}/review', 'Api\Admin\ProofReviewController@review');

    // ==================== 提现管理 ====================
    Route::get('admin/withdraw/list', 'Api\Admin\WithdrawManageController@list');
    Route::get('admin/withdraw/stats', 'Api\Admin\WithdrawManageController@stats');
    Route::get('admin/withdraw/{id}', 'Api\Admin\WithdrawManageController@detail');
    Route::post('admin/withdraw/{id}/review', 'Api\Admin\WithdrawManageController@review');

    // ==================== 分润配置 ====================
    Route::get('admin/profit-share/config', 'Api\Admin\ProfitShareController@getConfig');
    Route::post('admin/profit-share/config', 'Api\Admin\ProfitShareController@setConfig');
    Route::get('admin/profit-share/stats', 'Api\Admin\ProfitShareController@stats');
    Route::get('admin/profit-share/logs', 'Api\Admin\ProfitShareController@logs');

    // ==================== 收款账户 ====================
    Route::get('admin/payment-account/list', 'Api\Admin\PaymentAccountController@list');
    Route::post('admin/payment-account/create', 'Api\Admin\PaymentAccountController@create');
    Route::put('admin/payment-account/{id}', 'Api\Admin\PaymentAccountController@update');
    Route::post('admin/payment-account/{id}/toggle-status', 'Api\Admin\PaymentAccountController@toggleStatus');
    Route::delete('admin/payment-account/{id}', 'Api\Admin\PaymentAccountController@delete');

    // ==================== USDT充提审核 ====================
    Route::get('admin/deposit-records', 'Api\Admin\DepositAuditController@depositList');
    Route::get('admin/withdrawal-records', 'Api\Admin\DepositAuditController@withdrawList');
    Route::post('admin/deposit-records/{id}/verify', 'Api\Admin\DepositAuditController@verifyDeposit');
    Route::post('admin/deposit-records/{id}/review', 'Api\Admin\DepositAuditController@reviewDeposit');
    Route::post('admin/withdrawal-records/{id}/review', 'Api\Admin\DepositAuditController@reviewWithdraw');
    Route::post('admin/withdrawal-records/{id}/retry-transfer', 'Api\Admin\DepositAuditController@retryWithdrawTransfer');

    // ==================== 加密提现审核 ====================
    Route::get('admin/crypto-withdraw/list', 'Api\Admin\CryptoWithdrawAuditController@list');
    Route::post('admin/crypto-withdraw/{id}/review', 'Api\Admin\CryptoWithdrawAuditController@review');

    // ==================== 系统配置 ====================
    Route::get('admin/config/deposit', 'Admin\ConfigController@getDepositConfig');
    Route::post('admin/config/deposit', 'Admin\ConfigController@updateDepositConfig');
    Route::get('admin/config/rate', 'Admin\ConfigController@getRateConfig');
    Route::post('admin/config/rate', 'Admin\ConfigController@updateRateConfig');
    Route::post('admin/config/rate/test', 'Admin\ConfigController@testRateConnection');
    Route::get('admin/config/order', 'Admin\ConfigController@getOrderConfig');
    Route::post('admin/config/order', 'Admin\ConfigController@updateOrderConfig');
    Route::get('admin/config/fee', 'Admin\ConfigController@getFeeConfig');
    Route::post('admin/config/fee', 'Admin\ConfigController@updateFeeConfig');
    Route::get('admin/config/profit-share', 'Admin\ConfigController@getProfitShareConfig');
    Route::post('admin/config/profit-share', 'Admin\ConfigController@updateProfitShareConfig');
    Route::get('admin/config/customer-service', 'Admin\ConfigController@getCustomerServiceConfig');
    Route::post('admin/config/customer-service', 'Admin\ConfigController@updateCustomerServiceConfig');
    Route::get('admin/config/history', 'Admin\ConfigController@getConfigHistory');
    Route::post('admin/config/history/{id}/rollback', 'Admin\ConfigController@rollbackConfig');
    Route::get('admin/config/email', 'Admin\ConfigController@getEmailConfig');
    Route::post('admin/config/email/test', 'Admin\ConfigController@sendTestEmail');
    Route::get('admin/config/sms', 'Admin\ConfigController@getSmsConfig');
    Route::post('admin/config/sms', 'Admin\ConfigController@updateSmsConfig');
    Route::post('admin/config/sms/test', 'Admin\ConfigController@sendTestSms');
    Route::post('admin/config/sms/toggle-test-mode', 'Admin\ConfigController@toggleSmsTestMode');
    Route::get('admin/config/order-notify-templates', 'Admin\ConfigController@getOrderNotifyTemplates');
    Route::post('admin/config/order-notify-templates', 'Admin\ConfigController@updateOrderNotifyTemplates');

    // ==================== 汇率配置 ====================
    Route::get('admin/rate-config/current', 'Admin\RateConfigController@getCurrent');
    Route::get('admin/rate-config/history', 'Admin\RateConfigController@getHistory');
    Route::post('admin/rate-config/save', 'Admin\RateConfigController@save');
    Route::post('admin/rate-config/refresh', 'Admin\RateConfigController@refreshCache');
    Route::match(['get', 'post'], 'admin/rate-config/auto-setting', 'Admin\RateConfigController@autoRateSetting');
    Route::post('admin/rate-config/fetch-auto', 'Admin\RateConfigController@fetchAutoRate');
    Route::get('admin/rate-config/merchant', 'Admin\RateConfigController@getMerchantRates');
    Route::post('admin/rate-config/merchant', 'Admin\RateConfigController@saveMerchantRate');
    Route::delete('admin/rate-config/merchant/{id}', 'Admin\RateConfigController@deleteMerchantRate');

    // ==================== 合约管理 ====================
    Route::get('admin/contract/overview', 'Admin\ContractController@overview');
    Route::get('admin/contract/transactions', 'Admin\ContractController@transactions');
    Route::post('admin/contract/lock', 'Admin\ContractController@lockUSDT');
    Route::post('admin/contract/release', 'Admin\ContractController@releaseUSDT');

    // ==================== 资金审计验证 ====================
    Route::get('admin/asset-audit/verify', 'Admin\AssetAuditController@verify');

    // ==================== 合约链上配置（新合约 OXPAYEscrow）====================
    Route::get('admin/contract-config/overview', 'Admin\ContractConfigController@overview');
    Route::post('admin/contract-config/fee-rate', 'Admin\ContractConfigController@setDefaultFeeRate');
    Route::post('admin/contract-config/merchant-fee-rate', 'Admin\ContractConfigController@setMerchantFeeRate');
    Route::post('admin/contract-config/fee-addresses', 'Admin\ContractConfigController@setFeeAddresses');
    Route::post('admin/contract-config/fee-ratios', 'Admin\ContractConfigController@setFeeRatios');
    Route::post('admin/contract-config/batch-settle', 'Admin\ContractConfigController@batchSettleFees');
    Route::get('admin/contract-config/merchant', 'Admin\ContractConfigController@getMerchantOnChain');
    Route::get('admin/contract-config/order/{id}', 'Admin\ContractConfigController@getOrderOnChain');
    Route::get('admin/contract-config/forex-balance', 'Admin\ContractConfigController@getForexBalance');

    // ==================== 数据统计 ====================
    Route::get('admin/stats/overview', 'Admin\StatsController@overview');
    Route::get('admin/stats/trade', function () {
        return response()->json(['code' => 0, 'message' => 'success', 'data' => []]);
    });
    Route::get('admin/stats/profit', function () {
        return response()->json(['code' => 0, 'message' => 'success', 'data' => []]);
    });
    Route::get('admin/stats/merchant', function () {
        return response()->json(['code' => 0, 'message' => 'success', 'data' => []]);
    });
    Route::get('admin/stats/asset', function () {
        return response()->json(['code' => 0, 'message' => 'success', 'data' => []]);
    });
    Route::get('admin/stats/gas', function () {
        return response()->json(['code' => 0, 'message' => 'success', 'data' => []]);
    });
    Route::get('admin/stats/export', function () {
        return response()->json(['code' => 0, 'message' => 'success', 'data' => []]);
    });

    // ==================== 代理管理 ====================
    Route::get('admin/agent/list', 'Admin\AgentController@index');
    Route::get('admin/agent/commission-config', 'Admin\AgentController@getCommissionConfig');
    Route::post('admin/agent/commission-config', 'Admin\AgentController@updateCommissionConfig');
    Route::get('admin/agent/withdrawal/list', 'Admin\AgentController@withdrawalList');
    Route::post('admin/agent/withdrawal/{id}/review', 'Admin\AgentController@reviewWithdrawal');
    Route::get('admin/agent/{id}', 'Admin\AgentController@show');
    Route::get('admin/agent/{id}/promotion-data', 'Admin\AgentController@promotionData');

    // ==================== 外汇平台管理 ====================
    Route::get('admin/forex-platform/list', 'Api\Admin\ForexPlatformController@list');
    Route::post('admin/forex-platform/create', 'Api\Admin\ForexPlatformController@store');
    Route::get('admin/forex-platform/reconciliation-summary', 'Api\Admin\ForexPlatformController@reconciliationSummary');
    Route::get('admin/forex-platform/{id}', 'Api\Admin\ForexPlatformController@detail')->where('id', '[0-9]+');
    Route::put('admin/forex-platform/{id}', 'Api\Admin\ForexPlatformController@update')->where('id', '[0-9]+');
    Route::post('admin/forex-platform/{id}/toggle-status', 'Api\Admin\ForexPlatformController@toggleStatus');
    Route::post('admin/forex-platform/{id}/reset-secret', 'Api\Admin\ForexPlatformController@resetSecret');
    Route::post('admin/forex-platform/{id}/reset-login-password', 'Api\Admin\ForexPlatformController@resetLoginPassword');
    Route::post('admin/forex-platform/{id}/deposit-pool', 'Api\Admin\ForexPlatformController@depositToPool');
    Route::get('admin/forex-platform/{id}/pool-info', 'Api\Admin\ForexPlatformController@poolInfo');
    Route::get('admin/forex-platform/{id}/reconciliation', 'Api\Admin\ForexPlatformController@reconciliation');
    Route::get('admin/forex-withdraw/list', 'Api\Admin\ForexPlatformController@withdrawList');
    Route::post('admin/forex-withdraw/{id}/approve', 'Api\Admin\ForexPlatformController@withdrawApprove');
    Route::post('admin/forex-withdraw/{id}/reject', 'Api\Admin\ForexPlatformController@withdrawReject');
    Route::post('admin/forex-platform/{id}/withdraw-fee', 'Api\Admin\ForexPlatformController@updateWithdrawFee');

    // ==================== B端商户管理 ====================
    Route::get('admin/b-merchant/list', 'Admin\BMerchantController@index');
    Route::post('admin/b-merchant/create', 'Admin\BMerchantController@store');
    Route::put('admin/b-merchant/{id}', 'Admin\BMerchantController@update');
    Route::post('admin/b-merchant/{id}/toggle-status', 'Admin\BMerchantController@toggleStatus');
    Route::get('admin/b-merchant/{id}/api-config', 'Admin\BMerchantController@getApiConfig');
    Route::post('admin/b-merchant/{id}/api-config', 'Admin\BMerchantController@updateApiConfig');
    Route::post('admin/b-merchant/{id}/reset-api-key', 'Admin\BMerchantController@resetApiKey');

    // ==================== B端会员管理 ====================
    Route::get('admin/b-member/accounts', 'Admin\BMemberManageController@accountList');
    Route::get('admin/b-member/accounts/{id}', 'Admin\BMemberManageController@accountDetail');
    Route::get('admin/b-member/accounts/{id}/balance-logs', 'Admin\BMemberManageController@balanceLogs');
    Route::post('admin/b-member/accounts/{id}/toggle-status', 'Admin\BMemberManageController@toggleAccountStatus');
    Route::post('admin/b-member/accounts/{id}/adjust-balance', 'Admin\BMemberManageController@adjustBalance');
    Route::get('admin/b-member/deposits', 'Admin\BMemberManageController@depositList');
    Route::post('admin/b-member/deposits/{id}/review', 'Admin\BMemberManageController@reviewDeposit');
    Route::get('admin/b-member/withdrawals', 'Admin\BMemberManageController@withdrawalList');
    Route::post('admin/b-member/withdrawals/{id}/review', 'Admin\BMemberManageController@reviewWithdrawal');
    Route::post('admin/b-member/withdrawals/{id}/complete', 'Admin\BMemberManageController@completeWithdrawal');

    // ==================== 客服中心 ====================
    Route::get('admin/customer-service/users', 'Api\AdminCustomerServiceController@getUsers');
    Route::get('admin/customer-service/messages/{userId}', 'Api\AdminCustomerServiceController@getUserMessages');
    Route::post('admin/customer-service/reply', 'Api\AdminCustomerServiceController@reply');
    Route::post('admin/customer-service/upload-image', 'Api\AdminCustomerServiceController@uploadImage');
    Route::post('admin/customer-service/claim/{userId}', 'Api\AdminCustomerServiceController@claimUser');
    Route::post('admin/customer-service/release/{userId}', 'Api\AdminCustomerServiceController@releaseUser');
    Route::get('admin/customer-service/tickets', 'Api\Admin\CustomerServiceTicketController@getTickets');
    Route::get('admin/customer-service/tickets/stats', 'Api\Admin\CustomerServiceTicketController@getStats');
    Route::get('admin/customer-service/ticket/{id}', 'Api\Admin\CustomerServiceTicketController@getTicketDetail');
    Route::get('admin/customer-service/ticket/{id}/messages', 'Api\Admin\CustomerServiceTicketController@getTicketMessages');
    Route::post('admin/customer-service/ticket/{id}/process', 'Api\Admin\CustomerServiceTicketController@processTicket');
    Route::post('admin/customer-service/ticket/{id}/reply', 'Api\Admin\CustomerServiceTicketController@replyTicket');
    Route::post('admin/customer-service/ticket/{id}/send-message', 'Api\Admin\CustomerServiceTicketController@sendMessage');
    Route::post('admin/customer-service/ticket/{id}/resolve', 'Api\Admin\CustomerServiceTicketController@resolveTicket');
    Route::post('admin/customer-service/ticket/{id}/close', 'Api\Admin\CustomerServiceTicketController@closeTicket');

    // ==================== 异常转账管理 ====================
    Route::get('admin/transfer-failures', 'Admin\TransferFailureController@list');
    Route::post('admin/transfer-failures/{id}/retry', 'Admin\TransferFailureController@retry');
    Route::post('admin/transfer-failures/{id}/resolve', 'Admin\TransferFailureController@resolve');

    // ==================== 总代理佣金管理 ====================
    Route::get('admin/ga-commission/summary', 'Api\Admin\GaCommissionController@summaryList');
    Route::get('admin/ga-commission/{merchantId}/detail', 'Api\Admin\GaCommissionController@detail');
    Route::post('admin/ga-commission/pay', 'Api\Admin\GaCommissionController@pay');

    // ==================== 子账号管理 ====================
    Route::get('admin/sub-admin/list', 'Api\Admin\AdminUserController@list');
    Route::post('admin/sub-admin/create', 'Api\Admin\AdminUserController@create');
    Route::get('admin/sub-admin/{id}', 'Api\Admin\AdminUserController@detail')->where('id', '[0-9]+');
    Route::post('admin/sub-admin/{id}/toggle-status', 'Api\Admin\AdminUserController@toggleStatus');
    Route::post('admin/sub-admin/{id}/reset-password', 'Api\Admin\AdminUserController@resetPassword');
    Route::delete('admin/sub-admin/{id}', 'Api\Admin\AdminUserController@destroy')->where('id', '[0-9]+');

    // ==================== Google 2FA ====================
    Route::get('admin/2fa/status', 'Api\Admin\TwoFactorController@status');
    Route::post('admin/2fa/setup', 'Api\Admin\TwoFactorController@setup');
    Route::post('admin/2fa/enable', 'Api\Admin\TwoFactorController@enable');
    Route::post('admin/2fa/disable', 'Api\Admin\TwoFactorController@disable');

    // ==================== 地址/私钥管理 ====================
    Route::get('admin/wallet/platform', 'Api\Admin\WalletManageController@getPlatformWallet');
    Route::post('admin/wallet/platform/update', 'Api\Admin\WalletManageController@updatePlatformWallet');
    Route::get('admin/wallet/forex-list', 'Api\Admin\WalletManageController@getForexWallets');
    Route::post('admin/wallet/forex/{id}/update', 'Api\Admin\WalletManageController@updateForexWallet');
    Route::post('admin/change-password', 'Api\Admin\WalletManageController@changePassword');

    // ==================== 新手指南 ====================
    Route::get('admin/config/guide-file', 'Admin\ConfigController@getGuideFile');
    Route::post('admin/config/guide-file', 'Admin\ConfigController@updateGuideFile');

    // ==================== 上传 ====================
    Route::post('admin/upload/image', 'Api\Admin\UploadController@uploadImage');
    Route::post('admin/upload/file', 'Api\Admin\UploadController@uploadFile');
});

// ==================== 外汇平台独立后台 API ====================
Route::post('admin-api/forex-admin/login', 'Api\ForexAdmin\AuthController@login');

Route::group(['prefix' => 'admin-api/forex-admin'], function () {
    Route::get('info', 'Api\ForexAdmin\AuthController@info');
    Route::post('change-password', 'Api\ForexAdmin\AuthController@changePassword');
    Route::get('dashboard', 'Api\ForexAdmin\DashboardController@overview');
    Route::get('orders', 'Api\ForexAdmin\DashboardController@orders');
    Route::get('fund-flow', 'Api\ForexAdmin\DashboardController@fundFlow');
    Route::get('wallet', 'Api\ForexAdmin\DashboardController@walletInfo');
    Route::post('wallet/update-address', 'Api\ForexAdmin\DashboardController@updateWalletAddress');
    Route::get('api-credentials', 'Api\ForexAdmin\DashboardController@apiCredentials');
    Route::post('withdraw', 'Api\ForexAdmin\DashboardController@submitWithdraw');
    Route::get('withdrawals', 'Api\ForexAdmin\DashboardController@withdrawals');
});
