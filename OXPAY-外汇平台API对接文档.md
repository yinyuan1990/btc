# OXPAY 外汇平台 API 对接文档

> 版本: v2.0  
> 更新日期: 2026-05-04  
> 适用环境: 生产

---

## 一、对接概述

OXPAY 为外汇平台提供标准 HTTP API，实现：

- **会员买U**（入金）：会员付法币给承兑商，承兑商释放 USDT 到外汇平台钱包
- **会员卖U**（出金）：外汇平台从外汇池扣 USDT，承兑商付法币给会员

### 对接前准备

1. OXPAY 管理后台创建外汇平台，获取 `appid` 和 `secret`
2. 配置外汇池地址并充值 USDT（卖U场景需要）
3. 配置回调地址（可选，用于接收订单状态变更通知）

---

## 二、接口地址

| 环境 | 地址 |
|------|------|
| 生产 | `https://longlinks.io/api/forex/` |

---

## 三、鉴权机制

所有 API 接口（收银台接口除外）均需携带签名参数，支持两种方式传递：

### 方式一：Header 传递（推荐）

| Header | 说明 |
|--------|------|
| `X-App-Id` | 平台 appid |
| `X-Sign` | MD5 签名 |
| `X-Timestamp` | 当前 Unix 时间戳（秒） |

### 方式二：参数传递

将 `appid`、`sign`、`timestamp` 作为请求参数一起发送。

### 签名算法

```
1. 将所有请求参数（不含 sign）按 key 升序排列
2. 过滤掉值为 null / undefined / 空字符串的参数
3. 使用 URL 编码格式拼接为字符串（同 PHP 的 http_build_query）
4. 末尾拼接 secret 和 timestamp
5. 对整个字符串做 MD5（小写32位）
```

**PHP 示例：**

```php
$params = $requestData;
unset($params['sign']);
// 过滤空值
$params = array_filter($params, function($v) {
    return $v !== null && $v !== '';
});
ksort($params);
$str = http_build_query($params) . $secret . $timestamp;
$sign = md5($str);
```

**JavaScript 示例：**

```javascript
function generateSign(params, secret, timestamp) {
    const filtered = {};
    for (const [k, v] of Object.entries(params)) {
        if (k !== 'sign' && v !== null && v !== undefined && v !== '') {
            filtered[k] = v;
        }
    }
    
    const sorted = Object.keys(filtered).sort();
    const queryStr = sorted.map(k => 
        k + '=' + encodeURIComponent(filtered[k])
    ).join('&');
    
    return md5(queryStr + secret + timestamp);
}
```

> **重要**：值为 `null`、`undefined`、空字符串的参数**必须过滤掉**，不参与签名。否则 JS 的 `encodeURIComponent(null)` 会生成 `"null"` 字符串，与 PHP 的 `http_build_query` 行为不一致，导致签名不匹配。

### 时间戳校验

服务端校验时间戳偏差不超过 **300 秒（5分钟）**，请确保客户端时间准确。

### IP 白名单

如平台配置了 IP 白名单，仅允许白名单内 IP 调用接口。

---

## 四、通用响应格式

```json
{
    "code": 0,
    "message": "success",
    "data": { ... }
}
```

| code | 说明 |
|------|------|
| `0` | 成功 |
| `400` | 参数错误 / 业务错误 |
| `401` | 签名验证失败 |
| `403` | 权限不足（如卖U方不可取消已付款订单） |
| `404` | 资源不存在 |
| `500` | 服务器内部错误 |

---

## 五、接口详情

### 5.1 创建买U订单（会员入金）

会员想买 USDT：系统自动匹配承兑商 → 会员付法币给承兑商 → 承兑商释放 USDT 到外汇平台钱包。

**请求**

