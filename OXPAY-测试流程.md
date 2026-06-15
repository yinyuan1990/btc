# OXPAY 完整测试流程（方案二：每个外汇平台独立TRON地址）

> 合约地址：`TGiiYnpCKLyTVR6Qg2zGXpNYeodDEmQLEq`（Shasta 测试网）  
> 平台地址：`TQgKfyZoRvyBUAYXezuFgXEWjkpd7Uf9P3`  
> 更新日期：2026-04-19

---

## 一、环境准备

### 1.1 启动服务

```bash
cd /www/otc/ZNHyue
docker compose up -d
```

### 1.2 运行数据库迁移

```bash
docker compose exec php php artisan migrate --force
```

### 1.3 确认 .env.docker 配置

```
BLOCKCHAIN_CHAIN=tron
TRON_API_URL=https://api.shasta.trongrid.io
TRON_USDT_ADDRESS=TG3XXyExBkPp9nzdajDZsozEu4BkaSJozs
TRON_ESCROW_ADDRESS=TGiiYnpCKLyTVR6Qg2zGXpNYeodDEmQLEq
TRON_PLATFORM_ADDRESS=TQgKfyZoRvyBUAYXezuFgXEWjkpd7Uf9P3
TRON_PLATFORM_PRIVATE_KEY=73C7A94AD06253416AEF2FE6EACC1755282B7843371FE9C54D04464B2DCE5C7E
```

### 1.4 钱包地址说明

| 角色 | 地址 | 说明 |
|------|------|------|
| 平台管理员 | `TQgKfyZoRvyBUAYXezuFgXEWjkpd7Uf9P3` | 后端操作合约的主钱包 |
| 外汇平台(TestForexPlatform) | `TRVNuid42hJB9Y1X3WqjjgLcQF3tWVeqVe` | 系统自动生成，私钥存DB |
| Escrow合约 | `TGiiYnpCKLyTVR6Qg2zGXpNYeodDEmQLEq` | 托管合约 |
| 测试USDT | `TG3XXyExBkPp9nzdajDZsozEu4BkaSJozs` | Shasta测试网USDT |

---

## 二、测试流程 A：买U场景（会员充值，用模拟HTML测试）

> 会员买USDT → 会员付法币给承兑商 → 承兑商放币 → USDT到外汇平台钱包

### 前提条件

1. **承兑商已入驻且有保证金** — 后台审核承兑商时会自动 approve + depositMerchant 到合约
2. **承兑商有卖U挂单** — 承兑商在前端创建了 TYPE_SELL 挂单
3. **外汇平台已创建** — 后台「外汇平台管理」已添加平台，获得 AppID + Secret

### 步骤 1：打开模拟器

用浏览器打开 `forex-test.html`

### 步骤 2：配置 API 连接

| 字段 | 值 |
|------|------|
| API 地址 | `http://111.170.34.80:8000` |
| AppID | 后台外汇平台管理中复制 |
| Secret | 创建平台时保存的密钥 |

点「测试连接」→ 返回汇率说明连接正常

### 步骤 3：创建买U订单

1. 在「2A. 会员买U」区域填写：
   - USDT数量：`100`
   - 支付方式：`银行卡`
2. 点击「创建买U订单」
3. **预期结果**：
   - 返回 order_no、cny_amount（= USDT × 汇率）
   - 显示承兑商收款方式（银行卡户名、账号、开户行）
   - 订单状态 = 已锁定（合约 lockFromMerchantPool 已执行）
   - 外汇订单号自动填入操作区

### 步骤 4：会员确认付款

> 实际场景：会员看到承兑商银行卡信息后，线下转账法币

1. 在「3. 订单操作」区域点「确认已付款」
2. **预期结果**：
   - 订单状态 → 已付款
   - 承兑商前端收到付款通知

### 步骤 5：承兑商放币

> 此步骤需要在承兑商前端操作，或后台管理强制放币

