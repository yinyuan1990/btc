# Bug 修复记录

> 遇到类似问题时可对照本文档快速定位，避免重复排查。

---

## BUG-001: 离线承兑商被匹配到订单

**日期**: 2026-04-23  
**严重程度**: 高  
**关联订单**: OTC202604232302191567  

### 现象

会员下单后，订单匹配到了一个不在线的承兑商。承兑商长时间不操作（>5分钟），心跳缓存过期，前端 C2C 页面也正确显示了"承兑商离线"，但订单仍然能匹配成功。

### 排查思路

承兑商在线判定依赖 Redis 缓存 `user-is-online-{user_id}`，由全局中间件 `LogLastUserActivity` 在每次 API 请求时写入，TTL 5分钟。匹配时需检查此 key 是否存在。

项目中有 **4 个独立的匹配入口**，需要逐个排查：

| 入口 | 文件 | 方法 |
|------|------|------|
| C2C 买U | `EscrowOrderService.php` | `createBuyOrderByConditions()` |
| C2C 卖U | `EscrowOrderService.php` | `createSellOrderByConditions()` |
| 外汇买U | `ForexApiController.php` | `createBuyOrder()` |
| 外汇卖U | `ForexApiController.php` | `createSellOrder()` |

### 根因

`ForexApiController` 的 `createBuyOrder()` 和 `createSellOrder()` 匹配循环中 **完全没有** `Cache::has('user-is-online-')` 在线检查。只要承兑商的 `global_switch_status=1` 且有挂单，不管实际是否在线，都会被匹配到。

修复前 `ForexApiController::createBuyOrder` 的匹配循环：

```php
// BUG: 缺少在线检查
foreach ($candidates as $candidate) {
    if (!$candidate->hasAvailableAmount($usdtAmount)) continue;
    // 直接检查支付方式就进入锁定流程了，没有 Cache::has 检查
    $merchantUserId = DB::table('otc_merchants')->where('id', $candidate->merchant_id)->value('user_id');
    // ...
}
```

`createSellOrder` 同理，循环中无任何在线检查。

### 修复

`ForexApiController.php` — 两处匹配循环加入在线检查：

```php
foreach ($candidates as $candidate) {
    $merchantUser = $candidate->merchant ? $candidate->merchant->user : null;
    if (!$merchantUser || !Cache::has('user-is-online-' . $merchantUser->user_id)) {
        continue;  // 承兑商不在线，跳过
    }
    // ... 后续匹配逻辑
}
```

同时加了 `->with('merchant.user')` eager load 避免 N+1 查询。

### 涉及文件

- `blockchain-project/app/Http/Controllers/Api/ForexApiController.php`（`createBuyOrder` 约 L212, `createSellOrder` 约 L442）

### 验证方法

1. 确认所有承兑商都离线（Redis 里没有对应的 `user-is-online-*` key）
2. 通过外汇接口发起下单请求
3. 预期结果：返回"暂无可匹配的承兑商"

### 防范要点

**新增订单匹配入口时，必须包含在线检查。** 在线检查的标准写法：

```php
$merchantUser = $candidate->merchant ? $candidate->merchant->user : null;
if (!$merchantUser || !Cache::has('user-is-online-' . $merchantUser->user_id)) {
    continue;
}
```

---

## BUG-002: C2C 页面所有付款方式显示"承兑商离线"

**日期**: 2026-04-23  
**严重程度**: 中  

### 现象

C2C 快捷交易页面，银行卡、微信支付等付款方式下方显示红色的"承兑商离线"，且无法下单。

### 根因

这 **不是 bug**，而是承兑商确实不在线。在线判定依赖 `Cache::has('user-is-online-{user_id}')`，承兑商用户必须在近 5 分钟内发过 API 请求才算在线。

### 在线机制说明

```
中间件 LogLastUserActivity (全局)
  ↓ 每次 API 请求
Cache::put('user-is-online-{user_id}', true, 5分钟)
  ↓ 5分钟无请求
Cache key 过期 → 判定为离线
```

关键文件：

| 文件 | 作用 |
|------|------|
| `app/Http/Middleware/LogLastUserActivity.php` | 写入心跳 |
| `app/Http/Controllers/Api/Escrow/C2CController.php` L68-72 | 读取心跳判定 `isOnline` |
| `app/Services/Escrow/EscrowOrderService.php` L674, L846 | 匹配时检查心跳 |
| `app/Http/Controllers/Api/ForexApiController.php` L216, L444 | 外汇匹配检查心跳 |

### 前端处理

C2C 页面（`web-frontend/src/app/(main)/c2c/page.tsx`）：

- 承兑商离线时显示 amber 色提示"承兑商暂时离线，无法交易"
- "锁定汇率"按钮变为禁用，文案改为"承兑商离线"
- 页面顶部增加提示条引导用户切换付款方式或稍后再试

### 排查步骤

如果所有付款方式都显示离线：

1. SSH 到服务器，检查 Redis 里有没有在线 key：
   ```bash
   docker compose exec redis redis-cli KEYS 'user-is-online-*'
   ```
2. 如果为空，说明所有承兑商都不在线（5分钟内没有发过 API 请求）
3. 让承兑商登录并操作一下（刷新页面即可触发心跳），key 会立即出现
4. 如果承兑商确实在操作但 key 不存在，检查 `LogLastUserActivity` 中间件是否正常注册在 `Kernel.php` 的 `$middleware` 数组中

