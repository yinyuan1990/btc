# Bug 记录

## BUG-001: 仲裁强制取消买U订单未退还挂单额度

**发现日期:** 2026-04-29  
**严重程度:** 高  
**影响范围:** 外汇买U订单通过仲裁取消后，承兑商挂单可用额度不会恢复，导致后续无法匹配

### 现象

承兑商 13535553555 (merchant_id=12) 挂单 available_amount 从 105.76 降为 5.76，新订单无法匹配（报"暂无可匹配的承兑商"）。

### 根因

`EscrowOrderService::executeArbitration()` 方法中，当判定"买U订单-承兑商胜"（`$releaseToMerchant=true && $isBuy=true`）时：
- 订单状态正确设为 `STATUS_CANCELLED`
- 但**没有退还** `merchant_listings.available_amount`

而正常的 `cancelOrder()` 方法会通过 `match_listing_id` 找到挂单并 `bcadd` 退还，仲裁路径完全遗漏了这个逻辑。

### 复现步骤

1. 外汇平台下买U单 → 匹配承兑商 → listing.available_amount 扣减
2. 订单进入仲裁
3. 管理后台执行仲裁：判定承兑商胜
4. 订单变为 cancelled，但 listing.available_amount 未恢复

### 修复

**文件:** `app/Services/Escrow/EscrowOrderService.php` — `executeArbitration()` 方法

在 `$releaseToMerchant && $isBuy` 分支中，增加挂单额度退还：

```php
if ($isBuy) {
    // 买U承兑商胜 = 取消订单，需退还挂单 available_amount
    $listing = null;
    if ($order->match_listing_id) {
        $listing = MerchantListing::find($order->match_listing_id);
    }
    if ($listing) {
        $listing->available_amount = bcadd($listing->available_amount, $order->usdt_amount, 6);
        $listing->save();
    }
}
```

### 附带修复

1. **cancelOrder 健壮性:** `chatService->sendSystemMessage` 和 `broadcastOrderStatus` 用 try-catch 包裹，避免非关键异常导致事务回滚（listing 退还被回滚）
2. **在线状态检查:** `ForexApiController` 中 `$merchantUser->id` 改为 `$merchantUser->user_id`，因为 `users` 表主键是 `user_id` 而非 `id`（`id` 字段全为 0）

---

## BUG-002: ForexApiController 在线检查使用错误字段

**发现日期:** 2026-04-29  
**严重程度:** 高  
**影响范围:** 外汇订单匹配时所有承兑商都被判定为离线

### 现象

匹配日志显示所有候选承兑商 `SKIP: offline (uid=0)`，即使承兑商确实在线。

### 根因

- `users` 表的主键是 `user_id` 字段（`id` 字段全为 0）
- 缓存写入使用的是 `Cache::put('user-is-online-' . $user->user_id, ...)`
- 但 `ForexApiController` 匹配时检查的是 `Cache::has('user-is-online-' . $merchantUser->id)` → 始终查 key `user-is-online-0`

### 修复

**文件:** `app/Http/Controllers/Api/ForexApiController.php`

将 `$merchantUser->id` 改为 `$merchantUser->user_id`（createBuyOrder 和 createSellOrder 两处）。
