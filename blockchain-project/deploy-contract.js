const TronWeb = require('tronweb');
const fs = require('fs');

// 配置
const PRIVATE_KEY = '0xb754dc686e25096c8ac056dcda7508891501dc994df0263fac21b5c24f3d456d';
const FULL_NODE = 'https://api.shasta.trongrid.io';
const USDT_ADDRESS = 'TG3XXyExBkPp9nzdajDZsozEu4BkaSJozs';

// 合约 ABI 和 Bytecode（需要从编译结果获取）
const contractCode = `
pragma solidity ^0.8.0;

interface IERC20 {
    function transfer(address to, uint256 amount) external returns (bool);
    function transferFrom(address from, address to, uint256 amount) external returns (bool);
    function balanceOf(address account) external view returns (uint256);
}

contract USDTEscrow {
    IERC20 public usdtToken;
    address public admin;
    
    struct Order {
        uint256 orderId;
        address merchant;
        address buyer;
        uint256 amount;
        uint256 orderType;
        bool isLocked;
        bool isCompleted;
    }
    
    mapping(uint256 => Order) public orders;
    
    event OrderLocked(uint256 indexed orderId, address merchant, uint256 amount);
    event OrderReleased(uint256 indexed orderId, address to, uint256 amount);
    event OrderCancelled(uint256 indexed orderId, uint256 amount);
    event ArbitrationExecuted(uint256 indexed orderId, bool releaseToMerchant);
    
    constructor(address _usdtAddress) {
        usdtToken = IERC20(_usdtAddress);
        admin = msg.sender;
    }
    
    modifier onlyAdmin() {
        require(msg.sender == admin, "Only admin");
        _;
    }
    
    function lockUSDT(uint256 orderId, address merchant, address buyer, uint256 amount, uint256 orderType) external {
        require(!orders[orderId].isLocked, "Order locked");
        require(amount > 0, "Invalid amount");
        require(usdtToken.transferFrom(merchant, address(this), amount), "Transfer failed");
        orders[orderId] = Order(orderId, merchant, buyer, amount, orderType, true, false);
        emit OrderLocked(orderId, merchant, amount);
    }
    
    function releaseUSDT(uint256 orderId) external {
        Order storage o = orders[orderId];
        require(o.isLocked && !o.isCompleted, "Invalid");
        require(msg.sender == o.merchant || msg.sender == admin, "No auth");
        require(usdtToken.transfer(o.buyer, o.amount), "Transfer failed");
        o.isCompleted = true;
        emit OrderReleased(orderId, o.buyer, o.amount);
    }
    
    function cancelOrder(uint256 orderId) external {
        Order storage o = orders[orderId];
        require(o.isLocked && !o.isCompleted, "Invalid");
        require(msg.sender == o.buyer || msg.sender == admin, "No auth");
        require(usdtToken.transfer(o.merchant, o.amount), "Transfer failed");
        o.isCompleted = true;
        emit OrderCancelled(orderId, o.amount);
    }
    
    function executeArbitration(uint256 orderId, bool releaseToMerchant) external onlyAdmin {
        Order storage o = orders[orderId];
        require(o.isLocked && !o.isCompleted, "Invalid");
        address to = releaseToMerchant ? o.merchant : o.buyer;
        require(usdtToken.transfer(to, o.amount), "Transfer failed");
        o.isCompleted = true;
        emit ArbitrationExecuted(orderId, releaseToMerchant);
    }
    
    function getOrder(uint256 orderId) external view returns (address, address, uint256, uint256, bool, bool) {
        Order memory o = orders[orderId];
        return (o.merchant, o.buyer, o.amount, o.orderType, o.isLocked, o.isCompleted);
    }
    
    function updateAdmin(address newAdmin) external onlyAdmin {
        admin = newAdmin;
    }
}
`;

async function deployContract() {
    try {
        console.log('初始化 TronWeb...');
        const tronWeb = new TronWeb({
            fullHost: FULL_NODE,
            privateKey: PRIVATE_KEY
        });

        const address = tronWeb.address.fromPrivateKey(PRIVATE_KEY);
        console.log('部署地址:', address);

        // 检查余额
        const balance = await tronWeb.trx.getBalance(address);
        console.log('TRX 余额:', balance / 1e6, 'TRX');

        if (balance < 100e6) {
            console.error('余额不足！需要至少 100 TRX');
            return;
        }

        console.log('\n开始部署合约...');
        console.log('USDT 地址:', USDT_ADDRESS);

        // 部署合约
        const contract = await tronWeb.contract().new({
            abi: [], // 简化版，实际需要完整 ABI
            bytecode: '', // 需要编译后的 bytecode
            feeLimit: 1000000000,
            callValue: 0,
            parameters: [USDT_ADDRESS]
        });

        console.log('\n✅ 合约部署成功！');
        console.log('合约地址:', contract.address);
        console.log('\n请将此地址更新到 .env 文件的 TRON_ESCROW_ADDRESS');

    } catch (error) {
        console.error('❌ 部署失败:', error.message);
    }
}

deployContract();