---

## BUG-003: 承兑商审核状态页面字体不可读

**日期**: 2026-04-23  
**严重程度**: 低  

### 现象

承兑商申请状态页面（审核中/审核通过/审核未通过），文字颜色很浅、看不清楚，弹窗/卡片布局不协调。

### 根因

页面使用了浅色主题配色（`bg-yellow-50`, `text-yellow-600`, `bg-white` 等），但整个应用是深色主题（`#0B0E11` 背景）。浅色背景上的中等亮度文字在深色环境下对比度极低。

### 修复

重写 `web-frontend/src/app/(main)/merchant/apply/status/page.tsx`：

- 背景改为 `bg-[#0B0E11]`，卡片背景 `bg-[#1A1D29]`
- 状态色改为高饱和暗色系：`amber-400`（审核中）、`emerald-400`（通过）、`red-400`（未通过）
- 详情改为行间布局（左标签右数值），颜色 `text-gray-400` / `text-white` 高对比度
- 按钮改为全宽圆角样式，与 C2C 页面风格统一

### 涉及文件

- `web-frontend/src/app/(main)/merchant/apply/status/page.tsx`

---

## 附录：承兑商匹配流程总览

```
会员下单
  ├── C2C 入口 (OrderController::create)
  │     ├── 买U → EscrowOrderService::createBuyOrderByConditions()
  │     └── 卖U → EscrowOrderService::createSellOrderByConditions()
  │
  └── 外汇入口 (ForexApiController)
        ├── 买U → ForexApiController::createBuyOrder()
        └── 卖U → ForexApiController::createSellOrder()

匹配条件（所有入口必须统一）:
  1. SQL: status=ACTIVE, global_switch_status=1, 有效挂单
  2. PHP: Cache::has('user-is-online-{user_id}')  ← 必须有
  3. PHP: Redis 分布式锁防并发
  4. PHP: 保证金充足检查（仅买U）
```

### 快速排查命令

```bash
# SSH 登录
ssh root@111.170.34.80
cd /www/otc/ZNHyue

# 查看在线承兑商
docker compose exec redis redis-cli KEYS 'user-is-online-*'

# 查看某用户是否在线
docker compose exec redis redis-cli GET 'user-is-online-{USER_ID}'

# 查看在线 key 的 TTL
docker compose exec redis redis-cli TTL 'user-is-online-{USER_ID}'

# 查看最近匹配日志
docker compose exec -T php tail -200 storage/logs/laravel.log | grep -E '承兑商不在线|匹配|跳过'

# 查看活跃挂单
docker compose exec mysql mysql -u root -p -e "SELECT ml.id, ml.merchant_id, ml.type, ml.payment_method, ml.status, ml.available_amount, om.global_switch_status, om.status as m_status FROM merchant_listings ml JOIN otc_merchants om ON ml.merchant_id=om.id WHERE ml.status=1 AND ml.available_amount>0;"
```

---

## REFACTOR-001: 在线状态统一由心跳接口管理

**日期**: 2026-04-23  
**类型**: 架构优化

### 改造前（问题）

在线状态由两套机制写入，互相冗余：

1. **全局中间件 `LogLastUserActivity`** — 每个 API 请求都写 `Cache::put('user-is-online-{user_id}', true, 5min)`
2. **前端心跳 `useHeartbeat`** — 2 分钟调一次 `/escrow/heartbeat`，但后端是空壳，实际靠中间件写入

问题：
- 两套写入源头，出了 bug 难定位
- 在线语义模糊：任何 API 请求都算"在线"，但用户可能只是后台偶发请求
- 承兑商关了开关不会立即下线，要等 5 分钟 Cache 过期
- 承兑商开了开关不会立即上线，要等下一次请求触发中间件

### 改造后

**单一来源：在线状态只由 `/escrow/heartbeat` 心跳接口写入，中间件不再写。**

管理后台用户列表、在线统计都依赖 `user-is-online-*`，所以心跳给**所有登录用户**写，不只是承兑商。承兑商开关切换时额外做即时处理。

| 组件 | 改造前 | 改造后 |
|------|--------|--------|
| `LogLastUserActivity` 中间件 | 每个请求写 Cache | **不再写 Cache**（空壳） |
| `/escrow/heartbeat` 接口 | 空壳，返回 ok | **唯一写入点**：所有用户写 3min TTL |
| `MerchantSwitchController::toggle` | 只改 DB 开关 | 关闭时 `Cache::forget` 立刻下线；开启时立刻写在线 |
| 前端 `useHeartbeat` | 2 分钟一次 | 不变 |
| Cache TTL | 5 分钟 | 3 分钟（2 分钟心跳 + 1 分钟容错） |

### 涉及文件

| 文件 | 改动 |
|------|------|
| `app/Http/Middleware/LogLastUserActivity.php` | 去掉 `Cache::put`（空壳保留，不影响中间件链） |
| `routes/escrow_api.php` | 心跳接口：所有用户写在线 key，承兑商返回接单状态 |
| `app/Http/Controllers/Api/Escrow/MerchantSwitchController.php` | 关闭 `Cache::forget`，开启 `Cache::put` |