```
POST /api/forex/order/buy
Content-Type: application/x-www-form-urlencoded
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `forex_order_id` | string | 是 | 外汇平台订单号（唯一，最长64字符） |
| `usdt_amount` | number | 是 | 购买 USDT 数量（最低 1） |
| `pay_method` | string | 是 | 支付方式：`wechat` / `alipay` / `bank` |
| `buyer_name` | string | 否 | 买家姓名（最长64字符，展示在收银台） |

**成功响应**

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "order_id": 64,
        "order_no": "OTC202604201123525117",
        "status": 1,
        "usdt_amount": "100.000000",
        "cny_amount": "720.00",
        "price": "7.2000",
        "merchant_name": "承兑商A",
        "payment_methods": [
            {
                "type": "bank",
                "account_name": "张三",
                "account_no": "6222021234567890",
                "bank_name": "中国建设银行",
                "qr_code": ""
            },
            {
                "type": "alipay",
                "account_name": "张三",
                "account_no": "zhangsan@alipay.com",
                "bank_name": "",
                "qr_code": "https://xxx/qr.png"
            }
        ],
        "timeout_at": "2026-04-20T11:53:55+08:00",
        "cashier_url": "https://longlinks.io/cashier/eyJvcmR...token"
    }
}
```

**响应字段说明**

| 字段 | 说明 |
|------|------|
| `order_id` | OXPAY 内部订单ID |
| `order_no` | OXPAY 订单号 |
| `status` | 订单状态码（见第六节） |
| `payment_methods` | 承兑商收款方式列表 |
| `timeout_at` | 订单超时时间（ISO 8601） |
| `cashier_url` | H5 收银台页面链接，可直接发给会员打开付款 |

**业务流程：**
1. 外汇平台调用此接口创建买U订单
2. **方式A**（推荐）：将返回的 `cashier_url` 发给会员，会员打开后可看到收款信息并确认付款
3. **方式B**：自行展示 `payment_methods` 给会员，会员付款后调用「确认付款」接口
4. 承兑商确认收款后释放 USDT
5. USDT 转到外汇平台钱包，订单完成

---

### 5.2 创建卖U订单（会员出金）

会员想卖 USDT：外汇平台从外汇池扣 USDT → 匹配承兑商 → 承兑商付法币给会员。

**前提条件**：外汇池余额充足（需提前充值）

**请求**

```
POST /api/forex/order/sell
Content-Type: application/x-www-form-urlencoded
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `forex_order_id` | string | 是 | 外汇平台订单号（唯一） |
| `usdt_amount` | number | 是 | 卖出 USDT 数量（最低 1） |
| `pay_method` | string | 是 | 收款方式：`wechat` / `alipay` / `bank` |
| `seller_name` | string | 是 | 会员收款人姓名 |
| `seller_account` | string | 是 | 会员收款账号（银行卡号/支付宝/微信号） |
| `seller_bank` | string | 否 | 银行名称（pay_method=bank 时建议填写） |
| `seller_qr_code` | string | 否 | 收款二维码URL（微信/支付宝时可选） |

> **注意**：`seller_bank`、`seller_qr_code` 如果没有值，**请不要传此参数**（不要传 null 或空字符串），否则会影响签名计算。

**成功响应**

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "order_id": 65,
        "order_no": "OTC202604201156286478",
        "status": 1,
        "usdt_amount": "100.000000",
        "cny_amount": "710.00",
        "price": "7.1000",
        "timeout_at": "2026-04-20T12:26:28+08:00",
        "cashier_url": "https://longlinks.io/cashier/eyJvcmR...token"
    }
}
```

**业务流程：**
1. 外汇平台调用此接口，携带会员收款信息
2. 系统自动从外汇池扣减 USDT，匹配承兑商
3. 承兑商在 OXPAY 端看到会员收款信息（姓名、账号、银行/二维码）
4. 承兑商向会员付法币，并确认付款
5. 系统释放 USDT 给承兑商（承兑商保证金增加），订单完成

---

### 5.3 确认付款

买U场景：会员已向承兑商付款后，由外汇平台调用此接口通知系统。

> 如果使用了 `cashier_url`（H5收银台），会员可以在收银台页面直接确认付款，无需调用此接口。

**请求**

```
POST /api/forex/order/confirm-paid
Content-Type: application/x-www-form-urlencoded
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `forex_order_id` | string | 是 | 外汇平台订单号 |
| `payment_proof` | string | 否 | 付款凭证（截图URL或文字说明，最长1000字符） |

**成功响应**

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "status": 2
    }
}
```

