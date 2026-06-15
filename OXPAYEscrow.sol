// SPDX-License-Identifier: MIT
pragma solidity ^0.8.0;

interface IERC20 {
    function transfer(address to, uint256 amount) external returns (bool);
    function transferFrom(address from, address to, uint256 amount) external returns (bool);
    function balanceOf(address account) external view returns (uint256);
}

/**
 * OXPAY OTC Escrow — TRON (TRC-20 USDT)
 *
 * 三池模型：商户池 / 外汇池 / 分红池(pendingFees)
 *
 * Gas 优化策略：
 *   - 买家 USDT 释放：每笔订单即时转账（releaseUSDT / releaseToMerchant）
 *   - 代理 & 平台分润：手续费先累积在合约内，每日调用一次 batchSettleFees() 批量分发
 */
contract OXPAYEscrow {

    IERC20 public usdtToken;
    address public admin;

    uint256 public constant MIN_DEPOSIT = 1000 * 1e6; // 1000 USDT (6 decimals)

    // ==================== 手续费配置（基点，10000 = 100%）====================
    uint256 public defaultFeeRate = 100; // 默认 1%

    // 四方分润地址
    address public platformAddress;       // OXPAY 平台
    address public channelAddress;        // 渠道方 / 代理
    address public businessAddress;       // 商务合作方
    address public forexPlatformAddress;  // 外汇平台

    // 四方分润比例（基点，合计必须 = 10000）
    uint256 public platformRatio   = 3000; // 30%
    uint256 public channelRatio    = 2000; // 20%
    uint256 public businessRatio   = 2000; // 20%
    uint256 public forexRatio      = 3000; // 30%

    // 累积待结算手续费
    uint256 public pendingFees;

    // ==================== 数据结构 ====================
    enum OrderStatus { None, Locked, Completed, Cancelled, Arbitrated, Frozen }

    struct Order {
        uint256 orderId;
        address merchant;
        address buyer;        // 买U场景=买家地址, 卖U场景=外汇平台地址
        uint256 amount;       // USDT (6 decimals)
        uint256 feeRate;      // 本单费率（基点）
        uint256 orderType;    // 1=买U(商户卖), 2=卖U(商户买)
        uint256 poolType;     // 1=商户池, 2=外汇池
        OrderStatus status;
        uint256 createdAt;
    }

    struct MerchantDeposit {
        uint256 totalDeposit;
        uint256 lockedDeposit;
        bool    isActive;
        uint256 violationCount;
        uint256 customFeeRate; // 0 = 使用默认费率
    }

    // 外汇池余额
    mapping(address => uint256) public forexPoolBalances;
    uint256 public totalForexPool;

    mapping(uint256 => Order) public orders;
    mapping(address => MerchantDeposit) public merchantDeposits;

    // ==================== 事件 ====================
    event OrderLocked(uint256 indexed orderId, address merchant, address buyer, uint256 amount, uint256 orderType, uint256 poolType);
    event OrderReleased(uint256 indexed orderId, address to, uint256 netAmount, uint256 fee);
    event OrderCancelled(uint256 indexed orderId, uint256 amount);
    event OrderFrozen(uint256 indexed orderId);
    event ArbitrationExecuted(uint256 indexed orderId, address recipient, uint256 amount);
    event MerchantDepositAdded(address indexed merchant, uint256 amount, uint256 totalDeposit);
    event MerchantDepositWithdrawn(address indexed merchant, uint256 amount, uint256 remaining);
    event MerchantPenalized(address indexed merchant, uint256 amount, string reason);
    event MerchantActivated(address indexed merchant);
    event MerchantDeactivated(address indexed merchant);
    event ForexDeposited(address indexed from, uint256 amount);
    event ForexWithdrawn(address indexed to, uint256 amount);
    event FeeSettled(uint256 total, uint256 platformAmt, uint256 channelAmt, uint256 businessAmt, uint256 forexAmt);
    event FeeRateUpdated(uint256 newRate);
    event FeeAddressesUpdated(address platform, address channel, address business, address forex);
    event FeeRatiosUpdated(uint256 platform, uint256 channel, uint256 business, uint256 forex);
    event AdminTransferred(address indexed oldAdmin, address indexed newAdmin);

    // ==================== 构造函数 ====================
    constructor(
        address _usdtAddress,
        address _platformAddr,
        address _channelAddr,
        address _businessAddr,
        address _forexPlatformAddr
    ) {
        usdtToken            = IERC20(_usdtAddress);
        admin                = msg.sender;
        platformAddress      = _platformAddr;
        channelAddress       = _channelAddr;
        businessAddress      = _businessAddr;
        forexPlatformAddress = _forexPlatformAddr;
    }

    modifier onlyAdmin() {
        require(msg.sender == admin, "Only admin");
        _;
    }

    // ==================== 后台可配置：费率 ====================

    function setDefaultFeeRate(uint256 _rate) external onlyAdmin {
        require(_rate <= 1000, "Max 10%");
        defaultFeeRate = _rate;
        emit FeeRateUpdated(_rate);
    }

    function setMerchantFeeRate(address merchant, uint256 _rate) external onlyAdmin {
        require(_rate <= 1000, "Max 10%");
        merchantDeposits[merchant].customFeeRate = _rate;
    }

    // ==================== 后台可配置：分润地址 ====================

    function setFeeAddresses(
        address _platform,
        address _channel,
        address _business,
        address _forex
    ) external onlyAdmin {
        require(_platform != address(0), "Invalid platform addr");
        platformAddress      = _platform;
        channelAddress       = _channel;
        businessAddress      = _business;
        forexPlatformAddress = _forex;
        emit FeeAddressesUpdated(_platform, _channel, _business, _forex);
    }

    // ==================== 后台可配置：分润比例 ====================

    function setFeeRatios(
        uint256 _platform,
        uint256 _channel,
        uint256 _business,
        uint256 _forex
    ) external onlyAdmin {
        require(
            _platform + _channel + _business + _forex == 10000,
            "Must total 10000"
        );
        platformRatio = _platform;
        channelRatio  = _channel;
        businessRatio = _business;
        forexRatio    = _forex;
        emit FeeRatiosUpdated(_platform, _channel, _business, _forex);
    }

    // ================================================================
    //                        商户池（保证金）
    // ================================================================

    function depositMerchant(uint256 amount) external {
        require(amount > 0, "Zero amount");
        MerchantDeposit storage dep = merchantDeposits[msg.sender];
        if (dep.totalDeposit == 0) {
            require(amount >= MIN_DEPOSIT, "Min 1000 USDT first deposit");
        }
        require(usdtToken.transferFrom(msg.sender, address(this), amount), "Transfer failed");
        dep.totalDeposit += amount;
        if (!dep.isActive && dep.totalDeposit >= MIN_DEPOSIT) {
            dep.isActive = true;
            emit MerchantActivated(msg.sender);
        }
        emit MerchantDepositAdded(msg.sender, amount, dep.totalDeposit);
    }

    function withdrawMerchant(uint256 amount) external {
        MerchantDeposit storage dep = merchantDeposits[msg.sender];
        require(dep.isActive, "Not active");
        uint256 available = dep.totalDeposit - dep.lockedDeposit;
        require(amount <= available, "Exceeds available");
        require(dep.totalDeposit - amount >= MIN_DEPOSIT, "Must keep min deposit");
        dep.totalDeposit -= amount;
        require(usdtToken.transfer(msg.sender, amount), "Transfer failed");
        emit MerchantDepositWithdrawn(msg.sender, amount, dep.totalDeposit);
    }

    function activateMerchant(address merchant) external onlyAdmin {
        MerchantDeposit storage dep = merchantDeposits[merchant];
        require(dep.totalDeposit >= MIN_DEPOSIT, "Insufficient deposit");
        dep.isActive = true;
        emit MerchantActivated(merchant);
    }

    function deactivateMerchant(address merchant) external onlyAdmin {
        merchantDeposits[merchant].isActive = false;
        emit MerchantDeactivated(merchant);
    }

    function penalizeMerchant(
        address merchant,
        uint256 amount,
        string calldata reason
    ) external onlyAdmin {
        MerchantDeposit storage dep = merchantDeposits[merchant];
        require(dep.totalDeposit >= amount, "Insufficient deposit");
        dep.totalDeposit -= amount;
        dep.violationCount += 1;
        if (dep.totalDeposit < MIN_DEPOSIT) {
            dep.isActive = false;
            emit MerchantDeactivated(merchant);
        }
        require(usdtToken.transfer(admin, amount), "Transfer failed");
        emit MerchantPenalized(merchant, amount, reason);
    }

    // ================================================================
    //                        外汇池
    // ================================================================

    function depositForex(uint256 amount) external {
        require(amount > 0, "Zero amount");
        require(usdtToken.transferFrom(msg.sender, address(this), amount), "Transfer failed");
        forexPoolBalances[msg.sender] += amount;
        totalForexPool += amount;
        emit ForexDeposited(msg.sender, amount);
    }

    function withdrawForex(uint256 amount) external {
        require(forexPoolBalances[msg.sender] >= amount, "Insufficient balance");
        forexPoolBalances[msg.sender] -= amount;
        totalForexPool -= amount;
        require(usdtToken.transfer(msg.sender, amount), "Transfer failed");
        emit ForexWithdrawn(msg.sender, amount);
    }

    // ================================================================
    //                        订单管理
    // ================================================================

    /**
     * 买U场景：从商户池锁定 USDT
     * 后端用平台私钥调用，不再 transferFrom（保证金已在合约内）
     */
    function lockFromMerchantPool(
        uint256 orderId,
        address merchant,
        address buyer,
        uint256 amount,
        uint256 feeRate // 0 = 使用商户自定义费率或默认费率
    ) external onlyAdmin {
        require(orders[orderId].status == OrderStatus.None, "Order exists");
        require(amount > 0, "Zero amount");

        MerchantDeposit storage dep = merchantDeposits[merchant];
        require(dep.isActive, "Merchant not active");
        uint256 available = dep.totalDeposit - dep.lockedDeposit;
        require(available >= amount, "Insufficient deposit");

        dep.lockedDeposit += amount;

        uint256 rate = feeRate > 0
            ? feeRate
            : (dep.customFeeRate > 0 ? dep.customFeeRate : defaultFeeRate);

        orders[orderId] = Order({
            orderId:   orderId,
            merchant:  merchant,
            buyer:     buyer,
            amount:    amount,
            feeRate:   rate,
            orderType: 1,
            poolType:  1,
            status:    OrderStatus.Locked,
            createdAt: block.timestamp
        });

        emit OrderLocked(orderId, merchant, buyer, amount, 1, 1);
    }

    /**
     * 卖U场景：从外汇池锁定 USDT
     */
    function lockFromForexPool(
        uint256 orderId,
        address forexPlatform,
        address merchant,
        uint256 amount,
        uint256 feeRate
    ) external onlyAdmin {
        require(orders[orderId].status == OrderStatus.None, "Order exists");
        require(amount > 0, "Zero amount");
        require(forexPoolBalances[forexPlatform] >= amount, "Insufficient forex pool");

        forexPoolBalances[forexPlatform] -= amount;
        totalForexPool -= amount;

        uint256 rate = feeRate > 0 ? feeRate : defaultFeeRate;

        orders[orderId] = Order({
            orderId:   orderId,
            merchant:  merchant,
            buyer:     forexPlatform,
            amount:    amount,
            feeRate:   rate,
            orderType: 2,
            poolType:  2,
            status:    OrderStatus.Locked,
            createdAt: block.timestamp
        });

        emit OrderLocked(orderId, merchant, forexPlatform, amount, 2, 2);
    }

    /**
     * 买U放币：USDT 即时释放给买家（每笔），手续费累积到 pendingFees
     */
    function releaseUSDT(uint256 orderId) external onlyAdmin {
        Order storage order = orders[orderId];
        require(order.status == OrderStatus.Locked, "Not locked");

        uint256 fee       = order.amount * order.feeRate / 10000;
        uint256 netAmount = order.amount - fee;

        MerchantDeposit storage dep = merchantDeposits[order.merchant];
        dep.lockedDeposit  -= order.amount;
        dep.totalDeposit   -= order.amount;

        require(usdtToken.transfer(order.buyer, netAmount), "Transfer to buyer failed");

        pendingFees += fee;
        order.status = OrderStatus.Completed;

        emit OrderReleased(orderId, order.buyer, netAmount, fee);
    }

    /**
     * 卖U放币：USDT 即时释放给商户（每笔），手续费累积
     */
    function releaseToMerchant(uint256 orderId) external onlyAdmin {
        Order storage order = orders[orderId];
        require(order.status == OrderStatus.Locked, "Not locked");
        require(order.poolType == 2, "Not forex pool order");

        uint256 fee       = order.amount * order.feeRate / 10000;
        uint256 netAmount = order.amount - fee;

        require(usdtToken.transfer(order.merchant, netAmount), "Transfer failed");

        pendingFees += fee;
        order.status = OrderStatus.Completed;

        emit OrderReleased(orderId, order.merchant, netAmount, fee);
    }

    /**
     * 批量结算手续费 — 每日调用一次，将累积的 pendingFees 按比例分发给四方
     * 节省 Gas：N 笔订单只产生 4 次 transfer（而非 N×4 次）
     */
    function batchSettleFees() external onlyAdmin {
        uint256 total = pendingFees;
        require(total > 0, "No pending fees");
        pendingFees = 0;

        uint256 platformAmt = total * platformRatio / 10000;
        uint256 channelAmt  = total * channelRatio  / 10000;
        uint256 businessAmt = total * businessRatio / 10000;
        uint256 forexAmt    = total - platformAmt - channelAmt - businessAmt;

        if (platformAmt > 0 && platformAddress != address(0)) {
            require(usdtToken.transfer(platformAddress, platformAmt), "Platform transfer failed");
        }
        if (channelAmt > 0 && channelAddress != address(0)) {
            require(usdtToken.transfer(channelAddress, channelAmt), "Channel transfer failed");
        }
        if (businessAmt > 0 && businessAddress != address(0)) {
            require(usdtToken.transfer(businessAddress, businessAmt), "Business transfer failed");
        }
        if (forexAmt > 0 && forexPlatformAddress != address(0)) {
            require(usdtToken.transfer(forexPlatformAddress, forexAmt), "Forex transfer failed");
        }

        emit FeeSettled(total, platformAmt, channelAmt, businessAmt, forexAmt);
    }

    // ================================================================
    //                    取消 / 冻结 / 仲裁
    // ================================================================

    function cancelOrder(uint256 orderId) external onlyAdmin {
        Order storage order = orders[orderId];
        require(order.status == OrderStatus.Locked, "Not locked");

        if (order.poolType == 1) {
            merchantDeposits[order.merchant].lockedDeposit -= order.amount;
        } else {
            forexPoolBalances[order.buyer] += order.amount;
            totalForexPool += order.amount;
        }

        order.status = OrderStatus.Cancelled;
        emit OrderCancelled(orderId, order.amount);
    }

    function freezeOrder(uint256 orderId) external onlyAdmin {
        Order storage order = orders[orderId];
        require(order.status == OrderStatus.Locked, "Not locked");
        order.status = OrderStatus.Frozen;
        emit OrderFrozen(orderId);
    }

    function executeArbitration(uint256 orderId, address recipient) external onlyAdmin {
        Order storage order = orders[orderId];
        require(
            order.status == OrderStatus.Locked || order.status == OrderStatus.Frozen,
            "Not locked/frozen"
        );
        require(recipient != address(0), "Invalid recipient");

        if (order.poolType == 1) {
            MerchantDeposit storage dep = merchantDeposits[order.merchant];
            dep.lockedDeposit  -= order.amount;
            dep.totalDeposit   -= order.amount;
        }

        require(usdtToken.transfer(recipient, order.amount), "Transfer failed");
        order.status = OrderStatus.Arbitrated;
        emit ArbitrationExecuted(orderId, recipient, order.amount);
    }

    // ================================================================
    //                        管理员
    // ================================================================

    function transferAdmin(address newAdmin) external onlyAdmin {
        require(newAdmin != address(0), "Invalid address");
        emit AdminTransferred(admin, newAdmin);
        admin = newAdmin;
    }

    // ================================================================
    //                        查询接口
    // ================================================================

    function getMerchantInfo(address merchant) external view returns (
        uint256 total,
        uint256 locked,
        uint256 available,
        bool    isActive,
        uint256 violations,
        uint256 feeRate
    ) {
        MerchantDeposit memory d = merchantDeposits[merchant];
        uint256 rate = d.customFeeRate > 0 ? d.customFeeRate : defaultFeeRate;
        return (d.totalDeposit, d.lockedDeposit, d.totalDeposit - d.lockedDeposit, d.isActive, d.violationCount, rate);
    }

    function getOrderInfo(uint256 orderId) external view returns (
        address merchant,
        address buyer,
        uint256 amount,
        uint256 feeRate,
        uint256 orderType,
        uint256 poolType,
        uint8   status,
        uint256 createdAt
    ) {
        Order memory o = orders[orderId];
        return (o.merchant, o.buyer, o.amount, o.feeRate, o.orderType, o.poolType, uint8(o.status), o.createdAt);
    }

    function getForexBalance(address forex) external view returns (uint256) {
        return forexPoolBalances[forex];
    }

    function getPendingFees() external view returns (uint256) {
        return pendingFees;
    }

    function getContractBalance() external view returns (uint256) {
        return usdtToken.balanceOf(address(this));
    }
}