### 在线状态生命周期

```
所有登录用户（会员 + 承兑商）
  → 前端 useHeartbeat 每 2 分钟调用 /escrow/heartbeat
  → 后端写 Cache::put('user-is-online-{uid}', true, 3min)
  → 管理后台可看到用户在线状态

承兑商开启接单开关
  → MerchantSwitchController::toggle(status=1)
  → Cache::put 立即上线（不用等下一次心跳）

承兑商关闭接单开关
  → MerchantSwitchController::toggle(status=0)
  → Cache::forget 立即下线

用户关了页面/断网
  → 心跳停止 → 3 分钟后 Cache 过期 → 自动下线
```

### 谁读这个 key

| 读取方 | 文件 | 用途 |
|--------|------|------|
| 管理后台用户列表 | `Admin/UserController.php` L115 | 每个用户的 `is_online` 字段 |
| 管理后台统计 | `Admin/StatsController.php` | 承兑商在线人数 / 用户在线人数 |
| C2C 页面 | `Escrow/C2CController.php` L68-72 | 付款方式卡片显示"承兑商离线" |
| 撮合逻辑 | `EscrowOrderService.php` L674, L846 | 离线的承兑商不参与匹配 |
| 外汇撮合 | `ForexApiController.php` L216, L444 | 同上 |

---

## BUG-004: 匹配不均匀，所有订单匹配到同一承兑商

**日期**: 2026-04-24  
**严重程度**: 中  

### 现象

多个外汇订单同时进来时，全部匹配到同一个承兑商，其他在线承兑商收不到单。

### 根因

原匹配排序为 `ORDER BY price ASC, RAND()`，价格最低的承兑商永远排第一。即使有多个同价承兑商，`RAND()` 在并发场景下无法保证均匀分配。

### 修复

4 处匹配逻辑统一改为三级排序——活跃订单数最少优先：

```php
->selectSub(
    EscrowOrder::selectRaw('COUNT(*)')
        ->whereColumn('escrow_orders.merchant_id', 'merchant_listings.merchant_id')
        ->whereNotIn('status', [STATUS_COMPLETED, STATUS_CANCELLED]),
    'active_order_count'
)
->orderBy('active_order_count', 'asc')
->orderBy('price', 'asc')
->orderByRaw('RAND()')
```

### 涉及文件

| 文件 | 方法 |
|------|------|
| `EscrowOrderService.php` | `createBuyOrderByConditions()`, `createSellOrderByConditions()` |
| `ForexApiController.php` | `createBuyOrder()`, `createSellOrder()` |

---

## BUG-005: 承兑商有未完成订单仍可被匹配新单

**日期**: 2026-04-24  
**严重程度**: 高  

### 现象

承兑商已有未处理订单（待付款/已锁定/已付款），又被匹配到新订单。

### 修复

4 处匹配循环增加检查，有任何未完成订单直接跳过：

```php
$hasActiveOrder = EscrowOrder::where('merchant_id', $candidate->merchant_id)
    ->whereNotIn('status', [STATUS_COMPLETED, STATUS_CANCELLED])
    ->exists();
if ($hasActiveOrder) continue;
```

### 涉及文件

同 BUG-004。

---

## BUG-006: 心跳 TTL 过短导致在线承兑商被误判离线

**日期**: 2026-04-24  
**严重程度**: 高  

### 现象

承兑商明明在线（页面开着），匹配时被跳过，日志显示 `SKIP: offline`。间歇性发生。

### 根因

心跳间隔 5 秒、Redis TTL 10 秒，网络请求稍有延迟（>5秒），key 就过期了。

### 修复

| 参数 | 修改前 | 修改后 |
|------|--------|--------|
| 前端心跳间隔 | 2 分钟 | **5 秒** |
| Redis TTL | 3 分钟 → 10 秒 | **15 秒**（容忍 2 次心跳丢失） |

退出登录时立即 `Cache::forget` 删 key。

### 涉及文件

| 文件 | 改动 |
|------|------|
| `web-frontend/src/hooks/use-heartbeat.ts` | `HEARTBEAT_INTERVAL` = 5000ms |
| `routes/escrow_api.php` | TTL = `addSeconds(15)` |
| `MerchantSwitchController.php` | 同步 TTL |

---

## BUG-007: 切换账号后旧账号在线状态残留

**日期**: 2026-04-24  
**严重程度**: 中  

### 现象

前端切换账号后，后台管理仍显示旧账号在线（残留最多 3 分钟）。

### 根因

1. 前端 `logout()` 没调后端 `/user/logout` API
2. 后端 `logout` 没清除 Redis 在线 key

### 修复

| 层级 | 改动 |
|------|------|
| 前端 `stores/auth.ts` | `logout()` 先调 `api.post('/user/logout')` 再清 token |
| 后端 `LoginController.php` | `logout()` 加 `Cache::forget('user-is-online-' . $user->user_id)` |

### 涉及文件

| 文件 | 改动 |
|------|------|
| `web-frontend/src/stores/auth.ts` | logout 先调后端 |
| `app/Http/Controllers/Api/V1/LoginController.php` | logout 删在线 key |

---

## BUG-008: 后台强制取消订单未恢复挂单额度且未走合约

**日期**: 2026-04-24  
**严重程度**: 高  

