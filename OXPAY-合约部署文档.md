# OXPAY 合约部署文档

> 合约名称：`OXPAYEscrow.sol`  
> 链：**TRON (TRC-20 USDT)**  
> 测试网：Shasta  
> 主网：TRON Mainnet  
> 生成日期：2026-04-18

---

## 一、架构设计要点

### 1.1 Gas 费优化策略

| 操作 | 频率 | 说明 |
|------|------|------|
| 释放 USDT 给买家（外汇会员） | **每笔订单** | `releaseUSDT()` 即时转账，UX 不能等 |
| 释放 USDT 给商户（卖U场景） | **每笔订单** | `releaseToMerchant()` 即时转账 |
| 代理/平台/商务/外汇 分润 | **每日一次** | `batchSettleFees()` 批量结算 |

**核心逻辑**：每笔订单完成时，手续费不立即分给四方，而是累积在合约的 `pendingFees` 中。管理员（或定时任务）每天调用一次 `batchSettleFees()`，将累积的手续费一次性按比例分发给四个地址。

**Gas 节省对比**：
- 旧方案：每笔订单 4 次额外转账 → 100 笔/天 = 400 次转账
- 新方案：每笔订单 0 次额外转账 + 每日 4 次转账 → 100 笔/天 = 4 次转账
- **节省 99% 的分润 Gas 费**

### 1.2 三池模型

| 资金池 | 用途 | 充值方 | 合约方法 |
|--------|------|--------|----------|
| **商户池** | 承兑商保证金，买U订单从此锁定 | 承兑商 | `depositMerchant()` |
| **外汇池** | 外汇平台充入，卖U/出金订单从此锁定 | 外汇平台 | `depositForex()` |
| **分红池** | 手续费累积，每日批量分发 | 自动累积 | `batchSettleFees()` |

### 1.3 所有返点后台可配置

| 配置项 | 合约方法 | 说明 |
|--------|----------|------|
| 默认手续费率 | `setDefaultFeeRate(rate)` | 基点，100 = 1% |
| 单个商户费率 | `setMerchantFeeRate(merchant, rate)` | 覆盖默认值 |
| 四方分润地址 | `setFeeAddresses(platform, channel, business, forex)` | 随时更换 |
| 四方分润比例 | `setFeeRatios(platform, channel, business, forex)` | 基点，合计 10000 |

所有配置均由管理员通过后台调用合约方法修改，无需重新部署合约。

---

## 二、钱包私钥（Shasta 测试网）

> **⚠️ 严重安全警告：以下私钥仅用于 Shasta 测试网！主网部署必须由你们自己生成并保管私钥，绝不能使用以下测试私钥！**

### 2.1 平台管理员 / 部署者

| 项目 | 值 |
|------|-----|
| 地址 | `TQgKfyZoRvyBUAYXezuFgXEWjkpd7Uf9P3` |
| 私钥 | `73C7A94AD06253416AEF2FE6EACC1755282B7843371FE9C54D04464B2DCE5C7E` |
| 用途 | 部署合约、调用所有 admin 方法、后端自动化系统签名 |

### 2.2 渠道/代理

| 项目 | 值 |
|------|-----|
| 地址 | `TQx9g8phwC9d7oztbLv6pXtPTevaL9ZKn3` |
| 私钥 | `C1CC2BB831928DAD941C68BE64846D13FE507EB7C7E023AFB85FD3C97302FF6B` |
| 用途 | 接收渠道分润 |

### 2.3 商务合作方

| 项目 | 值 |
|------|-----|
| 地址 | `TBYJSkjaGfdiqLNx2MPAdi5mHapsWBhtCw` |
| 私钥 | `2A1157C1A7C3BE916F4FE1ADF9BF03F9D7F52268F521A632310D1B98FB598A0B` |
| 用途 | 接收商务分润 |

### 2.4 外汇平台