---

### 5.4 查询订单状态

**请求**

```
GET /api/forex/order/status
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `forex_order_id` | string | 是 | 外汇平台订单号 |

**成功响应**

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "order_no": "OTC202604201123525117",
        "order_type": 1,
        "status": 3,
        "status_text": "已完成",
        "usdt_amount": "100.000000",
        "cny_amount": "720.00",
        "price": "7.2000",
        "fee": "1.000000",
        "chain_tx": "da07f961...17138e",
        "locked_at": "2026-04-20T11:23:55+08:00",
        "timeout_at": "2026-04-20T11:53:55+08:00",
        "completed_at": "2026-04-20T11:30:12+08:00",
        "payment_methods": [...]
    }
}
```

> `payment_methods` 仅在买U订单且状态为「已锁定(1)」或「已付款(2)」时返回。

---

### 5.5 取消订单

**请求**

```
POST /api/forex/order/cancel
Content-Type: application/x-www-form-urlencoded
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `forex_order_id` | string | 是 | 外汇平台订单号 |
| `reason` | string | 否 | 取消原因（最长255字符） |

**成功响应**

```json
{
    "code": 0,
    "message": "取消成功",
    "data": null
}
```

**取消规则：**

| 订单类型 | 可取消状态 | 不可取消状态 |
|---------|-----------|------------|
| 买U | 待匹配(0)、已锁定(1) | 已付款(2)、已完成(3)、仲裁中(5) |
| 卖U | 已锁定(1) | 已付款(2)、已完成(3)、仲裁中(5) |

---

### 5.6 获取当前汇率

**请求**

```
GET /api/forex/rate
```

无额外参数（仅需签名鉴权参数）。

**成功响应**

```json
{
    "code": 0,
    "message": "success",
    "data": {
        "base_rate": "7.15",
        "buy_price": "7.20",
        "sell_price": "7.10",
        "updated_at": "2026-04-20T12:00:00+08:00"
    }
}
```

| 字段 | 说明 |
|------|------|
| `base_rate` | 基础汇率（中间价） |
| `buy_price` | 买U价格（会员买入时的成交单价，含平台加价） |
| `sell_price` | 卖U价格（会员卖出时的成交单价，含平台减价） |

> 实际成交价格以创建订单时返回的 `price` 为准，此接口仅返回参考汇率。

---

## 六、订单状态说明

| status | 状态名 | 说明 |
|--------|--------|------|
| `0` | 待匹配 PENDING | 订单已创建，正在匹配承兑商 |
| `1` | 已锁定 LOCKED | USDT 已锁定，等待付款 |
| `2` | 已付款 PAID | 买方已确认付款，等待卖方放行 |
| `3` | 已完成 COMPLETED | USDT 已释放，交易完成 |
| `4` | 已取消 CANCELLED | 订单已取消 |
| `5` | 仲裁中 ARBITRATING | 订单存在争议，客服介入处理 |

### 状态流转图

```
买U流程（会员入金）:
  PENDING(0) → LOCKED(1) → [会员付款] → PAID(2) → [承兑商放行] → COMPLETED(3)
                         → [超时/取消]                           → CANCELLED(4)
                         → [争议]     → ARBITRATING(5)           → COMPLETED(3) / CANCELLED(4)

卖U流程（会员出金）:
  PENDING(0) → LOCKED(1) → [承兑商付款并确认] → PAID(2) → [系统释放] → COMPLETED(3)
                         → [超时/取消]                               → CANCELLED(4)
                         → [争议]     → ARBITRATING(5)               → COMPLETED(3) / CANCELLED(4)