### 现象

后台强制取消订单后：
1. 挂单 `available_amount` 未恢复，承兑商可接单额度越来越少
2. 链上已锁定的订单只改了 DB，合约资产未释放

### 根因

`forceCancel()` 原先只做 `status = CANCELLED; save()`，缺少恢复挂单、合约取消、退还资产。

### 修复

根据 `chain_tx_hash` 分两路：

```
有 chain_tx_hash（链上已锁定）
  → 调 EscrowOrderService::cancelOrder()
  → 合约取消 + 恢复挂单 + 退资产

无 chain_tx_hash（未上链/锁定失败）
  → DB事务：改状态 + 恢复挂单 + 退资产（不调合约）
```

卖U单额外处理：外汇单退外汇池余额，C2C 单解冻会员 USDT。

### 涉及文件

| 文件 | 改动 |
|------|------|
| `app/Http/Controllers/Admin/OrderController.php` | `forceCancel()` 重写 |

---

## 附录：匹配调试日志

匹配过程写入 `/var/www/html/pplj.txt`（宿主机 `/www/otc/ZNHyue/blockchain-project/pplj.txt`），格式：

```
============================================================
[ForexBuy] 2026-04-24 16:18:48 | amount=10 payType=bank
Candidates(3):
  #0 merchant_id=9 price=6.4805 active_orders=0 available=48001
  #1 merchant_id=10 price=6.8400 active_orders=0 available=100
  #2 merchant_id=12 price=6.8400 active_orders=0 available=52.84
  SKIP merchant_id=9: offline
  MATCHED merchant_id=10 price=6.8400
```

查看命令：

```bash
cat /www/otc/ZNHyue/blockchain-project/pplj.txt
docker compose exec -T php tail -f /var/www/html/pplj.txt
```

---

## BUG-009: Next.js 缓存导致 iOS/PC 白屏 + localhost API 残留

**日期**: 2026-04-30  
**严重程度**: 严重  
**影响范围**: iOS App / PC 浏览器全量用户

### 现象

1. 部署新版后 iOS / PC 出现白屏，控制台报 `ChunkLoadError: Loading chunk xxxx failed`
2. iOS 始终请求 `http://localhost:8000/api` 和旧 WebSocket IP `111.170.34.80:6001`
3. PC 登录后短暂出现旧 IP 请求，随后自动恢复
4. 删除 iOS App 重装后问题仍存在

### 根因（多层叠加）

| 层级 | 问题 |
|------|------|
| Next.js 构建 | `NEXT_PUBLIC_*` 环境变量在 build 时被内联到 JS bundle，后续改 `.env` 不生效 |
| Docker | `.env.local` 优先级高于 Docker build arg，导致 `NEXT_PUBLIC_API_URL=http://localhost:8000` 被烘进镜像 |
| Nginx | HTML 页面没设 `Cache-Control`，浏览器/CDN 缓存旧 HTML → 引用旧 chunk hash → 新部署后旧 chunk 404 |
| iOS WKWebView | `WKWebsiteDataStore.default()` 持久缓存极深，即使删 App 重装有时仍从系统缓存加载旧资源 |
| PC 浏览器 | 强缓存旧 HTML（含旧 chunk 引用），新部署后 chunk 文件名变了 → 404 → 白屏 |

### 修复方案（已全部上线）

#### 1. 前端代码硬编码 API 地址，不再依赖 `NEXT_PUBLIC_*`

| 文件 | 改动 |
|------|------|
| `web-frontend/src/lib/api.ts` | `baseURL: '/api'`（硬编码） |
| `web-frontend/src/lib/echo.ts` | `host: 'https://longlinks.io'`（硬编码） |
| 多个组件/hooks 中的 `${process.env.NEXT_PUBLIC_API_URL}` | 全部替换为 `'/api/...'` |

#### 2. Nginx 为 HTML 设 no-cache，静态资源保持长缓存

**文件**: `/www/server/panel/vhost/nginx/longlinks.conf`

```nginx
location / {
    proxy_hide_header Cache-Control;
    add_header Cache-Control "no-store, no-cache, must-revalidate, max-age=0" always;
    proxy_pass http://...;
}

location /_next/static/ {
    add_header Cache-Control "public, max-age=31536000, immutable" always;
    proxy_pass http://...;
}
```

#### 3. Next.js `next.config.js` 增加 no-cache headers

```js
async headers() {
  return [{
    source: '/((?!_next/static).*)',
    headers: [{ key: 'Cache-Control', value: 'no-store, no-cache, must-revalidate' }],
  }];
}
```

#### 4. ChunkLoadError 自动恢复（Web 端）

**文件**: `web-frontend/src/components/chunk-reload-handler.tsx`

检测 `ChunkLoadError` / `unhandledrejection` → 自动 `window.location.replace(url + ?chunk_reload=timestamp)`，30 秒冷却防止死循环。

在 `web-frontend/src/app/layout.tsx` 中全局引入。

#### 5. iOS WKWebView 防缓存 + URL 重写 + ChunkLoadError 兜底

**文件**: `ios/otc/otc/ContentView.swift`