| 项目 | 值 |
|------|-----|
| 地址 | `TNbaoFAE9FJJn79k8KuVarrRSmbgtReqyz` |
| 私钥 | `8215DDFE0A867EA8A0683092DFF53B956A033B37C3F3968DAEE75F52C60B53BC` |
| 用途 | 接收外汇平台分润 + 外汇池充值 |

### 2.5 测试商户

| 项目 | 值 |
|------|-----|
| 地址 | `TKBoNTW61BKDncGDfNAfKDnAGiCnDg8GM4` |
| 私钥 | `65948CAEE718F484ED7E72D4B9F87F690A937132A2E547304C88B3C4493224ED` |
| 用途 | 测试承兑商充保证金、接单 |

### 2.6 测试买家

| 项目 | 值 |
|------|-----|
| 地址 | `TGYtkzhxqUpSpgR7hU3hndpqjUJSuP5CKE` |
| 私钥 | `0853C5FD60D94A932043027EAB73BCF73F2A3BF243E68FBC090A235A93BE7653` |
| 用途 | 测试买 U 收 USDT |

---

## 三、合约部署流程

### 3.1 前置准备

#### 步骤 1：领取测试 TRX

部署合约需要 TRX 支付 Gas 费。到 Shasta 水龙头领取：

- **TRX 水龙头**：https://www.trongrid.io/faucet
- **备用**：https://shasta.tronscan.org/#/tools/trc20-token-faucet

在水龙头页面输入部署者地址 `TQgKfyZoRvyBUAYXezuFgXEWjkpd7Uf9P3`，领取 5000 TRX（测试币）。

#### 步骤 2：领取测试 USDT

Shasta 测试网 USDT 地址：`TG3XXyExBkPp9nzdajDZsozEu4BkaSJozs`

在 TronIDE 中调用 USDT 合约的 `mint` 或在水龙头领取测试 USDT 到各个测试地址。

### 3.2 部署方式一：TronIDE 在线部署（推荐）

这是最简单的方式，无需本地环境。

#### 步骤 1：安装 TronLink 钱包

1. Chrome 浏览器安装 TronLink 扩展
2. 创建或导入钱包，使用上面的**平台管理员私钥**导入
3. 切换网络到 **Shasta 测试网**

#### 步骤 2：打开 TronIDE

1. 访问 https://www.tronide.io/
2. 左侧文件管理器，新建文件 `OXPAYEscrow.sol`
3. 将 `OXPAYEscrow.sol` 的全部代码粘贴进去

#### 步骤 3：编译合约

1. 左侧点击 **Solidity Compiler** 图标
2. 编译器版本选择 `0.8.20`（或其他 0.8.x）
3. 勾选 **Enable optimization**，Runs = `200`
4. 点击 **Compile OXPAYEscrow.sol**
5. 编译成功后会显示绿色勾号

#### 步骤 4：部署合约

1. 左侧点击 **Deploy & Run Transactions** 图标
2. Environment 选择 **Injected TronLink**
3. TronLink 弹窗授权连接
4. Contract 下拉选 **OXPAYEscrow**
5. 展开构造参数，填入以下 5 个值：

```
_usdtAddress:       TG3XXyExBkPp9nzdajDZsozEu4BkaSJozs
_platformAddr:      TQgKfyZoRvyBUAYXezuFgXEWjkpd7Uf9P3
_channelAddr:       TQx9g8phwC9d7oztbLv6pXtPTevaL9ZKn3
_businessAddr:      TBYJSkjaGfdiqLNx2MPAdi5mHapsWBhtCw
_forexPlatformAddr: TNbaoFAE9FJJn79k8KuVarrRSmbgtReqyz
```

6. Fee Limit 设为 `1500000000`（1500 TRX）
7. 点击 **Deploy**
8. TronLink 弹窗确认交易
9. 等待 30 秒左右，部署成功后复制合约地址

#### 步骤 5：记录合约地址