```

---

## 七、回调通知（Webhook）

如平台配置了回调地址（`callback_url`），订单状态变更时系统会主动推送通知。

**回调请求**

```
POST {callback_url}
Content-Type: application/json
```

```json
{
    "event": "completed",
    "forex_order_id": "FX1776657275332D5EG",
    "order_no": "OTC202604201123525117",
    "status": 3,
    "status_text": "已完成",
    "usdt_amount": "100.000000",
    "cny_amount": "720.00",
    "chain_tx_hash": "da07f961...17138e",
    "timestamp": 1745123456,
    "sign": "a1b2c3d4e5f6..."
}
```

| event 值 | 触发时机 |
|-----------|---------|
| `paid` | 买方已确认付款（买U：会员确认；卖U：承兑商确认） |
| `completed` | 订单已完成（USDT 已释放） |
| `cancelled` | 订单已取消（超时/手动取消） |

**回调签名验证**

回调 payload 的签名生成方式与请求签名完全一致：
1. 取 payload 中所有字段（不含 `sign`）
2. 按 key 升序排列 + 拼接 secret + timestamp
3. MD5 生成签名

**回调重试机制**

> 回调可能因网络原因失败。建议外汇平台同时使用「查询订单状态」接口轮询关键订单，确保不遗漏状态变更。

---

## 八、H5 收银台（可选）

OXPAY 提供 H5 收银台页面，创建买U订单时会返回 `cashier_url`。外汇平台可以将此链接发给会员，会员打开后可以：

- 查看承兑商收款信息（银行卡号、支付宝、微信二维码等）
- 上传付款截图凭证
- 点击「确认付款」

使用收银台后，外汇平台**无需**自行实现收款信息展示和付款确认功能。

### 收银台接口（无需签名，通过 token 鉴权）

#### 8.1 获取收银台订单信息

```
GET /api/forex/cashier/{token}
```

返回订单详情、收款方式等信息。

#### 8.2 收银台确认付款

```
POST /api/forex/cashier/{token}/confirm-paid
Content-Type: application/x-www-form-urlencoded
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `payment_proof` | string | 否 | 付款凭证URL |

#### 8.3 收银台上传图片

```
POST /api/forex/cashier/{token}/upload
Content-Type: multipart/form-data
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `image` | file | 是 | 图片文件（jpg/png/gif/webp，最大5MB） |

返回 `{ "code": 0, "data": { "url": "https://..." } }`

> 收银台 token 有效期 **24 小时**，过期后链接失效。

---

## 九、错误码汇总

| code | message | 说明 |
|------|---------|------|
| `0` | success | 成功 |
| `400` | 外汇订单号重复 | `forex_order_id` 已存在 |
| `400` | 暂无可匹配的承兑商 | 当前条件下无可用承兑商（承兑商离线/额度不足等） |
| `400` | 外汇池余额不足 | 卖U时外汇池 USDT 不够 |
| `400` | 请求处理中，请勿重复提交 | 并发重复请求（同一订单号正在处理中） |
| `400` | 订单状态不允许取消 | 当前状态不可取消 |
| `400` | 订单状态不允许确认付款 | 当前状态不可确认付款 |
| `401` | 签名验证失败 | appid/secret/签名/时间戳有误 |
| `403` | 卖U订单在当前状态下不允许取消 | 卖U方不能在付款后取消 |
| `404` | 订单不存在 | `forex_order_id` 未找到 |
| `500` | 订单创建成功但锁定失败 | 合约锁定异常，订单已自动取消，请重试 |

---

## 十、对接流程（快速上手）

### Step 1: 获取凭证

联系 OXPAY 管理员，在后台创建外汇平台，获取：
- `appid`：平台唯一标识
- `secret`：签名密钥（妥善保管，切勿泄露）

### Step 2: 充值外汇池（卖U场景需要）

在 OXPAY 管理后台「外汇平台管理」页面，向分配的外汇池地址充值 USDT。

### Step 3: 调试接口

使用 OXPAY 提供的模拟器页面进行调试：

```
https://longlinks.io/forex-test.html
```

### Step 4: 集成到业务系统

```
会员买U（入金）:
  1. 调用 POST /api/forex/order/buy 创建订单
  2. 方式A: 将 cashier_url 发给会员 → 会员在收银台自助付款并确认
  3. 方式B: 自行展示 payment_methods → 会员付款后调用 POST /api/forex/order/confirm-paid
  4. 等待承兑商放行 → 轮询 GET /api/forex/order/status 或等待 Webhook 回调
  5. status=3 表示完成