| 措施 | 说明 |
|------|------|
| `WKWebsiteDataStore.nonPersistent()` | 使用内存存储，不持久缓存 |
| URL 加 `ios_cache_bust` 时间戳 | 首次加载避免 CDN/代理缓存 |
| JS fetch/XHR 拦截 | `localhost:8000` → `/api`，旧 IP → `longlinks.io` |
| ChunkLoadError listener | 自动整页刷新（30s 冷却） |

#### 6. Docker 构建去除 `.env.local` 干扰

**文件**: `docker/web-frontend/Dockerfile`

```dockerfile
RUN rm -f .env.local .env.development.local
```

### 防范清单

- [ ] **永远不要**在 Next.js 项目中用 `NEXT_PUBLIC_*` 设置可能变化的 API 地址，直接用相对路径 `/api`
- [ ] Nginx 对 HTML 必须 `no-store`，对 `_next/static/` 必须 `immutable`
- [ ] 新部署后在 PC 浏览器检查 `curl -I https://longlinks.io/` 确认 `Cache-Control: no-store`
- [ ] iOS 发布包保持 `nonPersistent()` data store

---

## BUG-010: 客服图片上传 500（MinIO 未配置）

**日期**: 2026-04-30  
**严重程度**: 高  
**影响范围**: PC/iOS 客服面板发送图片

### 现象

POST `https://longlinks.io/admin-api/admin/customer-service/upload-image` → 500 Internal Server Error

### 根因（三层）

1. **PHP 容器缺少 S3 适配器**: `league/flysystem-aws-s3-v3` 包未安装，`Storage::disk('minio')` 抛 `Class 'League\Flysystem\AwsS3v3\AwsS3Adapter' not found`
2. **MinIO 未建 bucket**: `/data` 目录只有 `.minio.sys`，`otc` bucket 不存在
3. **composer require 引入生产崩溃**: 安装 S3 包时触发 `package:discover`，把 dev 包 `beyondcode/laravel-dump-server` 注册进生产 providers，其构造器参数 `DUMP_SERVER_HOST=null` 导致全站 500

### 修复

| 步骤 | 操作 |
|------|------|
| 1 | `composer require league/flysystem-aws-s3-v3:^1.0 --ignore-platform-reqs` |
| 2 | `mc mb local/otc && mc anonymous set download local/otc` |
| 3 | 从 `bootstrap/cache/packages.php` 移除 `beyondcode/laravel-dump-server` |
| 4 | `composer.json` 加 `"dont-discover": ["beyondcode/laravel-dump-server"]` 永久防回退 |

### 验证

```bash
docker exec otc-php php -r "
require 'vendor/autoload.php';
\$app = require 'bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
\$disk = Illuminate\Support\Facades\Storage::disk('minio');
\$disk->put('test/probe.txt', 'hello', 'public');
echo \$disk->url('test/probe.txt');
"
# 预期输出: https://longlinks.io/minio/otc/test/probe.txt
```

### 涉及文件

| 文件 | 改动 |
|------|------|
| `blockchain-project/composer.json` | `dont-discover` 加 `beyondcode/laravel-dump-server` |
| `blockchain-project/app/Http/Controllers/Api/AdminCustomerServiceController.php` | 原代码正确，无需改动 |

### MinIO 配置参考

```
MINIO_ENDPOINT=http://minio:9000
MINIO_BUCKET=otc
MINIO_URL=https://longlinks.io/minio/otc    (公网URL，Nginx proxy_pass 到 minio:9000)
MINIO_ROOT_USER=otcadmin
MINIO_ROOT_PASSWORD=otcadmin123456
```

---

## BUG-011: PC 客服面板发送按钮被挤出可视区域

**日期**: 2026-04-30  
**严重程度**: 中  
**影响范围**: PC 端客服聊天面板

### 现象

打开客服面板，历史消息加载后，输入框 + 发送按钮被推到面板底部下方，看不到也无法操作。

### 根因

1. 消息列表使用 `style={{ maxHeight: 'calc(100vh - 280px)' }}`，但父面板只有 600px 高。PC 1080p 下算出 800px（大于父容器），限制完全无效
2. flex 子元素默认 `min-height: auto`，消息内容多时撑开整个列表区域，把底部输入栏挤出 overflow:hidden 的父容器
3. `scrollIntoView({ behavior: 'smooth' })` 会冒泡滚动所有祖先元素（包括 document），导致面板位移

### 修复

**文件**: `web-frontend/src/components/chat/customer-service-chat.tsx`

改用 CSS Grid 两行布局：

```tsx
<TabsContent value="chat" className="flex-1 min-h-0 m-0 p-0 data-[state=active]:grid grid-rows-[minmax(0,1fr)_auto]">
  <div className="overflow-y-auto p-4 space-y-3">
    {/* 消息列表 + 常见问题 */}
  </div>
  <div className="border-t border-gray-800 p-4 bg-[#0f1116]">
    {/* 输入栏：图片按钮 + 输入框 + 发送按钮 */}
  </div>
</TabsContent>
```

| 属性 | 作用 |
|------|------|
| `grid-rows-[minmax(0,1fr)_auto]` | Row 1 消息区占满剩余空间（min=0 兜底），Row 2 输入栏按内容自然高度 |
| `overflow-y-auto` | 只有消息区滚动，输入栏永远固定 |
| `container.scrollTop = container.scrollHeight` | 替代 `scrollIntoView`，不影响外层 |