部署成功后记下合约地址（格式类似 `TVm22VuHmhxAuxN9f1LfpmrJTWS8aAYG9R`），后续所有配置都需要此地址。

### 3.3 部署方式二：TronBox 工程化

```bash
# 安装 TronBox
npm install -g tronbox

# 初始化项目
mkdir oxpay-contracts && cd oxpay-contracts
tronbox init

# 复制合约
cp ../OXPAYEscrow.sol contracts/

# 配置 tronbox.js
cat > tronbox.js << 'CONF'
module.exports = {
  networks: {
    shasta: {
      privateKey: '73C7A94AD06253416AEF2FE6EACC1755282B7843371FE9C54D04464B2DCE5C7E',
      userFeePercentage: 100,
      feeLimit: 1500000000,
      fullHost: 'https://api.shasta.trongrid.io',
      network_id: '*'
    },
    mainnet: {
      privateKey: 'YOUR_MAINNET_PRIVATE_KEY',  // ⚠️ 主网私钥不要提交到 Git！
      userFeePercentage: 100,
      feeLimit: 1500000000,
      fullHost: 'https://api.trongrid.io',
      network_id: '*'
    }
  },
  compilers: {
    solc: {
      version: '0.8.20',
      settings: {
        optimizer: { enabled: true, runs: 200 }
      }
    }
  }
};
CONF

# 创建迁移文件
cat > migrations/2_deploy_escrow.js << 'MIG'
const OXPAYEscrow = artifacts.require("OXPAYEscrow");

module.exports = function(deployer) {
  deployer.deploy(
    OXPAYEscrow,
    'TG3XXyExBkPp9nzdajDZsozEu4BkaSJozs',  // USDT
    'TQgKfyZoRvyBUAYXezuFgXEWjkpd7Uf9P3',  // 平台
    'TQx9g8phwC9d7oztbLv6pXtPTevaL9ZKn3',  // 渠道
    'TBYJSkjaGfdiqLNx2MPAdi5mHapsWBhtCw',  // 商务
    'TNbaoFAE9FJJn79k8KuVarrRSmbgtReqyz'   // 外汇
  );
};
MIG

# 编译
tronbox compile

# 部署到 Shasta 测试网
tronbox migrate --network shasta

# 部署到主网（谨慎！）
# tronbox migrate --network mainnet
```

### 3.4 部署方式三：Node.js + solcjs 本地编译

```bash
# 安装编译器
npm install -g solc

# 编译合约
solcjs --abi --bin --optimize OXPAYEscrow.sol -o build/

# 使用部署脚本（需要先有编译产物）
cd blockchain-project
node deploy-tron-contract.js ../build/OXPAYEscrow_sol_OXPAYEscrow.abi ../build/OXPAYEscrow_sol_OXPAYEscrow.bin
```

---

## 四、部署后配置

### 4.1 更新 .env.docker

```ini
# 区块链配置
BLOCKCHAIN_CHAIN=tron
TRON_API_URL=https://api.shasta.trongrid.io
TRON_USDT_ADDRESS=TG3XXyExBkPp9nzdajDZsozEu4BkaSJozs
TRON_ESCROW_ADDRESS=TGiiYnpCKLyTVR6Qg2zGXpNYeodDEmQLEq
TRON_PLATFORM_ADDRESS=TQgKfyZoRvyBUAYXezuFgXEWjkpd7Uf9P3
TRON_PLATFORM_PRIVATE_KEY=73C7A94AD06253416AEF2FE6EACC1755282B7843371FE9C54D04464B2DCE5C7E
```

### 4.2 主网部署时改为

```ini
TRON_API_URL=https://api.trongrid.io
TRON_USDT_ADDRESS=TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t
TRON_ESCROW_ADDRESS=<主网合约地址>
TRON_PLATFORM_ADDRESS=<主网平台地址>
TRON_PLATFORM_PRIVATE_KEY=<主网平台私钥，绝不能泄露>
```