1. 后台管理 → 订单管理 → 找到该订单 → 「强制放币」
2. **预期结果**：
   - 合约执行 releaseUSDT → USDT 从商户池转到外汇平台钱包
   - 订单状态 → 已完成
   - 链上交易哈希可在 tronscan 查看

### 步骤 6：验证

- 在模拟器中点「查询状态」确认状态 = 已完成
- 检查外汇平台钱包地址收到了 USDT

---

## 三、测试流程 B：卖U场景（会员出金，完整流程）

> 会员卖USDT → 外汇平台池中的USDT锁定 → 承兑商付法币给会员 → USDT释放给承兑商

### 前提条件

1. **承兑商已入驻且有买U挂单** — 承兑商创建了 TYPE_BUY 挂单
2. **外汇平台已创建且已配置TRON钱包** — 后台可看到外汇池地址
3. **外汇池有足够余额** — 这是关键步骤！

### 步骤 1：给外汇平台地址转入测试资金 ⭐

> 这是方案二的核心：每个外汇平台有独立的 TRON 地址

**需要从有测试 USDT 的钱包往外汇平台地址转入资金：**

1. 打开 [Shasta TronScan](https://shasta.tronscan.org)
2. 用 TronLink 连接有测试 USDT 的钱包
3. 向外汇平台地址 `TRVNuid42hJB9Y1X3WqjjgLcQF3tWVeqVe` 转入：
   - **USDT**: 至少 1000（测试用）
   - **TRX**: 至少 100（Gas 费）

或使用平台管理钱包转账：
```
后端已有 transferUsdt 方法，可通过脚本转入
```

### 步骤 2：后台充值到外汇池 ⭐

1. 后台管理 → 外汇平台管理 → 找到对应平台
2. 点「充值」按钮
3. 弹窗会自动显示：
   - **地址 USDT 余额（最大可充值）** — 链上实时查询
   - **TRX 余额（Gas）** — 不足 50 会红字提醒
4. 输入金额（或点 MAX 一键填满），点「确认充值」
5. **系统自动执行**：
   - approve（外汇平台地址授权 Escrow 合约使用 USDT）
   - depositForex（将 USDT 充入合约外汇池）
   - 更新 DB 层 pool_balance
6. **验证**：
   - 列表「外汇池余额」列显示充入金额
   - 点「池详情」查看链上/DB余额一致

### 步骤 3：用模拟器创建卖U订单

1. 打开 `forex-test.html`，确认 API 配置正确
2. 在「2B. 会员卖U」区域填写：
   - USDT数量：`100`（不能超过池余额）
   - 收款方式：`银行卡`
3. 点击「创建卖U订单」
4. **预期结果**：
   - 系统检查外汇池余额 ≥ 100 → OK
   - 匹配到有买U挂单的承兑商
   - 合约执行 lockFromForexPool → 锁定 100 USDT
   - DB 层 pool_balance 扣减 100
   - 订单状态 = 已锁定

### 步骤 4：承兑商付法币

> 实际场景：承兑商看到订单后，线下给会员转法币
> 承兑商付完后在前端确认已付款

模拟：后台管理 → 订单管理 → 该订单 → 确认状态

### 步骤 5：确认收款 → 放币给承兑商

1. 后台管理 → 订单管理 → 「强制放币」
2. **系统执行**：合约 releaseToMerchant → USDT 从外汇池转给承兑商
3. **验证**：
   - 订单状态 → 已完成
   - 承兑商钱包收到 USDT（扣除手续费后）

### 步骤 6：在模拟器中验证

点「查询状态」确认订单已完成，查看链上交易哈希

---

## 四、测试流程 C：争议仲裁

### 步骤 1：创建订单并锁定（同流程 A 步骤 1-4 或流程 B 步骤 1-3）

### 步骤 2：发起仲裁

后台管理 → 订单管理 → 点「仲裁」

### 步骤 3：管理员执行仲裁

```bash
POST /admin-api/admin/arbitration/{id}/execute
{ "release_to_merchant": false }
```

链上调用 `executeArbitration(orderId, buyerAddress)`

**验证**：
- [ ] 买家收到全额 USDT
- [ ] 订单状态 → completed + is_arbitrated = true

---

## 五、后台管理操作

### 5.1 外汇平台管理（新增）

| 操作 | 说明 |
|------|------|
| 添加平台 | 自动生成 AppID + Secret + TRON钱包地址 |
| 编辑 | 修改名称、回调地址、IP白名单 |
| 充值 | 一键 approve + depositForex 到合约外汇池 |
| 池详情 | 查看链上/DB余额、TRX Gas余额 |
| 重置密钥 | 旧密钥立即失效 |
| 启用/禁用 | 控制平台状态 |

### 5.2 合约配置

```bash
# 查看合约概览
GET /admin-api/admin/contract-config/overview

# 设置默认费率 1%
POST /admin-api/admin/contract-config/fee-rate
{ "rate_bps": 100 }

# 设置分润比例
POST /admin-api/admin/contract-config/fee-ratios
{ "platform": 3000, "channel": 2000, "business": 2000, "forex": 3000 }

# 批量结算手续费
POST /admin-api/admin/contract-config/batch-settle
```

---

## 六、外汇平台 API 总览

### 认证方式

- Header: `X-App-Id`, `X-Sign`, `X-Timestamp`
- 签名: `md5(sorted_params + secret + timestamp)`
- 时间戳有效期: 300秒
- IP白名单（可选）

### API 列表

| 方法 | 路径 | 功能 |
|------|------|------|
| POST | `/api/forex/order/buy` | 创建买U订单 |
| POST | `/api/forex/order/sell` | 创建卖U订单 |
| GET  | `/api/forex/order/status` | 查询订单状态 |
| POST | `/api/forex/order/confirm-paid` | 确认已付款 |
| POST | `/api/forex/order/cancel` | 取消订单 |
| GET  | `/api/forex/rate` | 获取当前汇率 |

### 管理后台 API

| 方法 | 路径 | 功能 |
|------|------|------|
| GET  | `/admin-api/admin/forex-platform/list` | 外汇平台列表 |
| POST | `/admin-api/admin/forex-platform/create` | 创建平台(自动生成TRON钱包) |
| POST | `/admin-api/admin/forex-platform/{id}/deposit-pool` | 充值到外汇池 |
| GET  | `/admin-api/admin/forex-platform/{id}/pool-info` | 池余额详情 |
| POST | `/admin-api/admin/forex-platform/{id}/reset-secret` | 重置密钥 |

---

## 七、关键资金流向图

### 买U（会员充值）
```
会员法币 → 承兑商银行卡
合约商户池(承兑商USDT) → lockFromMerchantPool → releaseUSDT → 外汇平台钱包
```

### 卖U（会员出金）
```
外汇平台USDT → approve+depositForex → 合约外汇池
合约外汇池 → lockFromForexPool → releaseToMerchant → 承兑商钱包
承兑商法币 → 会员银行卡（线下）
```

---

## 八、完整测试 Checklist

### 买U场景
- [ ] 承兑商已入驻且有保证金
- [ ] 承兑商有卖U挂单（TYPE_SELL）
- [ ] 外汇平台已创建（有 AppID + Secret）
- [ ] 模拟器测试连接成功
- [ ] 创建买U订单 → 显示承兑商收款信息
- [ ] 确认付款 → 状态变为已付款
- [ ] 承兑商放币 → 状态变为已完成
- [ ] 外汇平台钱包收到 USDT

### 卖U场景
- [ ] 承兑商有买U挂单（TYPE_BUY）
- [ ] 外汇平台地址上有 USDT + TRX
- [ ] 后台充值到外汇池 → 池余额显示正确
- [ ] 创建卖U订单 → 锁定成功
- [ ] 承兑商付法币 → 确认
- [ ] 放币给承兑商 → 状态变为已完成
- [ ] 外汇池余额正确扣减