**文件**: `web-frontend/src/components/chat/customer-service-button.tsx`

外层 wrapper 加 `min-h-0 flex flex-col`，确保 flex 约束传递到底。

### 涉及文件

| 文件 | 改动 |
|------|------|
| `web-frontend/src/components/chat/customer-service-chat.tsx` | 改为 grid 布局，scrollTop 替代 scrollIntoView |
| `web-frontend/src/components/chat/customer-service-button.tsx` | wrapper 加 min-h-0 flex flex-col |

---

## 附录：缓存问题排查命令

```bash
# 检查线上 HTML 是否带 no-store
curl -sI https://longlinks.io/ | grep -i cache

# 检查 JS chunk 是否 immutable
curl -sI https://longlinks.io/_next/static/chunks/main-xxx.js | grep -i cache

# iOS Safari 远程调试（连接 Mac）
# Xcode → Window → Devices and Simulators → 选设备 → Safari Web Inspector

# PC 强制刷新绕过缓存
# Windows: Ctrl+Shift+R
# Mac: Cmd+Shift+R

# 清除线上所有 Next.js 缓存（重新构建）
cd /www/otc && docker compose build --no-cache web-frontend && docker compose up -d web-frontend

# 检查 MinIO 连接
docker exec otc-php php -r "
require 'vendor/autoload.php';
\$app = require 'bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
var_dump(Illuminate\Support\Facades\Storage::disk('minio')->exists('test/probe.txt'));
"

# 检查 MinIO bucket
docker run --rm --network otc_otc-network --entrypoint /bin/sh \
  -e MC_HOST_local='http://otcadmin:otcadmin123456@minio:9000' \
  minio/mc:latest -c 'mc ls local/otc'
```

---

## BUG-007: iOS WKWebView 进入 C2C 黑屏 ChunkLoadError 死循环

**日期**: 2026-04-30  
**状态**: ✅ 已修复  
**严重程度**: 高（iOS 端用户体验严重受损）  
**生产服务器**: `43.163.117.235`（`longlinks.io` DNS 指向）  
**关联文件**:
- `docker/web-frontend/Dockerfile`
- `docker-compose.yml`
- `web-frontend/src/components/chunk-reload-handler.tsx`
- `web-frontend/src/app/layout.tsx`（新增 `chunk-guard` inline script）
- `ios/otc/otc/ContentView.swift`

### 现象

iOS App 进入或切换到 C2C 页面时黑屏，日志反复打印：

```
[JS-ERROR] ChunkLoadError: Loading chunk 2415 failed.
(error: https://longlinks.io/_next/static/chunks/app/(main)/c2c/page-12a9beae650b95f0.js)
[JS-ERROR] [window.error] Error: Minified React error #423; ...
[JS-ERROR] [OTC-ChunkReload] reloading -> https://longlinks.io/c2c?chunk_reload=...
```

reload 后再次报同一旧 hash chunk 404，进入死循环。PC 端 Cmd+Shift+R 后正常，iOS 怎么也好不了。

### 根因（多层叠加，按严重程度排序）

1. **致命：部署到了错误的服务器**
   - `longlinks.io` DNS 指向 `43.163.117.235`（腾讯云），但之前所有修复都部署到了 `111.170.34.80`（备用/测试服务器）。
   - 用户 iOS 连的是 `43.163.117.235`，上面运行的还是旧代码，没有 ChunkReloadHandler、没有 volume 持久化、没有 tar merge。
   - 所以无论本地怎么改代码、iOS 怎么卸载重装，用户拿到的永远是旧的、有 bug 的版本。

2. **服务端：每次 docker rebuild 后旧 chunk 文件被清掉**
   - Next.js 每次 build 出来的 chunk 文件名带新 hash（如 `page-{hash}.js`）。
   - 旧 Dockerfile 直接 `COPY .next/static`，新镜像里只有最新 hash 的 chunk，旧 hash 的 chunk 永久消失。
   - iOS WKWebView 内存里跑着旧 SPA 实例，持有旧 hash 引用 → 切到 C2C 异步加载 → **404** → ChunkLoadError 黑屏。

3. **前端无自救机制**
   - 旧版没有 `ChunkReloadHandler`（文件压根不存在于生产服务器）。
   - chunk 加载失败后 React 直接报 Error #423（Suspense boundary），整页白屏/黑屏，用户无从恢复。

4. **iOS 端：BFCache 让旧 SPA 实例长期存活**
   - 用户切后台再回前台，WKWebView 不重新拉 HTML，旧 SPA 复活继续请求已 404 的旧 chunk。

### 完整修复（多层防御）

#### 1. 服务端：旧 chunk 永久持久化（结构性修复）

**`docker/web-frontend/Dockerfile`**

```dockerfile
# 镜像里的新 static 放到 .next/static-fresh
COPY --from=builder /app/.next/static ./.next/static-fresh

# 启动时把 static-fresh tar 出来 pipe 到 .next/static（volume 挂载点）
# 同名 hash 文件内容必然相同；旧 hash 文件被保留；新 hash 文件被加入
CMD ["sh", "-c", "mkdir -p /app/.next/static && (cd /app/.next/static-fresh && tar cf - .) | (cd /app/.next/static && tar xf -); node server.js"]
```

**`docker-compose.yml`**