### 4.3 重启服务

```bash
./deploy.sh rebuild
```

---

## 五、合约方法速查表

### 5.1 保证金管理（承兑商调用）

| 方法 | 参数 | 说明 |
|------|------|------|
| `depositMerchant(amount)` | amount: uint256 | 充值保证金（首次最低 1000 USDT） |
| `withdrawMerchant(amount)` | amount: uint256 | 提取保证金（保留最低 1000U） |

### 5.2 外汇池管理（外汇平台调用）

| 方法 | 参数 | 说明 |
|------|------|------|
| `depositForex(amount)` | amount: uint256 | 外汇平台充入 USDT |
| `withdrawForex(amount)` | amount: uint256 | 外汇平台提取 USDT |

### 5.3 订单管理（admin 后端调用）

| 方法 | 参数 | 说明 |
|------|------|------|
| `lockFromMerchantPool(orderId, merchant, buyer, amount, feeRate)` | 见参数名 | 买U：从商户池锁定 |
| `lockFromForexPool(orderId, forexPlatform, merchant, amount, feeRate)` | 见参数名 | 卖U：从外汇池锁定 |
| `releaseUSDT(orderId)` | orderId: uint256 | 买U放币：USDT → 买家 |
| `releaseToMerchant(orderId)` | orderId: uint256 | 卖U放币：USDT → 商户 |
| `cancelOrder(orderId)` | orderId: uint256 | 取消订单，退回资金池 |
| `freezeOrder(orderId)` | orderId: uint256 | 冻结订单（争议中） |
| `executeArbitration(orderId, recipient)` | orderId, 收款地址 | 仲裁打款 |

### 5.4 费率与分润配置（admin 后端调用）

| 方法 | 参数 | 说明 |
|------|------|------|
| `setDefaultFeeRate(rate)` | rate: uint256 | 设默认费率（基点，100=1%） |
| `setMerchantFeeRate(merchant, rate)` | 商户地址, 费率 | 设单个商户费率 |
| `setFeeAddresses(platform, channel, business, forex)` | 4 个地址 | 设分润地址 |
| `setFeeRatios(platform, channel, business, forex)` | 4 个基点值 | 设分润比例（合计 10000） |
| `batchSettleFees()` | 无 | 批量结算累积手续费 |

### 5.5 查询方法（任何人可调用）

| 方法 | 返回 |
|------|------|
| `getMerchantInfo(merchant)` | 总保证金、锁定、可用、是否激活、违规数、费率 |
| `getOrderInfo(orderId)` | 商户、买家、金额、费率、类型、池、状态、时间 |
| `getForexBalance(forex)` | 外汇池余额 |
| `getPendingFees()` | 待结算手续费 |
| `getContractBalance()` | 合约总 USDT 余额 |

---

## 六、外汇对接系统实现要点

### 6.1 API 接口设计

| 接口 | 方向 | 说明 |
|------|------|------|
| `POST /api/forex/order/create` | 外汇平台 → OXPAY | 创建订单（买U/卖U） |
| `POST /api/forex/order/cancel` | 外汇平台 → OXPAY | 取消订单 |
| `POST /api/forex/order/status` | 外汇平台 → OXPAY | 查询订单状态 |
| `POST /api/forex/callback` | OXPAY → 外汇平台 | 订单结果回调（放币/退回/仲裁） |
| `POST /api/forex/user/query` | OXPAY → 外汇平台 | 查询会员信息 |

### 6.2 安全对接

- 每个外汇平台分配 `appid` + `secret`
- 所有请求签名：`sign = md5(参数排序 + secret + timestamp)`
- IP 白名单限制
- 回调支持重试（最多 5 次，指数退避）

### 6.3 买U流程（外汇会员）