会员卖U（出金）:
  1. 调用 POST /api/forex/order/sell 创建订单（携带会员收款信息）
  2. 承兑商在 OXPAY 端看到收款信息并向会员付款
  3. 轮询 GET /api/forex/order/status 或等待 Webhook 回调
  4. status=3 表示完成
```

---

## 十一、并发与安全说明

| 机制 | 说明 |
|------|------|
| 防重复提交 | 同一 `forex_order_id` 自动拒绝重复请求 |
| 并发撮合保护 | Redis 分布式锁 + DB 行级锁，防止承兑商被超卖 |
| 外汇池余额保护 | 卖U时在数据库事务内原子扣减，防止余额超扣 |
| 超时自动取消 | 锁定后超时未付款，系统自动取消并退还资金 |
| 链上验证 | 关键转账操作验证链上交易状态 |
| 签名校验 | 所有接口请求均验证 MD5 签名 + 时间戳防重放 |
| IP 白名单 | 可选配置，限制接口调用来源 IP |

---

## 十二、附录

### 订单类型

| order_type | 说明 |
|------------|------|
| `1` | 买U（会员买USDT，外汇平台入金） |
| `2` | 卖U（会员卖USDT，外汇平台出金） |

### 支付方式

| pay_method | 说明 |
|------------|------|
| `wechat` | 微信支付 |
| `alipay` | 支付宝 |
| `bank` | 银行卡转账 |

### 完整调用示例（cURL）

**买U订单：**

```bash
APPID="your_appid"
SECRET="your_secret"
TIMESTAMP=$(date +%s)

# 参数
FOREX_ORDER_ID="FX$(date +%s)$(shuf -i 1000-9999 -n 1)"
USDT_AMOUNT="100"
PAY_METHOD="bank"

# 签名（参数按key排序拼接 + secret + timestamp）
SIGN_STR="forex_order_id=${FOREX_ORDER_ID}&pay_method=${PAY_METHOD}&usdt_amount=${USDT_AMOUNT}${SECRET}${TIMESTAMP}"
SIGN=$(echo -n "$SIGN_STR" | md5sum | cut -d' ' -f1)

curl -X POST "https://longlinks.io/api/forex/order/buy" \
  -H "X-App-Id: ${APPID}" \
  -H "X-Sign: ${SIGN}" \
  -H "X-Timestamp: ${TIMESTAMP}" \
  -d "forex_order_id=${FOREX_ORDER_ID}&usdt_amount=${USDT_AMOUNT}&pay_method=${PAY_METHOD}"
```

**查询订单：**

```bash
TIMESTAMP=$(date +%s)
FOREX_ORDER_ID="FX1776657275332D5EG"
SIGN_STR="forex_order_id=${FOREX_ORDER_ID}${SECRET}${TIMESTAMP}"
SIGN=$(echo -n "$SIGN_STR" | md5sum | cut -d' ' -f1)

curl "https://longlinks.io/api/forex/order/status?forex_order_id=${FOREX_ORDER_ID}" \
  -H "X-App-Id: ${APPID}" \
  -H "X-Sign: ${SIGN}" \
  -H "X-Timestamp: ${TIMESTAMP}"
```

**取消订单：**

```bash
TIMESTAMP=$(date +%s)
FOREX_ORDER_ID="FX1776657275332D5EG"
REASON="用户取消"
SIGN_STR="forex_order_id=${FOREX_ORDER_ID}&reason=${REASON}${SECRET}${TIMESTAMP}"
SIGN=$(echo -n "$SIGN_STR" | md5sum | cut -d' ' -f1)

curl -X POST "https://longlinks.io/api/forex/order/cancel" \
  -H "X-App-Id: ${APPID}" \
  -H "X-Sign: ${SIGN}" \
  -H "X-Timestamp: ${TIMESTAMP}" \
  -d "forex_order_id=${FOREX_ORDER_ID}&reason=${REASON}"
```

---

> 如有技术问题，请联系 OXPAY 技术支持。
