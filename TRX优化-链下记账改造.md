# TRX 优化 — 链下记账改造

> 改造日期：2026-04-27  
> 目标：将订单生命周期中的链上操作全部迁移为数据库操作，消除订单流程中的 TRX 消耗

---

## 一、改造背景

原架构中，每笔订单的 **锁定、释放、取消、仲裁** 均需调用 TRON 智能合约，每次链上写入消耗 30–50 TRX（约 $2–4），高频交易场景下成本不可接受。

### 改造前 TRX 消耗

| 操作 | 调用合约方法 | TRX/笔 |
|------|-------------|--------|
| 创建订单（锁定） | `lockFromMerchantPool` / `lockFromForexPool` | 30–50 |
| 释放 USDT | `releaseUSDT` | 30–50 |
| 取消订单 | `cancelOrder` | 30–50 |
| 仲裁执行 | `cancelOrder` / `transferUsdt` | 30–50 |
| **单笔订单完整流程** | **至少 2 次链上写入** | **60–100** |

### 改造后 TRX 消耗

| 操作 | 方式 | TRX/笔 |
|------|------|--------|
| 创建订单（锁定） | DB `lockForUpdate` + 状态变更 | **0** |
| 释放 USDT（C2C） | DB 余额增减 + 流水记录 | **0** |
| 释放 USDT（外汇卖U） | DB 承兑商保证金增加 | **0** |
| 释放 USDT（外汇买U） | 链上转账：平台钱包 → 外汇平台钱包 | **30–50** |
| 取消订单 | DB 状态回退 + 余额退还 | **0** |
| 仲裁执行 | DB 余额调整（外汇买U胜诉需链上转账） | **0 或 30–50** |
| **C2C 单笔订单** | **纯数据库** | **0** |
| **外汇卖U 单笔订单** | **纯数据库** | **0** |
| **外汇买U 单笔订单** | **释放时需链上转账** | **30–50** |

---

## 二、修改文件清单

### 1. `app/Services/Escrow/EscrowOrderService.php`（核心订单服务）

**改动方法：**

| 方法 | 原逻辑 | 改造后 |
|------|--------|--------|
| `lockOrder()` | 调用 `blockchain->lockFromMerchantPool()` 或 `lockFromForexPool()` 锁定链上 USDT | 纯 DB 状态锁定，直接更新 `status=LOCKED`，外汇池余额扣减走 `forex_platforms.pool_balance` |
| `releaseOrder()` | 调用 `blockchain->releaseUSDT()`，失败降级 `transferUsdt()` 直接转账 | C2C/外汇卖U：纯 DB 余额增减；**外汇买U：保留链上 `transferUsdt` 到外汇平台钱包** |
| `cancelOrder()` | 调用 `blockchain->cancelOrder()` 回退链上锁定 | 纯 DB 回退：退还挂单 `available_amount`、解冻会员余额、退回外汇池余额 |
| `executeArbitration()` | 调用 `blockchain->cancelOrder()` 或 `safeDirectTransfer()` 链上转账 | 纯 DB 仲裁：根据胜方执行余额调整，不再链上转账 |

**保留不动的方法：**
- `createBuyOrderByConditions()` / `createSellOrderByConditions()` — 匹配逻辑不变，内部调用的 `lockOrder()` 已改为链下
- `confirmPaid()` — 本身就是纯 DB 操作
- `distributeSpreadProfit()` — 利润分配本身就是纯 DB
- `safeDirectTransfer()` — 保留定义但不再被调用，提现场景如需可复用
- `verifyTxStatus()` / `verifyTxOnChain()` — 保留，提现验证仍需使用

---

### 2. `app/Services/BMemberOrderService.php`（B端会员订单服务）

| 方法 | 原逻辑 | 改造后 |
|------|--------|--------|
| `approveBuyOrder()` | 调用 `contractService->releaseUSDT()` 释放到平台钱包 | 纯 DB：直接增加会员账面余额 |
| `approveSellOrder()` | 调用 `contractService->releaseUSDT()` 释放到承兑商 | 纯 DB：扣减会员冻结余额 |
| `cancelBuyOrder()` | 调用 `contractService->cancelOrder()` | 纯 DB：更新订单状态为已取消 |
| `cancelSellOrder()` | 调用 `contractService->cancelOrder()` | 纯 DB：解冻会员余额 + 更新状态 |