```
外汇平台 → POST /api/forex/order/create
    ├── forexOrderId: 外汇系统订单号
    ├── memberWallet: 会员 TRON 钱包地址（收币地址）
    ├── amount: USDT 数量
    ├── payMethod: wechat / alipay / bank
    └── appid + sign + timestamp

OXPAY 撮合商户 → lockFromMerchantPool()
    → 通知外汇平台"待付款"
    → 商户确认收款
    → releaseUSDT() → USDT 到会员钱包
    → 回调外汇平台"已放币" + txHash
```

### 6.4 卖U流程（外汇会员出金）

```
外汇平台 → POST /api/forex/order/create (type=sell)
    ├── forexOrderId: 外汇系统订单号
    ├── amount: USDT 数量
    ├── memberPayInfo: 会员收款信息（微信/支付宝/银行卡）
    └── appid + sign + timestamp

外汇平台 → depositForex(amount) → USDT 充入外汇池
OXPAY → lockFromForexPool()
    → 撮合商户
    → 商户线下付法币给会员
    → 商户点"已付款" → 倒计时
    → 会员确认 或 倒计时结束
    → releaseToMerchant() → USDT 到商户钱包
    → 回调外汇平台"已完成" + txHash
```

---

## 七、后端定时任务

| 任务 | 频率 | 说明 |
|------|------|------|
| `batchSettleFees` | 每日 00:00 | 调用合约 `batchSettleFees()` 分发手续费 |
| `checkExpiredOrders` | 每 5 分钟 | 超时未付款的订单自动取消 |
| `scanTRC20Deposits` | 每 30 秒 | 监听保证金/外汇池 TRC-20 充值 |
| `syncForexCallback` | 每 1 分钟 | 重试失败的外汇平台回调 |

---

## 八、旧合约 vs 新合约对比

| 功能 | 旧合约 (USDTEscrow) | 新合约 (OXPAYEscrow) |
|------|---------------------|----------------------|
| lockUSDT 重复扣款 Bug | ❌ 有 | ✅ 已修复 |
| 手续费扣除 | ❌ 全额放币 | ✅ 扣费后放净额 |
| 外汇池 | ❌ 无 | ✅ depositForex / withdrawForex |
| 分红/分润 | ❌ 无 | ✅ batchSettleFees 四方分润 |
| 费率可配置 | ❌ 无 | ✅ setDefaultFeeRate / setMerchantFeeRate |
| 分润比例可配置 | ❌ 无 | ✅ setFeeRatios |
| 分润地址可配置 | ❌ 无 | ✅ setFeeAddresses |
| 订单冻结 | ❌ 无 | ✅ freezeOrder |
| Gas 优化 | ❌ 无 | ✅ 每日批量结算 |
| 卖U/出金支持 | ❌ 无 | ✅ lockFromForexPool + releaseToMerchant |

---

## 九、安全注意事项

1. **主网私钥绝对不能泄露**：测试网可以随便玩，主网私钥 = 真金白银
2. **主网部署由技术负责人操作**：不要把主网私钥交给任何第三方
3. **合约部署后不可修改**：所有业务参数通过 admin 方法动态配置
4. **admin 私钥是最高权限**：控制所有订单操作和配置修改
5. **建议使用多签钱包**：主网的 admin 可以设为 Gnosis Safe 多签地址
6. **定期审计**：主网上线前建议做专业安全审计

---

## 十、文件清单

| 文件 | 说明 |
|------|------|
| `OXPAYEscrow.sol` | 新版合约源码（项目根目录） |
| `USDTEscrow-Complete.sol` | 旧版合约（已废弃，保留参考） |
| `blockchain-project/deploy-tron-contract.js` | 部署辅助脚本 |
| `blockchain-project/config/blockchain.php` | 后端链配置 |
| `.env.docker` | 环境变量（含合约地址、私钥） |
| `OXPAY-合约架构分析.html` | 架构分析（昨天生成） |
| `OXPAY-合约部署文档.md` | 本文档 |