```yaml
web-frontend:
  ...
  volumes:
    - web_next_static:/app/.next/static   # 持久化 chunk 文件
volumes:
  web_next_static:
```

效果：每次 rebuild + restart 后，volume 里**累加**新 hash chunk，老客户端引用的老 hash 文件依然 200。

#### 2. 前端：双保险 ChunkLoadError 自救

**A) `web-frontend/src/app/layout.tsx` — `chunk-guard` inline script（立即生效）**

在 `<head>` 中用 `<Script strategy="beforeInteractive">` 注入一段原生 JS，在 React mount 之前就挂好 `window.addEventListener('error')` 和 `unhandledrejection`。任何 ChunkLoadError 立即 `location.replace` + cache bust，最多 3 次自动停止避免死循环。

**B) `web-frontend/src/components/chunk-reload-handler.tsx` — React 组件（深度修复）**

- **webpack 加载器 retry**：patch `__webpack_require__.l`，chunk 加载失败时本地 retry 2 次，每次 URL 加 `?cb=timestamp`。
- **终极失败强清缓存**：retry 全失败 → `caches.delete()` 所有 Cache Storage + `serviceWorker.unregister()` → 然后 `location.replace(url+'?chunk_reload=...&v=N')`。
- **BFCache 守卫**：监听 `pageshow` 事件，若 `event.persisted=true` 且最近 5 分钟内有 chunk 错误，强制 reload，避免 iOS WKWebView 从 BFCache 复活旧 SPA 实例。
- **死循环熔断**：累计 hard reload 次数，超过 3 次自动停止，避免砖手机。

#### 3. iOS 端：版本化清缓存 + 移除自身 ChunkReload 注入

**`ios/otc/otc/ContentView.swift`**

- `WKWebsiteDataStore` 维持 `default()` 启用 disk cache（避免每次冷启动重新下载所有 chunk）。
- 但用 `UserDefaults` key `otc_cache_cleared_v6` 实现"每次 App 版本升级清一次缓存"。
- **移除 iOS 注入的 JS ChunkLoadError 监听器**：避免与 web 端 `ChunkReloadHandler` 抢占（iOS 注入的会立即 `location.reload()`，绕过 web 端 retry 和 cache purge）。

### 部署要点（避免重蹈覆辙）

> **关键教训**：`longlinks.io` 生产 IP = `43.163.117.235`，项目路径 `/www/otc/`。
> **不是** `111.170.34.80`（那个是备用/测试）。

1. **部署前必须确认 DNS 指向**：`dig +short longlinks.io` → 应该是 `43.163.117.235`
2. **改 Dockerfile / docker-compose.yml 必须同步到生产服务器**：
   ```bash
   scp docker/web-frontend/Dockerfile root@43.163.117.235:/www/otc/docker/web-frontend/
   scp docker-compose.yml root@43.163.117.235:/www/otc/
   ```
3. **加了 named volume 后必须 `docker compose up -d`**（recreate 容器才会创建新 volume）。
4. **绝对不要 `docker compose down -v`**，那会清掉 `web_next_static` 把所有历史 chunk 删干净，回到原点。
5. **修改前端源码 `web-frontend/`**：
   ```bash
   tar czf /tmp/web-frontend.tgz --exclude=node_modules --exclude=.next web-frontend/
   scp /tmp/web-frontend.tgz root@43.163.117.235:/tmp/
   ssh root@43.163.117.235 'cd /www/otc && rm -rf web-frontend && tar xzf /tmp/web-frontend.tgz && \
     docker compose build web-frontend && docker compose up -d web-frontend'
   ```
6. **每次 deploy 后清 nginx proxy_cache**：
   ```bash
   ssh root@43.163.117.235 'rm -rf /www/server/nginx/proxy_cache_dir/* && /www/server/nginx/sbin/nginx -s reload'
   ```
7. iOS 端改了 `ContentView.swift` 必须 **重新打包 + 在设备上完全杀进程后重启**。

### 验证 checklist

```bash
# 0. 确认连的是正确的生产服务器
dig +short longlinks.io   # 应 = 43.163.117.235

# 1. 容器里有 static-fresh
ssh root@43.163.117.235 "docker exec otc-web ls /app/.next/static-fresh/chunks/app/"

# 2. volume 已挂上
ssh root@43.163.117.235 "docker volume ls | grep web_next_static"

# 3. HTML 引用的 chunk 跟容器里的一致
curl -sk 'https://longlinks.io/c2c?probe=1' | grep -oE 'c2c/page-[a-f0-9]+\.js'
ssh root@43.163.117.235 "docker exec otc-web ls '/app/.next/static/chunks/app/(main)/c2c/'"

# 4. chunk-guard inline script 已注入（不依赖 React mount）
curl -sk https://longlinks.io/ | grep -c 'chunk-guard'   # 应 ≥ 1

# 5. ChunkReloadHandler React 组件已注入
curl -sk https://longlinks.io/ | grep -c ChunkReloadHandler   # 应 ≥ 1

# 6. HTML 响应头禁止缓存
curl -skI 'https://longlinks.io/c2c' | grep -i cache-control
# 应含: no-store, no-cache

# 7. nginx proxy_cache 为空（每次 deploy 后确认）
ssh root@43.163.117.235 "find /www/server/nginx/proxy_cache_dir/ -type f | wc -l"   # 应 = 0
```