---

### 3. `app/Services/MerchantBalanceService.php`（承兑商余额服务）

**整个类重写**，移除 `TronService` 依赖。

| 方法 | 原逻辑 | 改造后 |
|------|--------|--------|
| `syncBalance()` | 调用链上合约查询余额同步到 DB | **移除** — DB 即唯一数据源 |
| `hasEnoughBalance()` | 先同步链上再比较 | 直接比较 `deposit_amount` |
| `getAvailableBalance()` | 超时则同步链上 | 直接返回 `deposit_amount` |
| `lockBalance()` | 调用 `tronService->lockUSDT()` + 等待确认 | 纯 DB 检查余额是否充足 |
| `releaseBalance()` | 调用 `tronService->releaseUSDT()` + 等待确认 | 空操作（实际扣减在 `EscrowOrderService` 中完成） |
| `unlockBalance()` | 调用 `tronService->cancelOrder()` + 等待确认 | 空操作（实际退还在 `EscrowOrderService` 中完成） |
| `syncAllMerchants()` | 遍历所有承兑商同步链上余额 | 空操作 + 日志 |

---

### 4. `app/Http/Controllers/Api/ForexApiController.php`（外汇 API）

| 位置 | 原逻辑 | 改造后 |
|------|--------|--------|
| `createSellOrder` 中卖单锁定 | 调用 `blockchain->lockFromForexPool()` 链上锁定外汇池 USDT | 直接 DB 更新 `status=LOCKED` + `locked_at` + `timeout_at` |
| `createBuyOrder` 中买单锁定 | 通过 `orderService->lockOrder()` 间接调用链上 | 不需改动 — `lockOrder()` 已改为链下 |

---

### 5. `app/Http/Controllers/Api/Admin/MerchantManageController.php`（承兑商管理）

| 位置 | 原逻辑 | 改造后 |
|------|--------|--------|
| `approve()` 中审核通过 | 调用 `depositToContract()`（approve + depositMerchantPool）向合约充值 | 移除合约调用，DB 直接入账，打印日志 |

---

### 6. `app/Services/Escrow/MerchantDepositAuditService.php`（保证金审核）

| 位置 | 原逻辑 | 改造后 |
|------|--------|--------|
| `handleDeposit()` 审核通过后 | 调用 `depositToContract()`（approve + depositMerchantPool） | 移除合约调用，DB 已入账即完成 |

---

### 7. `app/Http/Controllers/Api/Admin/ForexPlatformController.php`（外汇平台管理）

| 位置 | 原逻辑 | 改造后 |
|------|--------|--------|
| `depositToPool()` | approve + depositForexPool 经过合约，2 笔链上交易 | 外汇地址直接 TRC20 transferUsdtFrom 到平台钱包，1 笔链上交易 |
| `poolInfo()` | 查询合约 getForexBalance + USDT + TRX | 移除 getForexBalance（合约池已弃用），仅查 USDT + TRX |

---

### 8. `app/Services/Blockchain/BlockchainServiceInterface.php` + `TronContractServiceV2.php`

| 改动 | 说明 |
|------|------|
| 新增 `transferUsdtFrom()` 接口方法 | 用指定地址（非平台钱包）发起 TRC20 USDT 转账 |
| V2 实现 `transferUsdtFrom()` | 通过 `callContractAs` 用外汇平台私钥签名 TRC20 transfer |
| V1 stub 添加 `transferUsdtFrom()` | 本地模式返回 mock hash |

---

## 三、仍保留链上操作的场景

以下操作仍然需要链上交互，因为涉及 **外部地址转账**（资金进出平台）：

| 场景 | 文件 | 方法 | TRX | 说明 |
|------|------|------|-----|------|
| 用户提现 USDT | `CryptoWithdrawAuditController.php` | `transferUsdt()` | 30–50 | 提现到用户外部钱包 |
| 承兑商提现保证金 | `MerchantDepositAuditService.php` | `transferUsdt()` | 30–50 | 退还到承兑商钱包 |
| 转账失败重试 | `TransferFailureController.php` | `transferUsdt()` | 30–50 | 人工重新执行转账 |
| 外汇买U释放 | `EscrowOrderService.php` | `transferUsdt()` | 30–50 | 平台钱包 → 外汇平台钱包 |
| 外汇平台充值 | `ForexPlatformController.php` | `transferUsdtFrom()` | 30–50 | 外汇地址 → 平台钱包 |
| 充值验证 | `MerchantApplyController.php` | `verifyTrc20Transfer()` | **0** | 只读验证 |

