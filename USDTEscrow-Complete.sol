// SPDX-License-Identifier: MIT
pragma solidity ^0.8.0;

interface IERC20 {
    function transfer(address to, uint256 amount) external returns (bool);
    function transferFrom(address from, address to, uint256 amount) external returns (bool);
    function balanceOf(address account) external view returns (uint256);
}

contract USDTEscrow {
    // USDT 合约地址（Shasta 测试网）
    IERC20 public usdtToken;

    // 平台管理员
    address public admin;

    // 最低保证金（1000 USDT，6位精度）
    uint256 public constant MIN_DEPOSIT = 1000 * 1e6;

    // 订单结构
    struct Order {
        uint256 orderId;
        address merchant;      // 承兑商地址
        address buyer;         // 买家地址
        uint256 amount;        // USDT 数量
        uint256 orderType;     // 1=买入, 2=卖出
        bool isLocked;         // 是否已锁定
        bool isCompleted;      // 是否已完成
    }

    // 承兑商保证金结构
    struct MerchantDeposit {
        uint256 totalDeposit;    // 总保证金
        uint256 lockedDeposit;   // 锁定的保证金（用于订单）
        bool isActive;           // 是否激活
        uint256 violationCount;  // 违规次数
    }

    // 订单映射
    mapping(uint256 => Order) public orders;
    
    // 承兑商保证金映射
    mapping(address => MerchantDeposit) public merchantDeposits;

    // 事件
    event OrderLocked(uint256 indexed orderId, address merchant, uint256 amount);
    event OrderReleased(uint256 indexed orderId, address to, uint256 amount);
    event OrderCancelled(uint256 indexed orderId, uint256 amount);
    event ArbitrationExecuted(uint256 indexed orderId, bool releaseToMerchant);
    event MerchantDepositAdded(address indexed merchant, uint256 amount, uint256 totalDeposit);
    event MerchantDepositWithdrawn(address indexed merchant, uint256 amount, uint256 remainingDeposit);
    event MerchantPenalized(address indexed merchant, uint256 amount, string reason);
    event MerchantActivated(address indexed merchant);
    event MerchantDeactivated(address indexed merchant);

    constructor(address _usdtAddress) {
        usdtToken = IERC20(_usdtAddress);
        admin = msg.sender;
    }

    modifier onlyAdmin() {
        require(msg.sender == admin, "Only admin can call this");
        _;
    }

    modifier onlyActiveMerchant() {
        require(merchantDeposits[msg.sender].isActive, "Merchant not active");
        _;
    }

    // ==================== 保证金管理 ====================

    /**
     * 承兑商充值保证金
     * @param amount 充值金额（USDT，6位精度）
     */
    function depositMerchant(uint256 amount) external {
        require(amount >= MIN_DEPOSIT, "Minimum deposit is 1000 USDT");
        
        // 从承兑商转入 USDT 到合约
        require(
            usdtToken.transferFrom(msg.sender, address(this), amount),
            "USDT transfer failed"
        );
        
        MerchantDeposit storage deposit = merchantDeposits[msg.sender];
        deposit.totalDeposit += amount;
        
        // 首次充值自动激活
        if (!deposit.isActive && deposit.totalDeposit >= MIN_DEPOSIT) {
            deposit.isActive = true;
            emit MerchantActivated(msg.sender);
        }
        
        emit MerchantDepositAdded(msg.sender, amount, deposit.totalDeposit);
    }

    /**
     * 承兑商提取保证金
     * @param amount 提取金额
     */
    function withdrawMerchant(uint256 amount) external onlyActiveMerchant {
        MerchantDeposit storage deposit = merchantDeposits[msg.sender];
        
        // 计算可用余额（总保证金 - 锁定保证金）
        uint256 available = deposit.totalDeposit - deposit.lockedDeposit;
        require(amount <= available, "Insufficient available balance");
        
        // 提取后必须保留最低保证金
        uint256 remaining = deposit.totalDeposit - amount;
        require(remaining >= MIN_DEPOSIT, "Must maintain minimum deposit");
        
        deposit.totalDeposit -= amount;
        
        require(
            usdtToken.transfer(msg.sender, amount),
            "USDT transfer failed"
        );
        
        emit MerchantDepositWithdrawn(msg.sender, amount, deposit.totalDeposit);
    }

    /**
     * 查询承兑商保证金信息
     */
    function getMerchantDeposit(address merchant) external view returns (
        uint256 totalDeposit,
        uint256 lockedDeposit,
        uint256 availableDeposit,
        bool isActive,
        uint256 violationCount
    ) {
        MerchantDeposit memory deposit = merchantDeposits[merchant];
        return (
            deposit.totalDeposit,
            deposit.lockedDeposit,
            deposit.totalDeposit - deposit.lockedDeposit,
            deposit.isActive,
            deposit.violationCount
        );
    }

    /**
     * 管理员激活承兑商
     */
    function activateMerchant(address merchant) external onlyAdmin {
        MerchantDeposit storage deposit = merchantDeposits[merchant];
        require(deposit.totalDeposit >= MIN_DEPOSIT, "Insufficient deposit");
        require(!deposit.isActive, "Already active");
        
        deposit.isActive = true;
        emit MerchantActivated(merchant);
    }

    /**
     * 管理员冻结承兑商
     */
    function deactivateMerchant(address merchant) external onlyAdmin {
        MerchantDeposit storage deposit = merchantDeposits[merchant];
        require(deposit.isActive, "Already inactive");
        require(deposit.lockedDeposit == 0, "Has locked orders");
        
        deposit.isActive = false;
        emit MerchantDeactivated(merchant);
    }

    /**
     * 惩罚承兑商（扣除保证金）
     * @param merchant 承兑商地址
     * @param amount 扣除金额
     * @param reason 惩罚原因
     */
    function penalizeMerchant(address merchant, uint256 amount, string calldata reason) external onlyAdmin {
        MerchantDeposit storage deposit = merchantDeposits[merchant];
        require(deposit.totalDeposit >= amount, "Insufficient deposit to penalize");
        
        // 扣除保证金
        deposit.totalDeposit -= amount;
        deposit.violationCount += 1;
        
        // 如果保证金不足，自动冻结
        if (deposit.totalDeposit < MIN_DEPOSIT) {
            deposit.isActive = false;
            emit MerchantDeactivated(merchant);
        }
        
        // 罚金转给管理员
        require(
            usdtToken.transfer(admin, amount),
            "USDT transfer failed"
        );
        
        emit MerchantPenalized(merchant, amount, reason);
    }

    // ==================== 订单管理 ====================

    /**
     * 锁定 USDT（创建订单时调用）
     * @param orderId 订单ID
     * @param merchant 承兑商地址
     * @param buyer 买家地址
     * @param amount USDT 数量（6位精度）
     * @param orderType 订单类型
     */
    function lockUSDT(
        uint256 orderId,
        address merchant,
        address buyer,
        uint256 amount,
        uint256 orderType
    ) external {
        require(!orders[orderId].isLocked, "Order already locked");
        require(amount > 0, "Amount must be greater than 0");
        
        // 检查承兑商状态
        MerchantDeposit storage deposit = merchantDeposits[merchant];
        require(deposit.isActive, "Merchant not active");
        
        // 检查可用保证金
        uint256 available = deposit.totalDeposit - deposit.lockedDeposit;
        require(available >= amount, "Insufficient merchant deposit");

        // 从承兑商转入 USDT 到合约
        require(
            usdtToken.transferFrom(merchant, address(this), amount),
            "USDT transfer failed"
        );
        
        // 锁定承兑商保证金
        deposit.lockedDeposit += amount;

        // 创建订单
        orders[orderId] = Order({
            orderId: orderId,
            merchant: merchant,
            buyer: buyer,
            amount: amount,
            orderType: orderType,
            isLocked: true,
            isCompleted: false
        });

        emit OrderLocked(orderId, merchant, amount);
    }

    /**
     * 释放 USDT 给买家（买家确认收款后调用）
     * @param orderId 订单ID
     */
    function releaseUSDT(uint256 orderId) external {
        Order storage order = orders[orderId];
        require(order.isLocked, "Order not locked");
        require(!order.isCompleted, "Order already completed");
        require(msg.sender == order.merchant || msg.sender == admin, "Not authorized");

        // 解锁承兑商保证金
        MerchantDeposit storage deposit = merchantDeposits[order.merchant];
        deposit.lockedDeposit -= order.amount;

        // 转账给买家
        require(
            usdtToken.transfer(order.buyer, order.amount),
            "USDT transfer failed"
        );

        order.isCompleted = true;

        emit OrderReleased(orderId, order.buyer, order.amount);
    }

    /**
     * 取消订单，退还 USDT 给承兑商
     * @param orderId 订单ID
     */
    function cancelOrder(uint256 orderId) external {
        Order storage order = orders[orderId];
        require(order.isLocked, "Order not locked");
        require(!order.isCompleted, "Order already completed");
        require(msg.sender == order.buyer || msg.sender == admin, "Not authorized");

        // 解锁承兑商保证金
        MerchantDeposit storage deposit = merchantDeposits[order.merchant];
        deposit.lockedDeposit -= order.amount;

        // 退还给承兑商
        require(
            usdtToken.transfer(order.merchant, order.amount),
            "USDT transfer failed"
        );

        order.isCompleted = true;

        emit OrderCancelled(orderId, order.amount);
    }

    /**
     * 执行仲裁（管理员调用）
     * @param orderId 订单ID
     * @param releaseToMerchant true=释放给承兑商, false=释放给买家
     */
    function executeArbitration(uint256 orderId, bool releaseToMerchant) external onlyAdmin {
        Order storage order = orders[orderId];
        require(order.isLocked, "Order not locked");
        require(!order.isCompleted, "Order already completed");

        // 解锁承兑商保证金
        MerchantDeposit storage deposit = merchantDeposits[order.merchant];
        deposit.lockedDeposit -= order.amount;

        address recipient = releaseToMerchant ? order.merchant : order.buyer;

        require(
            usdtToken.transfer(recipient, order.amount),
            "USDT transfer failed"
        );

        order.isCompleted = true;

        emit ArbitrationExecuted(orderId, releaseToMerchant);
    }

    /**
     * 查询订单信息
     */
    function getOrder(uint256 orderId) external view returns (
        address merchant,
        address buyer,
        uint256 amount,
        uint256 orderType,
        bool isLocked,
        bool isCompleted
    ) {
        Order memory order = orders[orderId];
        return (
            order.merchant,
            order.buyer,
            order.amount,
            order.orderType,
            order.isLocked,
            order.isCompleted
        );
    }

    /**
     * 更新管理员地址
     */
    function updateAdmin(address newAdmin) external onlyAdmin {
        require(newAdmin != address(0), "Invalid address");
        admin = newAdmin;
    }
}
