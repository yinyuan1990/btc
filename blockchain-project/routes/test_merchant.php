Route::get('/test/check-merchant', function() {
    $user = auth('api')->user();

    if (!$user) {
        return response()->json(['error' => '未登录']);
    }

    $merchant = \App\Models\Escrow\OtcMerchant::where('user_id', $user->user_id)
        ->where('status', \App\Models\Escrow\OtcMerchant::STATUS_ACTIVE)
        ->first();

    return response()->json([
        'user_id' => $user->user_id,
        'phone' => $user->phone,
        'username' => $user->username,
        'merchant' => $merchant ? $merchant->toArray() : null,
        'isMerchant' => $merchant ? true : false,
        'merchantId' => $merchant ? $merchant->id : null,
    ]);
})->middleware('auth:api');