---

## 四、数据一致性保障

### DB 事务保护
所有余额变更均在 `DB::transaction` + `lockForUpdate` 中执行，确保原子性。

### 流水审计
每次余额变更都通过以下方式记录：
- `MemberAssetService::logAssetChange()` — 会员资产流水
- `logMerchantDeposit()` — 承兑商保证金流水
- `forex_pool_records` 表 — 外汇池资金流水
- `hy.txt` 日志 — 操作过程追踪

### Redis 分布式锁
并发控制未改动，仍使用：
- `escrow:buyer_order_lock:{memberId}` — 防止同一买家并发下单
- `escrow:merchant_match_lock:{merchantId}` — 防止同一承兑商被多次匹配

---

## 五、资金流转对比

### C2C 买U订单（会员买 USDT）

```
改造前:
  匹配 → 合约lockFromMerchantPool(消耗TRX) → LOCKED → 付款 → 合约releaseUSDT(消耗TRX) → 完成

改造后:
  匹配 → DB状态→LOCKED → 付款 → DB: 承兑商deposit_amount减少 + 会员余额增加 → 完成（0 TRX）
```

### 外汇买U订单

```
改造前:
  匹配 → 合约lockFromMerchantPool(消耗TRX) → LOCKED → 付款 → 合约releaseUSDT(消耗TRX) → 完成

改造后:
  匹配 → DB状态→LOCKED（0 TRX）→ 付款 → DB: 承兑商保证金减少 + 链上transferUsdt到外汇钱包(消耗TRX) → 完成
  ※ 释放时仍需链上转账，因为外汇平台有独立钱包需要实际收到USDT
```

### 卖U订单（会员卖 USDT）

```
改造前:
  匹配 → 冻结会员余额 → 合约lock(消耗TRX) → LOCKED → 付款 → 合约release(消耗TRX) → 完成

改造后:
  匹配 → 冻结会员余额 → DB状态→LOCKED → 付款 → DB: 解冻+扣除会员USDT, 加CNY余额 → 完成
```

### 取消订单

```
改造前:
  合约cancelOrder(消耗TRX) → 退还挂单余额 → 状态→CANCELLED

改造后:
  DB退还挂单余额 + 解冻会员余额/退回外汇池 → 状态→CANCELLED
```

### 外汇卖U

```
改造前:
  匹配 → 合约lockFromForexPool(消耗TRX) → LOCKED → 付款 → DB记账(已是链下) → 完成

改造后:
  匹配 → DB: pool_balance扣减 + 状态→LOCKED → 付款 → DB: 承兑商deposit_amount增加 → 完成
```

---

## 六、智能合约当前状态

**合约已完全弃用**，不再参与任何业务流程。

| 原合约功能 | 当前状态 |
|-----------|---------|
| 承兑商保证金池（depositMerchantPool） | 已停用 — DB 直接入账 |
| 外汇资金池（depositForexPool） | 已停用 — TRC20 直接转账 |
| 订单锁定（lockFromMerchantPool/ForexPool） | 已停用 — DB 操作 |
| 订单释放（releaseUSDT） | 已停用 — DB + 直接转账 |
| 订单取消（cancelOrder） | 已停用 — DB 操作 |
| 仲裁执行（executeArbitration） | 已停用 — DB 操作 |
| 手续费管理（setFeeRate 等） | 已停用 — DB 计算 |
| 批量结算（batchSettleFees） | 已停用 — 无新手续费 |

---

## 七、回滚方案

如需回滚到链上模式，从 Git 历史恢复以下文件即可：

```
app/Services/Escrow/EscrowOrderService.php
app/Services/BMemberOrderService.php
app/Services/MerchantBalanceService.php
app/Http/Controllers/Api/ForexApiController.php
app/Http/Controllers/Api/Admin/MerchantManageController.php
app/Services/Escrow/MerchantDepositAuditService.php
app/Http/Controllers/Api/Admin/ForexPlatformController.php
app/Services/Blockchain/BlockchainServiceInterface.php
app/Services/Blockchain/TronContractServiceV2.php
app/Services/Blockchain/TronContractService.php
```

数据库结构无变更，无需数据迁移。