---

## BUG #11：卖U库存(available_amount)未随保证金同步，导致匹配失败

**发现时间**: 2026-05-02

### 问题描述

外汇平台卖U（承兑商买U）订单完成后，承兑商保证金 `deposit_amount` 正确增加了，但卖U挂单的 `available_amount`（库存）没有同步增加。导致后续用户买U匹配时，因库存不足而报"暂无可匹配的承兑商"。

**典型案例**: 承兑商 `13535553555`（merchant_id=12），保证金 121.70 USDT，但卖U库存仅 5.76 USDT。

### 根因

`EscrowOrderService::releaseOrder()` 中，卖U订单完成时只执行了：
```php
$merchant->increment('deposit_amount', $feeResult['actual_amount']);
```
但没有同步更新卖U挂单的 `available_amount`。利润分配、仲裁、提现等其他变动保证金的场景也都存在同样的遗漏。

### 涉及的两个独立概念

```
可用余额 = 保证金(deposit_amount) - 买U订单锁定    ← 实时计算
卖U库存  = 卖U挂单的 available_amount               ← 独立字段，需同步
```

保证金变动时如果不同步卖U库存，两者就会脱节。

### 修复方案

**1. 新增 `syncSellListingAvailable()` 方法** (`EscrowOrderService.php`)

```php
protected function syncSellListingAvailable(int $merchantId, string $amount, string $direction = 'add', string $reason = ''): void
```

找到承兑商的活跃卖U挂单，按 `direction` 增加或减少 `available_amount`。

**2. 所有保证金变动场景均同步卖U库存**

| 场景 | 文件 | 保证金 | 卖U库存 |
|------|------|--------|---------|
| 卖U订单完成(承兑商收U) | `EscrowOrderService::releaseOrder` | +增加 | +同步增加 |
| 买U利润分成→承兑商 | `EscrowOrderService::distributeSpreadProfit` | +增加 | +同步增加 |
| 卖U利润分成→承兑商 | `EscrowOrderService::distributeSpreadProfit` | +增加 | +同步增加 |
| 代理分润→上级承兑商 | `EscrowOrderService::distributeSpreadProfit` | +增加 | +同步增加 |
| 仲裁-卖U承兑商胜 | `EscrowOrderService::executeArbitration` | +增加 | +同步增加 |
| 承兑商提现 | `CryptoDepositWithdrawController` | -减少 | -同步减少 |
| 提现拒绝退回 | `CryptoWithdrawAuditController` | +恢复 | +同步恢复 |

**3. 修正历史脏数据**

执行一次性脚本，将所有承兑商的卖U库存重新计算为：
```
卖U库存 = 可用保证金(deposit - 买U锁定) - 卖U进行中订单
```

修正结果：
| 承兑商 | 修正前 | 修正后 |
|--------|--------|--------|
| 13535553555 | 5.76 | 121.70 |
| 13593778823 | 3,332.00 | 858.90 |
| 15100000001 | 50,000.00 | 500.00 |
| 13220000001 | 980.00 | 1,080.80 |
| 其他若干 | 微调 | 已同步 |

### 修改文件清单

- `blockchain-project/app/Services/Escrow/EscrowOrderService.php` — 新增 `syncSellListingAvailable()`，5处调用
- `blockchain-project/app/Http/Controllers/Api/Escrow/CryptoDepositWithdrawController.php` — 提现时同步减少
- `blockchain-project/app/Http/Controllers/Api/Admin/CryptoWithdrawAuditController.php` — 提现拒绝时同步恢复

---

## BUG #12：前端"冻结保证金"显示虚高，把卖U订单也计入了冻结

**发现时间**: 2026-05-02

### 问题描述

承兑商前端页面（保证金管理、资产页）显示的"冻结保证金"金额异常偏高。例如承兑商 `13535553555` 无进行中买U订单，但前端仍显示冻结 100 USDT。

### 根因

`MerchantController::getInfo()` 计算 `depositFrozen` 时，统计了**所有**进行中订单的 `usdt_amount`，包括卖U订单：

```php
// BUG: 没有过滤 order_type，卖U订单也被算进冻结
$frozenInOrders = EscrowOrder::where('merchant_id', $merchant->id)
    ->whereNotIn('status', [STATUS_COMPLETED, STATUS_CANCELLED])
    ->sum('usdt_amount');
```

**只有买U订单**（承兑商付出USDT）才应锁定保证金。卖U订单是承兑商收U，不占保证金。

对比：后台管理API（`MerchantManageController`）和提现余额API（`CryptoDepositWithdrawController`）都已正确过滤 `TYPE_BUY`，唯独用户端这个接口遗漏了。

### 修复

```php
// 修复后: 仅统计买U订单的锁定金额
$frozenInOrders = EscrowOrder::where('merchant_id', $merchant->id)
    ->where('order_type', EscrowOrder::TYPE_BUY)  // ← 新增
    ->whereNotIn('status', [STATUS_COMPLETED, STATUS_CANCELLED])
    ->sum('usdt_amount');
```

### 修改文件

- `blockchain-project/app/Http/Controllers/Api/Escrow/MerchantController.php` — `getInfo()` 方法，冻结金额查询增加 `order_type = TYPE_BUY` 过滤

